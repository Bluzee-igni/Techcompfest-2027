"""Unified Product Catalog normalizers for ASOS and Women's Fashion Catalog (WFC)."""

import argparse
import json
import re
import sys
from collections.abc import Callable
from pathlib import Path

_SRC_DIR = Path(__file__).resolve().parents[2]
if str(_SRC_DIR) not in sys.path:
    sys.path.insert(0, str(_SRC_DIR))

from skinfit_ai.etl.paths import SKINFIT_ROOT, resolve_datasets_root
from skinfit_ai.etl.extractors import (  # noqa: F401 (re-exported for backward compatibility)
    ASOS_BULLET_STARTER_RE,
    BRAND_LINE_SUFFIX_RE,
    COMPOSITION_CLAUSE_RE,
    FIBER_PAIR_RE,
    PRIMARY_SECTION_RE,
    SECONDARY_SECTION_RE,
    _clean_asos_description,
    _extract_asos_brand,
    _extract_asos_subcategory,
    _extract_wfc_material_fields,
    _extract_wfc_style_tags,
    _finalize_asos_brand,
    _isolate_wfc_composition_clause,
    _map_single_color,
    clean_image_urls,
    clean_text,
    extract_composition,
    inspect_material_anomaly_flags,
    is_valid_http_url,
    map_value,
    normalize_category_canonical,
    normalize_colors_from_variants,
    normalize_colors_shared,
    normalize_fiber_name,
    normalize_list_tokens,
    parse_material_fibers,
    parse_price_amount,
    resolve_material_fibers_with_provenance,
    strip_html,
)
from skinfit_ai.etl.mappings import (  # noqa: F401 (re-exported for backward compatibility)
    CANONICAL_CATEGORIES,
    CANONICAL_COLOR_FAMILIES,
    CANONICAL_FIBER_TAXONOMY,
    CATEGORY_NORMALIZATION_MAP,
    CORE_COLOR_KEYWORDS,
    FIBER_ALIAS_MAP,
    FIBER_CANONICAL_MAP,
    KNOWN_FIBERS,
    NON_COLOR_LABELS,
    SHARED_COLOR_FAMILY_MAP,
    SIZE_PREFIXES,
    UNCERTAIN_FIBER_TERMS,
    UNIFIED_SCHEMA_KEYS,
    WFC_CURATED_STYLE_TAGS,
    WFC_FIT_MAP,
    WFC_PATTERN_MAP,
    WFC_SEASON_MAP,
)

REPO_ROOT = SKINFIT_ROOT
DATASETS_ROOT = resolve_datasets_root()

ASOS_INPUT_PATH = DATASETS_ROOT / "asos/processed/accepted.json"
ASOS_OUTPUT_PATH = DATASETS_ROOT / "asos/processed/normalized.json"

WFC_INPUT_PATH = DATASETS_ROOT / "womens-fashion-catalog/processed/filtered.json"
WFC_OUTPUT_PATH = DATASETS_ROOT / "womens-fashion-catalog/processed/normalized.json"


def normalize_items(
    items: list[dict],
    transform_fn: Callable[[dict], dict],
) -> list[dict]:
    """Apply a dataset-specific normalization transform to each item."""
    return [transform_fn(item) for item in items]


def _build_unified_record(
    *,
    product_id: str,
    source_dataset: str,
    source_url: str,
    product_name: str,
    category: str,
    subcategory: str | None,
    brand: str | None,
    price_amount: float | None,
    price_currency: str | None,
    colors_raw: list[str],
    color_families: list[str],
    fit_type: str | None,
    pattern: str | None,
    style_tags: list[str],
    seasons: list[str],
    description: str | None,
    material_composition_raw: str | None,
    material_fibers: list[dict],
    care_notes: str | None,
    material_id: str | None,
    image_urls: list[str],
    provenance_checked_at: str | None,
) -> dict:
    """Build a 22-key dictionary strictly matching UNIFIED_SCHEMA_KEYS."""
    return {
        "product_id": product_id,
        "source_dataset": source_dataset,
        "source_url": source_url,
        "product_name": product_name,
        "category": category,
        "subcategory": subcategory,
        "brand": brand,
        "price_amount": price_amount,
        "price_currency": price_currency,
        "colors_raw": colors_raw,
        "color_families": color_families,
        "fit_type": fit_type,
        "pattern": pattern,
        "style_tags": style_tags,
        "seasons": seasons,
        "description": description,
        "material_composition_raw": material_composition_raw,
        "material_fibers": material_fibers,
        "care_notes": care_notes,
        "material_id": material_id,
        "image_urls": image_urls,
        "provenance_checked_at": provenance_checked_at,
    }


def normalize_asos_record(record: dict) -> tuple[dict | None, str | None]:
    """Normalize a single preprocessed ASOS record into the Unified Product Schema."""
    data = record.get("data") or {}
    extracted = record.get("extracted") or {}

    sku = clean_text(data.get("sku"))
    source_url = clean_text(data.get("url"))
    product_name = clean_text(data.get("name"))
    category = normalize_category_canonical(record.get("category"))

    if not sku:
        return None, "Missing data.sku"
    if not is_valid_http_url(source_url):
        return None, "Invalid or missing data.url"
    if not product_name:
        return None, "Missing data.name"
    if not category:
        return None, f"Invalid or unmapped category: {record.get('category')!r}"

    raw_details = extracted.get("Product Details")
    about_me = clean_text(extracted.get("About Me"))
    colors_raw, color_families = normalize_colors_shared([data.get("color")])

    # Currency is not explicitly stored in ASOS CSV/JSON, so leave None instead of guessing.
    price_currency = None
    raw_price_str = str(data.get("price") or "")
    if "£" in raw_price_str or "GBP" in raw_price_str:
        price_currency = "GBP"
    elif "$" in raw_price_str or "USD" in raw_price_str:
        price_currency = "USD"
    elif "€" in raw_price_str or "EUR" in raw_price_str:
        price_currency = "EUR"

    unified = _build_unified_record(
        product_id=f"asos_{sku}",
        source_dataset="asos",
        source_url=source_url,
        product_name=product_name,
        category=category,
        subcategory=_extract_asos_subcategory(raw_details),
        brand=_extract_asos_brand(product_name, source_url, raw_details),
        price_amount=parse_price_amount(data.get("price")),
        price_currency=price_currency,
        colors_raw=colors_raw,
        color_families=color_families,
        fit_type=None,
        pattern=None,
        style_tags=[],
        seasons=[],
        description=_clean_asos_description(raw_details),
        material_composition_raw=about_me,
        material_fibers=parse_material_fibers(about_me),
        care_notes=clean_text(extracted.get("Look After Me")),
        material_id=None,
        image_urls=clean_image_urls(data.get("images")),
        provenance_checked_at=None,
    )
    return unified, None


def normalize_wfc_record(item: dict) -> tuple[dict | None, str | None]:
    """Normalize a single filtered WFC record into the Unified Product Schema."""
    raw_id = clean_text(item.get("id"))
    source_url = clean_text(item.get("url"))
    product_name = clean_text(item.get("title"))

    cat_obj = item.get("category") or {}
    category = normalize_category_canonical(cat_obj.get("name"))

    if not raw_id:
        return None, "Missing id"
    if not is_valid_http_url(source_url):
        return None, "Invalid or missing url"
    if not product_name:
        return None, "Missing title"
    if not category:
        return None, f"Invalid or unmapped category: {cat_obj.get('name')!r}"

    metafields = item.get("metafields") or {}
    price_obj = item.get("price") or {}
    raw_currency = clean_text(price_obj.get("currency"))
    price_currency = (
        raw_currency.upper()
        if raw_currency and re.fullmatch(r"[A-Za-z]{3}", raw_currency)
        else None
    )

    variant_colors = [
        (v.get("options") or {}).get("Color")
        for v in (item.get("variants") or [])
        if isinstance(v, dict)
    ]
    colors_raw, color_families = normalize_colors_shared(variant_colors)

    raw_fit = clean_text(metafields.get("fit"))
    fit_type = WFC_FIT_MAP.get(raw_fit.lower()) if raw_fit else None

    raw_pattern = clean_text(metafields.get("pattern"))
    pattern = WFC_PATTERN_MAP.get(raw_pattern.lower()) if raw_pattern else None

    subcategory = clean_text(item.get("product_type")) or clean_text(cat_obj.get("name"))
    subcategory_norm = subcategory.lower() if subcategory else None

    material_comp_raw, material_fibers = _extract_wfc_material_fields(item, metafields)

    # vendor == 'Trendsi' is a dropship aggregator, not a product brand.
    unified = _build_unified_record(
        product_id=f"wfc_{raw_id}",
        source_dataset="wfc",
        source_url=source_url,
        product_name=product_name,
        category=category,
        subcategory=subcategory_norm,
        brand=None,
        price_amount=parse_price_amount(price_obj.get("min_usd")),
        price_currency=price_currency,
        colors_raw=colors_raw,
        color_families=color_families,
        fit_type=fit_type,
        pattern=pattern,
        style_tags=_extract_wfc_style_tags(metafields, item.get("tags") or []),
        seasons=normalize_list_tokens(metafields.get("season"), WFC_SEASON_MAP),
        description=clean_text(item.get("description")),
        material_composition_raw=material_comp_raw,
        material_fibers=material_fibers,
        care_notes=clean_text(metafields.get("care")),
        material_id=None,
        image_urls=clean_image_urls(item.get("images"), featured_url=item.get("featured_image_url")),
        provenance_checked_at=None,
    )
    return unified, None


def _run_normalizer(
    records: list[dict],
    record_fn: Callable[[dict], tuple[dict | None, str | None]],
) -> tuple[list[dict], list[dict]]:
    normalized: list[dict] = []
    failed: list[dict] = []
    for rec in records:
        item, err = record_fn(rec)
        if item is not None:
            normalized.append(item)
        else:
            failed.append({"record": rec, "error": err or "Unknown error"})
    return normalized, failed


def normalize_asos_dataset(
    input_path: Path = ASOS_INPUT_PATH,
    output_path: Path = ASOS_OUTPUT_PATH,
) -> dict:
    """Read ASOS accepted.json, normalize to Unified Schema, and write normalized.json."""
    with Path(input_path).open("r", encoding="utf-8") as f:
        records = json.load(f)

    normalized, failed = _run_normalizer(records, normalize_asos_record)
    Path(output_path).parent.mkdir(parents=True, exist_ok=True)
    with Path(output_path).open("w", encoding="utf-8") as f:
        json.dump(normalized, f, indent=2, ensure_ascii=False)

    return {
        "dataset": "asos",
        "input_count": len(records),
        "normalized_count": len(normalized),
        "failed_count": len(failed),
        "failed_samples": failed[:5],
        "output_path": str(output_path),
    }


def normalize_wfc_dataset(
    input_path: Path = WFC_INPUT_PATH,
    output_path: Path = WFC_OUTPUT_PATH,
) -> dict:
    """Read WFC filtered.json, normalize to Unified Schema, and write normalized.json."""
    with Path(input_path).open("r", encoding="utf-8") as f:
        records = json.load(f)

    normalized, failed = _run_normalizer(records, normalize_wfc_record)
    Path(output_path).parent.mkdir(parents=True, exist_ok=True)
    with Path(output_path).open("w", encoding="utf-8") as f:
        json.dump(normalized, f, indent=2, ensure_ascii=False)

    return {
        "dataset": "wfc",
        "input_count": len(records),
        "normalized_count": len(normalized),
        "failed_count": len(failed),
        "failed_samples": failed[:5],
        "output_path": str(output_path),
    }


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Normalize ASOS and WFC datasets into Unified Product Catalog."
    )
    parser.add_argument(
        "--dataset",
        choices=["asos", "wfc", "all"],
        default="all",
        help="Target dataset to normalize.",
    )
    args = parser.parse_args()

    summaries: list[dict] = []
    if args.dataset in ("asos", "all"):
        summaries.append(normalize_asos_dataset())
    if args.dataset in ("wfc", "all"):
        summaries.append(normalize_wfc_dataset())

    for summary in summaries:
        print(
            f"[{summary['dataset'].upper()}] "
            f"input={summary['input_count']} | "
            f"normalized={summary['normalized_count']} | "
            f"failed={summary['failed_count']} -> {summary['output_path']}"
        )


if __name__ == "__main__":
    main()

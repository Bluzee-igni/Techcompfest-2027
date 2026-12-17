"""Schema-configurable validation helpers including Unified Product Catalog checks."""

import argparse
import json
import re
from collections import Counter
from pathlib import Path
from urllib.parse import urlparse

import sys
_SRC_DIR = Path(__file__).resolve().parents[2]
if str(_SRC_DIR) not in sys.path:
    sys.path.insert(0, str(_SRC_DIR))

from skinfit_ai.etl.extractors import inspect_material_anomaly_flags
from skinfit_ai.etl.normalize import (
    ASOS_OUTPUT_PATH,
    CANONICAL_CATEGORIES,
    UNIFIED_SCHEMA_KEYS,
    WFC_OUTPUT_PATH,
)

UNIFIED_CATALOG_PATH = ASOS_OUTPUT_PATH.parents[2] / "unified/processed/unified_catalog.json"

REQUIRED_UNIFIED_STRINGS = {
    "product_id",
    "source_dataset",
    "source_url",
    "product_name",
    "category",
}

NULLABLE_UNIFIED_STRINGS = {
    "subcategory",
    "brand",
    "price_currency",
    "fit_type",
    "pattern",
    "description",
    "material_composition_raw",
    "care_notes",
    "material_id",
    "provenance_checked_at",
}

UNIFIED_ARRAY_FIELDS = {
    "colors_raw",
    "color_families",
    "style_tags",
    "seasons",
    "material_fibers",
    "image_urls",
}

VALID_SOURCES = {"asos", "wfc"}
HTML_TAG_RE = re.compile(r"<[a-zA-Z/][^>]*>")
BRAND_LINE_WARNING_RE = re.compile(
    r"\b(?:Plus\s+Size|Plus|Curve|Petite|Tall|Maternity)\b", re.IGNORECASE
)
BRAND_BULLET_WARNING_RE = re.compile(
    r"(?:Exclusive|Training|Jacket|Corset|High neck)$"
)
CARE_VERB_RE = re.compile(
    r"\b(?:machine\s+wash|hand\s+wash|tumble\s+dry|do\s+not\s+bleach|dry\s+clean)\b",
    re.IGNORECASE,
)


# ---------------------------------------------------------------------------
# Legacy helpers kept for backward compatibility
# ---------------------------------------------------------------------------

def find_duplicates(items: list[dict], field: str) -> list[str]:
    """Return duplicated non-empty values for a given field."""
    counts = Counter(item.get(field) for item in items if item.get(field))
    return [val for val, cnt in counts.items() if cnt > 1]


def count_missing(items: list[dict]) -> dict[str, int]:
    """Count null, empty-string, or empty-list values for each field."""
    if not items:
        return {}
    keys = list(items[0].keys())
    return {
        k: sum(1 for item in items if item.get(k) in (None, "", []))
        for k in keys
    }


def validate_dataset(
    items: list[dict],
    required_fields: list[str],
    allowed_categories: set[str] | None = None,
    category_field: str = "category",
    unique_fields: list[str] | None = None,
    expected_count: int | None = None,
) -> dict:
    """Validate normalized items against configurable schema rules."""
    total = len(items)
    missing = count_missing(items)

    required_failures = {
        field: missing.get(field, total)
        for field in required_fields
        if missing.get(field, total) > 0
    }

    duplicates = {
        field: find_duplicates(items, field)
        for field in (unique_fields or [])
    }

    category_dist = Counter(item.get(category_field) for item in items)
    invalid_categories = (
        {c: cnt for c, cnt in category_dist.items() if c not in allowed_categories}
        if allowed_categories is not None
        else {}
    )

    count_mismatch = expected_count is not None and total != expected_count
    has_duplicates = any(len(vals) > 0 for vals in duplicates.values())
    passed = not (
        required_failures or has_duplicates or invalid_categories or count_mismatch
    )

    return {
        "passed": passed,
        "total": total,
        "expected_count": expected_count,
        "required_failures": required_failures,
        "duplicates": {k: len(v) for k, v in duplicates.items()},
        "category_distribution": dict(category_dist),
        "invalid_categories": invalid_categories,
        "missing_counts": missing,
    }


def print_validation_summary(report: dict, rejected: list[dict] | None = None) -> None:
    """Print a concise validation summary to stdout."""
    print("=== VALIDATION SUMMARY ===")
    print(f"Total items:      {report['total']}")
    if rejected is not None:
        print(f"Rejected items:   {len(rejected)}")
    print(f"Duplicates:       {report['duplicates']}")
    print(f"Required fails:   {report['required_failures'] or 'None'}")
    print(f"Invalid cats:     {report['invalid_categories'] or 'None'}")
    print("\nCategory distribution:")
    for cat, cnt in sorted(report["category_distribution"].items()):
        print(f"  - {cat}: {cnt}")

    if rejected:
        reasons = Counter(r.get("rejection_reason") for r in rejected)
        print("\nTop rejection reasons:")
        for reason, cnt in reasons.most_common(15):
            print(f"  - {reason}: {cnt}")

    print("\nVALIDATION PASSED" if report["passed"] else "\nVALIDATION FAILED")


# ---------------------------------------------------------------------------
# Unified Product Catalog validation
# ---------------------------------------------------------------------------

def _is_valid_url(url: object) -> bool:
    if not isinstance(url, str) or not url.strip():
        return False
    parsed = urlparse(url)
    return parsed.scheme in {"http", "https"} and bool(parsed.netloc)


def validate_unified_record(record: dict, expected_source: str | None = None) -> list[str]:
    """Validate a single record against the 22-key Unified Product Schema."""
    errors: list[str] = []
    if not isinstance(record, dict):
        return ["Record is not a dict"]

    actual_keys = set(record.keys())
    expected_keys = set(UNIFIED_SCHEMA_KEYS)
    missing_keys = sorted(expected_keys - actual_keys)
    extra_keys = sorted(actual_keys - expected_keys)
    if missing_keys:
        errors.append(f"Missing keys: {missing_keys}")
    if extra_keys:
        errors.append(f"Unexpected keys: {extra_keys}")

    for field in REQUIRED_UNIFIED_STRINGS:
        val = record.get(field)
        if not isinstance(val, str) or not val.strip():
            errors.append(f"Required string '{field}' invalid or empty: {val!r}")

    for field in NULLABLE_UNIFIED_STRINGS:
        val = record.get(field)
        if val is not None and not isinstance(val, str):
            errors.append(f"Nullable string '{field}' must be str or None, got {type(val).__name__}")

    source_ds = record.get("source_dataset")
    if source_ds not in VALID_SOURCES:
        errors.append(f"Invalid source_dataset: {source_ds!r}")
    elif expected_source and source_ds != expected_source:
        errors.append(f"Expected source_dataset={expected_source!r}, got {source_ds!r}")

    pid = record.get("product_id")
    if isinstance(pid, str) and source_ds in VALID_SOURCES:
        if not pid.startswith(f"{source_ds}_") or len(pid) <= len(source_ds) + 1:
            errors.append(f"product_id {pid!r} does not match prefix '{source_ds}_'")

    cat = record.get("category")
    if cat not in CANONICAL_CATEGORIES:
        errors.append(f"Invalid category: {cat!r}")

    if not _is_valid_url(record.get("source_url")):
        errors.append(f"Invalid source_url: {record.get('source_url')!r}")

    price_amt = record.get("price_amount")
    if price_amt is not None:
        if isinstance(price_amt, bool) or not isinstance(price_amt, (int, float)) or price_amt <= 0:
            errors.append(f"Invalid price_amount: {price_amt!r}")

    price_cur = record.get("price_currency")
    if price_cur is not None:
        if not isinstance(price_cur, str) or not re.fullmatch(r"[A-Z]{3}", price_cur):
            errors.append(f"Invalid price_currency: {price_cur!r}")

    for field in UNIFIED_ARRAY_FIELDS:
        val = record.get(field)
        if not isinstance(val, list):
            errors.append(f"Array field '{field}' must be list, got {type(val).__name__}")

    for str_arr_field in ("colors_raw", "color_families", "style_tags", "seasons", "image_urls"):
        val = record.get(str_arr_field)
        if isinstance(val, list):
            for idx, item in enumerate(val):
                if not isinstance(item, str) or not item.strip():
                    errors.append(f"{str_arr_field}[{idx}] invalid string: {item!r}")
                elif str_arr_field == "image_urls" and not _is_valid_url(item):
                    errors.append(f"image_urls[{idx}] invalid URL: {item!r}")

    fibers = record.get("material_fibers")
    if isinstance(fibers, list):
        pct_sum = 0.0
        seen_fibers: set[str] = set()
        for idx, item in enumerate(fibers):
            if not isinstance(item, dict) or set(item.keys()) != {"fiber", "percentage"}:
                errors.append(f"material_fibers[{idx}] invalid object: {item!r}")
                continue
            fib_name = item["fiber"]
            pct = item["percentage"]
            if not isinstance(fib_name, str) or not fib_name.strip():
                errors.append(f"material_fibers[{idx}].fiber invalid: {fib_name!r}")
            else:
                fib_norm = fib_name.strip().lower()
                if fib_norm in seen_fibers:
                    errors.append(f"material_fibers[{idx}] duplicate canonical fiber: {fib_name!r}")
                seen_fibers.add(fib_norm)
            if isinstance(pct, bool) or not isinstance(pct, (int, float)) or pct <= 0 or pct > 100:
                errors.append(f"material_fibers[{idx}].percentage invalid: {pct!r}")
            else:
                pct_sum += float(pct)
        if pct_sum > 100.0 + 1e-6:
            errors.append(f"material_fibers percentage sum exceeds 100: {pct_sum}")

    return errors


def validate_unified_dataset(
    records: list[dict],
    expected_source: str | None = None,
    total_processed: int | None = None,
    failed_count: int = 0,
) -> dict:
    """Validate an entire Unified Product Catalog dataset."""
    record_errors: list[dict] = []
    for idx, rec in enumerate(records):
        errs = validate_unified_record(rec, expected_source=expected_source)
        if errs:
            record_errors.append(
                {
                    "index": idx,
                    "product_id": rec.get("product_id") if isinstance(rec, dict) else None,
                    "errors": errs,
                }
            )

    dup_product_ids = find_duplicates(records, "product_id")
    dup_source_urls = find_duplicates(records, "source_url")
    category_dist = Counter(rec.get("category") for rec in records if isinstance(rec, dict))

    empty_counts = {
        key: sum(1 for rec in records if rec.get(key) in (None, "", []))
        for key in UNIFIED_SCHEMA_KEYS
    }

    passed = (
        len(record_errors) == 0
        and len(dup_product_ids) == 0
        and len(dup_source_urls) == 0
        and failed_count == 0
    )

    partial_fiber_count = 0
    raw_html_count = 0
    suspicious_brand_count = 0
    long_or_care_comp_count = 0
    high_elastane_review_count = 0
    raw_over_100_capped_count = 0
    raw_duplicate_fiber_count = 0
    unresolved_multi_panel_count = 0

    for rec in records:
        if not isinstance(rec, dict):
            continue
        fibers = rec.get("material_fibers") or []
        if fibers:
            pct_sum = sum(float(item["percentage"]) for item in fibers if isinstance(item, dict) and isinstance(item.get("percentage"), (int, float)))
            if 0 < pct_sum < 100.0 - 1e-6:
                partial_fiber_count += 1

        comp_raw = rec.get("material_composition_raw") or ""
        desc = rec.get("description") or ""
        if HTML_TAG_RE.search(comp_raw) or HTML_TAG_RE.search(desc):
            raw_html_count += 1

        brand = rec.get("brand") or ""
        if brand and (BRAND_LINE_WARNING_RE.search(brand) or BRAND_BULLET_WARNING_RE.search(brand)):
            suspicious_brand_count += 1

        if comp_raw and (len(comp_raw) > 100 or CARE_VERB_RE.search(comp_raw)):
            long_or_care_comp_count += 1

        anomaly_flags = inspect_material_anomaly_flags(rec)
        if anomaly_flags["high_elastane"]:
            high_elastane_review_count += 1
        if anomaly_flags["raw_over_100_capped"]:
            raw_over_100_capped_count += 1
        if anomaly_flags["raw_duplicate_fiber"]:
            raw_duplicate_fiber_count += 1
        if anomaly_flags["unresolved_multi_panel"]:
            unresolved_multi_panel_count += 1

    quality_warnings = {
        "partial_fiber_composition_count": partial_fiber_count,
        "raw_html_in_text_count": raw_html_count,
        "suspicious_brand_suffix_count": suspicious_brand_count,
        "long_or_care_in_composition_count": long_or_care_comp_count,
        "high_elastane_review_count": high_elastane_review_count,
        "raw_over_100_capped_count": raw_over_100_capped_count,
        "raw_duplicate_fiber_count": raw_duplicate_fiber_count,
        "unresolved_multi_panel_count": unresolved_multi_panel_count,
    }

    return {
        "passed": passed,
        "dataset": expected_source or "mixed",
        "total_processed": total_processed if total_processed is not None else len(records) + failed_count,
        "normalized_count": len(records),
        "failed_count": failed_count,
        "category_distribution": dict(category_dist),
        "duplicate_product_ids": dup_product_ids,
        "duplicate_source_urls": dup_source_urls,
        "empty_counts": empty_counts,
        "quality_warnings": quality_warnings,
        "error_count": len(record_errors),
        "sample_errors": record_errors[:10],
    }


def print_unified_validation_report(report: dict, label: str | None = None) -> None:
    """Print detailed Unified Product Catalog validation report."""
    title = label or report["dataset"].upper()
    total = report["normalized_count"]
    print(f"\n=== UNIFIED VALIDATION: {title} ===")
    print(f"Total processed:       {report['total_processed']}")
    print(f"Normalized count:      {total}")
    print(f"Failed count:          {report['failed_count']}")
    print(f"Duplicate product_id:  {len(report['duplicate_product_ids'])}")
    print(f"Duplicate source_url:  {len(report['duplicate_source_urls'])}")
    print(f"Schema/type errors:    {report['error_count']}")
    print("Category distribution:")
    for cat, cnt in sorted(report["category_distribution"].items()):
        print(f"  - {cat}: {cnt}")

    print("Empty / null / [] counts:")
    for key, cnt in report["empty_counts"].items():
        if cnt > 0:
            pct = (cnt / total * 100) if total else 0.0
            print(f"  - {key}: {cnt} ({pct:.2f}%)")

    print("Quality warnings (non-fatal):")
    for w_key, w_cnt in report.get("quality_warnings", {}).items():
        pct = (w_cnt / total * 100) if total else 0.0
        print(f"  - {w_key}: {w_cnt} ({pct:.2f}%)")

    if report["sample_errors"]:
        print("Sample validation errors:")
        for sample in report["sample_errors"]:
            print(f"  - idx={sample['index']} id={sample['product_id']}: {sample['errors']}")

    print("STATUS:", "PASSED" if report["passed"] else "FAILED")


def _load_json(path: Path) -> list[dict]:
    with path.open("r", encoding="utf-8") as f:
        return json.load(f)


def main() -> None:
    parser = argparse.ArgumentParser(description="Validate Unified Product Catalog normalized JSON files.")
    parser.add_argument(
        "--dataset",
        choices=["asos", "wfc", "unified", "all"],
        default="all",
        help="Target dataset to validate.",
    )
    args = parser.parse_args()

    all_passed = True
    targets: list[tuple[str, Path, str | None]] = []
    if args.dataset in ("asos", "all"):
        targets.append(("asos", ASOS_OUTPUT_PATH, "asos"))
    if args.dataset in ("wfc", "all"):
        targets.append(("wfc", WFC_OUTPUT_PATH, "wfc"))
    if args.dataset == "unified" or (args.dataset == "all" and UNIFIED_CATALOG_PATH.exists()):
        targets.append(("unified", UNIFIED_CATALOG_PATH, None))

    for label, path, expected_source in targets:
        records = _load_json(path)
        report = validate_unified_dataset(records, expected_source=expected_source)
        print_unified_validation_report(report, label=label.upper())
        if not report["passed"]:
            all_passed = False

    if not all_passed:
        raise SystemExit(1)


if __name__ == "__main__":
    main()

"""Deterministic Material V2 multi-section parser, dataset generator, and quality auditor (Stage 12.4A).

Reads V1 unified records and processed ASOS/WFC intermediate files strictly read-only,
produces storage/app/datasets/unified/processed/result_unified_data_v2.json for all 29,097
products, validates every record against Material Schema V2, and summarizes quality metrics.
"""

from __future__ import annotations

import argparse
import copy
import json
import re
import sys
from collections import Counter
from pathlib import Path

from jsonschema import Draft202012Validator, FormatChecker

PIPELINE_DIR = Path(__file__).resolve().parent
_SRC_DIR = PIPELINE_DIR.parents[1]
if str(_SRC_DIR) not in sys.path:
    sys.path.insert(0, str(_SRC_DIR))

from skinfit_ai.etl.paths import SKINFIT_ROOT, resolve_datasets_root  # noqa: E402
from skinfit_ai.etl.extractors import FIBER_PAIR_RE, _isolate_wfc_composition_clause, clean_text, strip_html  # noqa: E402
from skinfit_ai.etl.mappings import (  # noqa: E402
    CANONICAL_FIBER_TAXONOMY,
    FIBER_ALIAS_MAP,
    UNCERTAIN_FIBER_TERMS,
    UNIFIED_SCHEMA_KEYS,
    decompose_canonical_fiber,
    normalize_material_lookup_key,
)
REPO_ROOT = SKINFIT_ROOT
DATASETS_ROOT = resolve_datasets_root()

from skinfit_ai.etl.validate_schema_v2 import (  # noqa: E402
    BASE_CANONICAL_SECTION_ROLE_MAP,
    CANONICAL_SECTION_ROLE_MAP,
    load_v2_schema,
    resolve_section_role,
    resolve_section_role_in_context,
    validate_v2_record,
)

ASOS_ACCEPTED_PATH = DATASETS_ROOT / "asos/processed/accepted.json"
WFC_FILTERED_PATH = DATASETS_ROOT / "womens-fashion-catalog/processed/filtered.json"
V1_CATALOG_PATH = DATASETS_ROOT / "unified/processed/unified_catalog.json"
REVIEW_QUEUE_PATH = DATASETS_ROOT / "unified/processed/material_review_queue.json"
V2_OUTPUT_PATH = DATASETS_ROOT / "unified/processed/result_unified_data_v2.json"

# Ordered longest/most-specific first so compound ASOS labels match before single-word fallbacks.
_SECTION_HEADER_NAMES = (
    r"(?:"
    r"Fabric\s+1\s*&\s*2|Exclusive\s+of\s+trim|Other\s+Materials|"
    r"Sleeve\s+lining|Body\s+Lining|Hood\s+lining|Pocket\s+lining|Pocket\s+bag|Main\s+lining|"
    r"Upper\s+lining|Lower\s+lining|Inner\s+lining|Outer\s+shell|Inner\s+shell|"
    r"Base\s+fabric|Faux\s+fur|Embroidery\s+Thread|Gusset\s+Liner|Cup\s+Liner|Gusset\s+lining|"
    r"Lower\s+part|Upper\s+part|Main\s+fabric|Outer\s+fabric|Shell\s+fabric|Inner\s+fabric|"
    r"Trim\s+fabric|Contrast\s+fabric|Contrast\s+elements|Front\s+panel|Back\s+panel|"
    r"Shell\s*\d+|Fabric\s*\d+|Main\s*\d+|Outer\s*\d+|Lining\s*\d+|Trim\s*\d+|Contrast\s*\d+|"
    r"Body\s*\d+|Panel\s*\d+|Part\s*\d+|Layer\s*\d+|Material\s*\d+|Insert\s*\d+|Backing\s*\d+|"
    r"Coating\s*\d+|Rib\s*\d+|Mesh\s*\d+|Lace\s*\d+|Collar\s*\d+|Cuff\s*\d+|Sleeve\s*\d+|"
    r"Pocket\s*\d+|Skirt\s*\d+|Top\s*\d+|Bottom\s*\d+|Waistband\s*\d+|Band\s*\d+|Belt\s*\d+|"
    r"Strap\s*\d+|Hood\s*\d+|Bib\s*\d+|Bodice\s*\d+|Yoke\s*\d+|Hem\s*\d+|Net\s*\d+|Tulle\s*\d+|"
    r"Main|Body|Shell|Outer|Self|Fabric|Lining|Inner|Padding|Insulation|Wadding|Filling|Fill|"
    r"Coating|Backing|Back|Trim|Trims|Collar|Cuff|Cuffs|Upper|Sole|Insole|Outsole|Sock|"
    r"Top|Bottom|Contrast|Rib|Ribbing|Mesh|Lace|Sleeve|Sleeves|Pocket|Pockets|Hood|"
    r"Waistband|Belt|Strap|Straps|Ribbon|Elastic|Overlay|Underlay|Insert|Inserts|Panel|"
    r"Net|Tulle|Embroidery|Fleece|Fur|Pile|Crotch|Gusset|Skirt|Bodice|Front|Face|Reverse|"
    r"Neck|Neckband|Hem|Tie|Casing|Piping|Binding|Braid|Fringe|Tassel|Bow|Band|Slip|Pad|"
    r"Cup|Bag|Facing|Flocking|Flock|Frill|Feather|Drawstring|Outside|Inside"
    r")"
)
_LEFT_BOUNDARY = r"(?:(?<=^)|(?<=[\s.,;:|/\n\-])|(?<=[a-z0-9\"')])(?=[A-Z]))"
ASOS_SECTION_HEADER_RE = re.compile(
    r"(?:"
    + _LEFT_BOUNDARY
    + r"("
    + _SECTION_HEADER_NAMES
    + r")\s*:"
    + r"|(?<=\.)\s*("
    + _SECTION_HEADER_NAMES
    + r")(?:\s*:|\s+)"
    + r")\s*(?=\d+(?:\.\d+)?\s*%)",
    re.IGNORECASE,
)

WFC_SECTION_HEADER_RE = re.compile(
    r"(?:^|(?<=[|,.;\n]))\s*(?!\d)([A-Za-z][A-Za-z0-9\s/\-]{0,30}?)(?:\s*\([^)]+\))?\s*:\s*(?=\d+(?:\.\d+)?\s*%)",
    re.IGNORECASE,
)
_WFC_WRAPPER_LABELS = {
    "material composition",
    "material",
    "materials",
    "composition",
    "fabric",
    "fabric composition",
    "fabric blend",
    "crafted from",
    "made from",
    "premium blend",
    "premium fabric blend",
    "durable blend",
    "soft fabric blend",
    "premium performance blend",
}
# Known anatomical/garment section labels used when splitting comma-joined WFC supplier sections
_WFC_KNOWN_SEC_LABELS = set(CANONICAL_SECTION_ROLE_MAP) | {"contrast", "outer", "outside", "inside"}
_WFC_COLOR_VARIANT_RE = re.compile(r"\b(?:black\s+and\s+white|other\s+colors?)\s*:", re.IGNORECASE)

_RAW_PCT_TOKEN_RE = re.compile(
    r"(\d{1,3}(?:\.\d+)?)\s*%\s*([A-Za-z][A-Za-z0-9\s\-/&']*?)(?=\s*(?:,|/|;|\band\b|\d{1,3}(?:\.\d+)?\s*%|\.(?!\d)|$))",
    re.IGNORECASE,
)

_PU_CONFIRMED_RE = re.compile(
    r"\b(?:faux[\s\-]?leather|leather[\s\-]?look|vegan\s+leather|faux\s+suede|vinyl|patent|coated|coating|backing|pu)\b",
    re.IGNORECASE,
)
_PU_CONFLICT_WOVEN_RE = re.compile(
    r"\b(?:plain[\s\-]?woven|woven\s+fabric|jersey|knit(?:ted)?)\b",
    re.IGNORECASE,
)

_NON_FIBER_QUALITATIVE_HINTS = (
    "blend",
    "denim",
    "satin",
    "woven",
    "knit",
    "jersey",
    "lace",
    "mesh",
    "pu leather",
    "pu ",
    "see product label",
    "eva",
)


def _make_section_id(index_one_based: int, section_name: str) -> str:
    slug = re.sub(r"[^a-z0-9]+", "_", section_name.lower()).strip("_") or "section"
    return f"sec_{index_one_based:02d}_{slug}"


def _resolve_pu_context(
    *,
    canonical_material: str,
    section_name: str,
    section_role: str | None = None,
    raw_material_text: str,
    product_title: str,
    dec: dict[str, str | None],
) -> tuple[str, str, str | None, str, str | None]:
    """Return (material_class, decomposition_status, base_fiber, class_resolution, note)."""
    mclass = str(dec["material_class"])
    dstatus = str(dec["decomposition_status"])
    base_fiber = dec["base_fiber"]
    if canonical_material != "polyurethane":
        return mclass, dstatus, base_fiber, "global_taxonomy", None

    sec_low = section_name.lower()
    raw_low = raw_material_text.lower()
    title_low = product_title.lower()
    if section_role == "coating_or_backing" or sec_low in {"coating", "backing"} or _PU_CONFIRMED_RE.search(raw_low):
        return (
            mclass,
            dstatus,
            None,
            "product_context_confirmed",
            "Section role or coating/faux-leather/vinyl description confirms non-fiber synthetic_material.",
        )
    if _PU_CONFLICT_WOVEN_RE.search(raw_low):
        return (
            "uncertain",
            "uncertain",
            None,
            "product_context_downgrade",
            "Woven/knit textile descriptor in material text conflicts with faux-leather film assumption; downgraded to uncertain.",
        )
    if _PU_CONFIRMED_RE.search(title_low):
        return (
            mclass,
            dstatus,
            None,
            "product_context_confirmed",
            "Product title faux-leather/PU context confirms non-fiber synthetic_material.",
        )
    return mclass, dstatus, None, "global_taxonomy", None


def _parse_numeric_value(pct_str: str) -> int | float:
    val = float(pct_str)
    return int(val) if val.is_integer() else round(val, 2)


def _format_total(total: float) -> int | float:
    rounded = round(total, 4)
    return int(rounded) if float(rounded).is_integer() else rounded


def _extract_percentage_section_data(
    *,
    clause_text: str,
    section_name: str,
    source_field: str,
    extraction_method: str,
    raw_material_text: str,
    product_title: str,
) -> tuple[list[dict], list[str], float | int | None, str]:
    """Parse all known components and unmapped percentage fragments inside one section clause."""
    matched_spans: list[tuple[int, int, str, str]] = []
    for m in FIBER_PAIR_RE.finditer(clause_text):
        matched_spans.append((m.start(), m.end(), m.group(1), m.group(2)))

    # Collect percentage fragments not covered by any FIBER_PAIR_RE span
    unmapped_fragments: list[str] = []
    for raw_m in _RAW_PCT_TOKEN_RE.finditer(clause_text):
        r_start, r_end = raw_m.start(), raw_m.end()
        overlaps = any(not (r_end <= ms or r_start >= me) for ms, me, _, _ in matched_spans)
        if not overlaps:
            frag = " ".join(raw_m.group(0).split()).strip(" .,:;")
            if frag and frag not in unmapped_fragments:
                unmapped_fragments.append(frag)

    materials: list[dict] = []
    running_sum = 0.0
    for start, end, pct_str, raw_label in matched_spans:
        pct_num = _parse_numeric_value(pct_str)
        if pct_num <= 0 or pct_num > 100:
            frag = " ".join(clause_text[start:end].split()).strip(" .,:;")
            if frag and frag not in unmapped_fragments:
                unmapped_fragments.append(frag)
            continue
        dec = decompose_canonical_fiber(raw_label)
        canon = str(dec["canonical_fiber"])
        mclass, dstatus, base_fiber, cls_res, cls_note = _resolve_pu_context(
            canonical_material=canon,
            section_name=section_name,
            raw_material_text=raw_material_text,
            product_title=product_title,
            dec=dec,
        )
        materials.append(
            {
                "canonical_material": canon,
                "material_class": mclass,
                "percentage": pct_num,
                "base_fiber": base_fiber,
                "sourcing_modifier": dec["sourcing_modifier"],
                "treatment_modifier": dec["treatment_modifier"],
                "fiber_variant_modifier": dec["fiber_variant_modifier"],
                "taxonomy_status": dec["taxonomy_status"],
                "decomposition_status": dstatus,
                "source_text": " ".join(clause_text[start:end].split()).strip(" .,:;"),
                "provenance": {
                    "source_field": source_field,
                    "raw_label": " ".join(raw_label.split()).strip(),
                    "extraction_method": extraction_method,
                    "class_resolution": cls_res,
                    "class_resolution_note": cls_note,
                    "verification_method": "unverified",
                    "verified_at": None,
                    "verification_evidence": None,
                },
            }
        )
        running_sum += float(pct_num)

    if not materials:
        return [], unmapped_fragments, None, "missing_or_unparseable"

    total_val = _format_total(running_sum)
    counts = Counter(m["canonical_material"] for m in materials)
    has_dup = any(cnt > 1 for cnt in counts.values())
    if has_dup:
        completeness = "duplicate_component_source_error"
    elif running_sum > 100.0 + 1e-6:
        completeness = "over_100_source_error"
    elif unmapped_fragments or running_sum < 100.0 - 1e-6:
        completeness = "partial_under_100"
    else:
        completeness = "complete_100"

    return materials, unmapped_fragments, total_val, completeness


def _resolve_base_role_for_contact(sec_name: str) -> str:
    """Resolve only base Stage 12.3 roles for contact estimation so newly confirmed labels keep contact invariance."""
    if sec_name == "unspecified":
        return "primary_shell"
    norm = " ".join(sec_name.replace("-", " ").replace("_", " ").split()).strip().lower()
    if norm in BASE_CANONICAL_SECTION_ROLE_MAP:
        return BASE_CANONICAL_SECTION_ROLE_MAP[norm]
    return BASE_CANONICAL_SECTION_ROLE_MAP.get(norm.replace(" ", "_"), "unknown")


def _resolve_contact_likelihood(
    *,
    section_role: str,
    section_name: str,
    category: str,
    materials: list[dict],
    has_lining_section: bool,
) -> str:
    """Conservatively estimate direct skin-contact likelihood without guessing unverified layering."""
    if any(m.get("material_class") == "uncertain" for m in materials):
        return "unknown"
    if section_role == "lining":
        return "possible_direct"
    if section_role == "insulation":
        return "unlikely_direct"
    if section_role == "coating_or_backing":
        return "unlikely_direct" if has_lining_section else "possible_direct"
    if section_role == "footwear_part":
        return "unlikely_direct" if section_name.lower() in {"sole", "outsole"} else "possible_direct"
    if section_role == "trim_or_detail":
        return "possible_direct"
    if section_role == "outer_panel":
        return "possible_direct"
    if section_role == "primary_shell":
        if has_lining_section or category == "outer":
            return "possible_direct" if not has_lining_section else "unlikely_direct"
        if category in {"top", "bottom", "one_piece"}:
            return "likely_direct"
        return "possible_direct"
    return "unknown"


def _compute_section_verification_status(
    *,
    composition_completeness: str,
    materials: list[dict],
    unmapped_fragments: list[str],
    has_stage11_or_high_elastane: bool,
) -> str:
    if composition_completeness in {"over_100_source_error", "duplicate_component_source_error"}:
        return "source_error"
    if composition_completeness in {"qualitative_only", "missing_or_unparseable"}:
        return "unverifiable"
    if has_stage11_or_high_elastane or unmapped_fragments or composition_completeness == "partial_under_100":
        return "needs_review"
    if any(
        m.get("decomposition_status") in {"uncertain", "unsupported"}
        or m.get("material_class") == "uncertain"
        for m in materials
    ):
        return "needs_review"
    return "unverified_extracted"


def _build_section_obj(
    *,
    v1_rec: dict,
    idx: int,
    section_name: str,
    section_role: str,
    materials: list[dict],
    unmapped_fragments: list[str],
    composition_total: float | int | None,
    composition_completeness: str,
    verification_status: str,
    contact_likelihood: str,
    source_field: str,
    source_text: str,
    extraction_method: str,
) -> dict:
    raw_id = v1_rec["product_id"].split("_", 1)[1]
    return {
        "section_id": _make_section_id(idx, section_name),
        "section_name": section_name,
        "section_role": section_role,
        "contact_likelihood": contact_likelihood,
        "materials": materials,
        "unmapped_fragments": unmapped_fragments,
        "composition_total": composition_total,
        "composition_completeness": composition_completeness,
        "verification_status": verification_status,
        "provenance": {
            "source_dataset": v1_rec["source_dataset"],
            "source_record_id": raw_id,
            "source_field": source_field,
            "source_text": source_text,
            "extraction_method": extraction_method,
            "source_url": v1_rec["source_url"],
            "retrieved_at": None,
            "verification_method": "unverified",
            "verified_at": None,
            "verification_evidence": None,
        },
    }


def _extract_asos_raw_sections(v1_rec: dict) -> tuple[list[tuple[str, str]], str | None, str]:
    """Return ([(section_name, clause_text), ...], source_field, extraction_method) for ASOS."""
    raw = clean_text(v1_rec.get("material_composition_raw"))
    if not raw or not re.search(r"\d+(?:\.\d+)?\s*%", raw):
        return [], ("extracted.About Me" if raw else None), ("source_raw_exact" if raw else "not_available")

    matches = list(ASOS_SECTION_HEADER_RE.finditer(raw))
    if not matches:
        return [("unspecified", raw)], "extracted.About Me", "regex_section_parser_v2"

    sections: list[tuple[str, str]] = []
    for i, m in enumerate(matches):
        grp_idx = 1 if m.group(1) is not None else 2
        hdr_clean = " ".join(m.group(grp_idx).split()).strip().lower()
        seg_start = m.start(grp_idx)
        next_grp_idx = 1 if (i + 1 < len(matches) and matches[i + 1].group(1) is not None) else 2
        seg_end = matches[i + 1].start(next_grp_idx) if i + 1 < len(matches) else len(raw)
        clause_text = raw[seg_start:seg_end].strip(" ,.;")
        sections.append((hdr_clean, clause_text))
    return sections, "extracted.About Me", "regex_section_parser_v2"


def _find_wfc_section_headers(text: str) -> list[tuple[int, int, str]]:
    """Find non-wrapper WFC section headers, allowing comma separation for curated section names."""
    results: list[tuple[int, int, str]] = []
    for m in WFC_SECTION_HEADER_RE.finditer(text):
        hdr = " ".join(m.group(1).split()).strip().lower()
        if hdr in _WFC_WRAPPER_LABELS:
            continue
        preceded_by_comma = m.start() > 0 and text[m.start() - 1] == ","
        if preceded_by_comma and hdr not in _WFC_KNOWN_SEC_LABELS:
            continue
        results.append((m.start(1), m.end(), hdr))
    return results


def _has_unlabeled_multi_100_segments(supp_plain: str) -> bool:
    """Detect supplier_description listing >= 2 distinct unlabeled 100% compositions in separate segments."""
    segs = [s.strip() for s in supp_plain.split("|") if s.strip()]
    complete_segs: list[tuple[tuple[str, ...], float]] = []
    for seg in segs:
        if WFC_SECTION_HEADER_RE.search(seg):
            continue
        pairs = FIBER_PAIR_RE.findall(seg)
        if pairs:
            s_total = sum(float(p) for p, _ in pairs)
            if abs(s_total - 100.0) <= 1e-6:
                sig = tuple(f"{p}:{lbl.lower()}" for p, lbl in pairs)
                complete_segs.append((sig, s_total))
    distinct_sigs = {sig for sig, _ in complete_segs}
    return len(distinct_sigs) >= 2


def _select_wfc_pct_source(desc_plain: str, supp_plain: str) -> tuple[str, str, str]:
    """Select the cleanest non-fabricated WFC source text containing percentages."""
    has_d = bool(re.search(r"\d+(?:\.\d+)?\s*%", desc_plain))
    has_s = bool(re.search(r"\d+(?:\.\d+)?\s*%", supp_plain))

    if not has_d and has_s:
        return supp_plain, "metafields.supplier_description", "wfc_supplier_recovery_v2"
    if has_d and not has_s:
        return desc_plain, "description", "source_raw_exact"

    if len(_find_wfc_section_headers(supp_plain)) >= 2:
        return supp_plain, "metafields.supplier_description", "wfc_supplier_recovery_v2"

    d_pairs = FIBER_PAIR_RE.findall(desc_plain)
    s_pairs = FIBER_PAIR_RE.findall(supp_plain)
    d_sum = sum(float(p) for p, _ in d_pairs) if d_pairs else 0.0
    s_sum = sum(float(p) for p, _ in s_pairs) if s_pairs else 0.0
    has_dup_in_supp = len({lbl.lower() for _, lbl in s_pairs}) < len(s_pairs) if s_pairs else False

    # Recover supplier text when storefront description dropped decimals, truncated tokens, or inflated integers
    if has_d and has_s:
        if 0 <= d_sum < 100.0 - 1e-6 and len(s_pairs) >= len(d_pairs) and not d_sum > 100.0 + 1e-6:
            if len(s_pairs) > len(d_pairs) or has_dup_in_supp or (d_sum > 0 and "." in supp_plain):
                return supp_plain, "metafields.supplier_description", "wfc_supplier_recovery_v2"
        if d_sum > 100.0 + 1e-6 and abs(s_sum - 100.0) <= 1e-6 and not has_dup_in_supp:
            return supp_plain, "metafields.supplier_description", "wfc_supplier_recovery_v2"

    return desc_plain, "description", "source_raw_exact"


def _extract_wfc_raw_sections(
    v1_rec: dict,
    wfc_raw_item: dict,
) -> tuple[list[tuple[str, str]], str | None, str, bool]:
    """Return ([(section_name, clause_text), ...], source_field, extraction_method, requires_schema_support)."""
    mf = wfc_raw_item.get("metafields") or {}
    desc_plain = strip_html(wfc_raw_item.get("description")) or ""
    supp_plain = strip_html(mf.get("supplier_description")) or ""
    meta_mat = clean_text(mf.get("material")) or clean_text(mf.get("fabric"))

    if _WFC_COLOR_VARIANT_RE.search(supp_plain):
        return [], "metafields.supplier_description", "not_available", True

    has_pct = bool(re.search(r"\d+(?:\.\d+)?\s*%", desc_plain) or re.search(r"\d+(?:\.\d+)?\s*%", supp_plain))
    if not has_pct:
        if meta_mat:
            return [("unspecified", meta_mat)], "metafields.material", "qualitative_metafield_fallback", False
        return [], None, "not_available", False

    chosen_text, source_field, extraction_method = _select_wfc_pct_source(desc_plain, supp_plain)
    hdrs = _find_wfc_section_headers(chosen_text)
    if len(hdrs) >= 2:
        sections: list[tuple[str, str]] = []
        for i, (seg_start, _end, hdr_clean) in enumerate(hdrs):
            seg_end = hdrs[i + 1][0] if i + 1 < len(hdrs) else len(chosen_text)
            clause_text = chosen_text[seg_start:seg_end].split("|", 1)[0].strip(" ,.;")
            sections.append((hdr_clean, clause_text))
        return sections, source_field, extraction_method, False

    if supp_plain and _has_unlabeled_multi_100_segments(supp_plain):
        return [], "metafields.supplier_description", "not_available", True

    clause = _isolate_wfc_composition_clause(chosen_text) or chosen_text
    clause = re.sub(
        r"^(?:material\s+composition|composition|material|fabric\s+composition|fabric\s+blend|fabric)\s*:\s*",
        "",
        clause,
        flags=re.IGNORECASE,
    ).strip()
    return [("unspecified", clause)], source_field, extraction_method, False


def _parse_qualitative_wfc_section(raw_mat: str, *, raw_material_text: str, product_title: str) -> tuple[list[dict], list[str], float | int | None, str]:
    """Parse qualitative metafields.material without inventing percentages."""
    tokens = [t.strip() for t in re.split(r"[,/]+", raw_mat) if t.strip()]
    known_pool = CANONICAL_FIBER_TAXONOMY | set(FIBER_ALIAS_MAP) | set(UNCERTAIN_FIBER_TERMS)
    materials: list[dict] = []
    unmapped: list[str] = []
    seen_canon: set[str] = set()

    for tok in tokens:
        norm_tok = normalize_material_lookup_key(tok)
        if norm_tok in known_pool:
            dec = decompose_canonical_fiber(tok)
            canon = str(dec["canonical_fiber"])
            if canon in seen_canon:
                continue
            seen_canon.add(canon)
            mclass, dstatus, base_fiber, cls_res, cls_note = _resolve_pu_context(
                canonical_material=canon,
                section_name="unspecified",
                raw_material_text=raw_material_text,
                product_title=product_title,
                dec=dec,
            )
            materials.append(
                {
                    "canonical_material": canon,
                    "material_class": mclass,
                    "percentage": None,
                    "base_fiber": base_fiber,
                    "sourcing_modifier": dec["sourcing_modifier"],
                    "treatment_modifier": dec["treatment_modifier"],
                    "fiber_variant_modifier": dec["fiber_variant_modifier"],
                    "taxonomy_status": dec["taxonomy_status"],
                    "decomposition_status": dstatus,
                    "source_text": tok,
                    "provenance": {
                        "source_field": "metafields.material",
                        "raw_label": tok,
                        "extraction_method": "qualitative_metafield_fallback",
                        "class_resolution": cls_res,
                        "class_resolution_note": cls_note,
                        "verification_method": "unverified",
                        "verified_at": None,
                        "verification_evidence": None,
                    },
                }
            )
        else:
            if tok not in unmapped:
                unmapped.append(tok)

    if not materials:
        return [], unmapped or [raw_mat], None, "missing_or_unparseable"
    return materials, unmapped, None, "qualitative_only"


def _build_stage11_lookup(review_queue: dict) -> dict[str, dict]:
    """Map product_id -> read-only Stage 11 queue metadata without turning it into formal ratification."""
    lookup: dict[str, dict] = {}
    queues = review_queue.get("queues") or {}
    for bucket_name, items in queues.items():
        for it in items:
            pid = it["product_id"]
            if pid == "wfc_7820169871499":
                decision = "confirmed_valid"
                note = "Stage 11 cross-check confirmed 60% Elastane, 40% Polyester in source; awaiting formal ratification."
            elif bucket_name in {"wfc_source_sum_over_100", "wfc_duplicate_fiber_in_source"}:
                decision = "confirmed_source_error"
                note = it.get("reason") or "Confirmed source composition error in Stage 11."
            elif bucket_name == "wfc_unresolved_multi_panel":
                decision = "requires_schema_support"
                note = it.get("reason") or "Flattened multi-panel composition requiring V2 sections."
            else:
                decision = "unresolved"
                note = it.get("reason") or "Unresolved Stage 11 review item."
            lookup[pid] = {
                "stage11_ref": f"Stage 11 (read-only) [{bucket_name}]: {note}",
                "manual_review_decision": {
                    "decision": decision,
                    "review_stage": "stage_11_manual_review",
                    "notes": note,
                    "is_formal_verification": False,
                },
            }
    return lookup


def build_v2_record(
    v1_rec: dict,
    *,
    wfc_raw_item: dict | None = None,
    stage11_meta: dict | None = None,
) -> dict:
    """Transform a single V1 unified record into a V2 record without mutating source inputs."""
    pid = v1_rec["product_id"]
    source_ds = v1_rec["source_dataset"]
    raw_id = pid.split("_", 1)[1]
    product_title = v1_rec.get("product_name") or ""
    raw_material_text = v1_rec.get("material_composition_raw") or ""

    requires_schema_flag = False
    if source_ds == "asos":
        raw_sections, prod_source_field, prod_extraction_method = _extract_asos_raw_sections(v1_rec)
        fields_inspected = ["extracted.About Me"] if prod_source_field else ["extracted.About Me", "extracted.Product Details", "extracted.Look After Me"]
    else:
        assert wfc_raw_item is not None, f"Missing raw WFC record for {pid}"
        raw_sections, prod_source_field, prod_extraction_method, requires_schema_flag = _extract_wfc_raw_sections(v1_rec, wfc_raw_item)
        fields_inspected = ["description", "metafields.supplier_description", "metafields.material"]

    # First pass: parse components and totals for each section
    parsed_raw: list[dict] = []
    has_lining_for_contact = False
    for sec_name, clause_text in raw_sections:
        base_contact_role = _resolve_base_role_for_contact(sec_name)
        if base_contact_role == "lining":
            has_lining_for_contact = True
        if prod_extraction_method == "qualitative_metafield_fallback":
            mats, unmapped, comp_total, completeness = _parse_qualitative_wfc_section(
                clause_text,
                raw_material_text=raw_material_text,
                product_title=product_title,
            )
        else:
            mats, unmapped, comp_total, completeness = _extract_percentage_section_data(
                clause_text=clause_text,
                section_name=sec_name,
                source_field=prod_source_field or "material_composition_raw",
                extraction_method=prod_extraction_method,
                raw_material_text=raw_material_text,
                product_title=product_title,
            )
        parsed_raw.append(
            {
                "sec_name": sec_name,
                "sec_role": "unknown",
                "base_contact_role": base_contact_role,
                "clause_text": clause_text,
                "materials": mats,
                "unmapped": unmapped,
                "comp_total": comp_total,
                "completeness": completeness,
            }
        )

    # Resolve section roles using shared Stage 12.4B.2B contextual resolver
    ctx_sections = [
        {
            "section_name": p["sec_name"],
            "materials": p["materials"],
            "provenance": {"source_text": p["clause_text"]},
        }
        for p in parsed_raw
    ]
    for p, ctx_sec in zip(parsed_raw, ctx_sections):
        if p["sec_name"] == "unspecified":
            p["sec_role"] = "primary_shell"
        else:
            p["sec_role"] = resolve_section_role_in_context(
                ctx_sec,
                ctx_sections,
                product_name=product_title,
                material_composition_raw=raw_material_text,
            )

    # Re-resolve polyurethane context now that contextual section_role is available (Stage 12.5B)
    for p in parsed_raw:
        for mat in p["materials"]:
            if mat["canonical_material"] != "polyurethane":
                continue
            dec = decompose_canonical_fiber(mat["provenance"]["raw_label"])
            mclass, dstatus, base_fiber, cls_res, cls_note = _resolve_pu_context(
                canonical_material="polyurethane",
                section_name=p["sec_name"],
                section_role=p["sec_role"],
                raw_material_text=raw_material_text,
                product_title=product_title,
                dec=dec,
            )
            mat["material_class"] = mclass
            mat["decomposition_status"] = dstatus
            mat["base_fiber"] = base_fiber
            mat["provenance"]["class_resolution"] = cls_res
            mat["provenance"]["class_resolution_note"] = cls_note

    has_high_elastane = any(
        m.get("canonical_material") == "elastane" and float(m.get("percentage") or 0) >= 50.0
        for p in parsed_raw
        for m in p["materials"]
    )
    has_stage11_flag = (stage11_meta is not None) or has_high_elastane

    material_sections: list[dict] = []
    for idx, p in enumerate(parsed_raw, start=1):
        ver_status = _compute_section_verification_status(
            composition_completeness=p["completeness"],
            materials=p["materials"],
            unmapped_fragments=p["unmapped"],
            has_stage11_or_high_elastane=has_high_elastane,
        )
        contact = _resolve_contact_likelihood(
            section_role=p["base_contact_role"],
            section_name=p["sec_name"],
            category=v1_rec["category"],
            materials=p["materials"],
            has_lining_section=has_lining_for_contact,
        )
        material_sections.append(
            _build_section_obj(
                v1_rec=v1_rec,
                idx=idx,
                section_name=p["sec_name"],
                section_role=p["sec_role"],
                materials=p["materials"],
                unmapped_fragments=p["unmapped"],
                composition_total=p["comp_total"],
                composition_completeness=p["completeness"],
                verification_status=ver_status,
                contact_likelihood=contact,
                source_field=prod_source_field or "material_composition_raw",
                source_text=p["clause_text"],
                extraction_method=prod_extraction_method,
            )
        )

    # Determine mutually exclusive product-level eligibility
    eligibility_reasons: list[str] = []
    if requires_schema_flag:
        mat_elig = "requires_schema_support"
        cat_elig = "eligible"
        eligibility_reasons.append("Color-variant material splits require variant-aware schema support.")
    elif any(s["verification_status"] == "source_error" for s in material_sections):
        mat_elig = "source_error_blocked"
        cat_elig = "review_hold"
        eligibility_reasons.append("One or more sections contain source sum >100% or duplicate component errors.")
    elif not material_sections or any(s["composition_completeness"] != "complete_100" for s in material_sections):
        mat_elig = "insufficient_material_data"
        cat_elig = "eligible"
        if not material_sections:
            eligibility_reasons.append("No extractable material sections available in source fields.")
        else:
            eligibility_reasons.append("One or more sections lack complete 100% quantitative material mapping.")
    elif has_stage11_flag or any(s["verification_status"] == "needs_review" for s in material_sections):
        mat_elig = "quarantined_unresolved"
        cat_elig = "eligible"
        eligibility_reasons.append("Complete 100% structure extracted, but unresolved review, uncertain class/fiber, or context conflict prevents verification.")
    else:
        mat_elig = "valid_unverified"
        cat_elig = "eligible"
        eligibility_reasons.append("All sections sum to 100% cleanly without unresolved terms; awaiting formal verification.")

    # Legacy material_fibers compatibility rule
    legacy_fibers = copy.deepcopy(v1_rec["material_fibers"])
    outer_panels = sum(1 for s in material_sections if s["section_role"] == "outer_panel")
    primary_shells = sum(1 for s in material_sections if s["section_role"] == "primary_shell")
    if mat_elig in {"source_error_blocked", "requires_schema_support"} or (len(material_sections) >= 2 and primary_shells == 0 and outer_panels >= 2):
        legacy_fibers = []

    prod_source_text: str | None
    if material_sections:
        prod_source_text = " | ".join(s["provenance"]["source_text"] for s in material_sections)
    elif requires_schema_flag and wfc_raw_item is not None:
        prod_source_text = strip_html((wfc_raw_item.get("metafields") or {}).get("supplier_description"))
    else:
        prod_source_text = clean_text(v1_rec.get("material_composition_raw"))

    out = {k: copy.deepcopy(v1_rec[k]) for k in UNIFIED_SCHEMA_KEYS}
    out["material_fibers"] = legacy_fibers
    out["schema_version"] = "unified_catalog_v2"
    out["material_sections"] = material_sections
    out["material_provenance"] = {
        "source_dataset": source_ds,
        "source_record_id": raw_id,
        "source_field": prod_source_field,
        "source_fields_inspected": fields_inspected,
        "source_text": prod_source_text,
        "extraction_method": prod_extraction_method,
        "source_url": v1_rec["source_url"],
        "retrieved_at": None,
        "verification_method": "unverified",
        "verified_at": None,
        "verification_evidence": None,
        "stage11_readonly_audit_reference": stage11_meta["stage11_ref"] if stage11_meta else None,
        "manual_review_decision": copy.deepcopy(stage11_meta["manual_review_decision"]) if stage11_meta else None,
        "formal_verification": {
            "status": "not_ratified",
            "verification_method": "unverified",
            "verified_at": None,
            "verification_evidence": None,
            "verifier_source_id": None,
            "is_simulation_fixture": False,
        },
    }
    out["eligibility"] = {
        "catalog_eligibility": cat_elig,
        "material_eligibility": mat_elig,
        "eligibility_reasons": eligibility_reasons,
        "evaluated_at": None,
    }
    return out


def generate_and_audit_v2_dataset(
    *,
    v1_catalog_path: Path = V1_CATALOG_PATH,
    wfc_filtered_path: Path = WFC_FILTERED_PATH,
    review_queue_path: Path = REVIEW_QUEUE_PATH,
    output_path: Path = V2_OUTPUT_PATH,
) -> dict:
    """Process all V1 products into result_unified_data_v2.json, validate 100%, and print audit summary."""
    with Path(v1_catalog_path).open("r", encoding="utf-8") as f:
        v1_records = json.load(f)
    with Path(wfc_filtered_path).open("r", encoding="utf-8") as f:
        wfc_raw_by_id = {f"wfc_{item['id']}": item for item in json.load(f)}
    with Path(review_queue_path).open("r", encoding="utf-8") as f:
        stage11_lookup = _build_stage11_lookup(json.load(f))

    v2_records: list[dict] = []
    processing_failures: list[dict] = []
    for rec in v1_records:
        pid = rec["product_id"]
        try:
            v2_rec = build_v2_record(
                rec,
                wfc_raw_item=wfc_raw_by_id.get(pid),
                stage11_meta=stage11_lookup.get(pid),
            )
            v2_records.append(v2_rec)
        except Exception as exc:  # pragma: no cover - surfaced explicitly in report
            processing_failures.append({"product_id": pid, "error": repr(exc)})

    output_path = Path(output_path)
    output_path.parent.mkdir(parents=True, exist_ok=True)
    output_path.write_text(json.dumps(v2_records, indent=2, ensure_ascii=False), encoding="utf-8")

    schema = load_v2_schema()
    validator = Draft202012Validator(schema, format_checker=FormatChecker())

    val_failures: list[dict] = []
    elig_counts = Counter()
    cat_elig_counts = Counter()
    multi_section_products = 0
    shell_num_products = 0
    coating_without_main_products = 0
    unmapped_frag_products = 0
    uncertain_mat_products = 0
    incomplete_comp_products = 0
    unknown_section_label_products = 0
    dup_component_products = 0
    over_100_products = 0
    raw_only_qualitative_products = 0
    missing_section_products = 0
    incomplete_causes = Counter()

    for rec in v2_records:
        rep = validate_v2_record(rec, schema=schema, validator=validator, allow_simulation_fixtures=False)
        if not rep["valid"]:
            val_failures.append({"product_id": rec["product_id"], "report": rep})

        elig = rec["eligibility"]["material_eligibility"]
        elig_counts[elig] += 1
        cat_elig_counts[rec["eligibility"]["catalog_eligibility"]] += 1

        secs = rec["material_sections"]
        if len(secs) >= 2:
            multi_section_products += 1
        sec_names = [s["section_name"] for s in secs]
        if any(re.fullmatch(r"shell\s*\d+", n) for n in sec_names):
            shell_num_products += 1
        if "coating" in sec_names and not any(n in {"main", "body", "shell"} for n in sec_names):
            coating_without_main_products += 1
        if not secs:
            missing_section_products += 1
        if any(s["unmapped_fragments"] for s in secs):
            unmapped_frag_products += 1
        if any(
            m["taxonomy_status"] in {"uncertain_review", "unrecognized"}
            or m["decomposition_status"] in {"uncertain", "unsupported"}
            or m["material_class"] == "uncertain"
            for s in secs
            for m in s["materials"]
        ):
            uncertain_mat_products += 1
        if any(s["section_role"] == "unknown" for s in secs):
            unknown_section_label_products += 1
        if any(s["composition_completeness"] in {"partial_under_100", "qualitative_only", "missing_or_unparseable"} for s in secs):
            incomplete_comp_products += 1
            for s in secs:
                if s["composition_completeness"] in {"partial_under_100", "qualitative_only", "missing_or_unparseable"}:
                    incomplete_causes[s["composition_completeness"]] += 1
                    break
        if any(s["composition_completeness"] == "duplicate_component_source_error" for s in secs):
            dup_component_products += 1
        if any(s["composition_completeness"] == "over_100_source_error" for s in secs):
            over_100_products += 1
        if any(s["composition_completeness"] == "qualitative_only" for s in secs):
            raw_only_qualitative_products += 1

    return {
        "total_v1_input": len(v1_records),
        "total_v2_generated": len(v2_records),
        "processing_failures": processing_failures,
        "validation_passed_count": len(v2_records) - len(val_failures),
        "validation_failure_count": len(val_failures),
        "validation_failure_samples": val_failures[:10],
        "output_path": str(output_path),
        "material_eligibility_distribution": dict(sorted(elig_counts.items())),
        "catalog_eligibility_distribution": dict(sorted(cat_elig_counts.items())),
        "quality_audit": {
            "multi_section_products": multi_section_products,
            "shell_1_2_numbered_products": shell_num_products,
            "coating_without_main_products": coating_without_main_products,
            "unmapped_fragments_products": unmapped_frag_products,
            "uncertain_or_unrecognized_material_products": uncertain_mat_products,
            "unknown_section_role_products": unknown_section_label_products,
            "incomplete_composition_products": incomplete_comp_products,
            "qualitative_only_products": raw_only_qualitative_products,
            "missing_sections_products": missing_section_products,
            "duplicate_component_products": dup_component_products,
            "over_100_source_error_products": over_100_products,
            "incomplete_section_causes": dict(incomplete_causes),
        },
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Generate and validate Unified Material V2 dataset.")
    parser.add_argument("--output", type=Path, default=V2_OUTPUT_PATH)
    args = parser.parse_args()

    summary = generate_and_audit_v2_dataset(output_path=args.output)
    print(json.dumps(summary, indent=2, ensure_ascii=False))
    if summary["processing_failures"] or summary["validation_failure_count"]:
        raise SystemExit(1)


if __name__ == "__main__":
    main()

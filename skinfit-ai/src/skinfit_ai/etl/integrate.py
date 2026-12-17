"""Dataset integration module combining normalized ASOS and WFC catalogs."""

import argparse
import copy
import json
import re
import sys
from collections import Counter, defaultdict
from pathlib import Path
from urllib.parse import urlparse, urlunparse

_SRC_DIR = Path(__file__).resolve().parents[2]
if str(_SRC_DIR) not in sys.path:
    sys.path.insert(0, str(_SRC_DIR))

from skinfit_ai.etl.extractors import inspect_material_anomaly_flags
from skinfit_ai.etl.mappings import UNIFIED_SCHEMA_KEYS
from skinfit_ai.etl.normalize import ASOS_OUTPUT_PATH, DATASETS_ROOT, REPO_ROOT, WFC_OUTPUT_PATH
from skinfit_ai.etl.validate import print_unified_validation_report, validate_unified_dataset

UNIFIED_OUTPUT_DIR = DATASETS_ROOT / "unified/processed"
UNIFIED_CATALOG_PATH = UNIFIED_OUTPUT_DIR / "unified_catalog.json"
DUPLICATE_CANDIDATES_PATH = UNIFIED_OUTPUT_DIR / "duplicate_candidates.json"
INTEGRATION_SUMMARY_PATH = UNIFIED_OUTPUT_DIR / "integration_summary.json"
MATERIAL_REVIEW_QUEUE_PATH = UNIFIED_OUTPUT_DIR / "material_review_queue.json"

TITLE_STOPWORDS = {"in", "with", "and", "the", "of", "for", "a", "an", "to", "on", "by"}
_SEVERITY_ORDER = {
    "confirmed_duplicate": 0,
    "strong_candidate": 1,
    "weak_candidate": 2,
}


def canonicalize_url(url: str | None) -> str:
    """Normalize HTTP(S) URL for comparison without mutating the stored URL."""
    if not isinstance(url, str):
        return ""
    stripped = url.strip()
    if not stripped:
        return ""
    parsed = urlparse(stripped)
    scheme = parsed.scheme.lower()
    netloc = parsed.netloc.lower()
    if netloc.startswith("www."):
        netloc = netloc[4:]
    path = parsed.path.rstrip("/")
    return urlunparse((scheme, netloc, path, "", "", ""))


def normalize_title(name: str | None) -> str:
    """Normalize product title to lowercase alphanumeric tokens."""
    if not isinstance(name, str):
        return ""
    return " ".join(re.findall(r"[a-z0-9]+", name.lower()))


def title_tokens(name: str | None) -> set[str]:
    """Extract informative title tokens for conservative cross-dataset similarity."""
    if not isinstance(name, str):
        return set()
    return {
        tok
        for tok in re.findall(r"[a-z0-9]+", name.lower())
        if len(tok) > 1 and tok not in TITLE_STOPWORDS
    }


def fiber_signature(fibers: list[dict] | None) -> tuple[tuple[str, float], ...]:
    """Build a comparable sorted fiber-percentage signature."""
    pairs: list[tuple[str, float]] = []
    for entry in fibers or []:
        if not isinstance(entry, dict):
            continue
        fiber = str(entry.get("fiber") or "").strip().lower()
        pct = entry.get("percentage")
        if fiber and isinstance(pct, (int, float)) and not isinstance(pct, bool):
            pairs.append((fiber, float(pct)))
    return tuple(sorted(pairs))


def _canonical_image_set(record: dict) -> set[str]:
    return {
        c
        for url in (record.get("image_urls") or [])
        if (c := canonicalize_url(url))
    }


def _brands_compatible(brand_a: str | None, brand_b: str | None) -> bool:
    if not brand_a or not brand_b:
        return True
    return brand_a.strip().casefold() == brand_b.strip().casefold()


def _fibers_compatible(fibers_a: list[dict] | None, fibers_b: list[dict] | None) -> bool:
    sig_a = fiber_signature(fibers_a)
    sig_b = fiber_signature(fibers_b)
    if not sig_a or not sig_b:
        return True
    return sig_a == sig_b


def _clone_canonical_record(record: dict) -> dict:
    """Copy record strictly following UNIFIED_SCHEMA_KEYS without altering nulls."""
    cloned: dict = {}
    for key in UNIFIED_SCHEMA_KEYS:
        val = record.get(key)
        if isinstance(val, (list, dict)):
            cloned[key] = copy.deepcopy(val)
        else:
            cloned[key] = val
    return cloned


def _record_richness_score(record: dict) -> int:
    """Count populated fields to deterministically keep the richer confirmed duplicate."""
    return sum(1 for key in UNIFIED_SCHEMA_KEYS if record.get(key) not in (None, "", []))


def _pick_primary_and_secondary(
    records: list[dict],
    idx_a: int,
    idx_b: int,
) -> tuple[int, int]:
    key_a = (_record_richness_score(records[idx_a]), -idx_a)
    key_b = (_record_richness_score(records[idx_b]), -idx_b)
    return (idx_a, idx_b) if key_a >= key_b else (idx_b, idx_a)


def _compute_jaccard(tokens_a: set[str], tokens_b: set[str]) -> float:
    if not tokens_a or not tokens_b:
        return 0.0
    return len(tokens_a & tokens_b) / len(tokens_a | tokens_b)


def _build_candidate_entry(
    *,
    records: list[dict],
    primary_idx: int,
    secondary_idx: int,
    tier: str,
    match_rule: str,
    action: str,
    reason: str,
    evidence: dict,
) -> dict:
    primary = records[primary_idx]
    secondary = records[secondary_idx]
    return {
        "tier": tier,
        "match_rule": match_rule,
        "action": action,
        "primary_product_id": primary["product_id"],
        "primary_source_dataset": primary["source_dataset"],
        "secondary_product_id": secondary["product_id"],
        "secondary_source_dataset": secondary["source_dataset"],
        "cross_dataset": primary["source_dataset"] != secondary["source_dataset"],
        "reason": reason,
        "evidence": evidence,
    }


def _url_identity_corroborated(a: dict, b: dict) -> bool:
    if a.get("category") != b.get("category"):
        return False
    same_title = bool(normalize_title(a.get("product_name"))) and (
        normalize_title(a.get("product_name")) == normalize_title(b.get("product_name"))
    )
    shared_imgs = bool(_canonical_image_set(a) & _canonical_image_set(b))
    if not (same_title or shared_imgs):
        return False
    return _brands_compatible(a.get("brand"), b.get("brand")) and _fibers_compatible(
        a.get("material_fibers"), b.get("material_fibers")
    )


def _image_identity_corroborated(a: dict, b: dict) -> bool:
    if a.get("category") != b.get("category"):
        return False
    title_a = normalize_title(a.get("product_name"))
    title_b = normalize_title(b.get("product_name"))
    if not title_a or title_a != title_b:
        return False
    sig_a = fiber_signature(a.get("material_fibers"))
    sig_b = fiber_signature(b.get("material_fibers"))
    if not sig_a or sig_a != sig_b:
        return False
    return _brands_compatible(a.get("brand"), b.get("brand"))


def analyze_duplicates(
    records: list[dict],
    name_jaccard_threshold: float = 0.75,
) -> tuple[list[dict], list[dict], list[dict]]:
    """Run conservative 3-tier duplicate detection without aggressive deletion."""
    sorted_recs = sorted(
        (_clone_canonical_record(r) for r in records),
        key=lambda r: (
            str(r.get("source_dataset") or ""),
            str(r.get("product_id") or ""),
            str(r.get("source_url") or ""),
            json.dumps(r, sort_keys=True, ensure_ascii=False),
        ),
    )

    n = len(sorted_recs)
    excluded_indices: set[int] = set()
    flagged_pairs: set[frozenset[int]] = set()
    candidates: list[dict] = []
    excluded_records: list[dict] = []

    tokens_cache = [title_tokens(r.get("product_name")) for r in sorted_recs]
    images_cache = [_canonical_image_set(r) for r in sorted_recs]

    def _pair_evidence(idx_a: int, idx_b: int, **extra: object) -> dict:
        ra, rb = sorted_recs[idx_a], sorted_recs[idx_b]
        shared_imgs = sorted(images_cache[idx_a] & images_cache[idx_b])
        ev = {
            "primary_product_name": ra.get("product_name"),
            "secondary_product_name": rb.get("product_name"),
            "primary_source_url": ra.get("source_url"),
            "secondary_source_url": rb.get("source_url"),
            "same_category": ra.get("category") == rb.get("category"),
            "primary_category": ra.get("category"),
            "secondary_category": rb.get("category"),
            "same_source_url": canonicalize_url(ra.get("source_url"))
            == canonicalize_url(rb.get("source_url")),
            "name_jaccard": round(_compute_jaccard(tokens_cache[idx_a], tokens_cache[idx_b]), 4),
            "shared_image_count": len(shared_imgs),
            "primary_brand": ra.get("brand"),
            "secondary_brand": rb.get("brand"),
            "primary_price": ra.get("price_amount"),
            "secondary_price": rb.get("price_amount"),
        }
        ev.update(extra)
        return ev

    # Tier 1a: Exact product_id matches -> confirmed duplicate
    pid_groups: dict[str, list[int]] = defaultdict(list)
    for idx, rec in enumerate(sorted_recs):
        pid = rec.get("product_id")
        if pid:
            pid_groups[str(pid)].append(idx)

    for pid, idxs in pid_groups.items():
        if len(idxs) < 2:
            continue
        winner = max(idxs, key=lambda i: (_record_richness_score(sorted_recs[i]), -i))
        for sec in idxs:
            if sec == winner or sec in excluded_indices:
                continue
            excluded_indices.add(sec)
            flagged_pairs.add(frozenset((winner, sec)))
            reason = f"Duplikasi product_id identik ({pid}); record terlengkap dipertahankan."
            candidates.append(
                _build_candidate_entry(
                    records=sorted_recs,
                    primary_idx=winner,
                    secondary_idx=sec,
                    tier="confirmed_duplicate",
                    match_rule="exact_product_id",
                    action="excluded_confirmed_duplicate",
                    reason=reason,
                    evidence=_pair_evidence(winner, sec, product_id=pid),
                )
            )
            excluded_records.append(
                {
                    "product_id": sorted_recs[sec]["product_id"],
                    "source_dataset": sorted_recs[sec]["source_dataset"],
                    "source_url": sorted_recs[sec]["source_url"],
                    "duplicate_of": sorted_recs[winner]["product_id"],
                    "match_rule": "exact_product_id",
                    "reason": reason,
                }
            )

    # Tier 1b / Tier 2a: Exact canonical source_url matches on active records
    url_groups: dict[str, list[int]] = defaultdict(list)
    for idx, rec in enumerate(sorted_recs):
        if idx in excluded_indices:
            continue
        c_url = canonicalize_url(rec.get("source_url"))
        if c_url:
            url_groups[c_url].append(idx)

    for c_url, idxs in url_groups.items():
        if len(idxs) < 2:
            continue
        active_group = sorted(
            idxs,
            key=lambda i: (-_record_richness_score(sorted_recs[i]), i),
        )
        kept_anchors: list[int] = [active_group[0]]
        for cand_idx in active_group[1:]:
            matched_confirmed = False
            for anchor_idx in kept_anchors:
                pair_key = frozenset((anchor_idx, cand_idx))
                if _url_identity_corroborated(sorted_recs[anchor_idx], sorted_recs[cand_idx]):
                    primary_idx, secondary_idx = _pick_primary_and_secondary(
                        sorted_recs, anchor_idx, cand_idx
                    )
                    if secondary_idx not in excluded_indices:
                        excluded_indices.add(secondary_idx)
                        flagged_pairs.add(pair_key)
                        reason = (
                            "Kecocokan source_url eksak disertai kategori dan atribut "
                            "identitas produk yang konsisten (duplikasi terkonfirmasi)."
                        )
                        candidates.append(
                            _build_candidate_entry(
                                records=sorted_recs,
                                primary_idx=primary_idx,
                                secondary_idx=secondary_idx,
                                tier="confirmed_duplicate",
                                match_rule="exact_source_url_and_attributes",
                                action="excluded_confirmed_duplicate",
                                reason=reason,
                                evidence=_pair_evidence(
                                    primary_idx, secondary_idx, canonical_url=c_url
                                ),
                            )
                        )
                        excluded_records.append(
                            {
                                "product_id": sorted_recs[secondary_idx]["product_id"],
                                "source_dataset": sorted_recs[secondary_idx]["source_dataset"],
                                "source_url": sorted_recs[secondary_idx]["source_url"],
                                "duplicate_of": sorted_recs[primary_idx]["product_id"],
                                "match_rule": "exact_source_url_and_attributes",
                                "reason": reason,
                            }
                        )
                    matched_confirmed = True
                    break
            if not matched_confirmed:
                for anchor_idx in kept_anchors:
                    pair_key = frozenset((anchor_idx, cand_idx))
                    if pair_key in flagged_pairs:
                        continue
                    flagged_pairs.add(pair_key)
                    primary_idx, secondary_idx = _pick_primary_and_secondary(
                        sorted_recs, anchor_idx, cand_idx
                    )
                    candidates.append(
                        _build_candidate_entry(
                            records=sorted_recs,
                            primary_idx=primary_idx,
                            secondary_idx=secondary_idx,
                            tier="strong_candidate",
                            match_rule="exact_source_url",
                            action="retained_for_review",
                            reason=(
                                "Kecocokan source_url eksak tanpa kecocokan atribut identitas "
                                "yang cukup; kedua record tetap dipertahankan."
                            ),
                            evidence=_pair_evidence(
                                primary_idx, secondary_idx, canonical_url=c_url
                            ),
                        )
                    )
                kept_anchors.append(cand_idx)

    # Tier 1c / Tier 2b: Shared canonical image_urls across remaining active records
    img_index: dict[str, list[int]] = defaultdict(list)
    for idx in range(n):
        if idx in excluded_indices:
            continue
        for c_img in images_cache[idx]:
            img_index[c_img].append(idx)

    for c_img, idxs in img_index.items():
        if len(idxs) < 2:
            continue
        for pos, idx_a in enumerate(idxs):
            if idx_a in excluded_indices:
                continue
            for idx_b in idxs[pos + 1 :]:
                if idx_b in excluded_indices:
                    continue
                pair_key = frozenset((idx_a, idx_b))
                if pair_key in flagged_pairs:
                    continue
                flagged_pairs.add(pair_key)
                primary_idx, secondary_idx = _pick_primary_and_secondary(
                    sorted_recs, idx_a, idx_b
                )
                if _image_identity_corroborated(
                    sorted_recs[primary_idx], sorted_recs[secondary_idx]
                ):
                    excluded_indices.add(secondary_idx)
                    reason = (
                        "Kesamaan image_url disertai kategori, nama produk, brand, dan "
                        "komposisi material identik (duplikasi terkonfirmasi)."
                    )
                    candidates.append(
                        _build_candidate_entry(
                            records=sorted_recs,
                            primary_idx=primary_idx,
                            secondary_idx=secondary_idx,
                            tier="confirmed_duplicate",
                            match_rule="shared_image_and_identity_attributes",
                            action="excluded_confirmed_duplicate",
                            reason=reason,
                            evidence=_pair_evidence(
                                primary_idx, secondary_idx, shared_image_url=c_img
                            ),
                        )
                    )
                    excluded_records.append(
                        {
                            "product_id": sorted_recs[secondary_idx]["product_id"],
                            "source_dataset": sorted_recs[secondary_idx]["source_dataset"],
                            "source_url": sorted_recs[secondary_idx]["source_url"],
                            "duplicate_of": sorted_recs[primary_idx]["product_id"],
                            "match_rule": "shared_image_and_identity_attributes",
                            "reason": reason,
                        }
                    )
                else:
                    candidates.append(
                        _build_candidate_entry(
                            records=sorted_recs,
                            primary_idx=primary_idx,
                            secondary_idx=secondary_idx,
                            tier="strong_candidate",
                            match_rule="shared_image_url",
                            action="retained_for_review",
                            reason=(
                                "Kesamaan image_url tanpa kecocokan source_url atau bukti "
                                "identitas penuh; kedua record tetap dipertahankan."
                            ),
                            evidence=_pair_evidence(
                                primary_idx, secondary_idx, shared_image_url=c_img
                            ),
                        )
                    )

    # Tier 3: Cross-dataset same-category high title similarity (always retained for review)
    by_cat_ds: dict[str, dict[str, list[int]]] = defaultdict(lambda: defaultdict(list))
    for idx, rec in enumerate(sorted_recs):
        if idx not in excluded_indices and tokens_cache[idx]:
            by_cat_ds[str(rec.get("category"))][str(rec.get("source_dataset"))].append(idx)

    for cat, ds_map in sorted(by_cat_ds.items()):
        ds_names = sorted(ds_map.keys())
        if len(ds_names) < 2:
            continue
        asos_idxs = ds_map.get("asos", [])
        wfc_idxs = ds_map.get("wfc", [])
        if not asos_idxs or not wfc_idxs:
            continue

        tok_inv: dict[str, list[int]] = defaultdict(list)
        for idx_a in asos_idxs:
            for tok in tokens_cache[idx_a]:
                tok_inv[tok].append(idx_a)

        for idx_w in wfc_idxs:
            overlap_counts: Counter[int] = Counter()
            for tok in tokens_cache[idx_w]:
                for idx_a in tok_inv.get(tok, ()):
                    overlap_counts[idx_a] += 1
            for idx_a, inter in overlap_counts.items():
                if inter < 2:
                    continue
                pair_key = frozenset((idx_a, idx_w))
                if pair_key in flagged_pairs:
                    continue
                jacc = _compute_jaccard(tokens_cache[idx_a], tokens_cache[idx_w])
                if jacc >= name_jaccard_threshold:
                    flagged_pairs.add(pair_key)
                    shared_toks = sorted(tokens_cache[idx_a] & tokens_cache[idx_w])
                    candidates.append(
                        _build_candidate_entry(
                            records=sorted_recs,
                            primary_idx=idx_a,
                            secondary_idx=idx_w,
                            tier="weak_candidate",
                            match_rule="cross_dataset_name_similarity",
                            action="retained_for_review",
                            reason=(
                                "Kemiripan nama pada kategori yang sama tanpa kecocokan "
                                "source_url maupun bukti identitas produk yang cukup; "
                                "kedua record tetap dipertahankan."
                            ),
                            evidence=_pair_evidence(
                                idx_a,
                                idx_w,
                                shared_tokens=shared_toks,
                                primary_fibers=sorted_recs[idx_a].get("material_fibers"),
                                secondary_fibers=sorted_recs[idx_w].get("material_fibers"),
                                primary_colors=sorted_recs[idx_a].get("color_families"),
                                secondary_colors=sorted_recs[idx_w].get("color_families"),
                            ),
                        )
                    )

    retained_records = [
        rec for idx, rec in enumerate(sorted_recs) if idx not in excluded_indices
    ]
    candidates.sort(
        key=lambda c: (
            _SEVERITY_ORDER.get(c["tier"], 99),
            c["match_rule"],
            c["primary_product_id"],
            c["secondary_product_id"],
        )
    )
    excluded_records.sort(key=lambda e: (e["source_dataset"], e["product_id"]))
    return retained_records, excluded_records, candidates


def _compute_attribute_completeness(records: list[dict]) -> dict[str, dict]:
    total = len(records)
    completeness: dict[str, dict] = {}
    for key in UNIFIED_SCHEMA_KEYS:
        empty_count = sum(1 for r in records if r.get(key) in (None, "", []))
        populated_count = total - empty_count
        completeness[key] = {
            "populated_count": populated_count,
            "empty_count": empty_count,
            "populated_pct": round((populated_count / total * 100), 2) if total else 0.0,
        }
    return completeness


def integrate_records(
    asos_records: list[dict],
    wfc_records: list[dict],
    name_jaccard_threshold: float = 0.75,
) -> tuple[list[dict], dict, dict]:
    """Integrate normalized ASOS and WFC lists into a unified catalog and reports."""
    combined_inputs = list(asos_records) + list(wfc_records)
    retained_records, excluded_records, candidates = analyze_duplicates(
        combined_inputs, name_jaccard_threshold=name_jaccard_threshold
    )

    validation_report = validate_unified_dataset(
        retained_records,
        expected_source=None,
        total_processed=len(combined_inputs),
        failed_count=0,
    )

    tier_counts = Counter(c["tier"] for c in candidates)
    rule_counts = Counter(c["match_rule"] for c in candidates)
    retained_by_source = Counter(r["source_dataset"] for r in retained_records)
    excluded_by_source = Counter(e["source_dataset"] for e in excluded_records)

    asos_retained = [r for r in retained_records if r["source_dataset"] == "asos"]
    wfc_retained = [r for r in retained_records if r["source_dataset"] == "wfc"]

    cat_total = dict(sorted(Counter(r["category"] for r in retained_records).items()))
    cat_by_source = {
        "asos": dict(sorted(Counter(r["category"] for r in asos_retained).items())),
        "wfc": dict(sorted(Counter(r["category"] for r in wfc_retained).items())),
    }

    duplicate_candidates_payload = {
        "name_jaccard_threshold": name_jaccard_threshold,
        "rules": {
            "confirmed_duplicate": (
                "exact_product_id OR (exact_source_url + category + title/image + "
                "compatible brand/fibers) OR (shared_image + category + title + "
                "exact non-empty fibers + compatible brand)"
            ),
            "strong_candidate": (
                "exact_source_url OR shared_image_url without sufficient identity "
                "corroboration (both records retained for manual review)"
            ),
            "weak_candidate": (
                "cross_dataset_name_similarity (same category, shared_tokens >= 2, "
                "Jaccard >= threshold; both records retained, never auto-deleted)"
            ),
        },
        "counts": {
            "total_candidates": len(candidates),
            "confirmed_duplicate": tier_counts.get("confirmed_duplicate", 0),
            "strong_candidate": tier_counts.get("strong_candidate", 0),
            "weak_candidate": tier_counts.get("weak_candidate", 0),
            "by_rule": dict(sorted(rule_counts.items())),
        },
        "excluded_records": excluded_records,
        "candidates": candidates,
    }

    integration_summary = {
        "schema_version": "unified_catalog_v1",
        "schema_keys": list(UNIFIED_SCHEMA_KEYS),
        "input_counts": {
            "asos": len(asos_records),
            "wfc": len(wfc_records),
            "total": len(combined_inputs),
        },
        "output_counts": {
            "total_integrated": len(retained_records),
            "by_source": {
                "asos": retained_by_source.get("asos", 0),
                "wfc": retained_by_source.get("wfc", 0),
            },
            "excluded_confirmed_duplicates": len(excluded_records),
            "excluded_by_source": {
                "asos": excluded_by_source.get("asos", 0),
                "wfc": excluded_by_source.get("wfc", 0),
            },
            "accounting_balanced": (
                len(combined_inputs) == len(retained_records) + len(excluded_records)
            ),
        },
        "duplicate_detection": {
            "confirmed_duplicate_count": tier_counts.get("confirmed_duplicate", 0),
            "strong_candidate_count": tier_counts.get("strong_candidate", 0),
            "weak_candidate_count": tier_counts.get("weak_candidate", 0),
            "total_candidate_pairs": len(candidates),
            "by_rule": dict(sorted(rule_counts.items())),
        },
        "category_distribution": {
            "total": cat_total,
            "by_source": cat_by_source,
        },
        "attribute_completeness": {
            "overall": _compute_attribute_completeness(retained_records),
            "by_source": {
                "asos": _compute_attribute_completeness(asos_retained),
                "wfc": _compute_attribute_completeness(wfc_retained),
            },
        },
        "validation_report": {
            "passed": validation_report["passed"],
            "error_count": validation_report["error_count"],
            "duplicate_product_ids_count": len(validation_report["duplicate_product_ids"]),
            "duplicate_source_urls_count": len(validation_report["duplicate_source_urls"]),
            "quality_warnings": validation_report["quality_warnings"],
        },
    }

    return retained_records, duplicate_candidates_payload, integration_summary


def _load_json_list(path: Path) -> list[dict]:
    with Path(path).open("r", encoding="utf-8") as f:
        return json.load(f)


def _write_json(path: Path, data: object) -> None:
    target = Path(path)
    target.parent.mkdir(parents=True, exist_ok=True)
    with target.open("w", encoding="utf-8") as f:
        json.dump(data, f, indent=2, ensure_ascii=False)


def _build_review_queue_item(
    rec: dict,
    *,
    issue_type: str,
    reason: str,
    extra: dict | None = None,
) -> dict:
    item = {
        "product_id": rec.get("product_id"),
        "source_dataset": rec.get("source_dataset"),
        "category": rec.get("category"),
        "product_name": rec.get("product_name"),
        "source_url": rec.get("source_url"),
        "material_composition_raw": rec.get("material_composition_raw"),
        "material_fibers": copy.deepcopy(rec.get("material_fibers") or []),
        "issue_type": issue_type,
        "reason": reason,
        "action": "manual_source_verification_required",
    }
    if extra:
        item.update(extra)
    return item


def build_material_review_queue(records: list[dict]) -> dict:
    """Build deterministic manual review queues for high-elastane and anomalous source records."""
    sorted_recs = sorted(records, key=lambda r: str(r.get("product_id") or ""))
    high_elastane: list[dict] = []
    source_over_100: list[dict] = []
    duplicate_fiber: list[dict] = []
    multi_panel_unresolved: list[dict] = []

    for rec in sorted_recs:
        flags = inspect_material_anomaly_flags(rec)
        if flags["high_elastane"]:
            el_pct = flags["elastane_pct"]
            tier = (
                "strong_input_error_indicator"
                if el_pct >= 76.0
                else "structurally_valid_unusual"
            )
            reason = (
                f"Elastane {el_pct}% (>= 76%) menunjukkan indikasi kuat inversi atau kesalahan input sumber ASOS."
                if el_pct >= 76.0
                else f"Elastane {el_pct}% (50%-60%) secara format terstruktur 100%, namun tidak biasa dan perlu cek sumber asli."
            )
            high_elastane.append(
                _build_review_queue_item(
                    rec,
                    issue_type=tier,
                    reason=reason,
                    extra={"elastane_percentage": el_pct},
                )
            )
        if flags["raw_over_100_capped"]:
            source_over_100.append(
                _build_review_queue_item(
                    rec,
                    issue_type="source_sum_over_100_capped",
                    reason="Total persentase pada teks sumber melebihi 100% sehingga parser menghentikan komponen lanjutan.",
                )
            )
        if flags["raw_duplicate_fiber"]:
            duplicate_fiber.append(
                _build_review_queue_item(
                    rec,
                    issue_type="duplicate_canonical_fiber_in_source",
                    reason="Teks sumber mencantumkan dua entri untuk serat kanonis yang sama tanpa bukti penggabungan.",
                )
            )
        if flags["unresolved_multi_panel"]:
            multi_panel_unresolved.append(
                _build_review_queue_item(
                    rec,
                    issue_type="unresolved_multi_panel_source",
                    reason="Deskripsi WFC meratakan komposisi multi-panel (Top/Bottom) dengan pemotongan nama serat daur ulang; wajib tinjauan manual.",
                )
            )

    high_elastane.sort(
        key=lambda x: (-float(x["elastane_percentage"]), str(x["product_id"]))
    )
    unique_ids = {
        item["product_id"]
        for bucket in (high_elastane, source_over_100, duplicate_fiber, multi_panel_unresolved)
        for item in bucket
    }
    return {
        "schema_version": "material_review_queue_v1",
        "counts": {
            "high_elastane_ge_50": len(high_elastane),
            "high_elastane_strong_input_error": sum(
                1 for x in high_elastane if x["issue_type"] == "strong_input_error_indicator"
            ),
            "high_elastane_structurally_valid_unusual": sum(
                1 for x in high_elastane if x["issue_type"] == "structurally_valid_unusual"
            ),
            "wfc_source_sum_over_100": len(source_over_100),
            "wfc_duplicate_fiber_in_source": len(duplicate_fiber),
            "wfc_unresolved_multi_panel": len(multi_panel_unresolved),
            "total_unique_products": len(unique_ids),
        },
        "queues": {
            "high_elastane_ge_50": high_elastane,
            "wfc_source_sum_over_100": source_over_100,
            "wfc_duplicate_fiber_in_source": duplicate_fiber,
            "wfc_unresolved_multi_panel": multi_panel_unresolved,
        },
    }


def integrate_datasets(
    asos_path: Path = ASOS_OUTPUT_PATH,
    wfc_path: Path = WFC_OUTPUT_PATH,
    output_dir: Path = UNIFIED_OUTPUT_DIR,
    name_jaccard_threshold: float = 0.75,
) -> dict:
    """Read normalized ASOS and WFC datasets and write unified integration artifacts."""
    asos_records = _load_json_list(asos_path)
    wfc_records = _load_json_list(wfc_path)

    unified_catalog, dup_payload, summary = integrate_records(
        asos_records, wfc_records, name_jaccard_threshold=name_jaccard_threshold
    )
    review_queue = build_material_review_queue(unified_catalog)

    out_dir = Path(output_dir)
    catalog_out = out_dir / "unified_catalog.json"
    dup_out = out_dir / "duplicate_candidates.json"
    summary_out = out_dir / "integration_summary.json"
    review_out = out_dir / "material_review_queue.json"

    _write_json(catalog_out, unified_catalog)
    _write_json(dup_out, dup_payload)
    _write_json(summary_out, summary)
    _write_json(review_out, review_queue)

    return {
        "summary": summary,
        "review_queue": review_queue,
        "outputs": {
            "unified_catalog": str(catalog_out),
            "duplicate_candidates": str(dup_out),
            "integration_summary": str(summary_out),
            "material_review_queue": str(review_out),
        },
    }


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Integrate normalized ASOS and WFC datasets into Unified Product Catalog."
    )
    parser.add_argument("--asos-path", type=Path, default=ASOS_OUTPUT_PATH)
    parser.add_argument("--wfc-path", type=Path, default=WFC_OUTPUT_PATH)
    parser.add_argument("--output-dir", type=Path, default=UNIFIED_OUTPUT_DIR)
    parser.add_argument("--jaccard-threshold", type=float, default=0.75)
    args = parser.parse_args()

    result = integrate_datasets(
        asos_path=args.asos_path,
        wfc_path=args.wfc_path,
        output_dir=args.output_dir,
        name_jaccard_threshold=args.jaccard_threshold,
    )
    summary = result["summary"]
    inp = summary["input_counts"]
    out = summary["output_counts"]
    dup = summary["duplicate_detection"]
    rq_counts = result["review_queue"]["counts"]

    print("=== UNIFIED CATALOG INTEGRATION ===")
    print(f"Inputs      -> ASOS={inp['asos']} | WFC={inp['wfc']} | Total={inp['total']}")
    print(
        f"Integrated  -> Total={out['total_integrated']} "
        f"(ASOS={out['by_source']['asos']}, WFC={out['by_source']['wfc']}) | "
        f"Excluded={out['excluded_confirmed_duplicates']}"
    )
    print(
        f"Duplicates  -> confirmed={dup['confirmed_duplicate_count']} | "
        f"strong={dup['strong_candidate_count']} | weak={dup['weak_candidate_count']}"
    )
    print(
        f"ReviewQueue -> unique={rq_counts['total_unique_products']} "
        f"(high_elastane={rq_counts['high_elastane_ge_50']}, "
        f"over_100={rq_counts['wfc_source_sum_over_100']}, "
        f"dup_fiber={rq_counts['wfc_duplicate_fiber_in_source']}, "
        f"multi_panel={rq_counts['wfc_unresolved_multi_panel']})"
    )
    for name, path in result["outputs"].items():
        print(f"Output [{name}]: {path}")

    records = _load_json_list(Path(result["outputs"]["unified_catalog"]))
    val_report = validate_unified_dataset(
        records, expected_source=None, total_processed=inp["total"], failed_count=0
    )
    print_unified_validation_report(val_report, label="UNIFIED CATALOG")
    if not val_report["passed"]:
        raise SystemExit(1)


if __name__ == "__main__":
    main()

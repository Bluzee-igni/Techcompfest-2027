"""Design-stage tests for hardened Material Schema V2 (Stage 12.3 Revision).

Exercises all 19 canonical section mapping rules, 3-way audit/review/formal verification
separation, all 16 real-world positive V2 cases derived read-only from V1 catalog data, and
17 targeted negative fixtures distinguishing JSON schema, material consistency, eligibility,
and section mapping failures.
"""

from __future__ import annotations

import copy
import json
import sys
import unittest
from pathlib import Path

import importlib.util

if importlib.util.find_spec("jsonschema") is None:
    import pytest

    pytest.skip("jsonschema not installed in this environment (install etl dependency group)", allow_module_level=True)

SRC_DIR = Path(__file__).resolve().parents[2] / "src"
if str(SRC_DIR) not in sys.path:
    sys.path.insert(0, str(SRC_DIR))

from skinfit_ai.etl.paths import resolve_datasets_root  # noqa: E402
from skinfit_ai.etl.mappings import UNIFIED_SCHEMA_KEYS, decompose_canonical_fiber  # noqa: E402
from skinfit_ai.etl.material_v2_parser import (  # noqa: E402
    REVIEW_QUEUE_PATH,
    V2_OUTPUT_PATH,
    WFC_FILTERED_PATH,
    _build_stage11_lookup,
    _extract_asos_raw_sections,
    _resolve_pu_context,
    build_v2_record,
)
from skinfit_ai.etl.validate_schema_v2 import (  # noqa: E402
    BASE_CANONICAL_SECTION_ROLE_MAP,
    CANONICAL_SECTION_ROLE_MAP,
    STAGE_12_4B_2A_CONFIRMED_SECTION_ROLE_MAP,
    load_v2_schema,
    resolve_section_role,
    resolve_section_role_in_context,
    validate_v2_record,
)

DATASETS_ROOT = resolve_datasets_root()
CATALOG_PATH = DATASETS_ROOT / "unified/processed/unified_catalog.json"
WFC_RAW_PATH = DATASETS_ROOT / "womens-fashion-catalog/raw/products.json"


def _make_component(
    *,
    raw_token_for_decomp: str,
    raw_label: str,
    source_text: str,
    source_field: str,
    extraction_method: str,
    percentage: float | int | None,
    class_resolution: str = "global_taxonomy",
    class_resolution_note: str | None = None,
    material_class_override: str | None = None,
    decomposition_status_override: str | None = None,
    verification_method: str = "unverified",
    verified_at: str | None = None,
    verification_evidence: str | None = None,
) -> dict:
    dec = decompose_canonical_fiber(raw_token_for_decomp)
    mclass = material_class_override or dec["material_class"]
    dstatus = decomposition_status_override or dec["decomposition_status"]
    base_fiber = dec["base_fiber"] if mclass == "fiber" and dstatus in {"exact_base", "decomposed"} else None
    return {
        "canonical_material": dec["canonical_fiber"],
        "material_class": mclass,
        "percentage": percentage,
        "base_fiber": base_fiber,
        "sourcing_modifier": dec["sourcing_modifier"],
        "treatment_modifier": dec["treatment_modifier"],
        "fiber_variant_modifier": dec["fiber_variant_modifier"],
        "taxonomy_status": dec["taxonomy_status"],
        "decomposition_status": dstatus,
        "source_text": source_text,
        "provenance": {
            "source_field": source_field,
            "raw_label": raw_label,
            "extraction_method": extraction_method,
            "class_resolution": class_resolution,
            "class_resolution_note": class_resolution_note,
            "verification_method": verification_method,
            "verified_at": verified_at,
            "verification_evidence": verification_evidence,
        },
    }


def _make_section(
    *,
    rec: dict,
    section_id: str,
    section_name: str,
    section_role: str,
    contact_likelihood: str,
    materials: list[dict],
    unmapped_fragments: list[str],
    composition_total: float | int | None,
    composition_completeness: str,
    verification_status: str,
    source_field: str,
    source_text: str,
    extraction_method: str,
    verification_method: str = "unverified",
    verified_at: str | None = None,
    verification_evidence: str | None = None,
) -> dict:
    ds = rec["source_dataset"]
    raw_id = rec["product_id"].split("_", 1)[1]
    return {
        "section_id": section_id,
        "section_name": section_name,
        "section_role": section_role,
        "contact_likelihood": contact_likelihood,
        "materials": materials,
        "unmapped_fragments": unmapped_fragments,
        "composition_total": composition_total,
        "composition_completeness": composition_completeness,
        "verification_status": verification_status,
        "provenance": {
            "source_dataset": ds,
            "source_record_id": raw_id,
            "source_field": source_field,
            "source_text": source_text,
            "extraction_method": extraction_method,
            "source_url": rec["source_url"],
            "retrieved_at": None,
            "verification_method": verification_method,
            "verified_at": verified_at,
            "verification_evidence": verification_evidence,
        },
    }


def _wrap_v2(
    base_v1: dict,
    *,
    material_sections: list[dict],
    source_field: str | None,
    source_fields_inspected: list[str],
    source_text: str | None,
    extraction_method: str,
    catalog_eligibility: str,
    material_eligibility: str,
    eligibility_reasons: list[str],
    legacy_fibers_override: list[dict] | None = None,
    stage11_ref: str | None = None,
    manual_review_decision: dict | None = None,
    formal_verification: dict | None = None,
) -> dict:
    doc = {k: copy.deepcopy(base_v1[k]) for k in UNIFIED_SCHEMA_KEYS}
    if legacy_fibers_override is not None:
        doc["material_fibers"] = copy.deepcopy(legacy_fibers_override)
    ds = base_v1["source_dataset"]
    raw_id = base_v1["product_id"].split("_", 1)[1]
    fv = formal_verification or {
        "status": "not_ratified",
        "verification_method": "unverified",
        "verified_at": None,
        "verification_evidence": None,
        "verifier_source_id": None,
        "is_simulation_fixture": False,
    }
    doc["schema_version"] = "unified_catalog_v2"
    doc["material_sections"] = material_sections
    doc["material_provenance"] = {
        "source_dataset": ds,
        "source_record_id": raw_id,
        "source_field": source_field,
        "source_fields_inspected": source_fields_inspected,
        "source_text": source_text,
        "extraction_method": extraction_method,
        "source_url": base_v1["source_url"],
        "retrieved_at": None,
        "verification_method": fv["verification_method"],
        "verified_at": fv["verified_at"],
        "verification_evidence": fv["verification_evidence"],
        "stage11_readonly_audit_reference": stage11_ref,
        "manual_review_decision": manual_review_decision,
        "formal_verification": fv,
    }
    doc["eligibility"] = {
        "catalog_eligibility": catalog_eligibility,
        "material_eligibility": material_eligibility,
        "eligibility_reasons": eligibility_reasons,
        "evaluated_at": None,
    }
    return doc


def _build_16_real_cases(by_id: dict[str, dict], wfc_raw: dict[str, dict]) -> list[dict]:
    cases: list[dict] = []

    # Case 01: Single section 100% (asos_115600674)
    r1 = by_id["asos_115600674"]
    cases.append({
        "case_id": "Case_01_single_100",
        "is_simulation": False,
        "v2": _wrap_v2(
            r1,
            material_sections=[_make_section(
                rec=r1, section_id="sec_01_main", section_name="main", section_role="primary_shell", contact_likelihood="possible_direct",
                materials=[
                    _make_component(raw_token_for_decomp="Recycled Polyester", raw_label="Recycled Polyester", source_text="51% Recycled Polyester", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=51),
                    _make_component(raw_token_for_decomp="Acrylic", raw_label="Acrylic", source_text="49% Acrylic", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=49),
                ],
                unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                source_field="extracted.About Me", source_text="Main: 51% Recycled Polyester, 49% Acrylic.", extraction_method="regex_section_parser_v2",
            )],
            source_field="extracted.About Me", source_fields_inspected=["extracted.About Me"], source_text=r1["material_composition_raw"],
            extraction_method="regex_section_parser_v2", catalog_eligibility="eligible", material_eligibility="valid_unverified",
            eligibility_reasons=["Primary section sums to 100% with verified canonical fiber classes, awaiting manual verification."],
        ),
    })

    # Case 02: Partial <100% (asos_121184336)
    r2 = by_id["asos_121184336"]
    cases.append({
        "case_id": "Case_02_partial_81",
        "is_simulation": False,
        "v2": _wrap_v2(
            r2,
            material_sections=[_make_section(
                rec=r2, section_id="sec_01_main", section_name="main", section_role="primary_shell", contact_likelihood="likely_direct",
                materials=[
                    _make_component(raw_token_for_decomp="Polyester", raw_label="Polyester", source_text="75% Polyester", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=75),
                    _make_component(raw_token_for_decomp="Elastane", raw_label="Elastane", source_text="6% Elastane", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=6),
                ],
                unmapped_fragments=["19% Lycra elastane"], composition_total=81, composition_completeness="partial_under_100", verification_status="needs_review",
                source_field="extracted.About Me", source_text="Main: 75% Polyester, 19% Lycra elastane, 6% Elastane.", extraction_method="regex_section_parser_v2",
            )],
            source_field="extracted.About Me", source_fields_inspected=["extracted.About Me"], source_text=r2["material_composition_raw"],
            extraction_method="regex_section_parser_v2", catalog_eligibility="eligible", material_eligibility="insufficient_material_data",
            eligibility_reasons=["Mapped composition totals 81% (<100%) due to collision-blocked '19% Lycra elastane'; 19% remains unmapped."],
        ),
    })

    # Case 03a: Qualitative without % (wfc_8166982516875)
    r3a = by_id["wfc_8166982516875"]
    cases.append({
        "case_id": "Case_03a_qualitative_wfc",
        "is_simulation": False,
        "v2": _wrap_v2(
            r3a,
            material_sections=[_make_section(
                rec=r3a, section_id="sec_01_unspecified", section_name="unspecified", section_role="primary_shell", contact_likelihood="possible_direct",
                materials=[_make_component(raw_token_for_decomp="Cotton", raw_label="Cotton", source_text="Cotton", source_field="metafields.material", extraction_method="qualitative_metafield_fallback", percentage=None)],
                unmapped_fragments=[], composition_total=None, composition_completeness="qualitative_only", verification_status="unverifiable",
                source_field="metafields.material", source_text="Cotton", extraction_method="qualitative_metafield_fallback",
            )],
            source_field="metafields.material", source_fields_inspected=["description", "metafields.supplier_description", "metafields.material"],
            source_text=wfc_raw["wfc_8166982516875"]["metafields"]["material"], extraction_method="qualitative_metafield_fallback",
            catalog_eligibility="eligible", material_eligibility="insufficient_material_data",
            eligibility_reasons=["Source states 'Cotton' without quantitative percentages."],
        ),
    })

    # Case 03b: Placeholder 100% TBC (asos_2043096)
    r3b = by_id["asos_2043096"]
    cases.append({
        "case_id": "Case_03b_placeholder_tbc",
        "is_simulation": False,
        "v2": _wrap_v2(
            r3b,
            material_sections=[_make_section(
                rec=r3b, section_id="sec_01_main", section_name="main", section_role="primary_shell", contact_likelihood="possible_direct",
                materials=[], unmapped_fragments=["100% TBC"], composition_total=None, composition_completeness="missing_or_unparseable", verification_status="unverifiable",
                source_field="extracted.About Me", source_text="Main: 100% TBC.", extraction_method="regex_section_parser_v2",
            )],
            source_field="extracted.About Me", source_fields_inspected=["extracted.About Me"], source_text=r3b["material_composition_raw"],
            extraction_method="regex_section_parser_v2", catalog_eligibility="eligible", material_eligibility="insufficient_material_data",
            eligibility_reasons=["Placeholder label '100% TBC' provides no identifiable material component."],
        ),
    })

    # Case 04: Missing material (asos_103393646)
    r4 = by_id["asos_103393646"]
    cases.append({
        "case_id": "Case_04_missing_material",
        "is_simulation": False,
        "v2": _wrap_v2(
            r4,
            material_sections=[], source_field=None, source_fields_inspected=["extracted.About Me", "extracted.Product Details", "extracted.Look After Me"],
            source_text=None, extraction_method="not_available", catalog_eligibility="eligible", material_eligibility="insufficient_material_data",
            eligibility_reasons=["No material composition text present in any ASOS extracted field."],
        ),
    })

    # Case 05: Multi-section with lining & waxed cotton (asos_120643060)
    r5 = by_id["asos_120643060"]
    cases.append({
        "case_id": "Case_05_multi_section_lining",
        "is_simulation": False,
        "v2": _wrap_v2(
            r5,
            material_sections=[
                _make_section(
                    rec=r5, section_id="sec_01_collar", section_name="collar", section_role="trim_or_detail", contact_likelihood="possible_direct",
                    materials=[_make_component(raw_token_for_decomp="Cotton", raw_label="Cotton", source_text="100% Cotton", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=100)],
                    unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                    source_field="extracted.About Me", source_text="Collar: 100% Cotton", extraction_method="regex_section_parser_v2",
                ),
                _make_section(
                    rec=r5, section_id="sec_02_main", section_name="main", section_role="primary_shell", contact_likelihood="unlikely_direct",
                    materials=[_make_component(raw_token_for_decomp="Waxed Cotton", raw_label="Waxed Cotton", source_text="100% Waxed Cotton", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=100)],
                    unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                    source_field="extracted.About Me", source_text="Main: 100% Waxed Cotton", extraction_method="regex_section_parser_v2",
                ),
                _make_section(
                    rec=r5, section_id="sec_03_sleeve_lining", section_name="sleeve_lining", section_role="lining", contact_likelihood="possible_direct",
                    materials=[_make_component(raw_token_for_decomp="Polyester", raw_label="Polyester", source_text="100% Polyester", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=100)],
                    unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                    source_field="extracted.About Me", source_text="Sleeve lining: 100% Polyester", extraction_method="regex_section_parser_v2",
                ),
                _make_section(
                    rec=r5, section_id="sec_04_inner", section_name="inner", section_role="lining", contact_likelihood="possible_direct",
                    materials=[
                        _make_component(raw_token_for_decomp="Polyester", raw_label="Polyester", source_text="65% Polyester", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=65),
                        _make_component(raw_token_for_decomp="Cotton", raw_label="Cotton", source_text="35% Cotton", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=35),
                    ],
                    unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                    source_field="extracted.About Me", source_text="Inner: 65% Polyester, 35% Cotton", extraction_method="regex_section_parser_v2",
                ),
            ],
            source_field="extracted.About Me", source_fields_inspected=["extracted.About Me"], source_text=r5["material_composition_raw"],
            extraction_method="regex_section_parser_v2", catalog_eligibility="eligible", material_eligibility="valid_unverified",
            eligibility_reasons=["All 4 sections cleanly sum to 100% with verified canonical fiber/treatment decomposition; awaiting manual verification."],
        ),
    })

    # Case 06 & 09: Multi-panel + recycled nylon (wfc_7821994492043 target V2)
    r6 = by_id["wfc_7821994492043"]
    cases.append({
        "case_id": "Case_06_09_multi_panel_recycled_nylon",
        "is_simulation": False,
        "v2": _wrap_v2(
            r6,
            legacy_fibers_override=[],
            material_sections=[
                _make_section(
                    rec=r6, section_id="sec_01_top", section_name="top", section_role="outer_panel", contact_likelihood="possible_direct",
                    materials=[
                        _make_component(raw_token_for_decomp="Recycled Nylon", raw_label="Recycled Nylon", source_text="85% Recycled Nylon", source_field="metafields.supplier_description", extraction_method="wfc_supplier_recovery_v2", percentage=85),
                        _make_component(raw_token_for_decomp="Spandex", raw_label="Spandex", source_text="15% Spandex", source_field="metafields.supplier_description", extraction_method="wfc_supplier_recovery_v2", percentage=15),
                    ],
                    unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                    source_field="metafields.supplier_description", source_text="Top: 85% Recycled Nylon, 15% Spandex", extraction_method="wfc_supplier_recovery_v2",
                ),
                _make_section(
                    rec=r6, section_id="sec_02_bottom", section_name="bottom", section_role="outer_panel", contact_likelihood="possible_direct",
                    materials=[
                        _make_component(raw_token_for_decomp="Polyester", raw_label="Polyester", source_text="88% Polyester", source_field="metafields.supplier_description", extraction_method="wfc_supplier_recovery_v2", percentage=88),
                        _make_component(raw_token_for_decomp="Spandex", raw_label="Spandex", source_text="12% Spandex", source_field="metafields.supplier_description", extraction_method="wfc_supplier_recovery_v2", percentage=12),
                    ],
                    unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                    source_field="metafields.supplier_description", source_text="Bottom: 88% Polyester, 12% Spandex", extraction_method="wfc_supplier_recovery_v2",
                ),
                _make_section(
                    rec=r6, section_id="sec_03_lining", section_name="lining", section_role="lining", contact_likelihood="possible_direct",
                    materials=[
                        _make_component(raw_token_for_decomp="Polyester", raw_label="Polyester", source_text="95% Polyester", source_field="metafields.supplier_description", extraction_method="wfc_supplier_recovery_v2", percentage=95),
                        _make_component(raw_token_for_decomp="Spandex", raw_label="Spandex", source_text="5% Spandex", source_field="metafields.supplier_description", extraction_method="wfc_supplier_recovery_v2", percentage=5),
                    ],
                    unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                    source_field="metafields.supplier_description", source_text="Lining: 95% Polyester, 5% Spandex", extraction_method="wfc_supplier_recovery_v2",
                ),
            ],
            source_field="metafields.supplier_description", source_fields_inspected=["description", "metafields.supplier_description", "metafields.material"],
            source_text="Top: 85% Recycled Nylon, 15% Spandex | Bottom: 88% Polyester, 12% Spandex | Lining: 95% Polyester, 5% Spandex",
            extraction_method="wfc_supplier_recovery_v2", catalog_eligibility="eligible", material_eligibility="quarantined_unresolved",
            eligibility_reasons=["Multi-panel recovered into 3 sections; Top uses 'recycled nylon' (base_fiber='nylon', sourcing_modifier='recycled', decomposed); Stage 11 review entry awaits formal ratification."],
            stage11_ref="Stage 11 (read-only): flagged as requires_schema_support on flattened V1 string.",
            manual_review_decision={
                "decision": "requires_schema_support",
                "review_stage": "stage_11_manual_review",
                "notes": "Requires multi-panel schema support (Top/Bottom/Lining) and nylon taxonomy resolution.",
                "is_formal_verification": False,
            },
        ),
    })

    # Case 14: Same multi-panel record pre-parser snapshot
    cases.append({
        "case_id": "Case_14_requires_schema_support",
        "is_simulation": False,
        "v2": _wrap_v2(
            r6,
            legacy_fibers_override=[], material_sections=[], source_field="description",
            source_fields_inspected=["description", "metafields.supplier_description", "metafields.material"],
            source_text=r6["material_composition_raw"], extraction_method="not_available",
            catalog_eligibility="eligible", material_eligibility="requires_schema_support",
            eligibility_reasons=["Description flattens Top/Bottom panels while supplier_description defines separate 100% panels."],
            stage11_ref="Stage 11 (read-only): flagged as requires_schema_support.",
            manual_review_decision={
                "decision": "requires_schema_support",
                "review_stage": "stage_11_manual_review",
                "notes": "Flat V1 representation insufficient for Top/Bottom/Lining sections.",
                "is_formal_verification": False,
            },
        ),
    })

    # Case 07: Source >100% (wfc_10338384707723)
    r7 = by_id["wfc_10338384707723"]
    cases.append({
        "case_id": "Case_07_source_over_100",
        "is_simulation": False,
        "v2": _wrap_v2(
            r7,
            legacy_fibers_override=[],
            material_sections=[_make_section(
                rec=r7, section_id="sec_01_unspecified", section_name="unspecified", section_role="primary_shell", contact_likelihood="possible_direct",
                materials=[
                    _make_component(raw_token_for_decomp="Polyester", raw_label="Polyester", source_text="95% Polyester", source_field="description", extraction_method="source_raw_exact", percentage=95),
                    _make_component(raw_token_for_decomp="Spandex", raw_label="Spandex", source_text="50% Spandex", source_field="description", extraction_method="source_raw_exact", percentage=50),
                ],
                unmapped_fragments=[], composition_total=145, composition_completeness="over_100_source_error", verification_status="source_error",
                source_field="description", source_text="95% Polyester, 50% Spandex", extraction_method="source_raw_exact",
            )],
            source_field="description", source_fields_inspected=["description", "metafields.supplier_description", "metafields.material"],
            source_text=r7["material_composition_raw"], extraction_method="source_raw_exact", catalog_eligibility="review_hold", material_eligibility="source_error_blocked",
            eligibility_reasons=["Source material composition sums to 145% (>100%). Blocked until upstream correction."],
            stage11_ref="Stage 11 (read-only): confirmed_source_error (95% + 50% = 145%).",
            manual_review_decision={
                "decision": "confirmed_source_error",
                "review_stage": "stage_11_manual_review",
                "notes": "Both description and supplier_description report 95% + 50% = 145%.",
                "is_formal_verification": False,
            },
        ),
    })

    # Case 08: Duplicate fiber (wfc_8166986350731)
    r8 = by_id["wfc_8166986350731"]
    cases.append({
        "case_id": "Case_08_duplicate_fiber",
        "is_simulation": False,
        "v2": _wrap_v2(
            r8,
            legacy_fibers_override=[],
            material_sections=[_make_section(
                rec=r8, section_id="sec_01_unspecified", section_name="unspecified", section_role="primary_shell", contact_likelihood="possible_direct",
                materials=[
                    _make_component(raw_token_for_decomp="polyester", raw_label="polyester", source_text="65% polyester", source_field="description", extraction_method="source_raw_exact", percentage=65),
                    _make_component(raw_token_for_decomp="polyester", raw_label="polyester", source_text="35% polyester", source_field="description", extraction_method="source_raw_exact", percentage=35),
                ],
                unmapped_fragments=[], composition_total=100, composition_completeness="duplicate_component_source_error", verification_status="source_error",
                source_field="description", source_text="65% polyester, 35% polyester", extraction_method="source_raw_exact",
            )],
            source_field="description", source_fields_inspected=["description", "metafields.supplier_description", "metafields.material"],
            source_text=r8["material_composition_raw"], extraction_method="source_raw_exact", catalog_eligibility="review_hold", material_eligibility="source_error_blocked",
            eligibility_reasons=["Source duplicates 'polyester' twice (65% + 35%) and conflicts with metafields.material='Cotton blend'."],
            stage11_ref="Stage 11 (read-only): confirmed_source_error (duplicate polyester + Cotton blend conflict).",
            manual_review_decision={
                "decision": "confirmed_source_error",
                "review_stage": "stage_11_manual_review",
                "notes": "Duplicate polyester entries and conflict with metafields.material.",
                "is_formal_verification": False,
            },
        ),
    })

    # Case 10a: Polyurethane coating confirmed (asos_105737825)
    r10a = by_id["asos_105737825"]
    cases.append({
        "case_id": "Case_10a_pu_coating",
        "is_simulation": False,
        "v2": _wrap_v2(
            r10a,
            material_sections=[
                _make_section(
                    rec=r10a, section_id="sec_01_coating", section_name="coating", section_role="coating_or_backing", contact_likelihood="unlikely_direct",
                    materials=[_make_component(
                        raw_token_for_decomp="Polyurethane", raw_label="Polyurethane coating", source_text="100% Polyurethane coating",
                        source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=100,
                        class_resolution="product_context_confirmed",
                        class_resolution_note="Section header 'Coating:' on a lined vinyl trench coat confirms synthetic_material coating.",
                    )],
                    unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                    source_field="extracted.About Me", source_text="Coating: 100% Polyurethane coating", extraction_method="regex_section_parser_v2",
                ),
                _make_section(
                    rec=r10a, section_id="sec_02_lining", section_name="lining", section_role="lining", contact_likelihood="possible_direct",
                    materials=[_make_component(raw_token_for_decomp="Polyester", raw_label="Polyester", source_text="100% Polyester", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=100)],
                    unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                    source_field="extracted.About Me", source_text="Lining: 100% Polyester", extraction_method="regex_section_parser_v2",
                ),
                _make_section(
                    rec=r10a, section_id="sec_03_padding", section_name="padding", section_role="insulation", contact_likelihood="unlikely_direct",
                    materials=[_make_component(raw_token_for_decomp="Cotton", raw_label="Cotton", source_text="100% Cotton", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=100)],
                    unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="unverified_extracted",
                    source_field="extracted.About Me", source_text="Padding: 100% Cotton", extraction_method="regex_section_parser_v2",
                ),
            ],
            source_field="extracted.About Me", source_fields_inspected=["extracted.About Me"], source_text=r10a["material_composition_raw"],
            extraction_method="regex_section_parser_v2", catalog_eligibility="eligible", material_eligibility="valid_unverified",
            eligibility_reasons=["All 3 sections sum to 100% and coating context confirms Polyurethane as synthetic_material."],
        ),
    })

    # Case 10b: Polyurethane ambiguous plain-woven Main context (asos_116769311)
    r10b = by_id["asos_116769311"]
    cases.append({
        "case_id": "Case_10b_pu_plain_woven_ambiguous",
        "is_simulation": False,
        "v2": _wrap_v2(
            r10b,
            material_sections=[_make_section(
                rec=r10b, section_id="sec_01_main", section_name="main", section_role="primary_shell", contact_likelihood="unknown",
                materials=[_make_component(
                    raw_token_for_decomp="Polyurethane", raw_label="Polyurethane", source_text="100% Polyurethane",
                    source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=100,
                    class_resolution="product_context_downgrade",
                    class_resolution_note="'Plain-woven fabric' conflicts with faux-leather film assumption; downgraded to uncertain.",
                    material_class_override="uncertain", decomposition_status_override="uncertain",
                )],
                unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="needs_review",
                source_field="extracted.About Me", source_text="Main: 100% Polyurethane.", extraction_method="regex_section_parser_v2",
            )],
            source_field="extracted.About Me", source_fields_inspected=["extracted.About Me"], source_text=r10b["material_composition_raw"],
            extraction_method="regex_section_parser_v2", catalog_eligibility="eligible", material_eligibility="quarantined_unresolved",
            eligibility_reasons=["Product context ('Plain-woven fabric') downgrades polyurethane to uncertain pending review."],
        ),
    })

    # Case 11a: Stage 11 confirmed_valid - current read-only non-ratified state (wfc_7820169871499)
    r11 = by_id["wfc_7820169871499"]
    cases.append({
        "case_id": "Case_11a_stage11_confirmed_valid_unratified",
        "is_simulation": False,
        "v2": _wrap_v2(
            r11,
            material_sections=[_make_section(
                rec=r11, section_id="sec_01_unspecified", section_name="unspecified", section_role="primary_shell", contact_likelihood="possible_direct",
                materials=[
                    _make_component(raw_token_for_decomp="Elastane", raw_label="Elastane", source_text="60% Elastane", source_field="description", extraction_method="source_raw_exact", percentage=60),
                    _make_component(raw_token_for_decomp="Polyester", raw_label="Polyester", source_text="40% Polyester", source_field="description", extraction_method="source_raw_exact", percentage=40),
                ],
                unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="needs_review",
                source_field="description", source_text="60% Elastane, 40% Polyester", extraction_method="source_raw_exact",
            )],
            source_field="description", source_fields_inspected=["description", "metafields.supplier_description", "metafields.material"],
            source_text=r11["material_composition_raw"], extraction_method="source_raw_exact",
            catalog_eligibility="eligible", material_eligibility="quarantined_unresolved",
            eligibility_reasons=["Stage 11 confirmed_valid review decision exists, but formal ratification has not yet been executed."],
            stage11_ref="Stage 11 (read-only): observed consistent 60% Elastane / 40% Polyester; not yet formally ratified.",
            manual_review_decision={
                "decision": "confirmed_valid",
                "review_stage": "stage_11_manual_review",
                "notes": "Source text cross-check matched 60% Elastane / 40% Polyester; awaiting separate formal ratification.",
                "is_formal_verification": False,
            },
        ),
    })

    # Case 11b: EXPLICIT SIMULATION FIXTURE ONLY showing post-ratification contract (never treated as real evidence)
    sim_ts = "2000-01-01T00:00:00Z"
    sim_evidence = "[SIMULATION FIXTURE] Synthetic post-ratification test evidence for wfc_7820169871499; not real audit persistence."
    r11_sim = copy.deepcopy(r11)
    r11_sim["provenance_checked_at"] = sim_ts
    cases.append({
        "case_id": "Case_11b_simulation_post_ratification",
        "is_simulation": True,
        "v2": _wrap_v2(
            r11_sim,
            material_sections=[_make_section(
                rec=r11_sim, section_id="sec_01_unspecified", section_name="unspecified", section_role="primary_shell", contact_likelihood="possible_direct",
                materials=[
                    _make_component(
                        raw_token_for_decomp="Elastane", raw_label="Elastane", source_text="60% Elastane", source_field="description", extraction_method="source_raw_exact", percentage=60,
                        verification_method="manual_source_cross_check", verified_at=sim_ts, verification_evidence=sim_evidence,
                    ),
                    _make_component(
                        raw_token_for_decomp="Polyester", raw_label="Polyester", source_text="40% Polyester", source_field="description", extraction_method="source_raw_exact", percentage=40,
                        verification_method="manual_source_cross_check", verified_at=sim_ts, verification_evidence=sim_evidence,
                    ),
                ],
                unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="verified_manual",
                source_field="description", source_text="60% Elastane, 40% Polyester", extraction_method="source_raw_exact",
                verification_method="manual_source_cross_check", verified_at=sim_ts, verification_evidence=sim_evidence,
            )],
            source_field="description", source_fields_inspected=["description", "metafields.supplier_description", "metafields.material"],
            source_text=r11["material_composition_raw"], extraction_method="source_raw_exact",
            catalog_eligibility="eligible", material_eligibility="verified_eligible",
            eligibility_reasons=["[SIMULATION FIXTURE] All 9 verified_eligible preconditions satisfied under test-only simulation mode."],
            stage11_ref="Stage 11 (read-only): observed consistent 60% Elastane / 40% Polyester.",
            manual_review_decision={
                "decision": "confirmed_valid",
                "review_stage": "stage_11_manual_review",
                "notes": "Confirmed valid blend ratio during Stage 11 review.",
                "is_formal_verification": False,
            },
            formal_verification={
                "status": "ratified",
                "verification_method": "manual_source_cross_check",
                "verified_at": sim_ts,
                "verification_evidence": sim_evidence,
                "verifier_source_id": "sim_fixture_curator_id",
                "is_simulation_fixture": True,
            },
        ),
    })

    # Case 12: Stage 11 confirmed_source_error (wfc_8041123840139)
    r12 = by_id["wfc_8041123840139"]
    cases.append({
        "case_id": "Case_12_confirmed_source_error",
        "is_simulation": False,
        "v2": _wrap_v2(
            r12,
            legacy_fibers_override=[],
            material_sections=[_make_section(
                rec=r12, section_id="sec_01_unspecified", section_name="unspecified", section_role="primary_shell", contact_likelihood="possible_direct",
                materials=[
                    _make_component(raw_token_for_decomp="Nylon", raw_label="Nylon", source_text="75% Nylon", source_field="description", extraction_method="source_raw_exact", percentage=75),
                    _make_component(raw_token_for_decomp="Elastane", raw_label="Elastane", source_text="26% Elastane", source_field="description", extraction_method="source_raw_exact", percentage=26),
                ],
                unmapped_fragments=[], composition_total=101, composition_completeness="over_100_source_error", verification_status="source_error",
                source_field="description", source_text="75% Nylon, 26% Elastane", extraction_method="source_raw_exact",
            )],
            source_field="description", source_fields_inspected=["description", "metafields.supplier_description", "metafields.material"],
            source_text=r12["material_composition_raw"], extraction_method="source_raw_exact",
            catalog_eligibility="review_hold", material_eligibility="source_error_blocked",
            eligibility_reasons=["Source composition totals 101% (>100%) across source fields; blocked from material recommendation."],
            stage11_ref="Stage 11 (read-only): confirmed_source_error (75% + 26% = 101%).",
            manual_review_decision={
                "decision": "confirmed_source_error",
                "review_stage": "stage_11_manual_review",
                "notes": "Source sums to 101% (>100%).",
                "is_formal_verification": False,
            },
        ),
    })

    # Case 13: Stage 11 unresolved (asos_122695383)
    r13 = by_id["asos_122695383"]
    cases.append({
        "case_id": "Case_13_unresolved_high_elastane",
        "is_simulation": False,
        "v2": _wrap_v2(
            r13,
            material_sections=[_make_section(
                rec=r13, section_id="sec_01_shell", section_name="shell", section_role="primary_shell", contact_likelihood="possible_direct",
                materials=[_make_component(raw_token_for_decomp="Elastane", raw_label="Elastane", source_text="100% Elastane", source_field="extracted.About Me", extraction_method="regex_section_parser_v2", percentage=100)],
                unmapped_fragments=[], composition_total=100, composition_completeness="complete_100", verification_status="needs_review",
                source_field="extracted.About Me", source_text="Shell: 100% Elastane.", extraction_method="regex_section_parser_v2",
            )],
            source_field="extracted.About Me", source_fields_inspected=["extracted.About Me"], source_text=r13["material_composition_raw"],
            extraction_method="regex_section_parser_v2", catalog_eligibility="eligible", material_eligibility="quarantined_unresolved",
            eligibility_reasons=["Suspected source error: 100% elastane claimed on woven/pleated plisse fabric; quarantined."],
            stage11_ref="Stage 11 (read-only): unresolved (100% elastane on plisse blouse).",
            manual_review_decision={
                "decision": "unresolved",
                "review_stage": "stage_11_manual_review",
                "notes": "Plisse fabric labeled 100% Elastane requires upstream source verification.",
                "is_formal_verification": False,
            },
        ),
    })

    return cases


class TestMaterialSchemaV2Design(unittest.TestCase):
    schema: dict
    live_v1: dict[str, dict]
    cases: list[dict]
    by_case_id: dict[str, dict]

    @classmethod
    def setUpClass(cls) -> None:
        cls.schema = load_v2_schema()
        with CATALOG_PATH.open("r", encoding="utf-8") as f:
            cls.live_v1 = {r["product_id"]: r for r in json.load(f)}
        with WFC_RAW_PATH.open("r", encoding="utf-8") as f:
            wfc_raw = {f"wfc_{r['id']}": r for r in json.load(f)}
        cls.cases = _build_16_real_cases(cls.live_v1, wfc_raw)
        cls.by_case_id = {c["case_id"]: c for c in cls.cases}

    def test_draft_2020_12_meta_schema_and_section_role_mapping_rules(self) -> None:
        self.assertEqual(self.schema["$schema"], "https://json-schema.org/draft/2020-12/schema")
        expected_19_labels = {
            "main": "primary_shell",
            "body": "primary_shell",
            "shell": "primary_shell",
            "shell 1": "outer_panel",
            "shell 2": "outer_panel",
            "top": "outer_panel",
            "bottom": "outer_panel",
            "lining": "lining",
            "sleeve lining": "lining",
            "inner": "lining",
            "padding": "insulation",
            "insulation": "insulation",
            "coating": "coating_or_backing",
            "backing": "coating_or_backing",
            "trim": "trim_or_detail",
            "collar": "trim_or_detail",
            "cuff": "trim_or_detail",
            "upper": "footwear_part",
            "sole": "footwear_part",
        }
        for label, role in expected_19_labels.items():
            self.assertEqual(resolve_section_role(label), role, msg=label)
            self.assertIn(label, CANONICAL_SECTION_ROLE_MAP)

        self.assertEqual(len(STAGE_12_4B_2A_CONFIRMED_SECTION_ROLE_MAP), 33)
        for unknown_label in ("contrast", "pocket", "mesh", "custom_panel", "", None):
            self.assertEqual(resolve_section_role(unknown_label), "unknown", msg=repr(unknown_label))

    def test_all_16_positive_real_cases_pass_without_v1_mutation(self) -> None:
        self.assertEqual(len(self.cases), 16)
        expects_cleared_fibers = {
            "Case_06_09_multi_panel_recycled_nylon",
            "Case_14_requires_schema_support",
            "Case_07_source_over_100",
            "Case_08_duplicate_fiber",
            "Case_12_confirmed_source_error",
        }
        for entry in self.cases:
            cid = entry["case_id"]
            rec = entry["v2"]
            is_sim = entry["is_simulation"]

            report = validate_v2_record(rec, schema=self.schema, allow_simulation_fixtures=is_sim)
            self.assertTrue(report["valid"], msg=f"{cid} failed: {report}")

            if is_sim:
                # Simulation fixture MUST be rejected in default non-simulation mode
                prod_report = validate_v2_record(rec, schema=self.schema, allow_simulation_fixtures=False)
                self.assertFalse(prod_report["valid"])
                self.assertTrue(prod_report["eligibility_errors"])

            orig = self.live_v1[rec["product_id"]]
            for k in UNIFIED_SCHEMA_KEYS:
                if k == "provenance_checked_at" and is_sim:
                    continue
                if k == "material_fibers" and cid in expects_cleared_fibers:
                    self.assertEqual(rec[k], [], msg=cid)
                    continue
                self.assertEqual(rec[k], orig[k], msg=f"{cid} mutated V1 field {k}")

    def test_stage12_3_revision_negative_fixtures_rejected_with_exact_error_categories(self) -> None:
        sim_valid = copy.deepcopy(self.by_case_id["Case_11b_simulation_post_ratification"]["v2"])
        valid_unverified = copy.deepcopy(self.by_case_id["Case_01_single_100"]["v2"])
        valid_coating = copy.deepcopy(self.by_case_id["Case_10a_pu_coating"]["v2"])
        valid_multi_section = copy.deepcopy(self.by_case_id["Case_05_multi_section_lining"]["v2"])

        def _assert_rejected(name: str, doc: dict, expected_buckets: set[str], *, allow_sim: bool = True) -> None:
            rep = validate_v2_record(doc, schema=self.schema, allow_simulation_fixtures=allow_sim)
            self.assertFalse(rep["valid"], msg=f"{name} unexpectedly passed validation!")
            non_empty = {
                b
                for b in ("schema_errors", "material_consistency_errors", "eligibility_errors", "section_mapping_errors")
                if rep[b]
            }
            self.assertTrue(expected_buckets.issubset(non_empty), msg=f"{name}: expected {expected_buckets}, got {rep}")

        # NEG-01: non-fiber with non-null base_fiber
        d = copy.deepcopy(valid_unverified)
        d["material_sections"][0]["materials"][0]["material_class"] = "hide"
        d["material_sections"][0]["materials"][0]["base_fiber"] = "leather"
        _assert_rejected("NEG-01_non_fiber_base_fiber", d, {"schema_errors", "material_consistency_errors"})

        # NEG-02: verified_eligible without verification timestamp/ratification
        d = copy.deepcopy(valid_unverified)
        d["eligibility"]["material_eligibility"] = "verified_eligible"
        _assert_rejected("NEG-02_verified_without_timestamp", d, {"schema_errors", "eligibility_errors"})

        # NEG-03: complete_100 with composition_total mismatch
        d = copy.deepcopy(valid_unverified)
        d["material_sections"][0]["composition_total"] = 85
        _assert_rejected("NEG-03_complete_100_sum_mismatch", d, {"schema_errors", "material_consistency_errors"})

        # NEG-04: requires_schema_support retaining legacy material_fibers
        d = copy.deepcopy(valid_unverified)
        d["eligibility"]["material_eligibility"] = "requires_schema_support"
        _assert_rejected("NEG-04_requires_schema_with_legacy_fibers", d, {"schema_errors", "eligibility_errors"})

        # NEG-05: missing retrieved_at in material_provenance
        d = copy.deepcopy(valid_unverified)
        del d["material_provenance"]["retrieved_at"]
        _assert_rejected("NEG-05_missing_retrieved_at", d, {"schema_errors"})

        # NEG-06a (F.1a): verified_eligible with manually verified uncertain term ('Tencel', decomposition_status='uncertain')
        d = copy.deepcopy(sim_valid)
        d["material_sections"][0]["materials"][0] = _make_component(
            raw_token_for_decomp="Tencel", raw_label="Tencel", source_text="60% Tencel",
            source_field="description", extraction_method="source_raw_exact", percentage=60,
            verification_method="manual_source_cross_check", verified_at="2000-01-01T00:00:00Z",
            verification_evidence="[SIMULATION FIXTURE] Synthetic test checking manual percent verify cannot certify uncertain tencel.",
        )
        _assert_rejected("NEG-06a_verified_eligible_uncertain_tencel", d, {"schema_errors", "eligibility_errors"})

        # NEG-06b (F.1b): verified_eligible with component material_class='uncertain' (polyethylene)
        d = copy.deepcopy(sim_valid)
        d["material_sections"][0]["materials"][0] = _make_component(
            raw_token_for_decomp="polyethylene", raw_label="polyethylene", source_text="60% polyethylene",
            source_field="description", extraction_method="source_raw_exact", percentage=60,
            verification_method="manual_source_cross_check", verified_at="2000-01-01T00:00:00Z",
            verification_evidence="[SIMULATION FIXTURE] Synthetic test checking uncertain class.",
        )
        _assert_rejected("NEG-06b_verified_eligible_uncertain_class", d, {"schema_errors", "eligibility_errors"})

        # NEG-07 (F.2): verified_eligible with component decomposition_status='unsupported'
        d = copy.deepcopy(sim_valid)
        d["material_sections"][0]["materials"][0] = _make_component(
            raw_token_for_decomp="bamboo", raw_label="bamboo", source_text="60% bamboo",
            source_field="description", extraction_method="source_raw_exact", percentage=60,
            verification_method="manual_source_cross_check", verified_at="2000-01-01T00:00:00Z",
            verification_evidence="[SIMULATION FIXTURE] Synthetic test checking unsupported fiber.",
        )
        _assert_rejected("NEG-07_verified_eligible_unsupported_component", d, {"schema_errors", "eligibility_errors"})

        # NEG-08 (F.3): verified_eligible with inconsistent base_fiber ('recycled polyester' -> 'acrylic')
        d = copy.deepcopy(sim_valid)
        d["material_sections"][0]["materials"][0] = _make_component(
            raw_token_for_decomp="recycled polyester", raw_label="recycled polyester", source_text="60% recycled polyester",
            source_field="description", extraction_method="source_raw_exact", percentage=60,
            verification_method="manual_source_cross_check", verified_at="2000-01-01T00:00:00Z",
            verification_evidence="[SIMULATION FIXTURE] Synthetic test checking inconsistent base_fiber.",
        )
        d["material_sections"][0]["materials"][0]["base_fiber"] = "acrylic"
        _assert_rejected("NEG-08_verified_eligible_inconsistent_base_fiber", d, {"material_consistency_errors"})

        # NEG-09 (F.4): verified_eligible with unresolved unmapped_fragments
        d = copy.deepcopy(sim_valid)
        d["material_sections"][0]["unmapped_fragments"] = ["19% Lycra elastane"]
        _assert_rejected("NEG-09_verified_eligible_unmapped_fragments", d, {"schema_errors", "eligibility_errors"})

        # NEG-10 (F.5): verified_eligible with section having verification_status='unverifiable'
        d = copy.deepcopy(sim_valid)
        sec2 = copy.deepcopy(d["material_sections"][0])
        sec2["section_id"] = "sec_02_lining"
        sec2["section_name"] = "lining"
        sec2["section_role"] = "lining"
        sec2["verification_status"] = "unverifiable"
        sec2["provenance"]["verification_method"] = "unverified"
        sec2["provenance"]["verified_at"] = None
        sec2["provenance"]["verification_evidence"] = None
        d["material_sections"].append(sec2)
        _assert_rejected("NEG-10_verified_eligible_unverifiable_section", d, {"schema_errors", "eligibility_errors"})

        # NEG-11a (F.6a): verified_eligible with null verification_evidence
        d = copy.deepcopy(sim_valid)
        d["material_provenance"]["verification_evidence"] = None
        d["material_provenance"]["formal_verification"]["verification_evidence"] = None
        _assert_rejected("NEG-11a_verified_eligible_missing_evidence", d, {"schema_errors", "eligibility_errors"})

        # NEG-11b (F.6b): verified_eligible with placeholder 'TBD' evidence
        d = copy.deepcopy(sim_valid)
        d["material_provenance"]["verification_evidence"] = "TBD"
        d["material_provenance"]["formal_verification"]["verification_evidence"] = "TBD"
        _assert_rejected("NEG-11b_verified_eligible_placeholder_evidence", d, {"eligibility_errors"})

        # NEG-12a (F.7a): verified_eligible with empty timestamp ''
        d = copy.deepcopy(sim_valid)
        d["material_provenance"]["verified_at"] = ""
        d["material_provenance"]["formal_verification"]["verified_at"] = ""
        _assert_rejected("NEG-12a_verified_eligible_empty_timestamp", d, {"schema_errors", "material_consistency_errors", "eligibility_errors"})

        # NEG-12b (F.7b): verified_eligible with invalid calendar timestamp
        d = copy.deepcopy(sim_valid)
        d["material_provenance"]["verified_at"] = "2026-13-45T99:99:99Z"
        d["material_provenance"]["formal_verification"]["verified_at"] = "2026-13-45T99:99:99Z"
        _assert_rejected("NEG-12b_verified_eligible_invalid_calendar_timestamp", d, {"material_consistency_errors", "eligibility_errors"})

        # NEG-13 (F.8): Shell 1 and Shell 2 merged into a single section
        d = copy.deepcopy(valid_unverified)
        d["material_sections"][0]["section_name"] = "Shell 1 + Shell 2"
        d["material_sections"][0]["section_role"] = "outer_panel"
        d["material_sections"][0]["provenance"]["source_text"] = "Shell 1: 51% Recycled Polyester, Shell 2: 49% Acrylic"
        _assert_rejected("NEG-13_merged_shell_1_and_shell_2", d, {"section_mapping_errors"})

        # NEG-14 (F.9): Coating without Main classified as primary_shell
        d = copy.deepcopy(valid_coating)
        d["material_sections"][0]["section_role"] = "primary_shell"
        _assert_rejected("NEG-14_coating_as_primary_shell", d, {"section_mapping_errors"})

        # NEG-15 (F.10): Cross-section compositions summed into a single section total (200%)
        d = copy.deepcopy(valid_multi_section)
        d["material_sections"][0]["composition_total"] = 200
        _assert_rejected("NEG-15_cross_section_summed_total", d, {"schema_errors", "material_consistency_errors", "section_mapping_errors"})

        # NEG-16: Simulation fixture blocked in production mode (allow_simulation_fixtures=False)
        _assert_rejected("NEG-16_simulation_blocked_in_production", sim_valid, {"eligibility_errors"}, allow_sim=False)

        # NEG-17: Stage 11 confirmed_valid manual_review_decision without formal ratification claiming verified_eligible
        d = copy.deepcopy(self.by_case_id["Case_11a_stage11_confirmed_valid_unratified"]["v2"])
        d["eligibility"]["material_eligibility"] = "verified_eligible"
        _assert_rejected("NEG-17_unratified_stage11_review_as_verified", d, {"schema_errors", "eligibility_errors"})


class TestMaterialV2Parser(unittest.TestCase):
    schema: dict
    live_v1: dict[str, dict]
    wfc_filtered: dict[str, dict]
    stage11_lookup: dict[str, dict]

    @classmethod
    def setUpClass(cls) -> None:
        cls.schema = load_v2_schema()
        with CATALOG_PATH.open("r", encoding="utf-8") as f:
            cls.live_v1 = {r["product_id"]: r for r in json.load(f)}
        with WFC_FILTERED_PATH.open("r", encoding="utf-8") as f:
            cls.wfc_filtered = {f"wfc_{r['id']}": r for r in json.load(f)}
        with REVIEW_QUEUE_PATH.open("r", encoding="utf-8") as f:
            cls.stage11_lookup = _build_stage11_lookup(json.load(f))

    def _parse(self, pid: str) -> dict:
        rec = build_v2_record(
            self.live_v1[pid],
            wfc_raw_item=self.wfc_filtered.get(pid),
            stage11_meta=self.stage11_lookup.get(pid),
        )
        rep = validate_v2_record(rec, schema=self.schema, allow_simulation_fixtures=False)
        self.assertTrue(rep["valid"], msg=f"{pid} failed V2 validation: {rep}")
        return rec

    def test_parser_asos_and_wfc_key_patterns(self) -> None:
        # 1. Single section with modifier
        r1 = self._parse("asos_115600674")
        self.assertEqual(r1["eligibility"]["material_eligibility"], "valid_unverified")
        self.assertEqual(r1["material_sections"][0]["materials"][0]["base_fiber"], "polyester")
        self.assertEqual(r1["material_sections"][0]["materials"][0]["sourcing_modifier"], "recycled")

        # 2. Multi-section with lining & waxed cotton
        r_coat = self._parse("asos_120643060")
        self.assertEqual(len(r_coat["material_sections"]), 4)
        self.assertEqual(r_coat["eligibility"]["material_eligibility"], "valid_unverified")
        main_sec = next(s for s in r_coat["material_sections"] if s["section_name"] == "main")
        self.assertEqual(main_sec["materials"][0]["treatment_modifier"], "waxed")
        self.assertEqual(main_sec["materials"][0]["base_fiber"], "cotton")

        # 3. Period-separated ASOS headers without colon (.Mesh / .Embroidery / . Lace)
        r_dot1 = self._parse("asos_106888376")
        self.assertEqual([s["section_name"] for s in r_dot1["material_sections"]], ["main", "mesh"])
        self.assertEqual(r_dot1["eligibility"]["material_eligibility"], "valid_unverified")
        r_dot2 = self._parse("asos_115887495")
        self.assertEqual([s["section_name"] for s in r_dot2["material_sections"]], ["main", "embroidery", "lace"])

        # 4. Separate Shell 1 / Shell 2 panels clear legacy material_fibers
        r_sh = self._parse("asos_117692374")
        self.assertEqual([s["section_name"] for s in r_sh["material_sections"]], ["backing", "shell 1", "shell 2"])
        self.assertEqual(r_sh["material_fibers"], [])

        # 5. Coating without Main stays coating_or_backing
        r_pu_ok = self._parse("asos_105737825")
        self.assertEqual(r_pu_ok["material_sections"][0]["section_role"], "coating_or_backing")
        self.assertEqual(r_pu_ok["eligibility"]["material_eligibility"], "valid_unverified")

        # 6. Ambiguous plain-woven Polyurethane downgraded to uncertain & quarantined
        r_pu_bad = self._parse("asos_116769311")
        self.assertEqual(r_pu_bad["material_sections"][0]["materials"][0]["material_class"], "uncertain")
        self.assertEqual(r_pu_bad["eligibility"]["material_eligibility"], "quarantined_unresolved")

        # 7. Partial + unmapped fragments, placeholder TBC, missing material
        r_part = self._parse("asos_121184336")
        self.assertEqual(r_part["material_sections"][0]["unmapped_fragments"], ["19% Lycra elastane"])
        self.assertEqual(r_part["eligibility"]["material_eligibility"], "insufficient_material_data")
        r_tbc = self._parse("asos_2043096")
        self.assertEqual(r_tbc["material_sections"][0]["composition_completeness"], "missing_or_unparseable")
        r_miss = self._parse("asos_103393646")
        self.assertEqual(r_miss["material_sections"], [])
        self.assertEqual(r_miss["eligibility"]["material_eligibility"], "insufficient_material_data")

        # 8. WFC truncated '100% Premium' recovered cleanly from supplier_description
        r_prem = self._parse("wfc_7820088934539")
        self.assertEqual(r_prem["material_sections"][0]["materials"][0]["canonical_material"], "cotton")
        self.assertEqual(r_prem["eligibility"]["material_eligibility"], "valid_unverified")

        # 9. WFC multi-panel + recycled nylon + cleared legacy fibers (Stage 12.5A: decomposed to base_fiber='nylon', section unverified_extracted; Stage 11 flag keeps product quarantined_unresolved)
        r_mp = self._parse("wfc_7821994492043")
        self.assertEqual([s["section_name"] for s in r_mp["material_sections"]], ["top", "bottom", "lining"])
        self.assertEqual(r_mp["material_fibers"], [])
        self.assertEqual(r_mp["material_sections"][0]["materials"][0]["canonical_material"], "recycled nylon")
        self.assertEqual(r_mp["material_sections"][0]["materials"][0]["base_fiber"], "nylon")
        self.assertEqual(r_mp["material_sections"][0]["materials"][0]["sourcing_modifier"], "recycled")
        self.assertEqual(r_mp["material_sections"][0]["materials"][0]["decomposition_status"], "decomposed")
        self.assertEqual(r_mp["material_sections"][0]["verification_status"], "unverified_extracted")
        self.assertEqual(r_mp["eligibility"]["material_eligibility"], "quarantined_unresolved")

        # 10. Source >100%, duplicate fiber, qualitative, Stage 11 unratified, color-variant split
        self.assertEqual(self._parse("wfc_10338384707723")["eligibility"]["material_eligibility"], "source_error_blocked")
        self.assertEqual(self._parse("wfc_8166986350731")["eligibility"]["material_eligibility"], "source_error_blocked")
        self.assertEqual(self._parse("wfc_8166982516875")["material_sections"][0]["composition_completeness"], "qualitative_only")
        r_s11 = self._parse("wfc_7820169871499")
        self.assertEqual(r_s11["material_provenance"]["manual_review_decision"]["decision"], "confirmed_valid")
        self.assertEqual(r_s11["material_provenance"]["formal_verification"]["status"], "not_ratified")
        self.assertIsNone(r_s11["material_provenance"]["verified_at"])
        self.assertEqual(r_s11["eligibility"]["material_eligibility"], "quarantined_unresolved")
        r_color = self._parse("wfc_8041099362443")
        self.assertEqual(r_color["eligibility"]["material_eligibility"], "requires_schema_support")
        self.assertEqual(r_color["material_fibers"], [])

    def test_stage12_4b_2a_confirmed_33_mappings_and_invariants(self) -> None:
        # 1. Exact 33 confirmed mappings and normalized variants
        expected_33 = {
            "wadding": "insulation",
            "filling": "insulation",
            "body lining": "lining",
            "lining 1": "lining",
            "lining 2": "lining",
            "cup liner": "lining",
            "gusset liner": "lining",
            "hood lining": "lining",
            "self": "primary_shell",
            "rib": "trim_or_detail",
            "embroidery thread": "trim_or_detail",
            "embroidery": "trim_or_detail",
            "elastic": "trim_or_detail",
            "trim 1": "trim_or_detail",
            "trim 2": "trim_or_detail",
            "belt": "trim_or_detail",
            "frill": "trim_or_detail",
            "ribbon": "trim_or_detail",
            "contrast elements": "trim_or_detail",
            "drawstring": "trim_or_detail",
            "strap": "trim_or_detail",
            "straps": "trim_or_detail",
            "waistband": "trim_or_detail",
            "main 2": "outer_panel",
            "main 3": "outer_panel",
            "shell 3": "outer_panel",
            "sleeve": "outer_panel",
            "sleeves": "outer_panel",
            "bodice": "outer_panel",
            "skirt": "outer_panel",
            "lower part": "outer_panel",
            "upper part": "outer_panel",
            "hood": "outer_panel",
        }
        self.assertEqual(len(expected_33), 33)
        self.assertEqual(STAGE_12_4B_2A_CONFIRMED_SECTION_ROLE_MAP, expected_33)
        self.assertEqual(
            set(CANONICAL_SECTION_ROLE_MAP.keys()),
            set(BASE_CANONICAL_SECTION_ROLE_MAP.keys()) | set(STAGE_12_4B_2A_CONFIRMED_SECTION_ROLE_MAP.keys()),
        )
        for label, role in expected_33.items():
            self.assertEqual(resolve_section_role(label), role, msg=label)
        for variant, role in (
            ("Body Lining", "lining"),
            ("body_lining", "lining"),
            ("Body-Lining", "lining"),
            ("Main 2", "outer_panel"),
            ("Shell 3", "outer_panel"),
            ("SELF", "primary_shell"),
        ):
            self.assertEqual(resolve_section_role(variant), role, msg=variant)

        # 2 & 3. Context-Dependent (22) and Unresolved (8) labels remain 'unknown'
        context_dependent_22 = (
            "fabric", "base fabric", "contrast", "outer", "mesh", "faux fur", "back",
            "fabric 1", "fabric 2", "fabric 3", "lace", "face", "pile", "pocket",
            "facing", "feather", "flock", "flocking", "slip", "gusset", "inside", "outside",
        )
        unresolved_8 = (
            "fabric 1 & 2", "insert", "cup", "other materials", "lining body", "bag", "band", "pad",
        )
        for non_static in (*context_dependent_22, *unresolved_8, "custom_panel", "", None):
            self.assertEqual(resolve_section_role(non_static), "unknown", msg=repr(non_static))

        # 4. body lining resolves to lining, while unmapped 'lining body' remains unknown in map (asos_109668348 now extracts 'body')
        r_bl = self._parse("asos_111304700")
        bl_sec = next(s for s in r_bl["material_sections"] if s["section_name"] == "body lining")
        self.assertEqual(bl_sec["section_role"], "lining")
        r_lb = self._parse("asos_109668348")
        self.assertEqual([s["section_name"] for s in r_lb["material_sections"]], ["body"])
        self.assertEqual(r_lb["material_sections"][0]["section_role"], "primary_shell")

        # 5. main 2, main 3, and shell 3 map to outer_panel, NOT primary_shell
        r_m23 = self._parse("asos_112859075")
        m23_roles = {s["section_name"]: s["section_role"] for s in r_m23["material_sections"]}
        self.assertEqual(m23_roles["main"], "primary_shell")
        self.assertEqual(m23_roles["main 2"], "outer_panel")
        self.assertEqual(m23_roles["main 3"], "outer_panel")
        r_s3 = self._parse("asos_108409527")
        s3_roles = {s["section_name"]: s["section_role"] for s in r_s3["material_sections"]}
        self.assertEqual(s3_roles["shell 3"], "outer_panel")
        self.assertEqual(s3_roles["wadding"], "insulation")

        # 6. Role mapping does NOT automatically alter contact_likelihood (direct or sibling-indirect)
        contact_checks = (
            ("asos_102669870", "wadding", "insulation", "unknown"),
            ("asos_115116422", "body lining", "lining", "unknown"),
            ("asos_108358473", "hood lining", "lining", "unknown"),
            ("asos_104798562", "rib", "trim_or_detail", "unknown"),
            ("wfc_7820056952971", "self", "primary_shell", "unknown"),
            ("asos_119519074", "bodice", "outer_panel", "unknown"),
            ("asos_119519074", "skirt", "outer_panel", "unknown"),
            ("asos_108409527", "shell 3", "outer_panel", "unknown"),
        )
        for pid, sec_name, exp_role, exp_contact in contact_checks:
            parsed = self._parse(pid)
            sec = next(s for s in parsed["material_sections"] if s["section_name"] == sec_name)
            self.assertEqual(sec["section_role"], exp_role, msg=f"{pid}:{sec_name}")
            self.assertEqual(sec["contact_likelihood"], exp_contact, msg=f"{pid}:{sec_name}")

        # Sibling sections also retain their pre-12.4B.2A contact_likelihood when a confirmed lining is added
        r_bl_outer = self._parse("asos_115116422")
        self.assertEqual(
            next(s for s in r_bl_outer["material_sections"] if s["section_name"] == "main")["contact_likelihood"],
            "possible_direct",
        )
        r_hl_bottom = self._parse("asos_108358473")
        self.assertEqual(
            next(s for s in r_hl_bottom["material_sections"] if s["section_name"] == "main")["contact_likelihood"],
            "likely_direct",
        )

    def test_stage12_4b_2b_context_aware_resolver_rules_and_invariants(self) -> None:
        def _role_of(pid: str, sec_name: str) -> tuple[dict, dict, str]:
            rec = self._parse(pid)
            sec = next(s for s in rec["material_sections"] if s["section_name"] == sec_name)
            return rec, sec, sec["section_role"]

        # 1. fabric: primary_shell vs coating_or_backing vs unknown (conflict / duplicate)
        for pid in ("asos_102008767", "asos_102819291", "asos_111784789"):
            _, sec, role = _role_of(pid, "fabric")
            self.assertEqual(role, "primary_shell", msg=pid)
            self.assertEqual(sec["contact_likelihood"], "unknown", msg=pid)
        for pid in ("asos_106194762", "asos_117347878"):
            _, sec, role = _role_of(pid, "fabric")
            self.assertEqual(role, "coating_or_backing", msg=pid)
            self.assertEqual(sec["contact_likelihood"], "unknown", msg=pid)
        for pid in ("asos_119503492", "asos_117591661"):
            self.assertEqual(_role_of(pid, "fabric")[2], "unknown", msg=pid)
        r_dup_fab = self._parse("asos_116426666")
        self.assertEqual([s["section_role"] for s in r_dup_fab["material_sections"]], ["unknown", "unknown"])
        # Negative synthetic: fabric + coating without PU / faux-leather context -> unknown
        syn_fab = {"section_name": "fabric", "materials": [{"canonical_material": "cotton"}], "provenance": {"source_text": "Fabric: 100% Cotton"}}
        syn_coat_nonpu = {"section_name": "coating", "materials": [{"canonical_material": "acrylic"}], "provenance": {"source_text": "Finish: 100% Acrylic"}}
        self.assertEqual(
            resolve_section_role_in_context(syn_fab, [syn_fab, syn_coat_nonpu], product_name="Cotton shirt", material_composition_raw=""),
            "unknown",
        )

        # 2. base fabric: coating_or_backing vs primary_shell vs unknown
        for pid in ("asos_103396496", "asos_116083376", "asos_118939565"):
            _, sec, role = _role_of(pid, "base fabric")
            self.assertEqual(role, "coating_or_backing", msg=pid)
            self.assertEqual(sec["contact_likelihood"], "unknown", msg=pid)
        for pid in ("asos_108558648", "asos_122188345"):
            _, sec, role = _role_of(pid, "base fabric")
            self.assertEqual(role, "primary_shell", msg=pid)
            self.assertEqual(sec["contact_likelihood"], "unknown", msg=pid)
        for pid in ("asos_119926416", "asos_120634185"):
            self.assertEqual(_role_of(pid, "base fabric")[2], "unknown", msg=pid)
        syn_bf = {"section_name": "base fabric", "materials": [{"canonical_material": "polyester"}], "provenance": {"source_text": "Base Fabric: 100% Polyester"}}
        self.assertEqual(resolve_section_role_in_context(syn_bf, [syn_bf, copy.deepcopy(syn_bf)]), "unknown")

        # 3. outer: primary_shell when no competing primary/fabric/coating vs unknown on conflict
        for pid in ("asos_109871743", "asos_109444088", "wfc_7830690562187"):
            _, sec, role = _role_of(pid, "outer")
            self.assertEqual(role, "primary_shell", msg=pid)
            self.assertEqual(sec["contact_likelihood"], "unknown", msg=pid)
        for pid in ("asos_114939530", "asos_118198390", "asos_120878679", "asos_120363917"):
            self.assertEqual(_role_of(pid, "outer")[2], "unknown", msg=pid)

        # 4. faux fur: primary_shell vs trim_or_detail (strictly explicit trim) vs unknown
        _, sec_ff_p, role_ff_p = _role_of("asos_103396494", "faux fur")
        self.assertEqual(role_ff_p, "primary_shell")
        self.assertEqual(sec_ff_p["contact_likelihood"], "unknown")
        for pid in ("asos_105681939", "asos_107658760"):
            _, sec_ff_t, role_ff_t = _role_of(pid, "faux fur")
            self.assertEqual(role_ff_t, "trim_or_detail", msg=pid)
            self.assertEqual(sec_ff_t["contact_likelihood"], "unknown", msg=pid)
        for pid in ("asos_103396497", "asos_103396496"):
            self.assertEqual(_role_of(pid, "faux fur")[2], "unknown", msg=pid)

        # 5. feather: polyester faux feather trim vs down/insulation/ambiguous -> unknown
        _, sec_fe, role_fe = _role_of("asos_119562078", "feather")
        self.assertEqual(role_fe, "trim_or_detail")
        self.assertEqual(sec_fe["contact_likelihood"], "unknown")
        syn_main = {"section_name": "main", "materials": [{"canonical_material": "polyester"}], "provenance": {"source_text": "Main: 100% Polyester"}}
        syn_fe_down = {"section_name": "feather", "materials": [{"canonical_material": "down"}], "provenance": {"source_text": "Feather: 100% Down"}}
        self.assertEqual(
            resolve_section_role_in_context(syn_fe_down, [syn_main, syn_fe_down], product_name="Puffer jacket"),
            "unknown",
        )
        syn_fe_poly = {"section_name": "feather", "materials": [{"canonical_material": "polyester"}], "provenance": {"source_text": "Feather: 100% Polyester"}}
        self.assertEqual(
            resolve_section_role_in_context(syn_fe_poly, [syn_fe_poly], product_name="Faux feather trim dress"),
            "unknown",
        )

        # 6. back: coating_or_backing when bonded/TPU/PU vs unknown for garment back panel / reversible
        for pid in ("asos_108288486", "asos_101926018", "asos_102903986"):
            _, sec, role = _role_of(pid, "back")
            self.assertEqual(role, "coating_or_backing", msg=pid)
            self.assertEqual(sec["contact_likelihood"], "unknown", msg=pid)
        for pid in ("asos_121190091", "asos_123500274"):
            self.assertEqual(_role_of(pid, "back")[2], "unknown", msg=pid)

        # 7. face: coating_or_backing when PU+backing vs unknown for textile face / conflict
        _, sec_fa, role_fa = _role_of("asos_115119671", "face")
        self.assertEqual(role_fa, "coating_or_backing")
        self.assertEqual(sec_fa["contact_likelihood"], "unknown")
        for pid in ("asos_109534744", "asos_111036831"):
            self.assertEqual(_role_of(pid, "face")[2], "unknown", msg=pid)

        # 8. facing: coating_or_backing on PU+base fabric vs unknown for non-PU sewing facing
        _, sec_fc, role_fc = _role_of("asos_117727315", "facing")
        self.assertEqual(role_fc, "coating_or_backing")
        self.assertEqual(sec_fc["contact_likelihood"], "unknown")
        syn_fc_cot = {"section_name": "facing", "materials": [{"canonical_material": "cotton"}], "provenance": {"source_text": "Facing: 100% Cotton"}}
        self.assertEqual(
            resolve_section_role_in_context(syn_fc_cot, [syn_main, syn_fc_cot], product_name="Cotton coat"),
            "unknown",
        )

        # 9. fabric 1: primary_shell when alone or w/ lining only vs unknown w/ fabric 2 or primary
        for pid in ("asos_116731115", "asos_103769593"):
            _, sec, role = _role_of(pid, "fabric 1")
            self.assertEqual(role, "primary_shell", msg=pid)
            self.assertEqual(sec["contact_likelihood"], "unknown", msg=pid)
        for pid in ("asos_104679832", "asos_116024866"):
            self.assertEqual(_role_of(pid, "fabric 1")[2], "unknown", msg=pid)

        # 10. lace: primary_shell when sole shell + lining/trim & lace title vs unknown w/ main/mesh/base fabric
        for pid in ("asos_111621508", "asos_116603568"):
            _, sec, role = _role_of(pid, "lace")
            self.assertEqual(role, "primary_shell", msg=pid)
            self.assertEqual(sec["contact_likelihood"], "unknown", msg=pid)
        for pid in ("asos_114781081", "asos_120632429", "asos_120634185"):
            self.assertEqual(_role_of(pid, "lace")[2], "unknown", msg=pid)

        # 11. All 12 rejected context-dependent labels stay 'unknown' in real records
        for pid, lbl in (
            ("asos_103268577", "contrast"),
            ("wfc_7820056952971", "contrast"),
            ("asos_102104253", "mesh"),
            ("asos_104363606", "fabric 2"),
            ("asos_117817441", "fabric 3"),
            ("asos_115087287", "pile"),
            ("asos_114264167", "pocket"),
            ("asos_121332724", "flock"),
            ("asos_118738482", "flocking"),
            ("asos_115977085", "slip"),
            ("asos_118941505", "gusset"),
            ("wfc_7830698459275", "inside"),
            ("wfc_7830698459275", "outside"),
        ):
            self.assertEqual(_role_of(pid, lbl)[2], "unknown", msg=f"{pid}:{lbl}")

        # 12. Order-independence check
        for pid, lbl in (
            ("asos_106194762", "fabric"),
            ("asos_103396496", "base fabric"),
            ("asos_109444088", "outer"),
            ("asos_105681939", "faux fur"),
            ("asos_119562078", "feather"),
            ("asos_101926018", "back"),
            ("asos_115119671", "face"),
            ("asos_117727315", "facing"),
            ("asos_103769593", "fabric 1"),
            ("asos_116603568", "lace"),
        ):
            rec = self._parse(pid)
            secs = rec["material_sections"]
            target = next(s for s in secs if s["section_name"] == lbl)
            rev_role = resolve_section_role_in_context(
                target,
                list(reversed(secs)),
                product_name=rec["product_name"],
                material_composition_raw=rec.get("material_composition_raw") or "",
            )
            self.assertEqual(rev_role, target["section_role"], msg=f"order:{pid}:{lbl}")

        # 13. Validator rejects contextually resolved section downgraded to 'unknown'
        bad = copy.deepcopy(self._parse("asos_106194762"))
        for s in bad["material_sections"]:
            if s["section_name"] == "fabric":
                s["section_role"] = "unknown"
        rep = validate_v2_record(bad, schema=self.schema, allow_simulation_fixtures=False)
        self.assertFalse(rep["valid"])
        self.assertTrue(rep["section_mapping_errors"])

    def test_stage12_4b_3_microfix_lining_prose_before_body_header(self) -> None:
        # 1. Positive regression tests for both ASOS products previously mis-parsed as 'lining body'
        r1 = self._parse("asos_109668348")
        self.assertEqual(len(r1["material_sections"]), 1)
        s1 = r1["material_sections"][0]
        self.assertEqual(s1["section_id"], "sec_01_body")
        self.assertEqual(s1["section_name"], "body")
        self.assertEqual(s1["section_role"], "primary_shell")
        self.assertEqual(s1["provenance"]["source_text"], "Body: 100% Cotton")
        self.assertEqual([(m["canonical_material"], m["percentage"]) for m in s1["materials"]], [("cotton", 100)])

        r2 = self._parse("asos_113116949")
        self.assertEqual(len(r2["material_sections"]), 1)
        s2 = r2["material_sections"][0]
        self.assertEqual(s2["section_id"], "sec_01_body")
        self.assertEqual(s2["section_name"], "body")
        self.assertEqual(s2["section_role"], "primary_shell")
        self.assertEqual(s2["provenance"]["source_text"], "Body: 100% Polyester")
        self.assertEqual([(m["canonical_material"], m["percentage"]) for m in s2["materials"]], [("polyester", 100)])

        # 2. Valid compound header 'Body Lining:' remains intact
        r_bl = self._parse("asos_111304700")
        bl_sec = next(s for s in r_bl["material_sections"] if s["section_name"] == "body lining")
        self.assertEqual(bl_sec["section_role"], "lining")

        # 3. Negative tests: prose words containing 'lining' must not form headers or bleed into Body:/Main:
        for raw_text, expected in (
            ("Smooth woven fabricFaux-fur lining Body: 100% Cotton.", [("body", "Body: 100% Cotton")]),
            ("Full, opaque lining Body: 100% Polyester.", [("body", "Body: 100% Polyester")]),
            ("Soft satin lining Main: 100% Viscose.", [("main", "Main: 100% Viscose")]),
            ("Faux-fur lining. Satin-style fabric.", []),
        ):
            secs, _, _ = _extract_asos_raw_sections({"material_composition_raw": raw_text})
            self.assertEqual(secs, expected, msg=raw_text)

        self.assertEqual(resolve_section_role("lining body"), "unknown")
        self.assertEqual(
            resolve_section_role_in_context(
                {"section_name": "lining body", "materials": []},
                [{"section_name": "lining body", "materials": []}],
            ),
            "unknown",
        )

    def test_stage12_5a_nylon_rayon_recycled_nylon_non_collision_and_invariants(self) -> None:
        # 1. Live non-collision: nylon + polyamide stay separate in the same section summing to 100%
        for pid, expected_pairs in (
            ("asos_115703776", [("viscose", 61), ("nylon", 20), ("polyamide", 19)]),
            ("asos_118488462", [("nylon", 50), ("polyamide", 50)]),
        ):
            rec = self._parse(pid)
            self.assertEqual(len(rec["material_sections"]), 1, msg=pid)
            sec = rec["material_sections"][0]
            mats = sec["materials"]
            self.assertEqual([(m["canonical_material"], m["percentage"]) for m in mats], expected_pairs, msg=pid)
            self.assertEqual(sec["composition_completeness"], "complete_100", msg=pid)
            for m in mats:
                self.assertEqual(m["base_fiber"], m["canonical_material"], msg=pid)
                self.assertEqual(m["taxonomy_status"], "canonical", msg=pid)
                self.assertEqual(m["decomposition_status"], "exact_base", msg=pid)

        # Scan all live ASOS records mentioning both nylon and polyamide to confirm zero collisions
        nylon_polyamide_sections = 0
        for pid, rec_v1 in self.live_v1.items():
            raw = (rec_v1.get("material_composition_raw") or "").lower()
            if "nylon" in raw and "polyamide" in raw:
                v2_rec = self._parse(pid)
                for sec in v2_rec["material_sections"]:
                    by_canon = {m["canonical_material"]: m for m in sec["materials"]}
                    if "nylon" in by_canon and "polyamide" in by_canon:
                        nylon_polyamide_sections += 1
                        self.assertEqual(by_canon["nylon"]["base_fiber"], "nylon")
                        self.assertEqual(by_canon["polyamide"]["base_fiber"], "polyamide")
                        self.assertEqual(len({m["canonical_material"] for m in sec["materials"]}), len(sec["materials"]))
        self.assertEqual(nylon_polyamide_sections, 20)

        # 2. Live non-collision: rayon + viscose stay separate in the same section
        r_rv_asos = self._parse("asos_115379061")
        self.assertEqual(
            [(m["canonical_material"], m["percentage"]) for m in r_rv_asos["material_sections"][0]["materials"]],
            [("rayon", 55), ("viscose", 45)],
        )
        r_rv_wfc = self._parse("wfc_7831301456011")
        wfc_sec0 = r_rv_wfc["material_sections"][0]
        wfc_canon = {m["canonical_material"]: m for m in wfc_sec0["materials"]}
        self.assertIn("rayon", wfc_canon)
        self.assertIn("viscose", wfc_canon)
        self.assertEqual(wfc_canon["rayon"]["base_fiber"], "rayon")
        self.assertEqual(wfc_canon["viscose"]["base_fiber"], "viscose")

        # 3. Remaining 8 uncertain / undecomposed groups stay quarantined without forced reclassification
        r_tencel = self._parse("wfc_7820957221003")
        self.assertEqual(r_tencel["material_sections"][0]["materials"][0]["canonical_material"], "tencel")
        self.assertEqual(r_tencel["material_sections"][0]["materials"][0]["taxonomy_status"], "uncertain_review")
        self.assertEqual(r_tencel["material_sections"][0]["materials"][0]["decomposition_status"], "uncertain")
        self.assertIsNone(r_tencel["material_sections"][0]["materials"][0]["base_fiber"])
        self.assertEqual(r_tencel["eligibility"]["material_eligibility"], "quarantined_unresolved")

        for pid, expected_canon, expected_class in (
            ("asos_121378905", "polyethylene", "uncertain"),
            ("asos_108411113", "polyethersulfone", "uncertain"),
        ):
            rec = self._parse(pid)
            by_canon = {
                m["canonical_material"]: m
                for sec in rec["material_sections"]
                for m in sec["materials"]
            }
            self.assertIn(expected_canon, by_canon, msg=pid)
            self.assertEqual(by_canon[expected_canon]["material_class"], expected_class, msg=pid)
            self.assertEqual(by_canon[expected_canon]["decomposition_status"], "uncertain", msg=pid)
            self.assertIsNone(by_canon[expected_canon]["base_fiber"], msg=pid)
            self.assertEqual(rec["eligibility"]["material_eligibility"], "quarantined_unresolved", msg=pid)

        for term, exp_class, exp_tax in (
            ("tencel", "fiber", "uncertain_review"),
            ("thermoplastic polyurethane", "uncertain", "uncertain_review"),
            ("fleece", "fabric_or_construction", "uncertain_review"),
            ("other fibres", "other_material", "uncertain_review"),
            ("other materials", "other_material", "uncertain_review"),
            ("polyethylene", "uncertain", "canonical"),
            ("polyethersulfone", "uncertain", "canonical"),
        ):
            dec = decompose_canonical_fiber(term)
            self.assertEqual(dec["material_class"], exp_class, msg=term)
            self.assertEqual(dec["taxonomy_status"], exp_tax, msg=term)
            self.assertEqual(dec["decomposition_status"], "uncertain", msg=term)
            self.assertIsNone(dec["base_fiber"], msg=term)

    def test_stage12_5b_tencel_trademark_and_pu_context_resolution(self) -> None:
        # 1. Part A positive: explicit '100% TENCEL™ Lyocell' extracts to lyocell while keeping ™ intact in provenance
        for pid in ("wfc_7820932120715", "wfc_7820933169291"):
            rec = self._parse(pid)
            self.assertEqual(len(rec["material_sections"]), 1, msg=pid)
            sec = rec["material_sections"][0]
            self.assertEqual(len(sec["materials"]), 1, msg=pid)
            comp = sec["materials"][0]
            self.assertEqual(comp["canonical_material"], "lyocell", msg=pid)
            self.assertEqual(comp["base_fiber"], "lyocell", msg=pid)
            self.assertEqual(comp["percentage"], 100, msg=pid)
            self.assertEqual(comp["taxonomy_status"], "mapped_alias", msg=pid)
            self.assertEqual(comp["decomposition_status"], "exact_base", msg=pid)
            self.assertEqual(comp["source_text"], "100% TENCEL™ Lyocell", msg=pid)
            self.assertEqual(comp["provenance"]["raw_label"], "TENCEL™ Lyocell", msg=pid)
            self.assertEqual(sec["provenance"]["source_text"], "100% TENCEL™ Lyocell", msg=pid)
            self.assertEqual(sec["verification_status"], "unverified_extracted", msg=pid)
            self.assertEqual(rec["eligibility"]["material_eligibility"], "valid_unverified", msg=pid)

        # 2. Part A negative: bare TENCEL™ / Tencel™ / plain Tencel remain uncertain without guessing lyocell
        for pid, expected_label in (
            ("wfc_7820957221003", "TENCEL™"),
            ("wfc_7830708191371", "Tencel™"),
            ("asos_121394100", "Tencel"),
        ):
            rec = self._parse(pid)
            sec = rec["material_sections"][0]
            comp = sec["materials"][0]
            self.assertEqual(comp["canonical_material"], "tencel", msg=pid)
            self.assertIsNone(comp["base_fiber"], msg=pid)
            self.assertEqual(comp["taxonomy_status"], "uncertain_review", msg=pid)
            self.assertEqual(comp["decomposition_status"], "uncertain", msg=pid)
            self.assertEqual(comp["source_text"], f"100% {expected_label}", msg=pid)
            self.assertEqual(comp["provenance"]["raw_label"], expected_label, msg=pid)
            self.assertEqual(sec["verification_status"], "needs_review", msg=pid)
            self.assertEqual(rec["eligibility"]["material_eligibility"], "quarantined_unresolved", msg=pid)

        # 3. Part B positive: PU inside section_role == 'coating_or_backing' resolves to synthetic_material / confirmed
        for pid in ("asos_124544060", "asos_124213804"):
            rec = self._parse(pid)
            face_secs = [s for s in rec["material_sections"] if s["section_name"] == "face"]
            self.assertEqual(len(face_secs), 1, msg=pid)
            face = face_secs[0]
            self.assertEqual(face["section_role"], "coating_or_backing", msg=pid)
            comp = face["materials"][0]
            self.assertEqual(comp["canonical_material"], "polyurethane", msg=pid)
            self.assertEqual(comp["material_class"], "synthetic_material", msg=pid)
            self.assertEqual(comp["decomposition_status"], "non_fiber", msg=pid)
            self.assertIsNone(comp["base_fiber"], msg=pid)
            self.assertEqual(comp["provenance"]["class_resolution"], "product_context_confirmed", msg=pid)
            self.assertEqual(face["verification_status"], "unverified_extracted", msg=pid)
            self.assertEqual(rec["eligibility"]["material_eligibility"], "valid_unverified", msg=pid)

        # 4. Part B negative: woven/knit PU outside coating_or_backing remains downgraded as uncertain
        for pid in (
            "asos_116769311",
            "asos_115963533",
            "asos_121661837",
            "asos_125825152",
            "asos_117769912",
        ):
            rec = self._parse(pid)
            pu_comps = [
                (s, m)
                for s in rec["material_sections"]
                for m in s["materials"]
                if m["canonical_material"] == "polyurethane"
            ]
            self.assertTrue(pu_comps, msg=pid)
            for sec, comp in pu_comps:
                self.assertNotEqual(sec["section_role"], "coating_or_backing", msg=pid)
                self.assertEqual(comp["material_class"], "uncertain", msg=pid)
                self.assertEqual(comp["decomposition_status"], "uncertain", msg=pid)
                self.assertEqual(comp["provenance"]["class_resolution"], "product_context_downgrade", msg=pid)
                self.assertEqual(sec["verification_status"], "needs_review", msg=pid)
            self.assertEqual(rec["eligibility"]["material_eligibility"], "quarantined_unresolved", msg=pid)

        # Direct _resolve_pu_context unit guard + unchanged global polymers
        pu_dec = decompose_canonical_fiber("polyurethane")
        confirmed = _resolve_pu_context(
            canonical_material="polyurethane",
            section_name="face",
            section_role="coating_or_backing",
            raw_material_text="Ribbed jersey: soft and stretchyBack: 92% Polyester, 8% Elastane, Face: 100% Polyurethane.",
            product_title="Top",
            dec=pu_dec,
        )
        self.assertEqual(confirmed[:4], ("synthetic_material", "non_fiber", None, "product_context_confirmed"))
        downgraded = _resolve_pu_context(
            canonical_material="polyurethane",
            section_name="main",
            section_role="primary_shell",
            raw_material_text="Plain-woven fabricMain: 100% Polyurethane.",
            product_title="Top",
            dec=pu_dec,
        )
        self.assertEqual(downgraded[:4], ("uncertain", "uncertain", None, "product_context_downgrade"))

    def test_generated_v2_dataset_integrity_when_present(self) -> None:
        if not V2_OUTPUT_PATH.exists():
            self.skipTest(f"{V2_OUTPUT_PATH} not generated yet")
        with V2_OUTPUT_PATH.open("r", encoding="utf-8") as f:
            v2_records = json.load(f)
        self.assertEqual(len(v2_records), len(self.live_v1))
        self.assertEqual({r["product_id"] for r in v2_records}, set(self.live_v1.keys()))
        
        elig_counts: dict[str, int] = {}
        for rec in v2_records:
            self.assertEqual(rec["schema_version"], "unified_catalog_v2")
            self.assertNotEqual(rec["eligibility"]["material_eligibility"], "verified_eligible")
            self.assertEqual(rec["material_provenance"]["formal_verification"]["status"], "not_ratified")
            self.assertIsNone(rec["material_provenance"]["verified_at"])
            
            elig = rec["eligibility"]["material_eligibility"]
            elig_counts[elig] = elig_counts.get(elig, 0) + 1
            
            # Stage 12.7 invariant: valid_unverified must never leak uncertain materials
            if elig == "valid_unverified":
                for sec in rec["material_sections"]:
                    self.assertEqual(sec["verification_status"], "unverified_extracted")
                    for mat in sec["materials"]:
                        self.assertNotEqual(mat["taxonomy_status"], "uncertain_review")
                        self.assertNotEqual(mat["decomposition_status"], "uncertain")
                        self.assertNotEqual(mat["material_class"], "uncertain")

        # Stage 12.7 ratified dataset distribution
        self.assertEqual(
            elig_counts,
            {
                "valid_unverified": 28746,
                "quarantined_unresolved": 95,
                "insufficient_material_data": 240,
                "requires_schema_support": 9,
                "source_error_blocked": 7,
            },
        )


if __name__ == "__main__":
    unittest.main()

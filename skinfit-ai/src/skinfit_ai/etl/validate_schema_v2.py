"""Design-stage validator and canonical section mapping rules for Material Schema V2.

Validates JSON Schema Draft 2020-12 compliance together with cross-field material consistency,
strict P0 verified_eligible guarantees, and pipeline section-mapping conventions without
mutating V1 taxonomy or V1 datasets.
"""

from __future__ import annotations

import argparse
import json
import re
import sys
from collections import Counter
from datetime import datetime
from pathlib import Path

from jsonschema import Draft202012Validator, FormatChecker

PIPELINE_DIR = Path(__file__).resolve().parent
_SRC_DIR = PIPELINE_DIR.parents[1]
if str(_SRC_DIR) not in sys.path:
    sys.path.insert(0, str(_SRC_DIR))

from skinfit_ai.etl.mappings import decompose_canonical_fiber  # noqa: E402

DEFAULT_SCHEMA_PATH = PIPELINE_DIR / "schemas/material_schema_v2.schema.json"

# Pipeline extraction convention mapping known raw section labels -> canonical section_role.
# NOTE: This is an extraction normalization convention, NOT a universal claim about physical garment construction.
BASE_CANONICAL_SECTION_ROLE_MAP: dict[str, str] = {
    "main": "primary_shell",
    "body": "primary_shell",
    "shell": "primary_shell",
    "shell 1": "outer_panel",
    "shell_1": "outer_panel",
    "shell 2": "outer_panel",
    "shell_2": "outer_panel",
    "top": "outer_panel",
    "bottom": "outer_panel",
    "lining": "lining",
    "sleeve lining": "lining",
    "sleeve_lining": "lining",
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

STAGE_12_4B_2A_CONFIRMED_SECTION_ROLE_MAP: dict[str, str] = {
    # A. insulation (2)
    "wadding": "insulation",
    "filling": "insulation",
    # B. lining (6)
    "body lining": "lining",
    "lining 1": "lining",
    "lining 2": "lining",
    "cup liner": "lining",
    "gusset liner": "lining",
    "hood lining": "lining",
    # C. primary_shell (1)
    "self": "primary_shell",
    # D. trim_or_detail (14)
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
    # E. outer_panel (10)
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

CANONICAL_SECTION_ROLE_MAP: dict[str, str] = {
    **BASE_CANONICAL_SECTION_ROLE_MAP,
    **STAGE_12_4B_2A_CONFIRMED_SECTION_ROLE_MAP,
}

ALLOWED_VERIFICATION_METHODS = {
    "manual_source_cross_check",
    "physical_garment_label_audit",
    "brand_spec_confirmation",
}

PLACEHOLDER_EVIDENCE_VALUES = {"tbd", "n/a", "na", "none", "null", "unknown", "placeholder", "-"}

_SHELL_NUM_RE = re.compile(r"\bshell[\s_]*1\b.*\bshell[\s_]*2\b|\bshell[\s_]*2\b.*\bshell[\s_]*1\b", re.IGNORECASE)
_MULTI_HEADER_SPAN_RE = re.compile(
    r"\b(?:main|body|shell(?:\s*\d+)?|top|bottom|lining|sleeve\s+lining|inner|padding|insulation|coating|backing|trim|collar|cuff|upper|sole)\s*:\s*\d+(?:\.\d+)?\s*%",
    re.IGNORECASE,
)


_PU_COATING_MATERIALS = {"polyurethane", "pvc", "faux leather", "faux suede"}
_FAUX_LEATHER_CONTEXT_RE = re.compile(
    r"\b(?:faux[\s\-]?leather|leather[\s\-]?look|vinyl|pu|polyurethane|coated|coating|bonded\s+borg)\b",
    re.IGNORECASE,
)
_EXPLICIT_FAUX_FUR_TRIM_RE = re.compile(
    r"\b(?:faux[\s\-]?fur|borg|shearling|fur)\s+(?:trim(?:med)?|collar|cuff(?:s)?|hood|detail(?:s)?|edging|hem|lapel|pocket(?:s)?)\b"
    r"|\bwith\s+(?:faux[\s\-]?fur|borg|shearling)\s+(?:trim|collar|cuff|hood|detail)\b",
    re.IGNORECASE,
)
_FAUX_FUR_LINED_OR_AVIATOR_RE = re.compile(
    r"\b(?:faux[\s\-]?fur|borg|shearling)[\s\-]+lin(?:ed|ing)\b|\baviator\b|\bbonded\s+borg\b",
    re.IGNORECASE,
)
_FAUX_FEATHER_TRIM_RE = re.compile(
    r"\bfaux[\s\-]?feather\b.*\btrim\b|\btrim\b.*\bfaux[\s\-]?feather\b",
    re.IGNORECASE,
)
_LACE_TITLE_RE = re.compile(r"\blace\b", re.IGNORECASE)


def _normalize_section_label(raw_label: object) -> str:
    if not isinstance(raw_label, str):
        return ""
    return " ".join(raw_label.replace("-", " ").replace("_", " ").split()).strip().lower()


def _section_canonical_materials(section: dict) -> set[str]:
    return {
        str(m.get("canonical_material")).lower()
        for m in (section.get("materials") or [])
        if isinstance(m, dict) and m.get("canonical_material")
    }


def _is_pu_or_coating_section(section: dict) -> bool:
    if _section_canonical_materials(section) & _PU_COATING_MATERIALS:
        return True
    src_text = str((section.get("provenance") or {}).get("source_text") or "").lower()
    return "coating" in src_text


def resolve_section_role(raw_label: object) -> str:
    """Resolve a raw section label via explicit extraction conventions; unknown labels remain 'unknown'."""
    norm = _normalize_section_label(raw_label)
    if not norm:
        return "unknown"
    if norm in CANONICAL_SECTION_ROLE_MAP:
        return CANONICAL_SECTION_ROLE_MAP[norm]
    norm_underscore = norm.replace(" ", "_")
    return CANONICAL_SECTION_ROLE_MAP.get(norm_underscore, "unknown")


def resolve_section_role_in_context(
    section: dict,
    all_sections: list[dict],
    *,
    product_name: str = "",
    material_composition_raw: str = "",
) -> str:
    """Resolve context-dependent section labels conservatively without overriding static mappings or creating conflicts."""
    sec_norm = _normalize_section_label(section.get("section_name"))
    if not sec_norm:
        return "unknown"
    if sec_norm == "unspecified":
        return "primary_shell"

    static_role = resolve_section_role(sec_norm)
    if static_role != "unknown":
        return static_role

    same_label_count = sum(
        1 for s in all_sections if isinstance(s, dict) and _normalize_section_label(s.get("section_name")) == sec_norm
    )
    if same_label_count > 1:
        return "unknown"

    siblings = [
        s for s in all_sections
        if isinstance(s, dict) and s is not section and _normalize_section_label(s.get("section_name")) != sec_norm
    ]
    sib_names = {_normalize_section_label(s.get("section_name")) for s in siblings}
    sib_static_roles = {resolve_section_role(s.get("section_name")) for s in siblings}
    has_static_primary = "primary_shell" in sib_static_roles
    has_pu_sibling = any(_is_pu_or_coating_section(s) for s in siblings)
    title_str = str(product_name or "")
    raw_str = str(material_composition_raw or "")
    combined_text = f"{title_str} {raw_str}"

    if sec_norm == "fabric":
        if has_static_primary or (sib_names & {"outer", "fabric 1", "fabric 2", "fabric 3", "base fabric"}):
            return "unknown"
        if sib_names & {"coating", "face", "facing"}:
            has_pu_coat = any(
                _normalize_section_label(s.get("section_name")) in {"coating", "face", "facing"}
                and _is_pu_or_coating_section(s)
                for s in siblings
            )
            if has_pu_coat and _FAUX_LEATHER_CONTEXT_RE.search(combined_text):
                return "coating_or_backing"
            return "unknown"
        return "primary_shell"

    if sec_norm == "base fabric":
        if (sib_names & {"coating", "face", "facing", "flock", "flocking"}) or has_pu_sibling:
            return "coating_or_backing"
        if (not siblings or all(resolve_section_role(s.get("section_name")) == "lining" for s in siblings)) and not _is_pu_or_coating_section(section):
            return "primary_shell"
        return "unknown"

    if sec_norm == "outer":
        if has_static_primary or (sib_names & {"fabric", "base fabric", "face", "facing", "coating"}):
            return "unknown"
        return "primary_shell"

    if sec_norm == "faux fur":
        has_other_shell = (
            has_static_primary
            or ("outer_panel" in sib_static_roles)
            or bool(sib_names & {"coating", "base fabric", "fabric", "outer", "face", "facing"})
        )
        if not has_other_shell and not _EXPLICIT_FAUX_FUR_TRIM_RE.search(title_str):
            return "primary_shell"
        if has_other_shell and _EXPLICIT_FAUX_FUR_TRIM_RE.search(title_str) and not _FAUX_FUR_LINED_OR_AVIATOR_RE.search(combined_text):
            return "trim_or_detail"
        return "unknown"

    if sec_norm == "feather":
        has_shell_sib = has_static_primary or bool(sib_names & {"fabric", "outer", "fabric 1"})
        if has_shell_sib and _section_canonical_materials(section) == {"polyester"} and _FAUX_FEATHER_TRIM_RE.search(title_str):
            return "trim_or_detail"
        return "unknown"

    if sec_norm == "back":
        if (
            (sib_names & {"coating", "face", "facing", "pile", "base fabric"})
            or has_pu_sibling
            or ("thermoplastic polyurethane" in _section_canonical_materials(section))
        ):
            return "coating_or_backing"
        return "unknown"

    if sec_norm == "face":
        if _is_pu_or_coating_section(section) and (sib_names & {"back", "backing", "base fabric"}):
            return "coating_or_backing"
        return "unknown"

    if sec_norm == "facing":
        if _is_pu_or_coating_section(section) and (sib_names & {"backing", "base fabric"}) and _FAUX_LEATHER_CONTEXT_RE.search(combined_text):
            return "coating_or_backing"
        return "unknown"

    if sec_norm == "fabric 1":
        if (not siblings or all(resolve_section_role(s.get("section_name")) == "lining" for s in siblings)) and not _is_pu_or_coating_section(section):
            return "primary_shell"
        return "unknown"

    if sec_norm == "lace":
        if (
            siblings
            and all(resolve_section_role(s.get("section_name")) in {"lining", "trim_or_detail"} for s in siblings)
            and _LACE_TITLE_RE.search(title_str)
        ):
            return "primary_shell"
        return "unknown"

    return "unknown"


def load_v2_schema(schema_path: Path = DEFAULT_SCHEMA_PATH) -> dict:
    """Load and meta-validate the Draft 2020-12 Material Schema V2 JSON file."""
    schema = json.loads(Path(schema_path).read_text(encoding="utf-8"))
    Draft202012Validator.check_schema(schema)
    return schema


def _is_valid_iso_calendar_datetime(value: object) -> bool:
    if not isinstance(value, str) or not value.strip():
        return False
    candidate = value.strip()
    if candidate.endswith("Z"):
        candidate = candidate[:-1] + "+00:00"
    try:
        parsed = datetime.fromisoformat(candidate)
    except ValueError:
        return False
    return parsed.tzinfo is not None


def _is_non_placeholder_evidence(evidence: object) -> bool:
    if not isinstance(evidence, str):
        return False
    cleaned = " ".join(evidence.split()).strip()
    if len(cleaned) < 8:
        return False
    return cleaned.lower() not in PLACEHOLDER_EVIDENCE_VALUES


def _check_material_consistency(record: dict) -> list[str]:
    errors: list[str] = []

    for label, ts_val in (
        ("provenance_checked_at", record.get("provenance_checked_at")),
        ("material_provenance.retrieved_at", (record.get("material_provenance") or {}).get("retrieved_at")),
        ("material_provenance.verified_at", (record.get("material_provenance") or {}).get("verified_at")),
        ("eligibility.evaluated_at", (record.get("eligibility") or {}).get("evaluated_at")),
    ):
        if ts_val is not None and not _is_valid_iso_calendar_datetime(ts_val):
            errors.append(f"Invalid calendar ISO-8601 timestamp at {label}: {ts_val!r}")

    for s_idx, sec in enumerate(record.get("material_sections") or []):
        sec_id = sec.get("section_id") or f"index_{s_idx}"
        sec_prov = sec.get("provenance") or {}
        if sec_prov.get("verified_at") is not None and not _is_valid_iso_calendar_datetime(sec_prov.get("verified_at")):
            errors.append(f"Section '{sec_id}': invalid calendar ISO-8601 verified_at {sec_prov.get('verified_at')!r}")
        if sec_prov.get("retrieved_at") is not None and not _is_valid_iso_calendar_datetime(sec_prov.get("retrieved_at")):
            errors.append(f"Section '{sec_id}': invalid calendar ISO-8601 retrieved_at {sec_prov.get('retrieved_at')!r}")

        materials = sec.get("materials") or []
        comp_counts = Counter(m.get("canonical_material") for m in materials if isinstance(m, dict) and m.get("canonical_material"))
        dups = [k for k, cnt in comp_counts.items() if cnt > 1]
        if dups and sec.get("composition_completeness") != "duplicate_component_source_error":
            errors.append(
                f"Section '{sec_id}': unresolved duplicate components {dups} require composition_completeness='duplicate_component_source_error'"
            )

        numeric_pcts = [
            float(m["percentage"])
            for m in materials
            if isinstance(m, dict) and isinstance(m.get("percentage"), (int, float)) and not isinstance(m.get("percentage"), bool)
        ]
        comp_total = sec.get("composition_total")
        if comp_total is not None and len(numeric_pcts) == len(materials) and len(materials) > 0:
            mat_sum = sum(numeric_pcts)
            if abs(mat_sum - float(comp_total)) > 1e-6:
                errors.append(
                    f"Section '{sec_id}': composition_total={comp_total} does not match sum of component percentages={mat_sum}"
                )

        for c_idx, comp in enumerate(materials):
            if not isinstance(comp, dict):
                continue
            canon = comp.get("canonical_material")
            mclass = comp.get("material_class")
            base_fiber = comp.get("base_fiber")
            dstatus = comp.get("decomposition_status")
            tstatus = comp.get("taxonomy_status")
            cprov = comp.get("provenance") or {}
            if cprov.get("verified_at") is not None and not _is_valid_iso_calendar_datetime(cprov.get("verified_at")):
                errors.append(f"Section '{sec_id}' component[{c_idx}]: invalid verified_at {cprov.get('verified_at')!r}")

            if isinstance(canon, str) and canon:
                raw_label = cprov.get("raw_label")
                expected_canon = decompose_canonical_fiber(canon)
                expected_raw = (
                    decompose_canonical_fiber(raw_label)
                    if isinstance(raw_label, str) and raw_label.strip()
                    else expected_canon
                )
                is_ctx_downgrade = cprov.get("class_resolution") == "product_context_downgrade"
                if mclass != "fiber" and base_fiber is not None:
                    errors.append(
                        f"Section '{sec_id}' component[{c_idx}] ('{canon}'): non-fiber class '{mclass}' must have base_fiber=None, got {base_fiber!r}"
                    )
                if dstatus in {"non_fiber", "uncertain", "unsupported"} and base_fiber is not None:
                    errors.append(
                        f"Section '{sec_id}' component[{c_idx}] ('{canon}'): decomposition_status='{dstatus}' must have base_fiber=None"
                    )
                if (
                    isinstance(raw_label, str)
                    and raw_label.strip()
                    and expected_raw["taxonomy_status"] != "unrecognized"
                    and expected_raw["canonical_fiber"] != canon
                ):
                    errors.append(
                        f"Section '{sec_id}' component[{c_idx}]: canonical_material={canon!r} does not match raw_label={raw_label!r}"
                    )
                if is_ctx_downgrade:
                    if mclass != "uncertain" or dstatus != "uncertain" or base_fiber is not None:
                        errors.append(
                            f"Section '{sec_id}' component[{c_idx}] ('{canon}'): product_context_downgrade must set material_class='uncertain', decomposition_status='uncertain', base_fiber=None"
                        )
                elif dstatus in {"exact_base", "decomposed"}:
                    if expected_canon["decomposition_status"] not in {"exact_base", "decomposed"}:
                        errors.append(
                            f"Section '{sec_id}' component[{c_idx}] ('{canon}'): cannot claim '{dstatus}' when Stage 12.2.1 helper returns '{expected_canon['decomposition_status']}'"
                        )
                    elif base_fiber != expected_canon["base_fiber"]:
                        errors.append(
                            f"Section '{sec_id}' component[{c_idx}] ('{canon}'): inconsistent base_fiber={base_fiber!r}, expected {expected_canon['base_fiber']!r}"
                        )
                    expected_tstatus = (
                        expected_raw["taxonomy_status"]
                        if expected_raw["taxonomy_status"] != "unrecognized"
                        else expected_canon["taxonomy_status"]
                    )
                    if tstatus != expected_tstatus:
                        errors.append(
                            f"Section '{sec_id}' component[{c_idx}] ('{canon}'): inconsistent taxonomy_status={tstatus!r}, expected {expected_tstatus!r}"
                        )

    return errors


def _check_section_mapping(record: dict) -> list[str]:
    errors: list[str] = []
    sections = record.get("material_sections") or []

    outer_panels = 0
    primary_shells = 0
    all_section_mat_sum = 0.0
    for s_idx, sec in enumerate(sections):
        if not isinstance(sec, dict):
            continue
        sec_id = sec.get("section_id") or f"index_{s_idx}"
        sec_name = str(sec.get("section_name") or "").strip()
        sec_norm = " ".join(sec_name.replace("-", " ").split()).lower()
        sec_role = sec.get("section_role")
        src_text = str((sec.get("provenance") or {}).get("source_text") or "")

        if _SHELL_NUM_RE.search(sec_norm) or _SHELL_NUM_RE.search(src_text):
            errors.append(
                f"Section '{sec_id}': Shell 1 and Shell 2 must remain separate sections and never be merged"
            )

        if sec_norm in {"coating", "backing"} and sec_role == "primary_shell":
            errors.append(
                f"Section '{sec_id}': '{sec_name}' without 'Main' must not be promoted to section_role='primary_shell' (must be 'coating_or_backing')"
            )

        if sec_norm == "unspecified":
            if sec_role not in {"primary_shell", "unknown"}:
                errors.append(f"Section '{sec_id}': unspecified header has invalid section_role={sec_role!r}")
        else:
            expected_role = resolve_section_role_in_context(
                sec,
                sections,
                product_name=str(record.get("product_name") or ""),
                material_composition_raw=str(record.get("material_composition_raw") or ""),
            )
            if sec_role != expected_role:
                errors.append(
                    f"Section '{sec_id}': label '{sec_name}' expects section_role={expected_role!r}, got {sec_role!r}"
                )

        if len(_MULTI_HEADER_SPAN_RE.findall(src_text)) >= 2:
            errors.append(
                f"Section '{sec_id}': provenance.source_text spans multiple labeled sections ({src_text!r}); split into separate sections"
            )

        mats = sec.get("materials") or []
        mat_sum = sum(
            float(m["percentage"])
            for m in mats
            if isinstance(m, dict) and isinstance(m.get("percentage"), (int, float)) and not isinstance(m.get("percentage"), bool)
        )
        all_section_mat_sum += mat_sum
        comp_total = sec.get("composition_total")
        if comp_total is not None and len(mats) > 0 and float(comp_total) > mat_sum + 1e-6:
            errors.append(
                f"Section '{sec_id}': composition_total={comp_total} exceeds section component sum={mat_sum} (possible cross-section aggregation)"
            )

        if sec_role == "outer_panel":
            outer_panels += 1
        elif sec_role == "primary_shell":
            primary_shells += 1

    if len(sections) >= 2 and primary_shells == 0 and outer_panels >= 2:
        if record.get("material_fibers"):
            errors.append(
                "Multi-panel product without a single primary_shell must keep legacy material_fibers=[] (cannot pick one panel arbitrarily)"
            )

    if len(sections) >= 2:
        for sec in sections:
            ct = sec.get("composition_total")
            if ct is not None and abs(all_section_mat_sum - float(ct)) < 1e-6:
                sec_mat_sum = sum(
                    float(m["percentage"])
                    for m in (sec.get("materials") or [])
                    if isinstance(m, dict) and isinstance(m.get("percentage"), (int, float))
                )
                if abs(sec_mat_sum - float(ct)) > 1e-6:
                    errors.append(
                        f"Section '{sec.get('section_id')}': composition_total={ct} aggregates percentages across multiple sections"
                    )

    return errors


def _check_eligibility_rules(record: dict, *, allow_simulation_fixtures: bool) -> list[str]:
    errors: list[str] = []
    elig = record.get("eligibility") or {}
    mat_elig = elig.get("material_eligibility")
    sections = record.get("material_sections") or []
    mprov = record.get("material_provenance") or {}
    formal = mprov.get("formal_verification") or {}
    manual_rev = mprov.get("manual_review_decision")

    if formal.get("is_simulation_fixture") is True and not allow_simulation_fixtures:
        errors.append(
            "Simulation verification fixture (is_simulation_fixture=true) is forbidden as real production evidence"
        )

    if mprov.get("verified_at") != formal.get("verified_at") or mprov.get("verification_method") != formal.get("verification_method"):
        errors.append(
            "material_provenance top-level verified_at/verification_method must match material_provenance.formal_verification"
        )

    if mat_elig == "verified_eligible":
        if len(sections) < 1:
            errors.append("verified_eligible requires at least 1 material_section")

        if mprov.get("verification_method") not in ALLOWED_VERIFICATION_METHODS:
            errors.append(
                f"verified_eligible requires allowed verification_method, got {mprov.get('verification_method')!r}"
            )
        if not _is_valid_iso_calendar_datetime(mprov.get("verified_at")):
            errors.append(f"verified_eligible requires valid ISO-8601 verified_at, got {mprov.get('verified_at')!r}")
        if not _is_non_placeholder_evidence(mprov.get("verification_evidence")):
            errors.append(
                f"verified_eligible requires non-empty traceable verification_evidence, got {mprov.get('verification_evidence')!r}"
            )
        if formal.get("status") != "ratified" or not isinstance(formal.get("verifier_source_id"), str) or not formal.get("verifier_source_id", "").strip():
            errors.append("verified_eligible requires formal_verification.status='ratified' with traceable verifier_source_id")
        if manual_rev is not None and manual_rev.get("decision") == "confirmed_source_error":
            errors.append("verified_eligible cannot coexist with manual_review_decision='confirmed_source_error'")

        for s_idx, sec in enumerate(sections):
            sec_id = sec.get("section_id") or f"index_{s_idx}"
            if sec.get("verification_status") != "verified_manual":
                errors.append(
                    f"verified_eligible forbids section '{sec_id}' verification_status={sec.get('verification_status')!r} (must be 'verified_manual')"
                )
            if sec.get("unmapped_fragments"):
                errors.append(
                    f"verified_eligible forbids unresolved unmapped_fragments in section '{sec_id}': {sec.get('unmapped_fragments')}"
                )
            if sec.get("composition_completeness") != "complete_100":
                errors.append(
                    f"verified_eligible requires composition_completeness='complete_100' in section '{sec_id}', got {sec.get('composition_completeness')!r}"
                )
            mats = sec.get("materials") or []
            mat_sum = sum(
                float(m["percentage"])
                for m in mats
                if isinstance(m, dict) and isinstance(m.get("percentage"), (int, float)) and not isinstance(m.get("percentage"), bool)
            )
            if len(mats) == 0 or abs(mat_sum - 100.0) > 1e-6 or sec.get("composition_total") is None or abs(float(sec["composition_total"]) - 100.0) > 1e-6:
                errors.append(
                    f"verified_eligible requires section '{sec_id}' components and composition_total to sum exactly to 100%"
                )
            seen_canons: set[str] = set()
            for c_idx, comp in enumerate(mats):
                canon = comp.get("canonical_material")
                if canon in seen_canons:
                    errors.append(f"verified_eligible forbids duplicate component '{canon}' in section '{sec_id}'")
                seen_canons.add(canon)
                if comp.get("taxonomy_status") not in {"canonical", "mapped_alias"}:
                    errors.append(
                        f"verified_eligible forbids uncertain/unrecognized taxonomy_status={comp.get('taxonomy_status')!r} on '{canon}'"
                    )
                if comp.get("decomposition_status") in {"uncertain", "unsupported"}:
                    errors.append(
                        f"verified_eligible forbids decomposition_status={comp.get('decomposition_status')!r} on '{canon}' even if percentage is manually verified"
                    )
                if comp.get("material_class") == "uncertain":
                    errors.append(
                        f"verified_eligible forbids material_class='uncertain' on '{canon}'"
                    )
                if comp.get("material_class") == "fiber" and not comp.get("base_fiber"):
                    errors.append(
                        f"verified_eligible requires resolved base_fiber on fiber component '{canon}'"
                    )

    elif mat_elig == "valid_unverified":
        if formal.get("status") != "not_ratified" or mprov.get("verified_at") is not None:
            errors.append("valid_unverified must not hold ratified/verified_at metadata")
        if len(sections) < 1:
            errors.append("valid_unverified requires at least 1 section")
        for s_idx, sec in enumerate(sections):
            sec_id = sec.get("section_id") or f"index_{s_idx}"
            if sec.get("composition_completeness") != "complete_100":
                errors.append(f"valid_unverified requires complete_100 in section '{sec_id}'")
            if sec.get("verification_status") in {"source_error", "needs_review", "unverifiable"}:
                errors.append(f"valid_unverified forbids section status {sec.get('verification_status')!r}")
            for comp in sec.get("materials") or []:
                if comp.get("decomposition_status") in {"uncertain", "unsupported"} or comp.get("material_class") == "uncertain":
                    errors.append(f"valid_unverified forbids uncertain component '{comp.get('canonical_material')}'")

    if mat_elig in {"source_error_blocked", "requires_schema_support"} and record.get("material_fibers"):
        errors.append(f"{mat_elig} requires legacy material_fibers=[]")

    return errors


def validate_v2_record(
    record: dict,
    *,
    schema: dict | None = None,
    validator: Draft202012Validator | None = None,
    allow_simulation_fixtures: bool = False,
) -> dict:
    """Validate a V2 product record and separate JSON schema, material consistency, eligibility, and section errors."""
    if validator is None:
        loaded_schema = schema if schema is not None else load_v2_schema()
        validator = Draft202012Validator(loaded_schema, format_checker=FormatChecker())

    schema_errors = [
        f"{'/'.join(str(p) for p in err.path) or '<root>'}: {err.message}"
        for err in sorted(validator.iter_errors(record), key=lambda e: list(e.path))
    ]
    material_consistency_errors = _check_material_consistency(record)
    eligibility_errors = _check_eligibility_rules(record, allow_simulation_fixtures=allow_simulation_fixtures)
    section_mapping_errors = _check_section_mapping(record)

    valid = not (
        schema_errors
        or material_consistency_errors
        or eligibility_errors
        or section_mapping_errors
    )
    return {
        "valid": valid,
        "schema_errors": schema_errors,
        "material_consistency_errors": material_consistency_errors,
        "eligibility_errors": eligibility_errors,
        "section_mapping_errors": section_mapping_errors,
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Validate Material Schema V2 JSON files.")
    parser.add_argument("--schema-path", type=Path, default=DEFAULT_SCHEMA_PATH)
    parser.add_argument("--check-schema", action="store_true", help="Validate Draft 2020-12 meta-schema only.")
    parser.add_argument("--validate-file", type=Path, help="Optional JSON file containing a V2 record or list of records.")
    parser.add_argument("--allow-simulation-fixtures", action="store_true")
    args = parser.parse_args()

    schema = load_v2_schema(args.schema_path)
    print(f"Draft 2020-12 meta-schema check OK: {args.schema_path}")

    if args.check_schema and not args.validate_file:
        return

    if args.validate_file:
        payload = json.loads(args.validate_file.read_text(encoding="utf-8"))
        records = payload if isinstance(payload, list) else [payload]
        failures = 0
        for idx, rec in enumerate(records):
            report = validate_v2_record(
                rec,
                schema=schema,
                allow_simulation_fixtures=args.allow_simulation_fixtures,
            )
            if not report["valid"]:
                failures += 1
                print(f"[FAIL idx={idx} id={rec.get('product_id')}] {json.dumps(report, indent=2)}")
        if failures:
            raise SystemExit(1)
        print(f"Validated {len(records)}/{len(records)} V2 record(s): ALL PASSED")


if __name__ == "__main__":
    main()

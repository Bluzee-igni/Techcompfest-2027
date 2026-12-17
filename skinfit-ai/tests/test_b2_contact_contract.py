"""B-2 contact-likelihood golden/contract tests (owner-approved A + null-A).

Owner approval 2026-12-13: additive per-material broadcast, null/absent =
legacy neutral 1.0, heuristic estimate allowed for the Python EXPERIMENTAL
path only, production Laravel ranking unchanged. The Python schema/engine
already implemented these semantics; the implementation change was the
Laravel serializer broadcast (see B2_IMPLEMENTATION_REPORT.md). Tests here
lock: valid/null/absent/invalid values, multi-material, multi-section
flattened, incomplete composition, duplicates, backward compatibility,
reason codes, determinism, serializer->Python integration, and production
isolation. Score parity with Laravel is NOT claimed (semantics differ).

Covered (task §6): valid value, explicit null, field absent (backward
compatibility of old requests), out-of-range value, non-numeric values,
multi-material, multi-section flattened (= current broadcast shape),
incomplete composition, duplicate component, reason codes, determinism,
and Python-Laravel contract compatibility (current dormant serializer).
"""

from __future__ import annotations

import json
import shutil
import subprocess
from pathlib import Path
from typing import Any

import pytest
from pydantic import ValidationError

from skinfit_ai.ranking.rule_based import RuleBasedV2RankingService
from skinfit_ai.schemas.rank import RankRequest
from tests.taxonomy.helpers import LARAVEL_REPO

ENGINE = RuleBasedV2RankingService()
REPO = Path(LARAVEL_REPO) if LARAVEL_REPO else None
needs_laravel_php = pytest.mark.skipif(
    not (REPO is not None and (REPO / "vendor" / "autoload.php").is_file() and shutil.which("php")),
    reason="needs SKINFIT_LARAVEL_REPO with vendor/ and php binary",
)


def _rank(candidates: list[dict[str, Any]], preferred: list[str]) -> dict[str, Any]:
    payload = {
        "allowed_product_ids": [c["product_id"] for c in candidates],
        "inline_candidates": candidates,
        "preferences": {"preferred_materials": preferred, "avoided_materials": []},
    }
    req = RankRequest.model_validate(payload)
    ranked = ENGINE.rank(req, request_id="b2-char", taxonomy_version="1.0.0").ranked
    return {i.product_id: i for i in ranked}


def _candidate(materials: list[dict[str, Any]]) -> list[dict[str, Any]]:
    return [
        {"product_id": "x", "materials": materials},
        {"product_id": "y", "materials": [{"raw_label": "Wool"}]},
    ]


def _mat(label: str, **kw: Any) -> dict[str, Any]:
    return {"raw_label": label, **kw}


# --- valid values + reason codes -------------------------------------------------


@pytest.mark.parametrize(
    ("contact", "expected_score"),
    [
        ("likely_direct", 0.8),
        ("possible_direct", 0.65 + 0.075),
        ("unlikely_direct", 0.575),
        ("unknown", 0.65),
    ],
)
def test_valid_contact_values_scale_boost(contact: str, expected_score: float) -> None:
    ranked = _rank(
        _candidate([_mat("Cotton", percentage=100, contact_likelihood=contact)]), ["cotton"]
    )
    assert ranked["x"].score == pytest.approx(expected_score)
    assert "contact_weighted_match" in ranked["x"].reason_codes
    assert "preferred_material_match" in ranked["x"].reason_codes


def test_possible_direct_weight_is_three_quarters() -> None:
    ranked = _rank(
        _candidate([_mat("Cotton", percentage=100, contact_likelihood="possible_direct")]),
        ["cotton"],
    )
    assert ranked["x"].score == 0.725  # 0.5 + 0.30 * 0.75


# --- null / absent: current legacy-neutral semantics (option A today) ------------


def test_absent_and_explicit_null_are_identical_legacy_behavior() -> None:
    absent = _rank(_candidate([_mat("Cotton", percentage=100)]), ["cotton"])
    null = _rank(_candidate([_mat("Cotton", percentage=100, contact_likelihood=None)]), ["cotton"])
    assert absent["x"].score == null["x"].score == 0.8
    assert absent["x"].reason_codes == null["x"].reason_codes
    assert "contact_weighted_match" not in absent["x"].reason_codes


def test_old_request_without_contact_field_still_validates() -> None:
    # Backward compatibility: a pre-B-2 payload shape must keep working unchanged.
    ranked = _rank(
        [
            {"product_id": "x", "materials": [{"raw_label": "Cotton"}]},
            {"product_id": "y", "materials": [{"raw_label": "Wool"}]},
        ],
        ["cotton"],
    )
    assert ranked["x"].score == 0.8


# --- invalid values ---------------------------------------------------------------


@pytest.mark.parametrize(
    "bad", ["direct-ish", "LIKELY_DIRECT", "", 123, 0.5, True, ["likely_direct"]]
)
def test_out_of_range_and_non_numeric_contact_rejected(bad: Any) -> None:
    with pytest.raises(ValidationError):
        _rank(_candidate([_mat("Cotton", contact_likelihood=bad)]), ["cotton"])


# --- multi-material / duplicate / incomplete composition --------------------------


def test_multi_material_uses_max_contact_weight_current_semantics() -> None:
    ranked = _rank(
        _candidate(
            [
                _mat("Cotton", percentage=60, contact_likelihood="likely_direct"),
                _mat("Cotton", percentage=40, contact_likelihood="unlikely_direct"),
            ]
        ),
        ["cotton"],
    )
    # matched share 100/100 = 1.0, contact = max(1.0, 0.25) -> full boost (current Python semantics;
    # Laravel production instead sums pct-weighted per section - no score parity claimed).
    assert ranked["x"].score == 0.8


def test_duplicate_components_scored_by_relative_share_current_semantics() -> None:
    ranked = _rank(
        _candidate(
            [
                _mat("Cotton", percentage=50, contact_likelihood="likely_direct"),
                _mat("Cotton", percentage=50, contact_likelihood="likely_direct"),
            ]
        ),
        ["cotton"],
    )
    assert ranked["x"].score == 0.8


def test_incomplete_composition_contact_still_applies_without_composition_code() -> None:
    ranked = _rank(_candidate([_mat("Cotton", contact_likelihood="unlikely_direct")]), ["cotton"])
    assert ranked["x"].score == 0.575
    assert "composition_weighted_match" not in ranked["x"].reason_codes
    assert "contact_weighted_match" in ranked["x"].reason_codes


def test_multisection_flattened_broadcast_loses_section_boundary() -> None:
    # Current wire shape for a 2-section product under additive broadcast:
    # section A cotton100/likely + section B wool100/possible flattened to rows.
    # Percentages sum to 200 -> composition factor ignored with explicit reason.
    ranked = _rank(
        _candidate(
            [
                _mat("Cotton", percentage=100, contact_likelihood="likely_direct"),
                _mat("Wool", percentage=100, contact_likelihood="possible_direct"),
            ]
        ),
        ["cotton"],
    )
    assert ranked["x"].score == 0.8
    assert "composition_invalid_ignored" in ranked["x"].reason_codes


def test_contact_on_nonpreferred_material_has_no_effect() -> None:
    ranked = _rank(
        _candidate([_mat("Wool", percentage=100, contact_likelihood="likely_direct")]), ["cotton"]
    )
    assert ranked["x"].score == 0.5
    assert ranked["x"].reason_codes == []


def test_scoring_is_deterministic_across_runs() -> None:
    cands = _candidate([_mat("Cotton", percentage=60, contact_likelihood="unlikely_direct")])
    first = _rank(cands, ["cotton"])
    second = _rank(cands, ["cotton"])
    assert first["x"].score == second["x"].score
    assert first["x"].reason_codes == second["x"].reason_codes


# --- Golden scenarios (Phase 4): values verified against the actual engine -------


def test_golden_multi_material_complete_composition() -> None:
    ranked = _rank(
        _candidate(
            [
                _mat("Cotton", percentage=60, contact_likelihood="likely_direct"),
                _mat("Polyester", percentage=40, contact_likelihood="likely_direct"),
            ]
        ),
        ["cotton"],
    )
    assert ranked["x"].score == 0.68  # 0.5 + 0.30 * 1.0 * (60/100)
    assert "composition_weighted_match" in ranked["x"].reason_codes


def test_golden_multisection_flattened_preferred_second_section() -> None:
    ranked = _rank(
        _candidate(
            [
                _mat("Cotton", percentage=100, contact_likelihood="likely_direct"),
                _mat("Wool", percentage=100, contact_likelihood="possible_direct"),
            ]
        ),
        ["wool"],
    )
    assert ranked["x"].score == 0.725  # 0.5 + 0.30 * 0.75; composition invalid (>100) ignored
    assert "composition_invalid_ignored" in ranked["x"].reason_codes


# --- Python-Laravel contract compatibility (B-2 A + null-A implemented) ----------

_SERIALIZER_SCRIPT = """<?php
$repo = $argv[1];
require $repo . '/vendor/autoload.php';
$app = require $repo . '/bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$serializer = app(App\\Services\\Python\\PythonRankRequestSerializer::class);
echo json_encode($serializer->serializeRequest(
    $input['products'],
    $input['allowed_product_ids'],
    $input['preferences'],
    $input['request_id'] ?? null
));
"""


@needs_laravel_php
def test_laravel_serializer_broadcasts_contact_and_python_scores_it(
    tmp_path: Path,
) -> None:
    """B-2 approved A + null-A: server-side section contact reaches Python and scores.

    Experimental path only: the serializer is harness-scope (no production
    caller in Laravel; see production-isolation test below). Cotton 100%
    preferred + likely_direct must score 0.8 with both reason codes.
    """
    assert REPO is not None
    inp = {
        "products": [
            {
                "product_id": "p1",
                "category": "top",
                "sections": [
                    {
                        "section_role": "primary_shell",
                        "contact_likelihood": "likely_direct",
                        "components": [
                            {
                                "canonical_material": "cotton",
                                "base_fiber": "cotton",
                                "percentage": 100,
                                "provenance": {"raw_label": "Cotton"},
                            }
                        ],
                    }
                ],
            }
        ],
        "allowed_product_ids": ["p1"],
        "preferences": {"preferred_materials": ["cotton"], "avoided_materials": []},
        "request_id": "b2-char",
    }
    script = tmp_path / "b2_serialize.php"
    script.write_text(_SERIALIZER_SCRIPT, encoding="utf-8")
    proc = subprocess.run(
        ["php", str(script), str(REPO)],
        input=json.dumps(inp),
        capture_output=True,
        text=True,
        timeout=60,
        cwd=str(REPO),
        check=False,
    )
    assert proc.returncode == 0, proc.stderr
    payload = json.loads(proc.stdout)
    materials = payload["inline_candidates"][0]["materials"]
    assert materials[0]["contact_likelihood"] == "likely_direct"
    request = RankRequest.model_validate(payload)  # wire-compatible with Python
    ranked = ENGINE.rank(request, request_id="b2-live", taxonomy_version="1.0.0").ranked
    assert ranked[0].score == 0.8
    assert "contact_weighted_match" in ranked[0].reason_codes


@needs_laravel_php
def test_laravel_production_ranking_path_never_uses_the_serializer(tmp_path: Path) -> None:
    """Production isolation (owner decision 4): no production service may call
    the serializer, so the contact broadcast cannot reach production ranking.
    If a future production caller appears, this guard fails deliberately and
    the B-2 experimental boundary must be re-decided first."""
    assert REPO is not None
    production_dir = REPO / "app" / "Services" / "Recommendation"
    offenders = [
        str(p)
        for p in production_dir.rglob("*.php")
        if "PythonRankRequestSerializer" in p.read_text(encoding="utf-8", errors="ignore")
    ]
    assert offenders == []

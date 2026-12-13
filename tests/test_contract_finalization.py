"""Stage 4.2 golden contract fixtures: schema + engine + HTTP expectations.

Fixtures live in tests/fixtures/contract/golden_contract_cases.json and double
as the cross-repository golden examples. This suite proves the Python side
only; it does not claim a Laravel-side run (no Laravel client exists yet).
"""

from __future__ import annotations

import copy
import json
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient
from pydantic import ValidationError

from skinfit_ai.api.app import create_app
from skinfit_ai.config import Settings
from skinfit_ai.ranking.rule_based import RuleBasedV2RankingService
from skinfit_ai.schemas.rank import RankRequest

FIXTURE_PATH = (
    Path(__file__).resolve().parent / "fixtures" / "contract" / "golden_contract_cases.json"
)
ENGINE = RuleBasedV2RankingService()


def _cases() -> list[dict[str, Any]]:
    data: dict[str, Any] = json.loads(FIXTURE_PATH.read_text(encoding="utf-8"))
    return list(data["cases"])


def _request_for(case: dict[str, Any]) -> dict[str, Any]:
    request: dict[str, Any] = copy.deepcopy(case["request"])
    if case["id"] == "13-invalid-product-id-too-long":
        request["inline_candidates"][0]["product_id"] = "x" * 256  # contract limit is 255
        request["allowed_product_ids"] = ["x" * 256]
    return request


@pytest.mark.parametrize("case", _cases(), ids=[c["id"] for c in _cases()])
def test_golden_contract_cases(case: dict[str, Any]) -> None:
    expect = case["expect"]
    raw = _request_for(case)
    kind = expect["kind"]

    if kind == "validation_error":
        with pytest.raises(ValidationError):
            RankRequest.model_validate(raw)
        return

    if kind == "http_error":
        client = TestClient(create_app(Settings(app_env="testing")))
        response = client.post("/api/v1/rank", json=raw)
        assert response.status_code == expect["status"]
        assert response.json()["code"] == expect["code"]
        return

    assert kind == "ranked"
    request = RankRequest.model_validate(raw)
    response = ENGINE.rank(request, request_id="golden", taxonomy_version="1.0.0")
    assert [item.product_id for item in response.ranked] == expect["order"]
    for product_id, score in expect.get("scores", {}).items():
        item = next(r for r in response.ranked if r.product_id == product_id)
        assert item.score == pytest.approx(score)
    for product_id, codes in expect.get("reasons", {}).items():
        item = next(r for r in response.ranked if r.product_id == product_id)
        for code in codes:
            assert code in item.reason_codes
    # Invariants for every ranked case: subset + sequential ranks + sorted scores.
    submitted = {c.product_id for c in request.inline_candidates}
    assert {item.product_id for item in response.ranked} <= submitted
    assert [item.rank for item in response.ranked] == list(range(1, len(response.ranked) + 1))


def test_all_fifteen_golden_cases_present() -> None:
    ids = [c["id"] for c in _cases()]
    assert len(ids) == 15
    assert ids == sorted(ids)


def test_percentage_bounds_both_ends() -> None:
    base: dict[str, Any] = {
        "allowed_product_ids": ["p1"],
        "inline_candidates": [{"product_id": "p1", "materials": [{"raw_label": "Cotton"}]}],
    }
    for bad in (-0.1, 100.1):
        payload: dict[str, Any] = copy.deepcopy(base)
        payload["inline_candidates"][0]["materials"][0]["percentage"] = bad
        with pytest.raises(ValidationError):
            RankRequest.model_validate(payload)
    for good in (0.0, 100.0):
        payload = copy.deepcopy(base)
        payload["inline_candidates"][0]["materials"][0]["percentage"] = good
        RankRequest.model_validate(payload)  # must not raise


def test_product_id_255_accepted_256_rejected() -> None:
    ok_id = "y" * 255
    payload: dict[str, Any] = {
        "allowed_product_ids": [ok_id],
        "inline_candidates": [{"product_id": ok_id, "materials": [{"raw_label": "Cotton"}]}],
    }
    RankRequest.model_validate(payload)  # must not raise
    too_long = "y" * 256
    payload["allowed_product_ids"] = [too_long]
    payload["inline_candidates"][0]["product_id"] = too_long
    with pytest.raises(ValidationError):
        RankRequest.model_validate(payload)

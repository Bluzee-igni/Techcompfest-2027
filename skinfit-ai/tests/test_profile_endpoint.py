"""Stage 5.2 HTTP tests for POST /api/v1/profile/infer (synthetic data only).

Covers the approved B-1 mapping: valid 200, auth 401, contract/taxonomy 409,
validation 422, oversize 413, every evaluation outcome, heartbeat-empty
batch, and non-regression of /api/v1/rank. No real user data is used.
"""

from __future__ import annotations

from datetime import UTC, datetime, timedelta
from typing import Any

import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr

from skinfit_ai.api.app import create_app
from skinfit_ai.config import Settings

TOKEN = "endpoint-test-token-0123456789abcdef"
AUTH = {"X-Service-Token": TOKEN}
NOW = datetime(2026, 12, 12, 12, 0, tzinfo=UTC)


def _client() -> TestClient:
    return TestClient(create_app(Settings(app_env="testing", service_token=SecretStr(TOKEN))))


def _row(
    value: str = "cotton",
    *,
    pos: int = 8,
    neg: int = 1,
    streak: int = 0,
    days_ago: int = 1,
    weather: str = "hot",
) -> dict[str, Any]:
    return {
        "attribute_type": "material",
        "attribute_value": value,
        "weather_bucket": weather,
        "activity_bucket": "any",
        "positive_count": pos,
        "negative_count": neg,
        "consecutive_negative_count": streak,
        "last_evidence_at": (NOW - timedelta(days=days_ago)).isoformat(),
    }


def _payload(**overrides: Any) -> dict[str, Any]:
    payload: dict[str, Any] = {
        "contract_version": "inference-1",
        "request_id": "req-ep-1",
        "batch_id": "batch-ep-1",
        "base_revision": 3,
        "evidence_cutoff": NOW.isoformat(),
        "user_ref": "u_pseudonym_echo_only",
        "expected_taxonomy_version": "1.0.0",
        "explicit": {"preferred_materials": ["cotton"], "avoided_materials": []},
        "evidence": [_row()],
    }
    payload.update(overrides)
    return payload


def _assert_error(body: dict[str, Any], code: str) -> None:
    assert set(body) == {"code", "message", "details", "request_id"}
    assert body["code"] == code


# 1. Valid request -> 200 contract response.
def test_valid_request_returns_200_contract_response() -> None:
    response = _client().post("/api/v1/profile/infer", json=_payload(), headers=AUTH)
    assert response.status_code == 200
    body = response.json()
    assert body["contract_version"] == "inference-1"
    assert body["batch_id"] == "batch-ep-1"
    assert body["base_revision"] == 3
    assert body["evaluation_scope"] == "full_profile"
    assert body["taxonomy_version"] == "1.0.0"
    assert body["algorithm_version"] == "preference-inference-1"
    assert [b["attribute_value"] for b in body["inferred"]] == ["cotton"]
    assert body["inferred"][0]["confidence_tier"] == "strong"
    assert body["evaluations"][0]["outcome"] == "emitted"


# 2/3. Missing and wrong token -> 401.
@pytest.mark.parametrize("headers", [{}, {"X-Service-Token": "wrong-token-placeholder"}])
def test_missing_or_wrong_token_returns_401(headers: dict[str, str]) -> None:
    response = _client().post("/api/v1/profile/infer", json=_payload(), headers=headers)
    assert response.status_code == 401
    _assert_error(response.json(), "authentication_failed")
    assert TOKEN not in response.text


# 4/5. Contract version wrong or missing -> 409 contract_version_mismatch.
def test_wrong_contract_version_returns_409() -> None:
    response = _client().post(
        "/api/v1/profile/infer",
        json=_payload(contract_version="inference-99"),
        headers=AUTH,
    )
    assert response.status_code == 409
    _assert_error(response.json(), "contract_version_mismatch")


def test_missing_contract_version_returns_409() -> None:
    payload = _payload()
    del payload["contract_version"]
    response = _client().post("/api/v1/profile/infer", json=payload, headers=AUTH)
    assert response.status_code == 409
    _assert_error(response.json(), "contract_version_mismatch")


# 6. Taxonomy pin mismatch -> 409.
def test_taxonomy_pin_mismatch_returns_409() -> None:
    response = _client().post(
        "/api/v1/profile/infer",
        json=_payload(expected_taxonomy_version="9.9.9"),
        headers=AUTH,
    )
    assert response.status_code == 409
    _assert_error(response.json(), "taxonomy_version_mismatch")
    assert response.json()["details"] == {"expected": "9.9.9", "actual": "1.0.0"}


# 7-14. Semantic validation -> 422.
def test_naive_evidence_timestamp_rejected_422() -> None:
    row = _row()
    row["last_evidence_at"] = "2026-12-11T12:00:00"
    response = _client().post("/api/v1/profile/infer", json=_payload(evidence=[row]), headers=AUTH)
    assert response.status_code == 422
    _assert_error(response.json(), "validation_error")


def test_evidence_after_cutoff_rejected_422() -> None:
    response = _client().post(
        "/api/v1/profile/infer",
        json=_payload(evidence=[_row(days_ago=-1)]),
        headers=AUTH,
    )
    assert response.status_code == 422
    _assert_error(response.json(), "validation_error")


@pytest.mark.parametrize("bad_count", [-1, True, 1.5])
def test_invalid_counts_rejected_422(bad_count: object) -> None:
    row = _row()
    row["positive_count"] = bad_count
    response = _client().post("/api/v1/profile/infer", json=_payload(evidence=[row]), headers=AUTH)
    assert response.status_code == 422


def test_streak_above_negative_count_rejected_422() -> None:
    response = _client().post(
        "/api/v1/profile/infer",
        json=_payload(evidence=[_row(pos=0, neg=2, streak=3)]),
        headers=AUTH,
    )
    assert response.status_code == 422


def test_duplicate_evidence_key_rejected_422() -> None:
    response = _client().post(
        "/api/v1/profile/infer",
        json=_payload(evidence=[_row(), _row()]),
        headers=AUTH,
    )
    assert response.status_code == 422


def test_partial_scope_without_keys_rejected_422() -> None:
    response = _client().post(
        "/api/v1/profile/infer",
        json=_payload(evaluation_scope="partial"),
        headers=AUTH,
    )
    assert response.status_code == 422


def test_evidence_outside_partial_scope_rejected_422() -> None:
    scoped = {
        "attribute_type": "material",
        "attribute_value": "wool",
        "weather_bucket": "hot",
        "activity_bucket": "any",
    }
    response = _client().post(
        "/api/v1/profile/infer",
        json=_payload(evaluation_scope="partial", scoped_keys=[scoped]),
        headers=AUTH,
    )
    assert response.status_code == 422


# 15. Empty batch heartbeat.
def test_empty_batch_is_heartbeat_200() -> None:
    response = _client().post("/api/v1/profile/infer", json=_payload(evidence=[]), headers=AUTH)
    assert response.status_code == 200
    body = response.json()
    assert body["inferred"] == []
    assert body["evaluations"] == []
    assert body["batch_id"] == "batch-ep-1"


# 16/17. Every outcome shape + exactly one evaluation per evidence key.
def test_all_outcomes_have_contract_shape() -> None:
    evidence = [
        _row(value="cotton", pos=8, neg=1),
        _row(value="wool", pos=3, neg=3, streak=1),
        _row(value="linen", pos=2),
        _row(value="silk", pos=6, days_ago=120),
        _row(value="denim", pos=4, neg=2, streak=1),
        _row(value="rayon", pos=8, neg=1),
    ]
    response = _client().post(
        "/api/v1/profile/infer",
        json=_payload(
            evidence=evidence,
            explicit={"preferred_materials": ["cotton"], "avoided_materials": ["rayon"]},
        ),
        headers=AUTH,
    )
    assert response.status_code == 200
    body = response.json()
    assert len(body["evaluations"]) == len(evidence)
    outcomes = {e["attribute_value"]: e["outcome"] for e in body["evaluations"]}
    assert outcomes == {
        "cotton": "emitted",
        "wool": "conflicting",
        "linen": "insufficient",
        "silk": "stale",
        "denim": "weak",
        "rayon": "suppressed_by_explicit",
    }
    assert [b["attribute_value"] for b in body["inferred"]] == ["cotton"]


# 18. No PII or token in response.
def test_response_contains_no_token_or_identity() -> None:
    response = _client().post("/api/v1/profile/infer", json=_payload(), headers=AUTH)
    assert response.status_code == 200
    assert TOKEN not in response.text
    assert "@" not in response.text
    assert response.json()["user_ref"] == "u_pseudonym_echo_only"


# 19. Oversized body -> 413 (existing middleware).
def test_oversized_payload_returns_413() -> None:
    response = _client().post(
        "/api/v1/profile/infer",
        content=b"x" * (1_048_576 + 1),
        headers={**AUTH, "Content-Type": "application/json"},
    )
    assert response.status_code == 413
    _assert_error(response.json(), "payload_too_large")


# 20. /api/v1/rank unchanged and still serving real rankings.
def test_rank_endpoint_unchanged_and_working() -> None:
    client = TestClient(create_app(Settings(app_env="testing")))
    response = client.post(
        "/api/v1/rank",
        json={
            "allowed_product_ids": ["synthetic-prod-a", "synthetic-prod-b"],
            "inline_candidates": [
                {"product_id": "synthetic-prod-b", "materials": [{"raw_label": "Wool"}]},
                {"product_id": "synthetic-prod-a", "materials": [{"raw_label": "Cotton"}]},
            ],
            "preferences": {"preferred_materials": ["cotton"], "avoided_materials": []},
        },
    )
    assert response.status_code == 200
    assert response.json()["algorithm"] == "rule-based-v2"
    assert [i["product_id"] for i in response.json()["ranked"]] == [
        "synthetic-prod-a",
        "synthetic-prod-b",
    ]

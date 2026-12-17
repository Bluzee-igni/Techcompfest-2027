"""Stage 4.2.5 cross-repository harness: Laravel serializer -> Python contract.

For selected golden cases this test runs the *actual* Laravel serializer
(bootstrapped PHP, synthetic arrays only — no database, no HTTP client),
feeds its JSON output into the Python FastAPI app via TestClient, and checks
the response against the shared golden expectations. Skipped unless
SKINFIT_LARAVEL_REPO points at a checkout with vendor/ and php is available.
This is harness evidence, not a production Laravel integration.
"""

from __future__ import annotations

import json
import os
import shutil
import subprocess
import sys
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient

from skinfit_ai.api.app import create_app
from skinfit_ai.config import Settings
from tests.taxonomy.helpers import GOLDEN_DIR, LARAVEL_REPO

REPO = Path(LARAVEL_REPO) if LARAVEL_REPO else None
needs_laravel_php = pytest.mark.skipif(
    not (REPO is not None and (REPO / "vendor" / "autoload.php").is_file() and shutil.which("php")),
    reason="needs SKINFIT_LARAVEL_REPO with vendor/ and php binary",
)

SCRIPT = """<?php
$repo = $argv[1];
require $repo . '/vendor/autoload.php';
$app = require $repo . '/bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$envVersion = getenv('SKINFIT_TAXONOMY_VERSION');
if (is_string($envVersion) && trim($envVersion) !== '') {
    config(['skinfit_python.python_taxonomy_version' => trim($envVersion)]);
}
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$serializer = app(App\\Services\\Python\\PythonRankRequestSerializer::class);
echo json_encode($serializer->serializeRequest(
    $input['products'],
    $input['allowed_product_ids'],
    $input['preferences'],
    $input['request_id'] ?? null,
));
"""


def _golden(case_id: str) -> dict[str, Any]:
    data = json.loads((GOLDEN_DIR.parent / "contract" / "golden_contract_cases.json").read_text())
    for case in data["cases"]:
        if case["id"] == case_id:
            return case  # type: ignore[no-any-return]
    raise AssertionError(f"golden case {case_id} missing")


def _products_from_fixture(
    case: dict[str, Any], split_sections: bool = False
) -> list[dict[str, Any]]:
    products: list[dict[str, Any]] = []
    for candidate in case["request"]["inline_candidates"]:
        components: list[dict[str, Any]] = []
        for material in candidate.get("materials", []):
            component = {k: v for k, v in material.items() if k != "raw_label"}
            component["provenance"] = {"raw_label": material["raw_label"]}
            components.append(component)
        if split_sections and len(components) > 1:
            sections = [
                {"section_role": "lining", "components": components[:1]},
                {"section_role": "outer_shell", "components": components[1:]},
            ]
        else:
            sections = [{"section_role": "main", "components": components}]
        products.append(
            {
                "product_id": candidate["product_id"],
                "category": candidate.get("category"),
                "subcategory": candidate.get("subcategory"),
                "color_families": candidate.get("color_families", []),
                "sections": sections,
            }
        )
    return products


def _serialize_via_laravel(
    tmp_path: Path,
    products: list[dict[str, Any]],
    allowed: list[str],
    preferences: dict[str, Any],
    request_id: str | None,
    *,
    taxonomy_version: str | None = None,
) -> dict[str, Any]:
    assert REPO is not None
    script = tmp_path / "harness_serialize.php"
    script.write_text(SCRIPT, encoding="utf-8")
    payload_in = {
        "products": products,
        "allowed_product_ids": allowed,
        "preferences": preferences,
        "request_id": request_id,
    }
    env = dict(os.environ)
    if taxonomy_version is not None:
        env["SKINFIT_TAXONOMY_VERSION"] = taxonomy_version
    proc = subprocess.run(
        ["php", str(script), str(REPO)],
        input=json.dumps(payload_in),
        capture_output=True,
        text=True,
        timeout=120,
        cwd=str(REPO),
        env=env,
        check=False,
    )
    assert proc.returncode == 0, f"Laravel serializer failed:\n{proc.stderr}"
    decoded: dict[str, Any] = json.loads(proc.stdout)
    return decoded


def _post(payload: dict[str, Any]) -> Any:
    client = TestClient(create_app(Settings(app_env="testing")))
    return client.post("/api/v1/rank", json=payload)


@needs_laravel_php
@pytest.mark.parametrize(
    "case_id,split",
    [
        ("01-single-material-preferred-match", False),
        ("03-percentage-composition-transported-not-scored", False),
        ("04-multiple-sections-flattened-by-sender", True),
        ("08-avoided-material-exclusion", False),
    ],
)
def test_laravel_serialized_payload_ranks_per_golden_expectation(
    tmp_path: Path, case_id: str, split: bool
) -> None:
    case = _golden(case_id)
    fx_request = case["request"]
    products = _products_from_fixture(case, split_sections=split)
    serialized = _serialize_via_laravel(
        tmp_path,
        products,
        fx_request["allowed_product_ids"],
        fx_request.get("preferences", {}),
        "harness-bridge-1",
    )

    # Serializer fidelity vs the shared fixture.
    assert serialized["allowed_product_ids"] == fx_request["allowed_product_ids"]
    assert [c["product_id"] for c in serialized["inline_candidates"]] == [
        c["product_id"] for c in fx_request["inline_candidates"]
    ]
    for produced, expected in zip(
        serialized["inline_candidates"], fx_request["inline_candidates"], strict=True
    ):
        for field in ("raw_label", "canonical_material", "material_class", "percentage"):
            if field in expected["materials"][0]:
                assert produced["materials"][0].get(field) == expected["materials"][0][field]

    # Python acceptance + golden response expectations.
    response = _post(serialized)
    assert response.status_code == 200
    body = response.json()
    assert [item["product_id"] for item in body["ranked"]] == case["expect"]["order"]
    submitted = {c["product_id"] for c in serialized["inline_candidates"]}
    assert {item["product_id"] for item in body["ranked"]} <= submitted


@needs_laravel_php
def test_laravel_taxonomy_pin_mismatch_surfaces_as_python_409(tmp_path: Path) -> None:
    case = _golden("01-single-material-preferred-match")
    products = _products_from_fixture(case)
    serialized = _serialize_via_laravel(
        tmp_path,
        products,
        case["request"]["allowed_product_ids"],
        case["request"].get("preferences", {}),
        "harness-pin-1",
        taxonomy_version="9.9.9",
    )
    assert serialized["expected_taxonomy_version"] == "9.9.9"
    response = _post(serialized)
    assert response.status_code == 409
    assert response.json()["code"] == "taxonomy_version_mismatch"
    assert response.json()["details"]["actual"] == "1.0.0"


@needs_laravel_php
def test_reason_codes_preserved_end_to_end(tmp_path: Path) -> None:
    case = _golden("01-single-material-preferred-match")
    serialized = _serialize_via_laravel(
        tmp_path,
        _products_from_fixture(case),
        case["request"]["allowed_product_ids"],
        case["request"].get("preferences", {}),
        "harness-reason-1",
    )
    response = _post(serialized)
    assert response.status_code == 200
    first = response.json()["ranked"][0]
    assert "preferred_material_match" in first["reason_codes"]


def test_harness_module_imports_cleanly() -> None:
    # Cheap guard: this module itself must stay importable without Laravel.
    assert sys.version_info >= (3, 12)

"""Unit tests for the memory-safe G6 streaming parser (chunk boundaries + fail-closed)."""

from __future__ import annotations

import json
from pathlib import Path
from typing import Any

import pytest

from tests.taxonomy.helpers import load_tool

TOOL = load_tool("extract_dataset_tuples")

CASES: list[Any] = [
    [],
    [{"a": 1}],
    [{"a": "]"}, {"b": "["}, {"c": "a,b"}],
    [{"nested": {"x": [1, 2, {"y": 'q"'}]}}],
    ["plain", 1, True, None],
    [{"unicode": "ğüşiöç İ ς"}],
    [{"text": 'comma, bracket ] and quote \\" done'}],
]


@pytest.mark.parametrize("chunk_size", [1, 2, 3, 5, 7, 16, 64, 1 << 20])
@pytest.mark.parametrize("case", CASES)
def test_iter_array_handles_chunk_boundaries(tmp_path: Path, case: Any, chunk_size: int) -> None:
    path = tmp_path / "data.json"
    path.write_text(f" \n{json.dumps(case, ensure_ascii=False)} \n", encoding="utf-8")
    assert list(TOOL.iter_array(path, chunk_size=chunk_size)) == case


def test_iter_array_rejects_missing_array(tmp_path: Path) -> None:
    path = tmp_path / "data.json"
    path.write_text('{"a": 1}', encoding="utf-8")
    with pytest.raises(ValueError, match="no JSON array"):
        list(TOOL.iter_array(path))


def test_iter_array_rejects_unterminated_array(tmp_path: Path) -> None:
    path = tmp_path / "data.json"
    path.write_text('[{"a": 1}', encoding="utf-8")
    with pytest.raises(ValueError, match="unterminated JSON array"):
        list(TOOL.iter_array(path))


def test_iter_array_rejects_invalid_json(tmp_path: Path) -> None:
    path = tmp_path / "data.json"
    path.write_text('[{"a": }]', encoding="utf-8")
    with pytest.raises(json.JSONDecodeError):
        list(TOOL.iter_array(path))


def test_iter_array_rejects_non_positive_chunk_size(tmp_path: Path) -> None:
    path = tmp_path / "data.json"
    path.write_text("[]", encoding="utf-8")
    with pytest.raises(ValueError, match="chunk_size"):
        list(TOOL.iter_array(path, chunk_size=0))

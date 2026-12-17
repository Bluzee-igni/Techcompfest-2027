"""Low-level text and scalar primitives matching PHP 8.x runtime behavior."""

from __future__ import annotations

import math
import re
import string
from collections.abc import Sized

_ASCII_WS_RE = re.compile(r"[ \t\n\r\f\v]+")
_PHP_TRIM_CHARS = " \t\n\r\x00\x0b"
_ASCII_LOWER_TABLE = str.maketrans(string.ascii_uppercase, string.ascii_lowercase)


def _php_mb_strtolower(text: str) -> str:
    """Replicate PHP mb_strtolower() UTF-8 case folding.

    PHP mb_strtolower applies full Unicode lowercasing, which matches Python
    str.lower() for the golden corpus: 'İ' -> 'i\\u0307' (i + combining dot) and
    final sigma 'Σ' -> 'ς' at word end. Do not narrow these to ASCII.
    """
    return text.lower()


def clean_material_text(raw: str) -> str:
    """Replicate MaterialTextNormalizer::normalize() input cleaning:

    $cleaned = str_replace(['™', '®'], '', $rawInput);
    $normalizedInput = mb_strtolower(trim((string) preg_replace('/\\s+/', ' ', $cleaned)));
    """
    cleaned = raw.replace("\u2122", "").replace("\u00ae", "")
    collapsed = _ASCII_WS_RE.sub(" ", cleaned)
    trimmed = collapsed.strip(_PHP_TRIM_CHARS)
    return _php_mb_strtolower(trimmed)


def ascii_lower(text: str) -> str:
    """Replicate PHP 8.x strtolower(): ASCII A-Z -> a-z only."""
    return text.translate(_ASCII_LOWER_TABLE)


def php_empty(value: object) -> bool:
    """Replicate PHP empty($value) on decoded JSON / scalar / container values."""
    if value is None:
        return True
    if isinstance(value, bool):
        return not value
    if isinstance(value, (int, float)):
        return value == 0
    if isinstance(value, str):
        return value == "" or value == "0"
    if isinstance(value, Sized):
        return len(value) == 0
    return False


def php_scalar_to_str(value: object) -> str:
    """Replicate PHP `is_scalar($v) ? (string) $v : get_debug_type($v)` on JSON-like values."""
    if isinstance(value, bool):
        return "1" if value else ""
    if isinstance(value, int):
        return str(value)
    if isinstance(value, float):
        if math.isfinite(value) and value.is_integer():
            return str(int(value))
        return str(value)
    if isinstance(value, str):
        return value
    if value is None:
        return "null"
    if isinstance(value, (list, tuple, dict)):
        return "array"
    return type(value).__name__

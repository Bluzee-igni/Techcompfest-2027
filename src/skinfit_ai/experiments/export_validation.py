"""Fail-closed validation for Laravel evidence export documents (Stage 5.8).

The validator operates on the raw exported document (before InteractionRecord
construction) and returns human-readable error codes. Empty list means the
document may proceed to ``records_from_extraction``. Unknown provenance is
rejected: only explicitly synthetic documents or documents whose metadata
claims verified production provenance pass the provenance gate.
"""

from __future__ import annotations

import json
from datetime import datetime

from skinfit_ai.experiments.interactions import SCHEMA_VERSION

_ALLOWED_RECORD_KEYS = {
    "user_id",
    "item_id",
    "interaction_type",
    "timestamp",
    "event_id",
    "context",
}
_ALLOWED_CONTEXT_KEYS = {"weather_bucket", "activity_bucket"}
_FORBIDDEN_KEY_FRAGMENTS = ("email", "secret", "token", "password", "phone", "address")
_WEATHER_BUCKETS = {"hot", "cold", "mild", "unknown", "any"}


def _walk_keys(node: object, path: str, errors: list[str]) -> None:
    if isinstance(node, dict):
        for key, value in node.items():
            lowered = str(key).lower()
            if any(fragment in lowered for fragment in _FORBIDDEN_KEY_FRAGMENTS):
                errors.append(f"forbidden_key:{path}.{key}")
            _walk_keys(value, f"{path}.{key}", errors)
    elif isinstance(node, list):
        for index, value in enumerate(node):
            _walk_keys(value, f"{path}[{index}]", errors)


def validate_export_document(document: object) -> list[str]:
    """Return validation error codes for an export document ([] means valid)."""
    errors: list[str] = []
    if not isinstance(document, dict):
        return ["document_not_object"]

    _walk_keys(document, "$", errors)
    serialized = json.dumps(document, default=str)
    if "@" in serialized:
        errors.append("possible_pii_email")

    metadata = document.get("metadata")
    if not isinstance(metadata, dict):
        errors.append("missing_metadata")
        metadata = {}
    if metadata.get("schema_version") != SCHEMA_VERSION:
        errors.append("unsupported_schema_version")

    synthetic_raw = metadata.get("synthetic")
    provenance = metadata.get("provenance")
    if not isinstance(synthetic_raw, bool):
        errors.append("invalid_metadata_type:synthetic")
    elif provenance is None:
        errors.append("missing_provenance")
    elif (
        synthetic_raw is True
        and provenance != "synthetic-fixture"
        or synthetic_raw is False
        and provenance == "synthetic-fixture"
    ):
        errors.append("synthetic_provenance_mismatch")
    elif synthetic_raw is False and provenance != "production-verified":
        errors.append("provenance_unverified")

    records = document.get("records")
    if not isinstance(records, list):
        errors.append("records_not_list")
        return errors

    seen: set[tuple[str, str, str, str]] = set()
    for index, record in enumerate(records):
        prefix = f"records[{index}]"
        if not isinstance(record, dict):
            errors.append(f"{prefix}:not_object")
            continue
        extra = set(record) - _ALLOWED_RECORD_KEYS
        if extra:
            errors.append(f"{prefix}:unexpected_keys:{','.join(sorted(extra))}")
        user_id = record.get("user_id")
        if not isinstance(user_id, str) or not user_id.startswith("u_"):
            errors.append(f"{prefix}:user_id_not_pseudonymous")
        item_id = record.get("item_id")
        if not isinstance(item_id, str) or not item_id.strip() or len(item_id) > 255:
            errors.append(f"{prefix}:invalid_item_id")
        if (
            not isinstance(record.get("interaction_type"), str)
            or not str(record.get("interaction_type")).strip()
        ):
            errors.append(f"{prefix}:invalid_interaction_type")
        stamp_raw = record.get("timestamp")
        stamp: datetime | None = None
        if isinstance(stamp_raw, str):
            try:
                stamp = datetime.fromisoformat(stamp_raw)
            except ValueError:
                stamp = None
        if stamp is None or stamp.tzinfo is None or stamp.utcoffset() is None:
            errors.append(f"{prefix}:timestamp_not_timezone_aware")
        elif stamp.minute != 0 or stamp.second != 0:
            errors.append(f"{prefix}:timestamp_not_hour_floored")
        event_id = record.get("event_id")
        if event_id is not None and not (isinstance(event_id, str) and event_id.startswith("e_")):
            errors.append(f"{prefix}:event_id_not_pseudonymous")
        context = record.get("context")
        if context is not None:
            if not isinstance(context, dict):
                errors.append(f"{prefix}:context_not_object")
            else:
                bad = set(context) - _ALLOWED_CONTEXT_KEYS
                if bad:
                    errors.append(f"{prefix}:context_keys_not_allowlisted:{','.join(sorted(bad))}")
                weather = context.get("weather_bucket")
                if weather is not None and weather not in _WEATHER_BUCKETS:
                    errors.append(f"{prefix}:invalid_weather_bucket")
        identity = (
            str(record.get("user_id", "")),
            str(record.get("item_id", "")),
            str(record.get("interaction_type", "")),
            str(record.get("timestamp", "")),
        )
        if identity in seen:
            errors.append(f"{prefix}:duplicate_record")
        seen.add(identity)
    return errors

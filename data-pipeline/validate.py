"""Reusable schema-configurable validation helpers."""

from collections import Counter


def find_duplicates(items: list[dict], field: str) -> list[str]:
    """Return duplicated non-empty values for a given field."""
    counts = Counter(item.get(field) for item in items if item.get(field))
    return [val for val, cnt in counts.items() if cnt > 1]


def count_missing(items: list[dict]) -> dict[str, int]:
    """Count null, empty-string, or empty-list values for each field."""
    if not items:
        return {}
    keys = list(items[0].keys())
    return {
        k: sum(1 for item in items if item.get(k) in (None, "", []))
        for k in keys
    }


def validate_dataset(
    items: list[dict],
    required_fields: list[str],
    allowed_categories: set[str] | None = None,
    category_field: str = "category",
    unique_fields: list[str] | None = None,
    expected_count: int | None = None,
) -> dict:
    """Validate normalized items against configurable schema rules."""
    total = len(items)
    missing = count_missing(items)

    required_failures = {
        field: missing.get(field, total)
        for field in required_fields
        if missing.get(field, total) > 0
    }

    duplicates = {
        field: find_duplicates(items, field)
        for field in (unique_fields or [])
    }

    category_dist = Counter(item.get(category_field) for item in items)
    invalid_categories = (
        {c: cnt for c, cnt in category_dist.items() if c not in allowed_categories}
        if allowed_categories is not None
        else {}
    )

    count_mismatch = expected_count is not None and total != expected_count
    has_duplicates = any(len(vals) > 0 for vals in duplicates.values())
    passed = not (
        required_failures or has_duplicates or invalid_categories or count_mismatch
    )

    return {
        "passed": passed,
        "total": total,
        "expected_count": expected_count,
        "required_failures": required_failures,
        "duplicates": {k: len(v) for k, v in duplicates.items()},
        "category_distribution": dict(category_dist),
        "invalid_categories": invalid_categories,
        "missing_counts": missing,
    }


def print_validation_summary(report: dict, rejected: list[dict] | None = None) -> None:
    """Print a concise validation summary to stdout."""
    print("=== VALIDATION SUMMARY ===")
    print(f"Total items:      {report['total']}")
    if rejected is not None:
        print(f"Rejected items:   {len(rejected)}")
    print(f"Duplicates:       {report['duplicates']}")
    print(f"Required fails:   {report['required_failures'] or 'None'}")
    print(f"Invalid cats:     {report['invalid_categories'] or 'None'}")
    print("\nCategory distribution:")
    for cat, cnt in sorted(report["category_distribution"].items()):
        print(f"  - {cat}: {cnt}")

    if rejected:
        reasons = Counter(r.get("rejection_reason") for r in rejected)
        print("\nTop rejection reasons:")
        for reason, cnt in reasons.most_common(15):
            print(f"  - {reason}: {cnt}")

    print("\nVALIDATION PASSED" if report["passed"] else "\nVALIDATION FAILED")

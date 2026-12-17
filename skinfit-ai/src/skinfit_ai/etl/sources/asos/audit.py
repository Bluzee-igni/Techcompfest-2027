import csv
import json
from pathlib import Path
from collections import defaultdict

import sys
_SRC_DIR = Path(__file__).resolve().parents[3]
if str(_SRC_DIR) not in sys.path:
    sys.path.insert(0, str(_SRC_DIR))

from skinfit_ai.etl.paths import resolve_datasets_root

BASE_DIR = resolve_datasets_root() / "asos"
RAW_FILE = BASE_DIR / "raw" / "products_asos.csv"
OUTPUT_DIR = BASE_DIR / "processed"

FIELDS = [
    "url",
    "name",
    "size",
    "category",
    "price",
    "color",
    "sku",
    "description",
    "images",
]


def load_data():
    with RAW_FILE.open(encoding="utf-8-sig", newline="") as file:
        return list(csv.DictReader(file))


def fingerprint(row):
    return tuple(
        (row.get(field) or "").strip()
        for field in FIELDS
    )


def group_by_field(rows, field):
    groups = defaultdict(list)

    for index, row in enumerate(rows):
        value = (row.get(field) or "").strip()

        if value:
            groups[value].append({
                "row_number": index + 2,
                "data": row,
            })

    return groups


def main():
    rows = load_data()

    exact_groups = defaultdict(list)

    for index, row in enumerate(rows):
        exact_groups[fingerprint(row)].append(index + 2)

    identical = [
        {
            "row_numbers": indexes,
            "duplicate_count": len(indexes) - 1,
        }
        for indexes in exact_groups.values()
        if len(indexes) > 1
    ]

    url_groups = group_by_field(rows, "url")
    sku_groups = group_by_field(rows, "sku")

    url_conflicts = {
        key: value
        for key, value in url_groups.items()
        if len({fingerprint(item["data"]) for item in value}) > 1
    }

    sku_conflicts = {
        key: value
        for key, value in sku_groups.items()
        if len({fingerprint(item["data"]) for item in value}) > 1
    }

    missing = []

    for index, row in enumerate(rows):
        empty_fields = [
            field for field in FIELDS
            if not (row.get(field) or "").strip()
        ]

        if empty_fields:
            missing.append({
                "row_number": index + 2,
                "missing_fields": empty_fields,
            })

    report = {
        "total_rows": len(rows),
        "identical_duplicate_groups": identical,
        "url_conflict_groups": url_conflicts,
        "sku_conflict_groups": sku_conflicts,
        "incomplete_rows": missing,
    }

    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)
    output_file = OUTPUT_DIR / "audit_report.json"

    with output_file.open("w", encoding="utf-8") as file:
        json.dump(report, file, indent=2, ensure_ascii=False)

    print("=== ASOS DATA AUDIT ===")
    print(f"Total produk: {len(rows)}")
    print(f"Grup duplikasi identik: {len(identical)}")
    print(f"Konflik URL: {len(url_conflicts)}")
    print(f"Konflik SKU: {len(sku_conflicts)}")
    print(f"Baris tidak lengkap: {len(missing)}")
    print(f"\nLaporan tersimpan: {output_file}")


if __name__ == "__main__":
    main()

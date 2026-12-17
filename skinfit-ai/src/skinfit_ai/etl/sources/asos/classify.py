import csv
import json
from collections import defaultdict
from pathlib import Path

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


def fingerprint(row):
    return tuple((row.get(field) or "").strip() for field in FIELDS)


def main():
    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)

    with RAW_FILE.open(encoding="utf-8-sig", newline="") as file:
        rows = list(csv.DictReader(file))

    url_groups = defaultdict(list)
    sku_groups = defaultdict(list)

    for index, row in enumerate(rows):
        row_number = index + 2
        url = (row.get("url") or "").strip()
        sku = (row.get("sku") or "").strip()

        if url:
            url_groups[url].append(row_number)

        if sku:
            sku_groups[sku].append(row_number)

    url_conflicts = {
        url
        for url, indexes in url_groups.items()
        if len({fingerprint(rows[index - 2]) for index in indexes}) > 1
    }

    sku_conflicts = {
        sku
        for sku, indexes in sku_groups.items()
        if len({fingerprint(rows[index - 2]) for index in indexes}) > 1
    }

    conflicted = []
    incomplete = []
    candidates = []

    for index, row in enumerate(rows):
        url = (row.get("url") or "").strip()
        sku = (row.get("sku") or "").strip()

        missing = [
            field for field in FIELDS
            if not (row.get(field) or "").strip()
        ]

        reasons = []

        if url in url_conflicts:
            reasons.append("url_conflict")

        if sku in sku_conflicts:
            reasons.append("sku_conflict")

        if missing:
            reasons.append("incomplete")

        record = {
            "row_number": index + 2,
            "reasons": reasons,
            "data": row,
        }

        if "incomplete" in reasons:
            incomplete.append(record)

        if "url_conflict" in reasons or "sku_conflict" in reasons:
            conflicted.append(record)

        if not reasons:
            candidates.append(record)

    outputs = {
        "valid_candidates.json": candidates,
        "conflicted.json": conflicted,
        "incomplete.json": incomplete,
    }

    for filename, data in outputs.items():
        with (OUTPUT_DIR / filename).open("w", encoding="utf-8") as file:
            json.dump(data, file, indent=2, ensure_ascii=False)

    print("=== CLASSIFICATION ===")
    print("Total baris:", len(rows))
    print("Kandidat tanpa konflik dasar:", len(candidates))
    print("Baris terlibat konflik:", len(conflicted))
    print("Baris tidak lengkap:", len(incomplete))
    print("\nHasil tersimpan di:", OUTPUT_DIR)


if __name__ == "__main__":
    main()

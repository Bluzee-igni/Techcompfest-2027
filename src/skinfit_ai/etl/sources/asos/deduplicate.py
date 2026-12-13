import json
from pathlib import Path

import sys
_SRC_DIR = Path(__file__).resolve().parents[3]
if str(_SRC_DIR) not in sys.path:
    sys.path.insert(0, str(_SRC_DIR))

from skinfit_ai.etl.paths import resolve_datasets_root

BASE_DIR = resolve_datasets_root() / "asos"
INPUT_FILE = BASE_DIR / "processed" / "valid_candidates.json"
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
    return tuple(
        (row.get(field) or "").strip()
        for field in FIELDS
    )


def main():
    with INPUT_FILE.open(encoding="utf-8") as file:
        records = json.load(file)

    seen = set()
    cleaned = []
    duplicates = []

    for record in records:
        key = fingerprint(record["data"])

        if key in seen:
            duplicates.append(record)
            continue

        seen.add(key)
        cleaned.append(record)

    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)

    with (OUTPUT_DIR / "deduplicated.json").open("w", encoding="utf-8") as file:
        json.dump(cleaned, file, indent=2, ensure_ascii=False)

    with (OUTPUT_DIR / "duplicates.json").open("w", encoding="utf-8") as file:
        json.dump(duplicates, file, indent=2, ensure_ascii=False)

    print("=== DEDUPLICATION ===")
    print("Sebelum:", len(records))
    print("Duplikat dipisahkan:", len(duplicates))
    print("Sesudah:", len(cleaned))


if __name__ == "__main__":
    main()

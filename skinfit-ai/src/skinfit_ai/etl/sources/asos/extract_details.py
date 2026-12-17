import ast
import json
from pathlib import Path
from collections import Counter

import sys
_SRC_DIR = Path(__file__).resolve().parents[3]
if str(_SRC_DIR) not in sys.path:
    sys.path.insert(0, str(_SRC_DIR))

from skinfit_ai.etl.paths import resolve_datasets_root

BASE_DIR = resolve_datasets_root() / "asos"
INPUT_FILE = BASE_DIR / "processed" / "deduplicated.json"
OUTPUT_DIR = BASE_DIR / "processed"

FIELDS = [
    "Product Details",
    "About Me",
    "Look After Me",
    "Size & Fit",
    "Brand",
]


def parse_description(description):
    if not isinstance(description, str):
        return None

    try:
        parsed = ast.literal_eval(description)
    except (ValueError, SyntaxError):
        return None

    if not isinstance(parsed, list):
        return None

    extracted = {}

    for item in parsed:
        if not isinstance(item, dict):
            continue

        for key, value in item.items():
            if key in FIELDS:
                extracted[key] = value

    return extracted


def main():
    with INPUT_FILE.open(encoding="utf-8") as file:
        records = json.load(file)

    extracted_records = []
    failed_records = []
    field_counts = Counter()

    for record in records:
        data = record["data"]
        description = parse_description(data.get("description"))

        if description is None:
            failed_records.append(record)
            continue

        for field in FIELDS:
            if description.get(field):
                field_counts[field] += 1

        extracted_records.append({
            **record,
            "extracted": description,
        })

    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)

    with (OUTPUT_DIR / "extracted_details.json").open(
        "w", encoding="utf-8"
    ) as file:
        json.dump(
            extracted_records,
            file,
            indent=2,
            ensure_ascii=False
        )

    with (OUTPUT_DIR / "extraction_failed.json").open(
        "w", encoding="utf-8"
    ) as file:
        json.dump(
            failed_records,
            file,
            indent=2,
            ensure_ascii=False
        )

    print("=== EXTRACTION REPORT ===")
    print("Total input:", len(records))
    print("Berhasil diekstrak:", len(extracted_records))
    print("Gagal diproses:", len(failed_records))

    print("\n=== KETERSEDIAAN FIELD ===")

    for field in FIELDS:
        count = field_counts[field]
        percentage = count / len(records) * 100 if records else 0

        print(f"{field}: {count} ({percentage:.2f}%)")


if __name__ == "__main__":
    main()

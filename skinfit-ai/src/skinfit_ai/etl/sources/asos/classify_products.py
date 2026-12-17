import json
import re
from collections import Counter
from pathlib import Path


import sys
_SRC_DIR = Path(__file__).resolve().parents[3]
if str(_SRC_DIR) not in sys.path:
    sys.path.insert(0, str(_SRC_DIR))

from skinfit_ai.etl.paths import resolve_datasets_root

BASE_DIR = resolve_datasets_root() / "asos"
INPUT_FILE = BASE_DIR / "processed" / "extracted_details.json"
OUTPUT_DIR = BASE_DIR / "processed"


# Lima produk dress yang sudah diperiksa secara manual (dipulihkan sebagai one_piece).
ONE_PIECE_PRODUCT_CODES = {
    "126319417",
    "119983897",
    "122690411",
    "120694945",
    "121293606",
}

EXCLUDED_PRODUCT_CODES: set[str] = set()

# Keputusan audit manual Tahap 4 yang harus tetap dipertahankan.
MANUAL_ACCEPTED_OVERRIDES = {
    4844: "outer",
    29607: "outer",
    18500: "bottom",
    30370: "outer",
    30374: "outer",
    30513: "outer",
    30573: "outer",
    30645: "outer",
}

MANUAL_EXCLUDED_ROWS = {17032, 17407, 18093, 18287, 18636, 30522}
MANUAL_REVIEW_ROWS = {30301}


# Produk yang tidak termasuk cakupan rekomendasi busana.
EXCLUDED_RULES = [
    "bodysuit",
    "bodysuits",
    "lingerie",
    "bra",
    "bras",
    "sports bra",
    "bralette",
    "bralettes",
    "bralet",
    "bralets",
    "brief",
    "briefs",
    "thong",
    "thongs",
    "underwear",
    "shapewear",
    "shaping shorts",
    "power short",
    "suspender",
    "suspender belt",
    "suspender belts",
    "pyjama",
    "pyjamas",
    "pyjama top",
    "pyjama tops",
    "pyjama set",
    "pajama",
    "pajamas",
    "pajama set",
    "sleep set",
    "nightdress",
    "night dress",
    "nightwear",
    "sleepwear",
    "dressing gown",
    "swimwear",
    "bikini",
    "swimsuit",
    "swim suit",
    "swim dress",
    "beach dress",
    "beach maxi dress",
    "beach midi dress",
    "beach midaxi dress",
    "beach mini dress",
    "beach shirt dress",
    "beach smock dress",
    "beach wrap dress",
    "beach mesh dress",
    "beach sundress",
    "beach over shirt",
    "beach cover-up",
    "beach cover up",
    "cover-up",
    "cover up",
    "socks",
    "tights",
    "stockings",
    "accessories",
    "bum bag",
    "beanie",
    "bracelet",
    "nipple covers",
    "stick on cups",
    "thigh tape",
    "tracksuit set",
    "jogger set",
    "ski suit",
]


# Prioritas klasifikasi:
# one_piece > outer > bottom > shoes > hijab > top
RULES = {
    "one_piece": [
        "dress",
        "dresses",
        "dresss",
        "sundress",
        "shirt dress",
        "shirtdress",
        "jumper dress",
        "t-shirt dress",
        "t shirt dress",
        "hoodie dress",
        "blazer dress",
        "sweater dress",
        "maxi dress",
        "midi dress",
        "mini dress",
        "jumpsuit",
        "jumpsuits",
        "playsuit",
        "playsuits",
        "dungarees",
        "romper",
        "rompers",
    ],
    "outer": [
        "jacket",
        "jackets",
        "coat",
        "coats",
        "raincoat",
        "rain mac",
        "mac coat",
        "mac",
        "trench",
        "trench coat",
        "puffer",
        "anorak",
        "windbreaker",
        "bomber",
        "blazer",
        "parka",
        "shacket",
        "gilet",
        "gilets",
        "waistcoat",
        "overcoat",
        "duffle coat",
        "fleece jacket",
        "track jacket",
        "shirt jacket",
        "jacket shirt",
        "aviator",
        "varsity jacket",
        "letterman jacket",
        "duster",
        "shrug",
        "cape coat",
        "poncho",
        "kimono",
        "kimonos",
        "cardigan",
        "cardigans",
        "cardi",
        "hoodie",
        "hoodies",
        "sweatshirt",
        "sweatshirts",
        "sweater",
        "sweaters",
        "jumper",
        "jumpers",
    ],
    "bottom": [
        "trousers",
        "trouser",
        "pants",
        "pant",
        "jeans",
        "jean",
        "leggings",
        "legging",
        "joggers",
        "jogger",
        "shorts",
        "skirt",
        "skirts",
        "skort",
        "skorts",
        "flares",
        "sweatpants",
        "track pants",
        "track pant",
        "cargo pants",
        "wide leg trousers",
        "wide leg jeans",
    ],
    "shoes": [
        "trainer",
        "trainers",
        "sneaker",
        "sneakers",
        "shoe",
        "shoes",
        "boots",
        "boot",
        "sandal",
        "sandals",
        "heels",
        "heel",
        "loafers",
        "mules",
        "slippers",
        "flats",
        "ballet flats",
        "clogs",
        "espadrilles",
    ],
    "hijab": [
        "hijab",
        "hijabs",
        "headscarf",
        "headscarves",
    ],
    "top": [
        "shrug top",
        "t shirt",
        "tee",
        "shirt",
        "shirts",
        "blouse",
        "blouses",
        "top",
        "tops",
        "vest",
        "vests",
        "polo",
        "polo shirt",
        "cami",
        "camisole",
        "tank top",
        "tank",
        "tunic",
        "tunic top",
        "crop top",
        "crop tops",
        "sports top",
    ],
}


# Pemetaan Product Details sebagai fallback (setelah normalisasi prefiks ukuran).
DETAILS_MAPPING = {
    "tops": "top",
    "top": "top",
    "shirts": "top",
    "shirt": "top",
    "t shirts": "top",
    "t shirt": "top",
    "polo top": "top",
    "vest": "top",
    "vests": "top",
    "blouse": "top",
    "blouses": "top",
    "crop tops": "top",
    "crop top": "top",
    "tank": "top",
    "tank tops": "top",
    "tank top": "top",
    "sports top": "top",
    "cami top": "top",
    "coats and jackets": "outer",
    "coats": "outer",
    "coat": "outer",
    "jackets": "outer",
    "jacket": "outer",
    "denim jacket": "outer",
    "blazer": "outer",
    "blazers": "outer",
    "gilets": "outer",
    "gilet": "outer",
    "shacket": "outer",
    "raincoat": "outer",
    "kimono": "outer",
    "kimonos": "outer",
    "fleece": "outer",
    "jumpers": "outer",
    "jumper": "outer",
    "jumpers and cardigans": "outer",
    "cardigans": "outer",
    "cardigan": "outer",
    "hoodies": "outer",
    "hoodie": "outer",
    "hoodies and sweatshirts": "outer",
    "sweatshirts": "outer",
    "sweatshirt": "outer",
    "trousers and leggings": "bottom",
    "trousers": "bottom",
    "leggings": "bottom",
    "legging shorts": "bottom",
    "joggers": "bottom",
    "shorts": "bottom",
    "denim shorts": "bottom",
    "jeans": "bottom",
    "skirts": "bottom",
    "skirt": "bottom",
    "mini skirt": "bottom",
    "skort": "bottom",
    "flares": "bottom",
    "shoes": "shoes",
    "trainers": "shoes",
    "boots": "shoes",
    "sandals": "shoes",
    "dresses": "one_piece",
    "dress": "one_piece",
    "mini dress": "one_piece",
    "midi dress": "one_piece",
    "maxi dress": "one_piece",
    "shirt dress": "one_piece",
    "t shirt dress": "one_piece",
    "workwear dresses": "one_piece",
    "jumpsuits and playsuits": "one_piece",
    "jumpsuit": "one_piece",
    "jumpsuits": "one_piece",
    "playsuit": "one_piece",
    "playsuits": "one_piece",
    "dungarees": "one_piece",
}


EXCLUDED_DETAILS = {
    "lingerie and nightwear",
    "lingerie",
    "lingerie accessory",
    "lingerie bodies",
    "lingerie body",
    "nightwear",
    "night dress",
    "swimwear and beachwear",
    "swimwear",
    "beachwear",
    "beach cover up",
    "beach dress",
    "accessories",
    "bodysuit",
    "bodysuits",
    "body",
    "bodies",
    "bralet",
    "bralets",
    "bra",
    "bras",
    "sports bra",
    "briefs",
    "brief",
    "briefs multipack",
    "thong",
    "thongs",
    "thong multipack",
    "suspender",
    "suspender belt",
    "suspender belts",
    "suspender set",
    "shapewear",
    "shaping shorts",
    "power short",
    "nipple covers",
    "pyjama set",
    "pyjama top",
    "pyjama tops",
    "pyjamas",
    "sleep set",
    "dressing gown",
    "robe",
    "teddy",
    "socks and tights",
    "tracksuit set",
    "twin set",
}

SIZE_PREFIXES = (
    "plus size ",
    "petite ",
    "tall ",
    "maternity ",
    "fuller bust ",
)


def normalize(value):
    value = str(value or "").lower()
    value = value.replace("&", " and ")
    value = re.sub(r"[^a-z0-9\s]", " ", value)
    return re.sub(r"\s+", " ", value).strip()


def matches(text, keyword):
    text = normalize(text)
    keyword = normalize(keyword)

    if not text or not keyword:
        return False

    return bool(re.search(r"\b" + re.escape(keyword) + r"\b", text))


def contains_any(text, keywords):
    return any(matches(text, keyword) for keyword in keywords)


def get_product_code(details):
    match = re.search(r"Product Code:\s*(\d+)", str(details))
    return match.group(1) if match else None


def strip_size_prefixes(details_type):
    cleaned = details_type
    changed = True
    while changed:
        changed = False
        for prefix in SIZE_PREFIXES:
            if cleaned.startswith(prefix):
                cleaned = cleaned[len(prefix):].strip()
                changed = True
    return cleaned


def get_details_type(details):
    """Ambil dan normalisasi label sebelum kata 'by' dari Product Details."""
    details = str(details or "")
    product_type = details.split(" by ")[0].strip()
    return strip_size_prefixes(normalize(product_type))


def strip_brand_from_name(name_norm, brand_raw, details):
    """Hapus nama brand dari nama produk sebelum pencocokan keyword."""
    candidates = []
    if brand_raw:
        candidates.append(normalize(brand_raw))
    if " by " in str(details):
        # Ambil potongan awal setelah ' by ' sebagai kandidat brand tambahan.
        after_by = str(details).split(" by ", 1)[1].strip()
        first_line = after_by.split("\n", 1)[0].strip()
        if first_line:
            candidates.append(normalize(" ".join(first_line.split()[:3])))

    # Tambahkan brand yang diketahui mengandung kata kategori (mis. Tommy Jeans).
    candidates.append("tommy jeans")

    cleaned = name_norm
    for brand in sorted({c for c in candidates if c}, key=len, reverse=True):
        cleaned = re.sub(r"\b" + re.escape(brand) + r"\b", " ", cleaned)
    return re.sub(r"\s+", " ", cleaned).strip()


def is_teddy_lingerie(name_norm, details_norm, details_type):
    if details_type == "teddy":
        return True
    if matches(name_norm, "teddy") and any(
        w in details_norm for w in ("lingerie", "bodysuit", "thong", "brief")
    ):
        return True
    return False


def classify(record):
    row_number = record.get("row_number")
    if row_number in MANUAL_ACCEPTED_OVERRIDES:
        return "accepted", MANUAL_ACCEPTED_OVERRIDES[row_number]
    if row_number in MANUAL_EXCLUDED_ROWS:
        return "excluded", None
    if row_number in MANUAL_REVIEW_ROWS:
        return "review", None

    data = record.get("data", {})
    extracted = record.get("extracted", {})

    raw_name = data.get("name", "")
    name_norm = normalize(raw_name)
    details = str(extracted.get("Product Details", ""))
    details_norm = normalize(details)
    brand_raw = extracted.get("Brand", "")

    product_code = get_product_code(details)
    details_type = get_details_type(details)
    cleaned_name = strip_brand_from_name(name_norm, brand_raw, details)

    # 1. Pengecualian berdasarkan kode produk & pemulihan one_piece terverifikasi.
    if product_code in EXCLUDED_PRODUCT_CODES:
        return "excluded", None
    if product_code in ONE_PIECE_PRODUCT_CODES:
        return "accepted", "one_piece"

    # 2. Pengecualian yang harus menang atas aturan kategori.
    if contains_any(name_norm, EXCLUDED_RULES) or details_type in EXCLUDED_DETAILS:
        return "excluded", None

    if is_teddy_lingerie(name_norm, details_norm, details_type):
        return "excluded", None

    # Penanganan co-ord set: jika benar-benar satu set (bukan sold separately) dan
    # tidak jelas sebagai satu item di DETAILS_MAPPING, keluarkan.
    has_sold_separately = "sold separately" in details.lower()
    if details_type in {"co ord set", "co ords", "tracksuits"} and not has_sold_separately:
        return "excluded", None

    # Jika Product Details secara eksplisit adalah kategori dress/jumpsuit, utamakan one_piece
    # sebelum fallback pencocokan nama 'top' (menghindari 'cami maxi dresss' masuk top).
    if details_type in {
        "dresses",
        "dress",
        "mini dress",
        "midi dress",
        "maxi dress",
        "shirt dress",
        "t shirt dress",
        "workwear dresses",
        "jumpsuits and playsuits",
    }:
        return "accepted", "one_piece"

    # Guard khusus 'shrug top': tetap masuk 'top' meskipun mengandung kata 'shrug'.
    if matches(cleaned_name, "shrug top"):
        return "accepted", "top"

    # 3. Klasifikasi berdasarkan nama produk yang sudah dibersihkan dari brand.
    for category in ["one_piece", "outer", "bottom", "shoes", "hijab", "top"]:
        if contains_any(cleaned_name, RULES[category]):
            return "accepted", category

    # 4. Fallback berdasarkan Product Details yang sudah dinormalisasi.
    if details_type in DETAILS_MAPPING:
        return "accepted", DETAILS_MAPPING[details_type]

    # 5. Produk yang masih ambigu masuk ke review.
    return "review", None


def save_json(filename, records):
    path = OUTPUT_DIR / filename

    with open(path, "w", encoding="utf-8") as file:
        json.dump(records, file, ensure_ascii=False, indent=2)


def main():
    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)

    if not INPUT_FILE.exists():
        raise FileNotFoundError(f"File input tidak ditemukan: {INPUT_FILE}")

    with open(INPUT_FILE, "r", encoding="utf-8") as file:
        records = json.load(file)

    accepted = []
    excluded = []
    review = []

    category_counts = Counter()

    for record in records:
        status, category = classify(record)

        if status == "accepted":
            record["category"] = category
            accepted.append(record)
            category_counts[category] += 1

        elif status == "excluded":
            record.pop("category", None)
            excluded.append(record)

        else:
            record.pop("category", None)
            review.append(record)

    save_json("accepted.json", accepted)
    save_json("excluded.json", excluded)
    save_json("review.json", review)

    print("\n=== HASIL KLASIFIKASI ASOS ===")
    print(f"Total input : {len(records)}")
    print(f"Accepted    : {len(accepted)}")
    print(f"Excluded    : {len(excluded)}")
    print(f"Review      : {len(review)}")

    print("\n=== ACCEPTED BERDASARKAN KATEGORI ===")
    for category, count in sorted(category_counts.items()):
        print(f"{category:10}: {count}")

    print("\n=== VALIDASI JUMLAH ===")
    total_output = len(accepted) + len(excluded) + len(review)
    print(f"Total output: {total_output}")
    print(f"Sesuai input: {total_output == len(records)}")


if __name__ == "__main__":
    main()

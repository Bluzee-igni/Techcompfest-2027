import json
import re
from collections import Counter
from pathlib import Path


BASE_DIR = Path(__file__).resolve().parent.parent
INPUT_FILE = BASE_DIR / "processed" / "extracted_details.json"
OUTPUT_DIR = BASE_DIR / "processed"


# Lima produk dress yang sudah diperiksa secara manual.
EXCLUDED_PRODUCT_CODES = {
    "126319417",
    "119983897",
    "122690411",
    "120694945",
    "121293606",
}


# Produk yang tidak termasuk cakupan rekomendasi busana.
EXCLUDED_RULES = [
    "dress",
    "dresses",
    "sundress",
    "shirt dress",
    "shirtdress",
    "jumper dress",
    "t-shirt dress",
    "hoodie dress",
    "blazer dress",
    "jumpsuit",
    "playsuit",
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
]


# Prioritas klasifikasi:
# outer > bottom > shoes > hijab > top
RULES = {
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
    "dresses",
    "dress",
    "mini dress",
    "midi dress",
    "maxi dress",
    "beach dress",
    "shirt dress",
    "t shirt dress",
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
    "jumpsuits and playsuits",
    "jumpsuit",
    "playsuit",
    "tracksuit set",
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

    # 1. Pengecualian berdasarkan kode produk.
    if product_code in EXCLUDED_PRODUCT_CODES:
        return "excluded", None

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

    # Guard khusus 'shrug top': tetap masuk 'top' meskipun mengandung kata 'shrug'.
    if matches(cleaned_name, "shrug top"):
        return "accepted", "top"

    # 3. Klasifikasi berdasarkan nama produk yang sudah dibersihkan dari brand.
    for category in ["outer", "bottom", "shoes", "hijab", "top"]:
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

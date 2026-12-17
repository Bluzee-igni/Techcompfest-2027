"""Pure attribute cleaning and extraction functions for Unified Product Catalog normalization."""

import ast
import html
import re
import sys
from pathlib import Path
from urllib.parse import urlparse

_SRC_DIR = Path(__file__).resolve().parents[2]
if str(_SRC_DIR) not in sys.path:
    sys.path.insert(0, str(_SRC_DIR))

from skinfit_ai.etl.mappings import (
    CANONICAL_CATEGORIES,
    CANONICAL_FIBER_TAXONOMY,
    CATEGORY_NORMALIZATION_MAP,
    CORE_COLOR_KEYWORDS,
    FIBER_ALIAS_MAP,
    FIBER_CANONICAL_MAP,
    KNOWN_FIBERS,
    NON_COLOR_LABELS,
    SHARED_COLOR_FAMILY_MAP,
    SIZE_PREFIXES,
    UNCERTAIN_FIBER_TERMS,
    WFC_CURATED_STYLE_TAGS,
    normalize_material_lookup_key,
)

BRAND_LINE_SUFFIX_RE = re.compile(
    r"(?:\s+\b(?:Plus\s+Size|Plus|Curve|Petite|Tall|Maternity|Exclusive|Training|High\s+neck)\b)+$",
    re.IGNORECASE,
)

ASOS_BULLET_STARTER_RE = re.compile(
    r"([a-z0-9&])("
    r"Exclusive\s+to\s+ASOS|Training\s+is|Jacket\s+upgrade|Corset\s+style|High\s+neck|"
    r"Low-key|Throw\s+on|Welcome\s+to|Part\s+of|Love\s+at|Stand\s+out|Your\s+new|"
    r"The\s+scroll|Cosy\s+never|Waist-up|Laid-back|Coming\s+soon|Save\s+it|"
    r"Mid-season|For\s+the|Basket-worthy|Elevate\s+your|Dreaming\s+of|Thanks,|"
    r"All-over|Square\s+neck|Round\s+neck|V-neck|Crew\s+neck|Notch\s+lapel"
    r")"
)

_MODIFIER_PATTERN = (
    r"(?:(?:premium|synthetic|mineral\s+washed|mineral|washed|pure|soft|lightweight|"
    r"heavyweight|stretch|stretchy|knitted|woven|ribbed|brushed)\s+)*"
)
def _fiber_phrase_regex(phrase: str) -> str:
    parts = [re.escape(p) for p in phrase.split()]
    return r"[™®]?\s+".join(parts)


_FIBER_ALT = "|".join(
    _fiber_phrase_regex(f) for f in sorted(KNOWN_FIBERS, key=len, reverse=True)
)
FIBER_PAIR_RE = re.compile(
    r"(\d{1,3}(?:\.\d+)?)\s*%\s*" + _MODIFIER_PATTERN + r"((?:" + _FIBER_ALT + r")\b[™®]?)",
    re.IGNORECASE,
)

PRIMARY_SECTION_RE = re.compile(
    r"\b(?:Main|Shell|Body|Outer|Self|Fabric\s*1|Upper)\s*:\s*((?:(?!\.(?!\d))[^;\n])+)",
    re.IGNORECASE,
)
SECONDARY_SECTION_RE = re.compile(
    r"\b(?:Base\s+Fabric|Composition|Material)\s*:\s*((?:(?!\.(?!\d))[^;\n])+)",
    re.IGNORECASE,
)
_SUBSECTION_STOP_RE = re.compile(
    r",\s*(?:Lining|Inner|Contrast|Trim|Mesh|Pocket|Backing|Rib|Cuff|Sleeve|Coating|Wadding|Filling|Padding)(?:\s*\d+)?\s*:",
    re.IGNORECASE,
)
_SINGLE_FIBER_ITEM = r"\d{1,3}(?:\.\d+)?\s*%\s*" + _MODIFIER_PATTERN + r"(?:" + _FIBER_ALT + r")\b[™®]?"
COMPOSITION_CLAUSE_RE = re.compile(
    r"(?:\b(?:Main|Shell|Body|Outer|Base\s+Fabric|Lining|Coating)\s*:\s*)?"
    + _SINGLE_FIBER_ITEM
    + r"(?:\s*(?:,|/|and)\s*"
    + _SINGLE_FIBER_ITEM
    + r")*(?:\s+(?:blend|upper|knit|fabric|jersey|denim|twill|crepe))?",
    re.IGNORECASE,
)


# ---------------------------------------------------------------------------
# Generic & legacy pure helpers kept for backward compatibility
# ---------------------------------------------------------------------------

def map_value(
    raw_value: str | None,
    mapping: dict[str, str],
    default: str = "unknown",
    case_sensitive: bool = False,
) -> str:
    """Map a raw scalar string using an explicit dictionary."""
    if not raw_value:
        return default
    cleaned = str(raw_value).strip()
    key = cleaned if case_sensitive else cleaned.lower()
    return mapping.get(key, default)


def normalize_list_tokens(
    raw_value: str | None,
    mapping: dict[str, str],
    separators: str = r"[,/]+",
) -> list[str]:
    """Split a delimited string and map each unique token explicitly."""
    if not raw_value:
        return []
    result: list[str] = []
    for token in re.split(separators, str(raw_value)):
        mapped = mapping.get(token.strip().lower())
        if mapped and mapped not in result:
            result.append(mapped)
    return result


def normalize_colors_from_variants(
    variants: list[dict],
    family_map: dict[str, str],
    default_family: str = "other",
) -> tuple[list[str], list[str]]:
    """Extract unique color names and mapped color families from product variants."""
    colors: list[str] = []
    families: list[str] = []
    seen_colors: set[str] = set()
    seen_families: set[str] = set()

    for variant in variants or []:
        options = variant.get("options") or {}
        for opt_key, opt_val in options.items():
            if opt_key.lower() == "color" and opt_val:
                cleaned = " ".join(str(opt_val).strip().split()).title()
                if cleaned not in seen_colors:
                    seen_colors.add(cleaned)
                    colors.append(cleaned)
                fam = family_map.get(cleaned.lower(), default_family)
                if fam not in seen_families:
                    seen_families.add(fam)
                    families.append(fam)

    return colors, families


def extract_composition(text: str | None, pattern: re.Pattern[str]) -> str | None:
    """Extract explicit percentage fiber composition matching the given regex."""
    if not text:
        return None
    matches = [m.group(0).strip() for m in pattern.finditer(text)]
    if not matches:
        return None
    return ", ".join(dict.fromkeys(matches))


# ---------------------------------------------------------------------------
# Shared Unified Product Catalog cleaning & attribute extractors
# ---------------------------------------------------------------------------

def clean_text(value: object) -> str | None:
    """Normalize whitespace and return None for empty strings."""
    if value is None:
        return None
    cleaned = " ".join(str(value).split()).strip()
    return cleaned if cleaned else None


def strip_html(value: object) -> str | None:
    """Strip HTML tags and unescape HTML entities cleanly."""
    if value is None:
        return None
    text = html.unescape(str(value))
    text = re.sub(r"<[^>]+>", " | ", text)
    text = re.sub(r"\s*\|\s*(?:\|\s*)+", " | ", text)
    return clean_text(text)


def is_valid_http_url(url: object) -> bool:
    """Return True if value is a syntactically valid http/https URL."""
    if not isinstance(url, str):
        return False
    stripped = url.strip()
    if not stripped:
        return False
    parsed = urlparse(stripped)
    return parsed.scheme in {"http", "https"} and bool(parsed.netloc)


def normalize_category_canonical(raw_category: object) -> str | None:
    """Map raw category or WFC category name to canonical taxonomy."""
    cleaned = clean_text(raw_category)
    if not cleaned:
        return None
    mapped = CATEGORY_NORMALIZATION_MAP.get(cleaned.lower())
    return mapped if mapped in CANONICAL_CATEGORIES else None


def _map_single_color(color_lower: str) -> str | None:
    """Map a single normalized color token without guessing unknown marketing names."""
    if color_lower in NON_COLOR_LABELS:
        return None
    if color_lower in SHARED_COLOR_FAMILY_MAP:
        return SHARED_COLOR_FAMILY_MAP[color_lower]
    for keyword, family in CORE_COLOR_KEYWORDS:
        if re.search(r"\b" + re.escape(keyword) + r"\b", color_lower):
            return family
    return None


def normalize_colors_shared(raw_colors: list[object]) -> tuple[list[str], list[str]]:
    """Preserve raw colors and map known colors to canonical families without guessing."""
    colors_raw: list[str] = []
    color_families: list[str] = []
    seen_raw: set[str] = set()
    seen_families: set[str] = set()

    for raw in raw_colors:
        cleaned = clean_text(raw)
        if not cleaned:
            continue
        display_color = cleaned.title()
        if display_color not in seen_raw:
            seen_raw.add(display_color)
            colors_raw.append(display_color)

        lower_val = cleaned.lower()
        parts = [p.strip() for p in re.split(r"[/&,+]", lower_val) if p.strip()]
        mapped_any = _map_single_color(lower_val)
        if mapped_any:
            if mapped_any not in seen_families:
                seen_families.add(mapped_any)
                color_families.append(mapped_any)
        elif len(parts) > 1:
            for part in parts:
                fam = _map_single_color(part)
                if fam and fam not in seen_families:
                    seen_families.add(fam)
                    color_families.append(fam)

    return colors_raw, color_families


def parse_price_amount(raw_price: object) -> float | None:
    """Parse numeric price from float, int, or formatted strings like 'Now  38.25'."""
    if raw_price is None or isinstance(raw_price, bool):
        return None
    if isinstance(raw_price, (int, float)):
        val = float(raw_price)
        return round(val, 2) if val > 0 else None

    text = str(raw_price).strip()
    if not text:
        return None
    match = re.search(r"(?<![\w.])(\d+(?:\.\d+)?)", text)
    if not match:
        return None
    val = float(match.group(1))
    return round(val, 2) if val > 0 else None


def clean_image_urls(raw_images: object, featured_url: object = None) -> list[str]:
    """Parse image URLs safely, remove invalid/duplicate URLs, and preserve order."""
    candidates: list[str] = []
    if isinstance(featured_url, str):
        candidates.append(featured_url.strip())

    parsed = raw_images
    if isinstance(raw_images, str):
        stripped = raw_images.strip()
        if stripped.startswith("["):
            try:
                parsed = ast.literal_eval(stripped)
            except (ValueError, SyntaxError):
                parsed = []
        elif is_valid_http_url(stripped):
            parsed = [stripped]
        else:
            parsed = []

    if isinstance(parsed, list):
        for entry in parsed:
            if isinstance(entry, str):
                candidates.append(entry.strip())
            elif isinstance(entry, dict) and isinstance(entry.get("url"), str):
                candidates.append(entry["url"].strip())

    valid_urls: list[str] = []
    seen: set[str] = set()
    for url in candidates:
        if is_valid_http_url(url) and url not in seen:
            seen.add(url)
            valid_urls.append(url)
    return valid_urls


def normalize_fiber_name(raw_fiber: object) -> dict:
    """Resolve a fiber label to curated canonical taxonomy while keeping provenance."""
    raw_str = " ".join(str(raw_fiber or "").split()).strip()
    norm = normalize_material_lookup_key(raw_str)
    if not norm:
        return {
            "raw_fiber": "",
            "canonical_fiber": "",
            "status": "unrecognized",
            "is_known": False,
        }

    if norm in FIBER_ALIAS_MAP:
        return {
            "raw_fiber": raw_str,
            "canonical_fiber": FIBER_ALIAS_MAP[norm],
            "status": "mapped_alias",
            "is_known": True,
        }
    if norm in CANONICAL_FIBER_TAXONOMY:
        return {
            "raw_fiber": raw_str,
            "canonical_fiber": norm,
            "status": "canonical",
            "is_known": True,
        }
    if norm in UNCERTAIN_FIBER_TERMS:
        return {
            "raw_fiber": raw_str,
            "canonical_fiber": norm,
            "status": "uncertain_review",
            "is_known": True,
        }
    return {
        "raw_fiber": raw_str,
        "canonical_fiber": norm,
        "status": "unrecognized",
        "is_known": False,
    }


def resolve_material_fibers_with_provenance(fibers: list[dict] | None) -> list[dict]:
    """Build non-mutating fiber entries retaining raw_fiber, canonical_fiber, percentage, and status."""
    resolved: list[dict] = []
    for entry in fibers or []:
        if not isinstance(entry, dict):
            continue
        info = normalize_fiber_name(entry.get("fiber"))
        resolved.append({
            "raw_fiber": info["raw_fiber"],
            "canonical_fiber": info["canonical_fiber"],
            "percentage": entry.get("percentage"),
            "status": info["status"],
        })
    return resolved


def _parse_material_fibers_with_flags(text: object) -> tuple[list[dict], bool]:
    """Extract explicit fiber percentages and report intra-clause canonical duplicates."""
    cleaned = clean_text(text)
    if not cleaned:
        return [], False

    primary_match = PRIMARY_SECTION_RE.search(cleaned)
    secondary_match = None if primary_match else SECONDARY_SECTION_RE.search(cleaned)

    target = (
        primary_match.group(1)
        if primary_match
        else (secondary_match.group(1) if secondary_match else cleaned)
    )
    pairs = FIBER_PAIR_RE.findall(target)
    if not pairs and (primary_match or secondary_match):
        pairs = FIBER_PAIR_RE.findall(cleaned)
    if not pairs:
        return [], False

    fibers: list[dict] = []
    seen: set[str] = set()
    running_total = 0.0
    had_duplicate_fiber = False

    for pct_str, fiber_name in pairs:
        pct_float = float(pct_str)
        if pct_float <= 0 or pct_float > 100:
            return [], False
        pct_val: int | float = int(pct_float) if pct_float.is_integer() else round(pct_float, 2)
        fiber_norm = normalize_fiber_name(fiber_name)["canonical_fiber"]
        if fiber_norm in seen:
            had_duplicate_fiber = True
            continue
        if running_total + pct_float > 100.0 + 1e-6:
            break
        seen.add(fiber_norm)
        fibers.append({"fiber": fiber_norm, "percentage": pct_val})
        running_total += pct_float

    return fibers, had_duplicate_fiber


def parse_material_fibers(text: object) -> list[dict]:
    """Extract explicit fiber percentages, prioritizing primary Main/Shell/Body sections."""
    fibers, _ = _parse_material_fibers_with_flags(text)
    return fibers


def inspect_material_anomaly_flags(record: dict) -> dict:
    """Inspect a normalized record for non-fatal material anomalies without mutating it."""
    fibers = record.get("material_fibers") or []
    comp_raw = clean_text(record.get("material_composition_raw")) or ""
    desc = clean_text(record.get("description")) or ""

    elastane_pct = 0.0
    parsed_sum = 0.0
    for entry in fibers:
        if not isinstance(entry, dict):
            continue
        pct = entry.get("percentage")
        if isinstance(pct, (int, float)) and not isinstance(pct, bool):
            parsed_sum += float(pct)
            if str(entry.get("fiber") or "").strip().lower() == "elastane":
                elastane_pct = max(elastane_pct, float(pct))

    high_elastane = elastane_pct >= 50.0
    is_partial = 0 < parsed_sum < 100.0 - 1e-6

    raw_over_100_capped = False
    raw_duplicate_fiber = False
    unresolved_multi_panel = False

    if is_partial and comp_raw:
        pm = PRIMARY_SECTION_RE.search(comp_raw)
        sm = None if pm else SECONDARY_SECTION_RE.search(comp_raw)
        target = pm.group(1) if pm else (sm.group(1) if sm else comp_raw)
        target = _SUBSECTION_STOP_RE.split(target, maxsplit=1)[0]
        pairs = FIBER_PAIR_RE.findall(target)
        if not pairs and (pm or sm):
            pairs = FIBER_PAIR_RE.findall(_SUBSECTION_STOP_RE.split(comp_raw, maxsplit=1)[0])

        seen_raw: set[str] = set()
        raw_sum = 0.0
        has_dup = False
        for pct_str, fn in pairs:
            pf = float(pct_str)
            cn = normalize_fiber_name(fn)["canonical_fiber"]
            if cn in seen_raw:
                has_dup = True
            seen_raw.add(cn)
            raw_sum += pf

        is_flattened_multi_panel = (
            record.get("source_dataset") == "wfc"
            and has_dup
            and raw_sum > 100.0 + 1e-6
            and bool(re.search(r"\d+(?:\.\d+)?%\s*Recycled\s*,", desc, re.IGNORECASE))
        )
        if is_flattened_multi_panel:
            unresolved_multi_panel = True
        elif has_dup:
            raw_duplicate_fiber = True
        elif raw_sum > 100.0 + 1e-6:
            raw_over_100_capped = True

    return {
        "elastane_pct": elastane_pct,
        "high_elastane": high_elastane,
        "raw_over_100_capped": raw_over_100_capped,
        "raw_duplicate_fiber": raw_duplicate_fiber,
        "unresolved_multi_panel": unresolved_multi_panel,
    }


# ---------------------------------------------------------------------------
# Dataset-specific extractors (ASOS & WFC)
# ---------------------------------------------------------------------------

def _clean_asos_description(raw_details: object) -> str | None:
    """Add missing boundary periods before camelCase/PascalCase bullet joins."""
    cleaned = clean_text(raw_details)
    if not cleaned:
        return None
    return re.sub(r"([a-z0-9])([A-Z])", r"\1. \2", cleaned)


def _extract_asos_subcategory(raw_details: object) -> str | None:
    """Extract garment type prefix before ' by ' without size-range prefixes."""
    if not isinstance(raw_details, str) or " by " not in raw_details:
        return None
    prefix = raw_details.split(" by ", 1)[0].strip().lower()
    changed = True
    while changed:
        changed = False
        for size_prefix in SIZE_PREFIXES:
            if prefix.startswith(size_prefix):
                prefix = prefix[len(size_prefix):].strip()
                changed = True
    return prefix or None


def _finalize_asos_brand(matched_brand: str) -> str | None:
    """Remove trailing ASOS bullet words or size-range suffixes from a matched brand."""
    brand = matched_brand.strip(" .:-")
    for leak in ("Exclusive", "Training", "Jacket", "Corset", "High neck"):
        if len(brand) > len(leak) and brand.endswith(leak) and brand[-len(leak) - 1].islower():
            brand = brand[:-len(leak)].strip()
    stripped_line = BRAND_LINE_SUFFIX_RE.sub("", brand).strip()
    return stripped_line or brand or None


def _extract_asos_brand(product_name: str, source_url: str, raw_details: object) -> str | None:
    """Extract ASOS brand verified against Product Details and name/URL without bullet leakage."""
    if not isinstance(raw_details, str) or " by " not in raw_details:
        return None
    after_by = raw_details.split(" by ", 1)[1].strip()
    if not after_by:
        return None

    # Truncate right before known bullet taglines so bullet words cannot match title words.
    after_by_clean = ASOS_BULLET_STARTER_RE.sub(r"\1\n\2", after_by).split("\n", 1)[0].strip()

    def _build_token_pattern(tokens: list[str]) -> str:
        parts = []
        for tok in tokens:
            if tok == "&":
                parts.append(r"(?:&|and)")
            elif len(tok) > 4:
                parts.append(r"\.?".join(re.escape(ch) for ch in tok))
            else:
                parts.append(re.escape(tok))
        return (
            r"^"
            + r"[\s\-&:.'’]+".join(parts)
            + r"(?=$|[\s.,:;!\-]|(?=[A-Z][a-z\s]))"
        )

    name_words = product_name.split()
    for word_count in range(min(6, len(name_words)), 0, -1):
        candidate = " ".join(name_words[:word_count])
        tokens = [w for w in re.split(r"[\s\-:.'’]+", candidate) if w]
        if not tokens:
            continue
        match = re.match(_build_token_pattern(tokens), after_by_clean, re.IGNORECASE)
        if match:
            brand = _finalize_asos_brand(after_by_clean[:match.end()])
            if brand:
                return brand

    url_match = re.match(r"https?://(?:www\.)?asos\.com/([^/]+)/", source_url)
    if url_match:
        slug_tokens = [t for t in url_match.group(1).split("-") if t]
        if slug_tokens:
            match = re.match(_build_token_pattern(slug_tokens), after_by_clean, re.IGNORECASE)
            if match:
                brand = _finalize_asos_brand(after_by_clean[:match.end()])
                if brand:
                    return brand

    return None


def _extract_wfc_style_tags(metafields: dict, raw_tags: list[object]) -> list[str]:
    """Merge WFC style metafield tokens and curated Shopify style tags."""
    tags: list[str] = []
    seen: set[str] = set()

    raw_style = metafields.get("style")
    if isinstance(raw_style, str):
        for token in raw_style.split(","):
            cleaned = clean_text(token)
            if cleaned:
                lower = cleaned.lower()
                if lower not in seen:
                    seen.add(lower)
                    tags.append(lower)

    for tag in raw_tags or []:
        cleaned = clean_text(tag)
        if not cleaned:
            continue
        lower = cleaned.lower()
        if lower in WFC_CURATED_STYLE_TAGS and lower not in seen:
            seen.add(lower)
            tags.append(lower)

    return tags


def _isolate_wfc_composition_clause(text: str | None) -> str | None:
    """Isolate clean percentage-fiber composition clauses free of HTML or care boilerplate."""
    plain = strip_html(text)
    if not plain:
        return None

    segments = [seg.strip() for seg in plain.split("|") if seg.strip()]
    matched_clauses: list[str] = []
    for seg in segments:
        if FIBER_PAIR_RE.search(seg):
            cleaned_seg = re.sub(
                r"^(?:Why you'll reach for it|Fabric\s*&\s*care|Material\s*&\s*Care|"
                r"Composition|Material|Crafted from|Made from(?:\s+a(?:\s+soft|\s+lightweight)?)?)\s*:?\s*",
                "",
                seg,
                flags=re.IGNORECASE,
            ).strip(" .|")
            clause_match = COMPOSITION_CLAUSE_RE.search(cleaned_seg)
            if clause_match:
                clause = clause_match.group(0).strip(" ,.|")
                if FIBER_PAIR_RE.search(clause) and clause not in matched_clauses:
                    matched_clauses.append(clause)
            else:
                pairs = FIBER_PAIR_RE.findall(cleaned_seg)
                if pairs:
                    joined = ", ".join(f"{pct}% {fib}" for pct, fib in pairs)
                    if joined not in matched_clauses:
                        matched_clauses.append(joined)

    if matched_clauses:
        first = matched_clauses[0]
        if len(first) <= 100 and not re.search(r"\b(?:wash|dry|bleach|iron)\b", first, re.I):
            return first
        pairs = FIBER_PAIR_RE.findall(first)
        if pairs:
            return ", ".join(f"{pct}% {fib.strip()}" for pct, fib in pairs)

    return None


def _extract_wfc_material_fields(item: dict, metafields: dict) -> tuple[str | None, list[dict]]:
    """Extract clean material composition and fibers for WFC with selective supplier recovery."""
    desc_plain = strip_html(item.get("description"))
    supp_plain = strip_html(metafields.get("supplier_description"))
    meta_material = clean_text(metafields.get("material")) or clean_text(metafields.get("fabric"))

    fibers, _ = _parse_material_fibers_with_flags(desc_plain)
    comp_clause = _isolate_wfc_composition_clause(desc_plain) if fibers else None

    if not fibers and supp_plain:
        fibers, _ = _parse_material_fibers_with_flags(supp_plain)
        comp_clause = _isolate_wfc_composition_clause(supp_plain) if fibers else None
    elif fibers and supp_plain:
        cur_sum = sum(float(f["percentage"]) for f in fibers)
        has_multi_outer_panel = bool(
            re.search(r"\bTop\s*:", supp_plain, re.IGNORECASE)
            and re.search(r"\bBottom\s*:", supp_plain, re.IGNORECASE)
        )
        if 0 < cur_sum < 100.0 - 1e-6 and not has_multi_outer_panel:
            s_fibers, s_had_dup = _parse_material_fibers_with_flags(supp_plain)
            s_sum = sum(float(f["percentage"]) for f in s_fibers)
            desc_fiber_set = {f["fiber"] for f in fibers}
            supp_fiber_set = {f["fiber"] for f in s_fibers}
            if (
                not s_had_dup
                and abs(s_sum - 100.0) <= 1e-6
                and desc_fiber_set.issubset(supp_fiber_set)
            ):
                fibers = s_fibers
                comp_clause = _isolate_wfc_composition_clause(supp_plain) or comp_clause

    comp_raw = comp_clause or meta_material
    return comp_raw, fibers

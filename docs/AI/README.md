# AI Team Documentation — Skin-Aware Fashion Assistant

**TECHCOMFEST 2027**

This document defines the scope, data strategy, recommendation methodology, development priorities, evaluation plan, and technical references for the **AI Team** working on the Skin-Aware Fashion Assistant.

> **Scope Notice:** This README covers AI-team responsibilities only (data curation, attribute modeling, mix-and-match recommendation logic, personalization, text normalization, image recognition experiments, and evaluation). General application architecture, authentication, UI, and deployment are out of scope here.

---

## 1. Current Implementation Status vs. Roadmap

To keep documentation accurate and verifiable, features are categorized by their actual state in the repository:

| Component | Status | Notes |
| :--- | :--- | :--- |
| Baseline garment, material, and region datasets (`database/data/*.json`) | **Implemented (Baseline)** | 18 garments, 12 materials, 15 BMKG regions |
| ASOS E-Commerce Dataset preprocessing & manual audit (v1.0) | **Completed (Ready with Caveats)** | 16,264 accepted (`top`, `outer`, `bottom`), 13,475 excluded, 18 pending business-rule review |
| Explainable rule-based recommendation & material matching (`app/Services/Material/`, `app/Services/Recommendation/`) | **Implemented (MVP)** | Deterministic filtering, ranking, and explanation |
| BMKG weather context integration (`BmkgWeatherService`) | **Implemented (External Data + Rules)** | Rule-based weather tag derivation (`hot_humid`, `mild`, `cool_windy`, `rainy`), **not** a custom-trained AI model |
| Automated unit/feature tests for rule-based pipeline (`SkinAwareBackendTest.php`, `SkinAwareHttpTest.php`) | **Implemented** | Covers material matching, hard filters, ranking determinism, and incomplete/missing data handling |
| Rule-based Mix and Match, Personalization, Expanded Garment Catalog, Text Normalization | **Planned (P0)** | Requires schema/API extensions and curated attributes (`color`, `color_family`, `pattern`, `formality`) |
| Clothing Image Recognition | **Planned Experiment (P1)** | Exploratory only; must include user confirmation/correction and must not be a core MVP dependency |
| Automatic Skin Tone Estimation & Face Shape Detection | **Future / Out of MVP (P2)** | Not part of MVP; not implemented |

---

## 2. Data Strategy & Dataset Structure

### 2.1 Baseline & Curated Expansion

- **Baseline Dataset:** The existing JSON files in `database/data/` serve as the project baseline:
  - `garments.json` (18 items): `name`, `category`, `material_name`, `fit_type`, `suitable_activities`, `weather_tags`, `image_url`.
  - `materials.json` (12 items): `name`, `composition`, `texture`, `weight_class`, `breathability_note`, `care_notes`, `source_conflict_note` (optional), `source_url`, `source_checked_at`.
  - `regions.json` (15 items): BMKG `adm4_code` administrative region mappings.
- **Catalog Expansion (Planned):** Additional garments will be curated from product catalogs that provide verifiable specifications rather than synthetic or unverified entries.

### 2.2 Attribute Taxonomy

1. **Visual Attributes**
   - *Baseline implemented:* `category` (`top`, `bottom`, `outerwear`, `one_piece`), `fit_type` (`loose`, `regular`), `image_url`.
   - *Planned expansion:* `color`, `color_family`, `pattern`, and `formality`.
2. **Material Attributes**
   - `composition`, `texture`, `weight_class`, and `breathability_note` (breathability information).
3. **Contextual Attributes**
   - `suitable_activities` (`campus_work`, `casual_outdoor`, `indoor_ac`, `light_exercise`, `formal`).
   - `weather_tags` / weather conditions (`hot_humid`, `mild`, `cool_windy`, `rainy`).

### 2.3 Evidence & Grounding Rules

- Material specifications must have a verifiable source and verification date (`source_url`, `source_checked_at`).
- Unknown or unverified attributes must remain explicitly marked as `unknown` or `missing` (`null` in structured records).
- **Visual vs. Material Evidence:** Product photos can assist in identifying visual attributes (e.g., `category`, `color`, `pattern`), **but photos cannot prove material composition or breathability**.

### 2.4 Dataset Preprocessing Checkpoint: ASOS E-Commerce Dataset

- **Dataset Name:** ASOS E-Commerce Dataset
- **Data Source:** Hugging Face — `UniqueData/asos-e-commerce-dataset`
- **Initial Raw Size:** 30,845 rows (`storage/app/datasets/asos/raw/products_asos.csv`)
- **Status:** Preprocessed and manually audited dataset **v1.0 — ready for use with caveats**.

#### Preprocessing Results (`storage/app/datasets/asos/processed/`)

| Metric / Category | Count |
| :--- | :---: |
| Total deduplicated records (`extracted_details.json`) | **29,757** |
| Accepted (`accepted.json`) | **16,264** |
| — `top` | **7,806** |
| — `outer` | **6,203** |
| — `bottom` | **2,255** |
| — `shoes` *(not found in dataset)* | **0** |
| — `hijab` *(not found in dataset)* | **0** |
| Excluded (`excluded.json`) | **13,475** |
| Review (`review.json`) | **18** |

#### Audit Summary

- Audited all **30** products previously in `review.json` (12 resolved and reclassified; 18 retained for business-rule decision).
- Audited all **130** knitwear-labeled products classified as `top`; **2** misclassifications were identified and corrected to `outer`.
- Stratified random sample of **90** accepted products (30 `top`, 30 `outer`, 30 `bottom`): **90/90** matched their assigned category.
- Verified integrity: all **29,757** `row_number` values are unique, total `accepted + excluded + review = 29,757`, and **0** categories fall outside the allowed taxonomy.

#### Caveats & Limitations

- **18** products in `review.json` still require a business-rule decision (17 `corset`/`corset top` items and 1 ambiguous `co ord` item).
- The `90/90` random sampling result does **not** guarantee 100% accuracy across all 16,264 accepted products.
- Categories **`shoes`** and **`hijab`** are absent from this dataset and require additional catalog sources.

#### Integrated Reports & Reproducible Scripts

- Evaluation Report: [final_evaluation_report.md](data/asos/final_evaluation_report.md)
- Manual Audit Report: [final_manual_audit_report.md](data/asos/final_manual_audit_report.md)
- Pipeline Scripts: [audit.py](../../data-pipeline/pipelines/asos/audit.py), [classify.py](../../data-pipeline/pipelines/asos/classify.py), [deduplicate.py](../../data-pipeline/pipelines/asos/deduplicate.py), [extract_details.py](../../data-pipeline/pipelines/asos/extract_details.py), [classify_products.py](../../data-pipeline/pipelines/asos/classify_products.py)

### 2.5 Dataset Attribute Inventory & Comparison (ASOS vs. Women's Fashion Catalog)

This section consolidates the full read-only attribute audit across all raw and processed files of both candidate fashion datasets.

#### A. ASOS Dataset Attribute Inventory (`storage/app/datasets/asos/`)

- **Files audited:** `raw/products_asos.csv` (30,845 rows; 18 empty rows = 99.94% completeness; 359 duplicate URLs & 856 duplicate SKUs), `processed/extracted_details.json` (29,757), `processed/accepted.json` (16,264), `processed/excluded.json` (13,475), and `processed/review.json` (18). All processed files share wrapper keys `row_number`, `reasons`, `data` (9 raw fields), and `extracted` (5 parsed fields); `accepted.json` adds `category`.

| Attribute | Source | Type | Completeness (`accepted`, `n=16,264`) | Actual Semantic Meaning & Format Variations | Recommendation Utility & Quality Issues |
| :--- | :---: | :---: | :---: | :--- | :--- |
| `category` | Classifier | `str` | 100.00% | Normalized top-level garment class (`top`: 7,806; `outer`: 6,203; `bottom`: 2,255) | High — ready for filtering; `shoes` & `hijab` absent (0 items) |
| `data.category` | Raw CSV | `str` | 100.00% | **Scraper defect:** duplicates `data.name` in 16,262/16,264 (99.99%; 2 accent diffs) | **Unusable** as category |
| `data.name` | Raw CSV | `str` | 100.00% | Product display title (15,972 unique; 292 shared across colorways) | High — text search, keyword signals |
| `data.sku` / `data.url` | Raw CSV | `str` | 100.00% | Unique product ID & ASOS product URL (0 duplicates in processed) | High — primary key & provenance |
| `data.price` | Raw CSV | `str` | 100.00% | Unparsed price string, implied GBP (3.0–550.0): plain numeric 54.14%, `"Now  XX.XX"` 45.49%, `"From  XX.XX"` 0.38% | Medium — requires numeric parsing & currency standardization |
| `data.color` | Raw CSV | `str` | 100.00% | Single color label per listing; 2,113 exact strings (1,742 case-folded), mixed casing (`BLACK` vs `Black`), marketing terms (`MULTI`, `TIGERS EYE MELANGE`) | High — requires case folding & color-family normalization |
| `data.size` | Raw CSV | `str` | 100.00% | Comma-separated size availability string; 60.44% include `"- Out of stock"`; mixes UK (95.7%), alpha (50.1%), EU (3.6%), US (0.01%) | Medium — requires stripping stock status & normalizing size systems |
| `data.images` | Raw CSV | `str` | 100.00% | Python list literal string containing 2–6 ASOS CDN URLs (0 syntax errors) | High — requires literal parsing to JSON array |
| `data.description` | Raw CSV | `str` | 100.00% | Raw Python list-of-dicts blob parsed into `extracted.*` | Superseded by `extracted.*` |
| `extracted.Product Details` | Parsed | `str` | 100.00% | Bullet text starting with `<Subcategory> by <Brand>...`; 98.32% concatenated without spaces between HTML bullets | High — subcategory & clean brand extraction; needs text spacing cleanup |
| `extracted.About Me` | Parsed | `str \| None` | 99.99% | Fabric description & explicit `%` fiber composition in **99.97%** (16,259/16,264) of items (e.g., `Main: 100% Nylon.`) | **Very High** for skin-aware material mapping; needs structured fiber parser |
| `extracted.Look After Me` | Parsed | `str \| None` | 99.16% | Care instructions (34 unique values, e.g., `Dry clean only`) | Medium — care guidance |
| `extracted.Size & Fit` | Parsed | `str \| None` | 97.66% | Model height & worn size text (not structured garment fit) | Low–Medium — informal sizing context only |
| `extracted.Brand` | Parsed | `str \| None` | 97.29% | **Brand biography paragraph** (min 159 chars, median 410 chars; 100% >50 chars), NOT a clean brand name | **Unusable directly** as brand filter; parse clean brand from `Product Details` / `url` instead |

#### B. Women's Fashion Catalog Attribute Inventory (`storage/app/datasets/womens-fashion-catalog/`)

- **Files audited:** `raw/products.json` (2,938; 18 top-level keys + 28 `metafields` subkeys), `processed/filtered.json` (1,129; retains full raw schema), `processed/rejected.json` (1,809; 7 rejection keys), and `processed/normalized.json` (1,129; 27 normalized keys).

| Attribute Group | Raw / Filtered (`n=1,129`) | Normalized (`n=1,129`) | Completeness (`normalized`) | Variations, Meaning & Quality Notes |
| :--- | :--- | :--- | :---: | :--- |
| **Identity & Provenance** | `id`, `handle`, `title`, `url`, `vendor`, `created_at`, `updated_at` | Same (`url` → `source_url`) | 100.00% | 0 duplicate IDs/URLs (30 duplicate titles). `vendor` is constant `"Trendsi"` (dropship aggregator, **not** an actual fashion brand). |
| **Category & Tags** | `category.{id,name,full_path}`, `product_type`, `tags` | `category` (`top`: 451, `outer`: 341, `bottom`: 284, `shoes`: 53, `hijab`: 0), `raw_category_*`, `raw_product_type`, `tags` | 100.00% | Clean 5-category scope (only dataset currently contributing `shoes`). |
| **Price** | `price.{min_usd,max_usd,currency}` (`float` USD, 12.99–140.99; 0 invalid) | **Dropped during preprocessing** | **0.00% in `normalized`** | Present 100% in `raw`/`filtered`; needs to be carried into `normalized.json`. |
| **Sizes** | `variants[*].options.Size` (alpha/US + shoe sizes `5`–`10`, 100% present) | **Dropped during preprocessing** | **0.00% in `normalized`** | Present 100% in `raw`/`filtered`; needs to be carried into `normalized.json`. |
| **Colors** | `variants[*].options.Color` (multi-variant, casing drift) | `colors` (387 unique) & `color_families` (14 families) | 100.00% | **586/1,129 (51.90%)** items include `color_families: "other"` (unmapped shades like *Dusty Pink*, *Turquoise*, *Dark Green*, *Fuchsia*, *Caramel*). |
| **Images** | `featured_image_url` + `images` (`list[dict]` with `url,alt,width,height`) | `featured_image_url` only (**full `images` list dropped**) | 100.00% | 0 malformed URLs; secondary gallery photos lost in `normalized.json`. |
| **Description** | `description` (clean narrative) & `description_html` | **Dropped during preprocessing** | **0.00% in `normalized`** | Available 100% in `raw`/`filtered`; needed for content-based search. |
| **Metafields-Only Visual & Context** | `metafields.{fit,pattern,style,season,best_for,length,silhouette,closure,gender}` | `fit_type` (14.08% `unknown`), `pattern` (10.89% `unknown`), `style` (99.56%), `seasons` (98.94%), `best_for` (98.94%) | 85.92% – 99.56% (non-unknown) | Rich structured attributes absent in ASOS; `length`, `silhouette`, `closure` not yet mapped to `normalized.json`. |
| **Material & Care** | `metafields.material` (99.86% identical to `metafields.fabric`), `metafields.care`, `description` (`%` fibers) | `material_raw` (99.56%), `composition_extracted` (**85.12%**; 168 null), `care_notes` (99.47%) | 85.12% – 99.56% | `material_raw` has 0% fiber ratios; `composition_extracted` has minor regex truncation/tail artifacts on free text. |
| **Comfort Material Specs** | Not present | `texture`, `weight_class`, `breathability_note` | **0.00%** (`null` 100%) | Intentionally kept `null` (never inferred from material names or photos). |

#### C. Conceptual Attribute Comparison (Verified by Semantic Meaning)

1. **Available in Both Datasets (Comparable Meaning):**
   - Product title (`data.name` ↔ `title`), normalized top-level category (`top`/`outer`/`bottom`), provenance URL (`data.url` ↔ `source_url`), unique product ID (`data.sku` ↔ `id`), care instructions (`Look After Me` ↔ `care_notes`).
2. **Same Meaning, Different Format (Requires Normalization):**
   - **Subcategory:** ASOS `<Tipe>` prefix in `Product Details` vs. WFC `raw_category_name` / `raw_product_type`.
   - **Price:** ASOS string (`"Now  38.25"`, implied GBP) vs. WFC numeric `float` (`min_usd`/`max_usd`, USD; currently missing from WFC `normalized.json`).
   - **Color:** ASOS single string (`data.color`, 2,113 variants) vs. WFC multi-variant array (`colors`/`color_families`, 51.9% `"other"`).
   - **Size:** ASOS CSV string mixing UK/alpha/EU + `"Out of stock"` vs. WFC variant `Size` list (US/alpha/shoe sizes; missing from WFC `normalized.json`).
   - **Images:** ASOS Python list literal string (2–6 URLs) vs. WFC `featured_image_url` + `images` array.
   - **Description:** ASOS concatenated `Product Details` (98.32% missing spaces) vs. WFC narrative `description` (missing from WFC `normalized.json`).
   - **Fiber Composition:** ASOS semi-structured `About Me` (99.97% `%` coverage) vs. WFC `material_raw` + regex `composition_extracted` (85.12% `%` coverage).
3. **ASOS-Only Attributes:**
   - Brand biography (`extracted.Brand`), model sizing notes (`extracted.Size & Fit`), real multi-brand product diversity (clean brand parseable from `Product Details` / `url`).
4. **Women's Fashion Catalog-Only Attributes:**
   - Structured `fit_type`, `pattern`, `style`, `seasons`, `best_for`, `tags`, `metafields.{length,silhouette,closure,gender}`, `reviews.{rating,count}`, and `shoes` category (53 items).
5. **Currently Unusable Without Cleaning or Additional Curation:**
   - ASOS `data.category` (99.99% duplicate of `data.name`), ASOS `extracted.Brand` (bio paragraphs, not brand entity), WFC `vendor` (`"Trendsi"` aggregator, not product brand), and `texture` / `weight_class` / `breathability_note` (0% present in both datasets).

#### D. Recommendation System Readiness & Unified Schema Direction

| Recommendation Capability | Available Attributes Today | Missing Attributes / Required Additional Data |
| :--- | :--- | :--- |
| **Preference-Based / Content-Based** | Product name, category (`top`/`outer`/`bottom`, +53 `shoes`), raw colors, image URLs, raw price & sizes (after restoring WFC `normalized.json` fields & parsing ASOS strings). | Normalized `price_amount`/`price_currency`, clean `sizes` list without OOS, expanded `color_families`, clean ASOS `brand`, cleaned ASOS `description`; user preferences & interaction logs come from the application DB, not product catalogs. |
| **Outfit Compatibility (Mix & Match)** | 17,393 combined items across `top` (8,257), `outer` (6,544), `bottom` (2,539), and `shoes` (53); WFC `pattern`/`style`/`fit_type`/`seasons`. | **`hijab` (0 items)**, insufficient **`shoes` (53 items)**, structured `pattern`/`style`/`formality`/`fit_type` for ASOS, and explicit compatibility rules/ground-truth labels (absent in both datasets). |
| **Material & Garment Characteristics** | Explicit `%` fiber composition (99.97% ASOS `About Me`, 85.12% WFC `composition_extracted`) and care notes (>99%). | Structured `material_fibers` parser across both datasets and verified mappings to `materials` table attributes (`texture`, `weight_class`, `breathability_note`, `source_url`, `source_checked_at`). |
| **Skin-Sensitivity-Aware Fashion** | Fiber `%` text (material sensitivity baseline) and raw color labels. | Verified material comfort properties (`texture`, `weight_class`, `breathability_note` = 0% available in raw catalogs), user skin sensitivity profiles (`comfort_profiles` in app DB), and—if color-tone matching is later explored—standardized color undertone/temperature attributes plus user skin-tone guidelines (none present in datasets). |

- **Unified Target Schema (Design Only — Not Yet Implemented):** Standardize future combined catalog ingestion around `product_id` (source-prefixed), `source_dataset`, `source_url`, `product_name`, `category` (`top`/`outer`/`bottom`/`shoes`/`hijab`), `subcategory`, `brand` (`nullable`), `price_amount` (`float`), `price_currency` (`ISO-4217`), `colors_raw`, `color_families`, `sizes`, `fit_type`, `pattern`, `style_tags`, `seasons`, `description`, `material_composition_raw`, `material_fibers`, `care_notes`, `material_id` (verified link only), `image_urls`, and `provenance_checked_at`.

---

## 3. Data Quality & Verification

- Every attribute recorded in the dataset must have a clear informational basis.
- Material information must be traceable back to its source (`source_url` and `source_checked_at` stored whenever available; conflicting sources documented via `source_conflict_note`).
- Unverified data must be marked as `unknown` or `missing` and surfaced transparently (consistent with `MaterialMatchingService` returning `missing_data`, `partial`, or `insufficient_data` rather than guessing).
- Never fabricate or infer attributes based on unsupported assumptions.

---

## 4. Development Priorities (P0 / P1 / P2)

### P0 — Core AI & Data Priorities

1. **Rule-Based Mix and Match:** Extend outfit assembly beyond basic category pairing to incorporate visual compatibility (`color`, `color_family`, `pattern`, `formality`) while respecting comfort constraints.
2. **Personalization & Preference Handling:** Incorporate user interaction signals (e.g., outfit selections, replacements, rejections, and swipe preferences) to adjust style preferences without compromising skin comfort.
3. **Garment Catalog & Attribute Management:** Expand and maintain curated garment entries with complete, verified visual, material, and contextual attributes.
4. **Text Normalization:** Normalize free-text user inputs (e.g., activity notes, garment descriptions, or preference queries) into canonical internal tags/attributes before rule evaluation.

### P1 — Experimental Features

- **Clothing Image Recognition (Experiment):**
  - Compare three candidate approaches:
    1. Browser-side inference
    2. Python inference service
    3. External vision API
  - Provide a mandatory user confirmation or correction step for any predicted tags.
  - **Constraint:** This feature is strictly experimental and must **not** become a hard dependency for the MVP.

### P2 — Future Research (Out of MVP)

- **Automatic Skin Tone Estimation**
- **Automatic Face Shape Detection**

> **Important:** Automatic skin tone estimation and face shape detection are **not** part of the MVP and are **not** implemented.

---

## 5. Recommendation Method

The MVP uses an **explainable, rule-based recommendation** approach. No machine learning model is currently trained or deployed for outfit ranking.

### Considerations

1. **User comfort preferences:** Skin trigger sensitivities and fit preferences (`comfort_profiles`).
2. **Garment attributes:** Category, fit type, and (when expanded) visual mix-and-match attributes.
3. **Material characteristics:** Fiber composition, surface texture, weight class, and breathability.
4. **Weather conditions:** Regional BMKG weather data mapped via rules to `weather_tag`.
5. **Planned activities:** User-selected daily activity context.
6. **Compatibility filtering and ranking:**
   - Hard filtering excludes materials flagged as `avoid_recommended` against user comfort triggers (implemented in `OutfitFilterService` + `MaterialMatchingService`).
   - Deterministic ranking orders compatible combinations and generates human-readable explanations (`OutfitRankingService` + `RecommendationExplanationService`).

### Non-Overridable Constraint

- **Hard constraints related to user skin comfort must never be overridden by style or aesthetic preferences.**
- Unagreed or untested scoring formulas, preference weights, or performance claims are intentionally omitted from this specification until validated.

---

## 6. Evaluation

### Current Testing Status

- **Completed (Automated Backend Tests):** `tests/Feature/SkinAwareBackendTest.php` and `tests/Feature/SkinAwareHttpTest.php` verify deterministic ranking, hard-filter exclusion of `avoid_recommended` materials, `missing_data` anti-hallucination notices, BMKG weather tag derivation/fallback, and profile completeness handling.
- **Not Yet Conducted:** User-facing recommendation quality evaluation and A/B baseline comparisons are planned below and have not yet been executed.

### Planned Evaluation Protocol

1. **Baseline Comparison:** Compare a baseline recommender using only weather + activity against the comfort-aware recommender that incorporates `comfort_profiles`.
2. **Controlled Scenarios:** Evaluate both approaches under equivalent scenarios and equivalent garment pools.
3. **Evaluation Criteria:**
   - **Expected comfort:** Alignment with user skin sensitivity and weather conditions.
   - **Recommendation relevance:** Suitability for the planned activity and mix-and-match coherence.
   - **Explanation clarity:** Whether users understand *why* an outfit was recommended and what data is missing.
4. **Interaction Logging:** Record outfit selections, replacements, and rejections to support preference analysis and error inspection.
5. **Sample Size Transparency:** If initial evaluations use a small sample of users or garments, report sample-size limitations honestly without overclaiming statistical significance.

---

## 7. Technical References

The following external repositories serve strictly as **learning references and technical inspiration**. The team does **not** claim to have adopted or reused their code, datasets, or trained models.

| Repository | Concepts Studied | Link |
| :--- | :--- | :--- |
| **CLOSETMIX** | Garment attribute structure | https://github.com/prashith-shetty/closetmix |
| **VAESTA** | Weather and comfort considerations in recommendations | https://github.com/paperniuk/Business-Intelligence-Project |
| **wardrobe-ai** | Deterministic scoring and recommendation explanation | https://github.com/Huilin-Feng/wardrobe-ai |

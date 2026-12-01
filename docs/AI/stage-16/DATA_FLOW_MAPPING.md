# Stage 16 — Data Flow Mapping

**Project:** Skin-Aware Fashion Assistant (Techcompfest 2027)
**Branch:** `feat/data-normalization`
**HEAD Commit:** `c202ff938dde9f27727d92d5926fdd281c5ac07b`
**Date:** 2026-11-26

---

## 1. Overview

This document maps the full data flow across all system layers for the V2 AI recommendation and persistence pipeline.

**Legend:**
- ✅ IMPLEMENTED & WORKING
- ⚠️ PARTIALLY IMPLEMENTED
- 🚫 NOT IMPLEMENTED
- 🔴 GAP / MISMATCH

---

## 2. Full System Data Flow Diagram

```mermaid
flowchart TD
    %% === USER LAYER ===
    USER["👤 User (Browser)"]

    subgraph FRONTEND ["Frontend — React + Inertia.js"]
        FE_PLANNER["recommend.tsx\n(Planner Page)"]
        FE_HISTORY["history.tsx\n(History Page)"]
        FE_SHOW["show.tsx\n(Outfit Detail)"]
        FE_PROFILE["comfort-profile/edit.tsx\n(Comfort Profile)"]
    end

    subgraph BACKEND ["Backend — Laravel 13 + PHP 8.5"]
        R_PLANNER["GET /planner\n(SSR recommend)"]
        R_V2REC["POST /planner/v2/recommendations\nthrottle:30,1"]
        R_V0SAVE["POST /outfits\n(V0 save)"]
        R_V2SAVE["POST /outfits/v2\nthrottle:30,1 ✅"]
        R_HISTORY["GET /outfits"]
        R_SHOW["GET /outfits/{id}\nGate::authorize(view)"]
        R_DELETE["DELETE /outfits/{id}\nGate::authorize(delete)"]
        R_FEEDBACK["POST /feedback\nthrottle:20,1"]
        R_PROFILE["PUT /profile/comfort"]
    end

    subgraph SERVICES ["Services"]
        V2REC_SVC["V2RecommendationService\n(V2 Catalog + AI Logic)"]
        V2PERSIST["V2OutfitPersistenceService\n(Stage 15)"]
        NORM["MaterialTextNormalizer\n(Stage 14)"]
        MATCHER["V2MaterialMatcher"]
        GATE["V2EligibilityGate"]
    end

    subgraph DB ["Database (MySQL)"]
        DB_OUTFITS["outfits\n(catalog_version, selected_garment_ids,\nselected_v2_product_ids, v2_context,\nv2_fingerprint)"]
        DB_V2PROD["v2_products\n(product_id string, sections, components)"]
        DB_COMFORT["comfort_profiles\n(preferred_materials, avoided_materials,\ntrigger_preferences, fit_preferences)"]
        DB_FEEDBACK["feedback\n(outfit_id, comfort_status, reason_tags)"]
        DB_GARMENTS["garments (V0)\n(integer id)"]
        DB_WEATHER["weather_snapshots"]
        DB_REGIONS["regions"]
        DB_MATCONFIG["config/material_aliases.php\n(canonical aliases)"]
    end

    %% === FLOW 1: V2 RECOMMENDATION ===
    USER -->|"① Select region + activity"| FE_PLANNER
    FE_PLANNER -->|"② POST /planner/v2/recommendations\n{region_code, activity}"| R_V2REC
    R_V2REC --> V2REC_SVC
    V2REC_SVC -->|"③ Load ComfortProfile"| DB_COMFORT
    V2REC_SVC -->|"④ Normalize avoided_materials"| NORM
    NORM -->|"⑤ Canonical lookup"| DB_MATCONFIG
    V2REC_SVC -->|"⑥ Query eligible products"| DB_V2PROD
    V2REC_SVC --> GATE
    GATE -->|"scopeEligible()"| DB_V2PROD
    V2REC_SVC --> MATCHER
    MATCHER -->|"Match materials vs ComfortProfile"| DB_COMFORT
    V2REC_SVC -->|"⑦ Fetch weather"| DB_WEATHER
    V2REC_SVC -->|"⑧ Assemble outfits + rank"| FE_PLANNER
    R_V2REC -->|"JSON: recommendations[], avoided_preference_safety,\nunresolved_material_terms"| FE_PLANNER

    %% === FLOW 2: V2 SAVE (NOT IMPLEMENTED IN FRONTEND) ===
    FE_PLANNER -.->|"🔴 MISSING: Should call POST /outfits/v2\n{v2_product_ids, outfit_type, region_code,\nactivity, weather_snapshot_id,\nrecommendation_reasons}"| R_V2SAVE
    FE_PLANNER -->|"✅ CURRENT: router.post('/outfits', {garment_ids[]})\n⚠️ V0 path — integer garment IDs"| R_V0SAVE

    R_V2SAVE --> V2PERSIST
    V2PERSIST -->|"Re-validate eligibility"| GATE
    V2PERSIST -->|"Check avoided_materials (fail-closed)"| NORM
    V2PERSIST --> MATCHER
    V2PERSIST -->|"Enforce composition rules"| DB_V2PROD
    V2PERSIST -->|"Save outfit record\ncatalog_version=v2"| DB_OUTFITS
    V2PERSIST -->|"Check v2_fingerprint deduplicate"| DB_OUTFITS
    R_V2SAVE -->|"201: {status:saved, outfit_id, v2_fingerprint}\n200: {status:already_saved}"| FE_PLANNER

    R_V0SAVE -->|"Save outfit record\ncatalog_version=v0"| DB_OUTFITS
    DB_OUTFITS -->|"Redirect /outfits/{id}"| FE_SHOW

    %% === FLOW 3: HISTORY LIST ===
    USER -->|"Navigate to history"| FE_HISTORY
    FE_HISTORY -->|"GET /outfits"| R_HISTORY
    R_HISTORY -->|"Query outfits (paginated, 10/page)"| DB_OUTFITS
    DB_OUTFITS -->|"garments (V0), selected_v2_product_ids (V2)"| FE_HISTORY
    FE_HISTORY -->|"⚠️ Renders item.garments[] only\n🔴 V2 outfits show blank content"| USER

    %% === FLOW 4: OUTFIT DETAIL ===
    USER -->|"Click Detail"| FE_SHOW
    FE_SHOW -->|"GET /outfits/{id}"| R_SHOW
    R_SHOW -->|"Gate::authorize(view)"| DB_OUTFITS
    R_SHOW -->|"Eager load: v2_products.sections.components"| DB_V2PROD
    R_SHOW -->|"Load: region, weather, feedback"| DB_OUTFITS
    DB_V2PROD -->|"v2_products[] with sections"| FE_SHOW
    FE_SHOW -->|"⚠️ Renders outfit.garments[] only\n🔴 outfit.v2_products never rendered"| USER

    %% === FLOW 5: FEEDBACK ===
    USER -->|"Submit check-in"| FE_SHOW
    FE_SHOW -->|"POST /feedback\n{outfit_id, comfort_status, reason_tags}"| R_FEEDBACK
    R_FEEDBACK -->|"Ownership check user_id"| DB_OUTFITS
    R_FEEDBACK -->|"Save feedback record"| DB_FEEDBACK
    R_FEEDBACK -.->|"🚫 NOT IMPLEMENTED:\nDoes NOT update ComfortProfile"| DB_COMFORT
    R_FEEDBACK -->|"Redirect back"| FE_SHOW

    %% === FLOW 6: COMFORT PROFILE ===
    USER -->|"Edit preferences"| FE_PROFILE
    FE_PROFILE -->|"PUT /profile/comfort\n{trigger_prefs, fit_prefs, notes}\n⚠️ preferred/avoided_materials NOT in UI"| R_PROFILE
    R_PROFILE -->|"Normalize materials"| NORM
    R_PROFILE -->|"Save to comfort_profiles"| DB_COMFORT

    %% === FLOW 7: V2 RECOMMENDATION reads COMFORT PROFILE ===
    DB_COMFORT -->|"avoided_materials, preferred_materials,\ntrigger_preferences, fit_preferences"| V2REC_SVC
```

---

## 3. Data Entity Relationships

```mermaid
erDiagram
    users {
        int id PK
        string name
        string email
    }

    comfort_profiles {
        int id PK
        int user_id FK
        json trigger_preferences
        json fit_preferences
        json preferred_materials
        json avoided_materials
        json preferred_colors
        float max_price
        boolean strict_price_filter
        boolean strict_exclude_all_layers
        string notes
    }

    outfits {
        int id PK
        int user_id FK
        string activity
        string region_code FK
        int weather_snapshot_id FK
        json selected_garment_ids
        string catalog_version
        json selected_v2_product_ids
        json v2_context
        string v2_fingerprint
        json recommendation_reasons
        boolean has_missing_data
        json missing_data
    }

    feedback {
        int id PK
        int user_id FK
        int outfit_id FK
        string comfort_status
        json reason_tags
    }

    v2_products {
        string product_id PK
        string product_name
        string category
        string subcategory
        string brand
        float price_amount
        json color_families
        string fit_type
        string formal_verification_status
        json material_eligibility
        json catalog_eligibility
        json eligibility_reasons
    }

    v2_material_sections {
        int id PK
        int v2_product_id FK
        string section_name
    }

    v2_material_components {
        int id PK
        int section_id FK
        string material_name
        float percentage
        boolean is_canonical
    }

    garments {
        int id PK
        string name
        string category
        int material_id FK
    }

    regions {
        string adm4_code PK
        string village_name
        string city_name
        string province_name
    }

    weather_snapshots {
        int id PK
        string adm4_code FK
        float temperature
        float humidity
        string weather_desc
    }

    users ||--o| comfort_profiles : "has one"
    users ||--o{ outfits : "has many"
    users ||--o{ feedback : "has many"
    outfits ||--o{ feedback : "has many"
    outfits }o--o{ garments : "V0: selected_garment_ids[]"
    outfits }o--o{ v2_products : "V2: selected_v2_product_ids[]"
    v2_products ||--o{ v2_material_sections : "has many"
    v2_material_sections ||--o{ v2_material_components : "has many"
    outfits }o--|| regions : "region_code"
    outfits }o--o| weather_snapshots : "weather_snapshot_id"
```

---

## 4. Material Normalization Data Flow

```mermaid
flowchart TD
    INPUT["User input string\ne.g. 'katun', 'lycra', 'tencel'"]

    NORM["MaterialTextNormalizer::normalize()"]

    STEP1["1. Lowercase + trim"]
    STEP2["2. Lookup in config/material_aliases.php\n(196 entries covering 80+ canonical materials)"]
    STEP3["3. If matched → canonical name"]
    STEP4["4. If not matched → status=unknown"]
    STEP5["5. If multiple matches → status=ambiguous"]

    INPUT --> NORM
    NORM --> STEP1 --> STEP2
    STEP2 -->|"exact alias match"| STEP3
    STEP2 -->|"no match"| STEP4
    STEP2 -->|"multiple ambiguous"| STEP5

    STEP3 --> CANON["Result: {canonical: 'cotton', status: 'resolved'}"]
    STEP4 --> UNKNOWN["Result: {input: 'lycra', status: 'unknown'}"]
    STEP5 --> AMBIG["Result: {input: 'tencel', status: 'ambiguous'}"]

    CANON --> V2MATCHER["V2MaterialMatcher::isAvoided()"]
    UNKNOWN -->|"fail-closed: treat as BLOCKED"| BLOCKER["Product EXCLUDED from recommendation"]
    AMBIG -->|"fail-closed: treat as BLOCKED"| BLOCKER

    V2MATCHER -->|"Match against product's\nv2_material_components"| MATCH_RESULT["AVOIDED / NOT_AVOIDED"]
    MATCH_RESULT -->|"AVOIDED"| BLOCKER
    MATCH_RESULT -->|"NOT_AVOIDED"| ALLOWED["Product included in recommendations"]
```

---

## 5. V2 Persistence Security Flow (Stage 15)

```mermaid
flowchart TD
    REQ["POST /outfits/v2\n{v2_product_ids[], outfit_type, ...}"]

    VALIDATE["SaveV2OutfitRequest validation\n- product_ids exist in v2_products\n- outfit_type in enum\n- region_code exists\n- max 8 products"]

    LOAD_PRODUCTS["Load V2Products with sections.components\n(eager)"]

    ELIGIBILITY["V2EligibilityGate::check()\nAll products must be eligible\n(formally_eligible OR valid_unverified)"]

    COMPOSITION["Composition rules check\nper outfit_type:\n- top_bottom: 1 top + 1 bottom\n- top_bottom_outer: 1 top + 1 bottom + 1 outer\n- one_piece: 1 one_piece\n- etc."]

    LOAD_PROFILE["Load user's ComfortProfile\navoided_materials[]"]

    NORM_AVOIDED["MaterialTextNormalizer\nnormalize each avoided material"]

    FAIL_CLOSED{"Any unresolved?"}

    MATCH_CHECK["V2MaterialMatcher::isAvoided()\nper product × per avoided material"]

    BLOCKED_AVOIDED{"Any product\ncontains avoided material?"}

    FINGERPRINT["Compute SHA-256 fingerprint\n{user_id + sorted(product_ids) + activity + region_code}"]

    DEDUP{"Fingerprint\nalready exists?"}

    SAVE["INSERT outfits record\ncatalog_version=v2\nselected_v2_product_ids=[]\nv2_context={}\nv2_fingerprint=SHA256"]

    RET_201["Return 201\n{status:saved, outfit_id, v2_fingerprint}"]
    RET_200["Return 200\n{status:already_saved, outfit_id}"]
    RET_422_ELIG["Return 422\nEligibility check failed"]
    RET_422_COMP["Return 422\nComposition rule violated"]
    RET_422_AVOID["Return 422\nProduct contains avoided material\n(fail-closed)"]
    RET_422_UNRES["Return 422\nCannot safely verify avoided materials\n(fail-closed)"]

    REQ --> VALIDATE
    VALIDATE -->|"Validation fails"| RET_422_COMP
    VALIDATE --> LOAD_PRODUCTS
    LOAD_PRODUCTS --> ELIGIBILITY
    ELIGIBILITY -->|"Not eligible"| RET_422_ELIG
    ELIGIBILITY --> COMPOSITION
    COMPOSITION -->|"Rule violated"| RET_422_COMP
    COMPOSITION --> LOAD_PROFILE
    LOAD_PROFILE --> NORM_AVOIDED
    NORM_AVOIDED --> FAIL_CLOSED
    FAIL_CLOSED -->|"Yes (unknown/ambiguous)"| RET_422_UNRES
    FAIL_CLOSED -->|"No (all resolved or no prefs)"| MATCH_CHECK
    MATCH_CHECK --> BLOCKED_AVOIDED
    BLOCKED_AVOIDED -->|"Yes"| RET_422_AVOID
    BLOCKED_AVOIDED -->|"No"| FINGERPRINT
    FINGERPRINT --> DEDUP
    DEDUP -->|"Yes"| RET_200
    DEDUP -->|"No"| SAVE
    SAVE --> RET_201
```

---

## 6. Catalog Version Compatibility

| Field | V0 Outfits | V2 Outfits |
|-------|-----------|-----------|
| `catalog_version` | `'v0'` (default) | `'v2'` |
| `selected_garment_ids` | `[integer, ...]` | `null` |
| `selected_v2_product_ids` | `null` | `["string", ...]` |
| `v2_context` | `null` | `{outfit_type, score, ...}` |
| `v2_fingerprint` | `null` | SHA-256 string |
| Rendered by `history.tsx` | ✅ via `garments[]` relation | 🔴 blank |
| Rendered by `show.tsx` | ✅ via `garments[]` relation | 🔴 blank |
| Feedback compatible | ✅ | ✅ (outfit_id PK works) |
| Delete compatible | ✅ | ✅ |

---

## 7. External Data Sources

| Source | Type | Usage | Reliability |
|--------|------|-------|-------------|
| BMKG Weather API | External HTTP | Live weather for region | Fallback to cached snapshot |
| `v2_products` table | Database | Eligible product catalog | 0 `verified_eligible` (all `valid_unverified`) |
| `config/material_aliases.php` | Static config | Canonical material lookup | 196 entries, 80+ materials |
| `comfort_profiles` | Database | User preferences | Mutable per PUT request |
| `regions` table | Database | Region validation | 15 BMKG regions |

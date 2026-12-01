# Stage 16 — API Contract Audit

**Project:** Skin-Aware Fashion Assistant (Techcompfest 2027)
**Branch:** `feat/data-normalization`
**HEAD Commit:** `c202ff938dde9f27727d92d5926fdd281c5ac07b`
**Auditor:** Stage 16 Read-Only Audit
**Date:** 2026-11-26
**Test Baseline:** 136 tests, 979 assertions — all PASS

---

## Audit Scope

All HTTP endpoints exposed through `routes/web.php` that are relevant to the AI recommendation system (V0 and V2), comfort profile management, outfit persistence, and feedback.

**Legend:**
- ✅ VERIFIED — Confirmed directly in source code
- ⚠️ PARTIALLY VERIFIED — Confirmed in some layers, not all
- ❌ NOT VERIFIED — Could not confirm from available source
- ℹ️ ASSUMPTION — Inferred from conventions/patterns
- 🚫 NOT IMPLEMENTED — Feature does not exist yet

---

## 1. Recommendation Endpoints

### 1.1 `GET /planner` — V0 Outfit Recommendation (SSR)

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `GET` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED (`routes/web.php:52`) |
| Authorization | None beyond auth | ✅ VERIFIED |
| Controller | `OutfitRecommendationController::recommend()` | ✅ VERIFIED |
| Request | `?region_code`, `?activity` (GET params) | ✅ VERIFIED |
| Validation | Inline in controller, no FormRequest | ✅ VERIFIED |
| Response Type | Inertia SSR render `outfits/recommend` | ✅ VERIFIED |
| Response Data | `regions`, `selectedRegionCode`, `selectedActivity`, `recommendationData`, `hasComfortProfile` | ✅ VERIFIED |
| Throttle | None on GET | ✅ VERIFIED |
| Test Coverage | Implicit (V0 flow) | ⚠️ PARTIALLY VERIFIED |
| Wayfinder Route | `outfits.recommend` → `/planner` | ✅ VERIFIED |

**Notes:**
- `recommendationData.status` can be `'success'`, `'profile_incomplete'`, or `'empty'`
- Returns `limiting_factors[]` and `suggestions[]` on `'empty'` status
- Returns `recommendations[]` → each with `garments[]`, `headline`, `reasons[]`, `missing_data[]`, `missing_data_notices[]`

---

### 1.2 `POST /planner/recommendations` — V0 Recommendation (AJAX)

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `POST` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED |
| Controller | `OutfitRecommendationController::generate()` | ✅ VERIFIED (`routes/web.php:60`) |
| Request | JSON body with `region_code`, `activity` | ✅ VERIFIED |
| Throttle | None specified | ✅ VERIFIED |
| Response | Redirect/Inertia (not direct JSON) | ⚠️ PARTIALLY VERIFIED |
| Test Coverage | ❌ NOT VERIFIED |

---

### 1.3 `POST /planner/v2/recommendations` — V2 Recommendation (AJAX)

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `POST` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED (`routes/web.php:66`) |
| Throttle | `throttle:30,1` | ✅ VERIFIED |
| Controller | `OutfitRecommendationController::recommendV2()` | ✅ VERIFIED |
| Request Class | None — inline `$request->validate()` | ✅ VERIFIED |
| Request Body | `region_code` (string, required), `activity` (string, in enum, required) | ✅ VERIFIED |
| Response | JSON 200 | ✅ VERIFIED |
| Wayfinder Route | `outfits.v2.generate` → `POST /planner/v2/recommendations` | ✅ VERIFIED |

**Response Schema (success):**
```json
{
  "status": "success",
  "mode": "v2",
  "region_code": "string",
  "weather": { "temperature": float, "humidity": float, "weather_desc": "string", "wind_speed": float|null, "forecast_time": "string|null" },
  "weather_tag": "hot_humid|mild|cool_windy|rainy",
  "weather_source_type": "live|cached|fallback",
  "activity": "campus_work|casual_outdoor|indoor_ac|light_exercise|formal",
  "avoided_preference_safety": "checked|unchecked|no_preferences",
  "unresolved_material_terms": ["string"],
  "recommendations": [
    {
      "outfit_type": "top_bottom|top_bottom_outer|one_piece|one_piece_outer|top|bottom|outer",
      "headline": "string",
      "products": [{ "product_id": "string", "category": "string", ... }],
      "score": float,
      "reasons": ["string"],
      "recommendation_reasons": ["string"],
      "missing_data": []
    }
  ]
}
```

**Response Schema (profile_incomplete):**
```json
{
  "status": "profile_incomplete",
  "message": "string"
}
```

**Response Schema (empty):**
```json
{
  "status": "empty",
  "mode": "v2",
  "limiting_factors": ["string"],
  "suggestions": ["string"],
  "recommendations": []
}
```

**Validation Rules (inline):**
```php
'region_code' => ['required', 'string', 'exists:regions,adm4_code']
'activity'    => ['required', 'string', Rule::in([...])]
```

**Activity enum values (VERIFIED):** `campus_work`, `casual_outdoor`, `indoor_ac`, `light_exercise`, `formal`

**Outfit type values produced by assembler (VERIFIED):**
`top_bottom`, `top_bottom_outer`, `one_piece`, `one_piece_outer`, `top`, `bottom`, `outer`

**Key behaviors:**
- Returns `avoided_preference_safety: 'checked'` when avoided_materials resolved; `'unchecked'` when unresolved terms present; `'no_preferences'` when none set
- Returns `unresolved_material_terms[]` for transparency when some avoided materials could not be normalized
- Fail-closed: products containing unresolved avoided materials are **excluded** from recommendations
- `recommendation_reasons` may be `[]` (empty array is valid)

---

## 2. Outfit Persistence Endpoints

### 2.1 `POST /outfits` — V0 Save Outfit

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `POST` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED |
| Throttle | None | ✅ VERIFIED |
| Controller | `OutfitRecommendationController::store()` | ✅ VERIFIED |
| Request Class | `SaveOutfitRequest` | ✅ VERIFIED |
| Response | Redirect to `/outfits/{id}` | ✅ VERIFIED |

**Request Body (VERIFIED from `SaveOutfitRequest.php`):**
```json
{
  "region_code": "string (required, exists:regions)",
  "activity": "string (required, enum)",
  "garment_ids": [integer] (required, min:1, exists:garments),
  "weather_snapshot_id": "integer|null (nullable, exists:weather_snapshots)",
  "recommendation_reasons": ["string"] (required, array),
  "missing_data": [] (nullable, array)
}
```

**Frontend sends (VERIFIED from `recommend.tsx:111-118`):**
```js
router.post('/outfits', {
  region_code: regionCode,
  activity: activity,
  garment_ids: rec.garments.map(g => g.id),  // integer IDs
  weather_snapshot_id: recommendationData?.weather?.id ?? null,
  recommendation_reasons: rec.reasons,
  missing_data: rec.missing_data,
})
```

> ⚠️ **SaveOutfitRequest has `'recommendation_reasons' => ['required', 'array']`** — This requires the array to be present AND non-null. Frontend sends `rec.reasons` which may be non-empty. This is consistent for V0. However, contrast with `SaveV2OutfitRequest` which uses `['present', 'array']` to allow empty arrays.

---

### 2.2 `POST /outfits/v2` — V2 Save Outfit

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `POST` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED (`routes/web.php:73`) |
| Throttle | `throttle:30,1` | ✅ VERIFIED |
| Controller | `OutfitRecommendationController::storeV2()` | ✅ VERIFIED |
| Request Class | `SaveV2OutfitRequest` | ✅ VERIFIED |
| Response | JSON 201 (new) or 200 (duplicate fingerprint) | ✅ VERIFIED |

**Request Body (VERIFIED from `SaveV2OutfitRequest.php`):**
```json
{
  "v2_product_ids": ["string"] (required, array, min:1, max:8, distinct, exists:v2_products,product_id),
  "outfit_type": "string (required, in: top_bottom|top_bottom_outer|one_piece|one_piece_outer|top|bottom|outer)",
  "region_code": "string (required, exists:regions)",
  "activity": "string (required, enum)",
  "weather_snapshot_id": "integer|null (nullable, exists:weather_snapshots)",
  "recommendation_reasons": [] (present, array — EMPTY ALLOWED),
  "context_metadata": {} (nullable, array)
}
```

**Response on 201 (new outfit saved):**
```json
{
  "status": "saved",
  "outfit_id": integer,
  "catalog_version": "v2",
  "v2_fingerprint": "string (sha256)"
}
```

**Response on 200 (duplicate fingerprint):**
```json
{
  "status": "already_saved",
  "outfit_id": integer,
  "catalog_version": "v2",
  "v2_fingerprint": "string"
}
```

**Security behaviors (VERIFIED in `V2OutfitPersistenceService`):**
- All products re-validated through `V2EligibilityGate` at save time
- `avoided_materials` from user's `ComfortProfile` checked via `V2MaterialMatcher` + `MaterialTextNormalizer`
- Fail-closed: if avoided material cannot be safely resolved → product blocked → 422 returned
- Composition rules enforced per `outfit_type` (e.g., `top_bottom` requires exactly 1 top + 1 bottom)
- Duplicate prevention via SHA-256 fingerprint of `{user_id, sorted product_ids, activity, region_code}`

> 🚫 **NOT IMPLEMENTED (frontend):** No page or component in `recommend.tsx` calls `POST /outfits/v2`. The save handler at line 111 calls `POST /outfits` (V0) only.

---

## 3. Outfit History Endpoints

### 3.1 `GET /outfits` — Outfit History List

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `GET` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED |
| Controller | `OutfitHistoryController::index()` | ✅ VERIFIED |
| Pagination | 10 per page (paginated) | ✅ VERIFIED |
| Response | Inertia render `outfits/history` | ✅ VERIFIED |

**Data returned per outfit item (VERIFIED in `OutfitHistoryController::index()`):**
- `id`, `activity`, `created_at`, `catalog_version` (v0 or v2)
- `selected_v2_product_ids` (nullable JSON array)
- `v2_context` (nullable JSON object)
- `region` (via nested relationship)
- `weather` (via nested relationship)
- `garments` (via V0 `selected_garment_ids` relationship)
- `has_missing_data`, `missing_data`, `recommendation_reasons`
- `feedback` (if exists)

> ⚠️ **Frontend gap:** `history.tsx` renders only `item.garments` using `g.name` and `g.material?.name`. No conditional rendering for `catalog_version === 'v2'`. V2 outfits saved via `POST /outfits/v2` will have empty `garments[]` (since no V0 garment_ids) and will show nothing in the history card body.

---

### 3.2 `GET /outfits/{outfit}` — Outfit Detail

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `GET` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED |
| Authorization | `Gate::authorize('view', $outfit)` | ✅ VERIFIED |
| Controller | `OutfitHistoryController::show()` | ✅ VERIFIED |
| Response | Inertia render `outfits/show` | ✅ VERIFIED |

**Data returned (VERIFIED in `OutfitHistoryController::show()`):**
- Same fields as list, plus:
- `v2_products`: array of full V2 product data with `sections.components` (eager loaded)
- `recommendation_reasons[]`
- `missing_data[]`

> ⚠️ **Frontend gap:** `show.tsx` renders `outfit.garments.map(garment => <GarmentCard .../>)` and `outfit.recommendation_reasons`. It does NOT render `outfit.v2_products` or `outfit.v2_context`. V2 outfits will show an empty garment section.

---

### 3.3 `DELETE /outfits/{outfit}` — Delete Outfit

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `DELETE` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED |
| Authorization | `Gate::authorize('delete', $outfit)` | ✅ VERIFIED |
| Controller | `OutfitHistoryController::destroy()` | ✅ VERIFIED |
| Response | Redirect to `/outfits` | ✅ VERIFIED |

---

## 4. Feedback Endpoint

### 4.1 `POST /feedback` — Save Comfort Feedback

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `POST` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED |
| Throttle | `throttle:20,1` | ✅ VERIFIED |
| Controller | `FeedbackController::store()` | ✅ VERIFIED |
| Authorization | Ownership check: `$outfit->user_id !== $user->id` → 403 | ✅ VERIFIED |

**Request Body (VERIFIED from `FeedbackController.php`):**
```json
{
  "outfit_id": integer (required, exists:outfits),
  "comfort_status": "comfortable|uncomfortable|not_worn" (required),
  "reason_tags": ["heat","texture","friction","activity","other"] (nullable, array)
}
```

**Response:** Redirect back with flash | ✅ VERIFIED

> ✅ Feedback works for **both V0 and V2 outfits** — `outfit_id` is the integer PK of the `outfits` table regardless of catalog_version.

> 🚫 **NOT IMPLEMENTED:** `FeedbackController::store()` does NOT update `ComfortProfile`. Feedback is stored for personal record only (explicitly stated in `show.tsx:290-294`).

---

### 4.2 `DELETE /feedback/{feedback}` — Delete Feedback

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `DELETE` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED |
| Controller | `FeedbackController::destroy()` | ✅ VERIFIED |
| Authorization | Ownership check | ✅ VERIFIED |
| Response | Redirect back | ✅ VERIFIED |

---

## 5. Comfort Profile Endpoints

### 5.1 `GET /profile/comfort` — View Profile

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `GET` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED |
| Controller | `ComfortProfileController::edit()` | ✅ VERIFIED |
| Response | Inertia render `comfort-profile/edit` | ✅ VERIFIED |

---

### 5.2 `PUT /profile/comfort` — Update Profile

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `PUT` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED |
| Controller | `ComfortProfileController::update()` | ✅ VERIFIED |
| Request Class | `ComfortProfileRequest` | ✅ VERIFIED |

**Request Body (VERIFIED from `ComfortProfileRequest.php`):**
```json
{
  "trigger_preferences": ["heat_sensitive","rough_texture","friction_sensitive","stiff_fabric","heavy_fabric","other"],
  "other_trigger_note": "string|null (max:255)",
  "fit_preferences": ["loose","regular","breathable_cut","minimal_seams"],
  "preferred_materials": ["string"] (nullable, max:64 each),
  "avoided_materials": ["string"] (nullable, max:64 each),
  "preferred_colors": ["string"] (nullable, max:64 each),
  "max_price": float|null,
  "strict_price_filter": boolean|null,
  "strict_exclude_all_layers": boolean|null,
  "notes": "string|null (max:1000)"
}
```

> ⚠️ **Frontend gap (`edit.tsx`):** The `useForm` initial data only includes `trigger_preferences`, `other_trigger_note`, `fit_preferences`, `notes`. Fields `preferred_materials`, `avoided_materials`, `preferred_colors`, `max_price`, `strict_price_filter`, `strict_exclude_all_layers` are **NOT exposed in the UI**. Users cannot set these through the frontend — they can only be set via direct API calls.

> ⚠️ **Backend behavior:** `ComfortProfileController::update()` processes `preferred_materials` and `avoided_materials` through `MaterialTextNormalizer` before saving. Unresolved terms are stored with status metadata and `unresolved_material_terms[]` is returned in the response.

---

### 5.3 `DELETE /profile/comfort` — Reset Profile

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `DELETE` | ✅ VERIFIED |
| Auth | `auth` middleware | ✅ VERIFIED |
| Controller | `ComfortProfileController::destroy()` | ✅ VERIFIED |
| Response | Redirect to `/profile/comfort` | ✅ VERIFIED |

---

## 6. Supporting Endpoints

### 6.1 `GET /materials` — Materials Catalog (V0)

| Attribute | Value | Status |
|-----------|-------|--------|
| Method | `GET` | ✅ VERIFIED (route exists) |
| Auth | `auth` middleware | ✅ VERIFIED |
| Controller | `MaterialController::index()` | ⚠️ PARTIALLY VERIFIED |
| Test Coverage | ❌ NOT VERIFIED |

---

## 7. Wayfinder Route Coverage Summary

Wayfinder-generated TypeScript route definitions (VERIFIED in `resources/js/routes/outfits/index.ts`):

| Route Name | TypeScript Export | URL | Method |
|------------|------------------|-----|--------|
| `outfits.recommend` | `recommend` | `/planner` | GET |
| `outfits.generate` | `generate` | `/planner/recommendations` | POST |
| `outfits.v2.generate` | `v2.generate` | `/planner/v2/recommendations` | POST |
| `outfits.history` | `history` | `/outfits` | GET |
| `outfits.store` | `store` | `/outfits` | POST |
| `outfits.show` | `show` | `/outfits/{outfit}` | GET |
| `outfits.destroy` | `destroy` | `/outfits/{outfit}` | DELETE |

> ⚠️ **Missing Wayfinder route for `POST /outfits/v2`** — The route `storeV2` is NOT found in the generated Wayfinder file. Only `v2.generate` (for `/planner/v2/recommendations`) is present. Frontend cannot use type-safe Wayfinder helpers to call `POST /outfits/v2`.

---

## 8. Security Summary

| Concern | Status | Notes |
|---------|--------|-------|
| All routes require `auth` | ✅ VERIFIED | No public endpoints |
| V2 endpoints throttled (30/min) | ✅ VERIFIED | Recommendation + persistence |
| Feedback throttled (20/min) | ✅ VERIFIED | |
| Outfit ownership enforced | ✅ VERIFIED | View/Delete use `Gate::authorize` |
| Feedback ownership enforced | ✅ VERIFIED | Explicit `user_id` check |
| V2 products re-validated at save | ✅ VERIFIED | `V2EligibilityGate` applied |
| Avoided materials fail-closed | ✅ VERIFIED | `V2MaterialMatcher` + `MaterialTextNormalizer` |
| No CSRF bypass | ✅ VERIFIED | All POST routes use standard Laravel CSRF |
| No sensitive fields exposed | ✅ VERIFIED | User password/secrets hidden via `#[Hidden]` |

---

## 9. Known Gaps & Blockers

| ID | Severity | Description |
|----|----------|-------------|
| G01 | 🔴 CRITICAL | `recommend.tsx::handleSaveOutfit()` calls `POST /outfits` (V0), not `POST /outfits/v2`. V2 recommendations cannot be persisted from the UI. |
| G02 | 🔴 CRITICAL | `SavedOutfitItem` TypeScript type lacks `catalog_version`, `v2_products`, `selected_v2_product_ids`, `v2_context` fields. |
| G03 | 🟠 HIGH | Wayfinder has not generated a typed route for `POST /outfits/v2`. Frontend must use a raw string URL. |
| G04 | 🟠 HIGH | `history.tsx` renders `item.garments` only — V2 outfits (which have no V0 garments) show blank content. |
| G05 | 🟠 HIGH | `show.tsx` renders `outfit.garments` only — V2 outfit detail is blank. `v2_products` are in the response but never rendered. |
| G06 | 🟡 MEDIUM | `comfort-profile/edit.tsx` does not expose `preferred_materials` / `avoided_materials` inputs. Users cannot configure material preferences via UI. |
| G07 | 🟡 MEDIUM | No `unresolved_material_terms` warning display in UI when ComfortProfile save returns unresolved terms. |
| G08 | 🟡 MEDIUM | `FeedbackController` does not loop feedback back to `ComfortProfile`. Noted as known limitation in docs. |
| G09 | 🟢 LOW | V0 `SaveOutfitRequest` uses `['required', 'array']` for `recommendation_reasons` while V2 uses `['present', 'array']`. Inconsistency but not a bug for V0 since frontend always sends non-empty reasons. |
| G10 | 🟢 LOW | 0 products have `verified_eligible` status in production dataset. All are `valid_unverified`. |

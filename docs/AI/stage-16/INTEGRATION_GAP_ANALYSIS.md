# Stage 16 — Integration Gap Analysis

**Project:** Skin-Aware Fashion Assistant (Techcompfest 2027)
**Branch:** `feat/data-normalization`
**HEAD Commit:** `c202ff938dde9f27727d92d5926fdd281c5ac07b`
**Date:** 2026-11-26
**Test Baseline:** 136 tests, 979 assertions — all PASS

---

## Gap Classification

| Label | Meaning |
|-------|---------|
| `READY` | Backend and frontend are aligned; no changes needed |
| `NEEDS ADAPTATION` | Works but requires frontend or minor backend changes |
| `BACKEND GAP` | Missing backend feature/endpoint |
| `CONTRACT MISMATCH` | Frontend sends wrong schema to existing backend endpoint |
| `SECURITY RISK` | Security concern requiring attention |
| `DATA INTEGRITY RISK` | Risk of corrupted or inconsistent data |
| `UNKNOWN` | Cannot verify without additional information |

---

## 1. Critical Integration Gaps

### GAP-01 — V2 Save Handler Contract Mismatch 🔴 CRITICAL

| Attribute | Value |
|-----------|-------|
| ID | GAP-01 |
| Classification | `CONTRACT MISMATCH` |
| Severity | 🔴 CRITICAL (blocker for V2 feature) |
| Component | `recommend.tsx::handleSaveOutfit()` |

**Problem:**
```typescript
// Current implementation (recommend.tsx:111-118)
const handleSaveOutfit = (rec: RecommendationItem) => {
    router.post('/outfits', {           // ← V0 endpoint
        garment_ids: rec.garments.map(g => g.id),  // ← integer V0 IDs
        ...
    });
};
```

**Required for V2:**
```typescript
router.post('/outfits/v2', {
    v2_product_ids: rec.products.map(p => p.product_id),  // string IDs
    outfit_type: rec.outfit_type,
    region_code: regionCode,
    activity: activity,
    weather_snapshot_id: recommendationData?.weather?.id ?? null,
    recommendation_reasons: rec.recommendation_reasons,
    context_metadata: { score: rec.score },
});
```

**Root cause:** `recommend.tsx` was built for V0. V2 recommendation response (`RecommendationItem`) has `products[]` with `product_id` strings, not `garments[]` with integer `id`. The save handler must branch on catalog version.

**Impact:** V2 recommendations cannot be persisted from the UI. Backend `POST /outfits/v2` is complete (Stage 15) but unreachable from the current frontend.

**Fix required in:** `recommend.tsx`

---

### GAP-02 — `RecommendationItem` TypeScript Type Missing V2 Fields 🔴 CRITICAL

| Attribute | Value |
|-----------|-------|
| ID | GAP-02 |
| Classification | `CONTRACT MISMATCH` |
| Severity | 🔴 CRITICAL |
| Component | `types/skin-aware.ts::RecommendationItem` |

**Current type (`skin-aware.ts:125-131`):**
```typescript
export interface RecommendationItem {
    garments: Garment[];        // V0: integer-id garments
    headline: string;
    reasons: string[];
    missing_data: MissingDataItem[];
    missing_data_notices: string[];
}
```

**V2 response adds these fields (from `V2RecommendationService`):**
```typescript
// Missing from type:
products: V2Product[];          // V2 product objects with string product_id
outfit_type: string;            // "top_bottom" | "top_bottom_outer" | ...
score: number;
recommendation_reasons: string[];
// headline, missing_data, missing_data_notices also present in V2
```

**Fix required in:** `types/skin-aware.ts` — Add `V2RecommendationItem` interface or extend `RecommendationItem`.

---

### GAP-03 — Wayfinder Route Missing for `POST /outfits/v2` 🟠 HIGH

| Attribute | Value |
|-----------|-------|
| ID | GAP-03 |
| Classification | `BACKEND GAP` |
| Severity | 🟠 HIGH |
| Component | `resources/js/routes/outfits/index.ts` |

**Problem:** Wayfinder has generated `v2.generate` for `POST /planner/v2/recommendations`, but there is NO generated type for `POST /outfits/v2` (the `storeV2` action). The existing `store` Wayfinder export points to `POST /outfits` (V0).

**Impact:** Frontend must use a raw string URL `'/outfits/v2'` or the wrong typed route `store` will be used.

**Fix:** Re-run Wayfinder after ensuring the route is in `routes/web.php` with a named route. Currently `routes/web.php` does not use `->name()` on the V2 store route. Add a named route and re-run `php artisan wayfinder:generate`.

---

### GAP-04 — History Page Cannot Display V2 Outfits 🟠 HIGH

| Attribute | Value |
|-----------|-------|
| ID | GAP-04 |
| Classification | `NEEDS ADAPTATION` |
| Severity | 🟠 HIGH |
| Component | `history.tsx` |

**Problem:**
```typescript
// history.tsx:162-176
<h4>{item.garments.map(g => g.name).join(' + ')}</h4>
<p>Bahan: {item.garments.map(g => g.material?.name || 'Belum Tercatat').join(', ')}</p>
```

V2 outfits have `selected_v2_product_ids` stored in DB and `catalog_version = 'v2'`. When fetched from `GET /outfits`, the backend returns `v2_products: []` for the list view (not eagerly loaded in `index()`). V2 outfits will show no garment names.

**`SavedOutfitItem` type (`skin-aware.ts:142-164`) lacks:**
- `catalog_version: 'v0' | 'v2'`
- `v2_products?: V2ProductSummary[]`
- `selected_v2_product_ids?: string[]`
- `v2_context?: object`

**Fix required in:** `history.tsx` (conditional rendering), `types/skin-aware.ts` (extend `SavedOutfitItem`).

---

### GAP-05 — Outfit Detail Page Cannot Display V2 Products 🟠 HIGH

| Attribute | Value |
|-----------|-------|
| ID | GAP-05 |
| Classification | `NEEDS ADAPTATION` |
| Severity | 🟠 HIGH |
| Component | `show.tsx` |

**Problem:**
```typescript
// show.tsx:214-221
{outfit.garments.map((garment) => (
    <GarmentCard key={garment.id} garment={garment} showCareNotes={true} />
))}
```

The backend `OutfitHistoryController::show()` eagerly loads and returns `v2_products` with sections and components. However, `show.tsx` never accesses `outfit.v2_products`. The TypeScript type `SavedOutfitItem` doesn't include `v2_products`.

**Fix required in:** `show.tsx` (add V2 product rendering section), `types/skin-aware.ts`.

---

### GAP-06 — `ComfortProfile` Edit UI Missing Material Preference Inputs 🟡 MEDIUM

| Attribute | Value |
|-----------|-------|
| ID | GAP-06 |
| Classification | `NEEDS ADAPTATION` |
| Severity | 🟡 MEDIUM |
| Component | `comfort-profile/edit.tsx` |

**Problem:**
The `useForm` in `edit.tsx` only initializes:
```typescript
{
    trigger_preferences: [...],
    other_trigger_note: '...',
    fit_preferences: [...],
    notes: '...',
}
```

**Missing from UI form (but accepted by `ComfortProfileRequest`):**
- `preferred_materials: string[]`
- `avoided_materials: string[]`
- `preferred_colors: string[]`
- `max_price: number|null`
- `strict_price_filter: boolean`
- `strict_exclude_all_layers: boolean`

**Impact:** Users cannot set material avoidance preferences through the UI. The V2 recommendation engine's most important safety feature (avoided_materials filtering) is unreachable from the UI. Only API calls can set these.

**Fix required in:** `comfort-profile/edit.tsx` (add multi-tag input for preferred/avoided_materials).

---

### GAP-07 — No `unresolved_material_terms` Warning in UI 🟡 MEDIUM

| Attribute | Value |
|-----------|-------|
| ID | GAP-07 |
| Classification | `NEEDS ADAPTATION` |
| Severity | 🟡 MEDIUM |
| Component | `recommend.tsx`, `comfort-profile/edit.tsx` |

**Problem:**
- `POST /planner/v2/recommendations` returns `unresolved_material_terms[]` and `avoided_preference_safety` in the response.
- `recommend.tsx` does NOT read or display these fields.
- `ComfortProfileController::update()` returns `unresolved_material_terms` after normalization.
- `edit.tsx` does not display this warning.

**Impact:** When a user has set avoided materials that are unresolved (unknown/ambiguous), they receive no UI feedback. The fail-closed policy silently excludes products, which could confuse users who don't see expected recommendations.

**Fix required in:** `recommend.tsx` (show warning banner when `avoided_preference_safety !== 'checked'`), `edit.tsx` (show warning after save).

---

### GAP-08 — Feedback-to-Preference Loop Not Implemented 🟡 MEDIUM

| Attribute | Value |
|-----------|-------|
| ID | GAP-08 |
| Classification | `BACKEND GAP` |
| Severity | 🟡 MEDIUM (known, documented limitation) |
| Component | `FeedbackController` |

**Problem:**
When a user submits feedback (`POST /feedback`) with `comfort_status: 'uncomfortable'`, the backend stores the feedback but does NOT update the user's `ComfortProfile`. There is no learning loop.

The UI explicitly discloses this:
```tsx
// show.tsx:290-294
Check-in ini murni untuk catatan pribadi Anda dan tidak akan
mengubah profil kenyamanan secara otomatis.
```

**Impact:** Feedback is collected but not used to improve future recommendations. This is a P1 feature gap, not a P0 blocker for competition.

**Fix required in:** `FeedbackController::store()` (optional: soft-update `avoided_materials` based on feedback).

---

## 2. Medium Gaps

### GAP-09 — `SaveOutfitRequest` vs `SaveV2OutfitRequest` Inconsistency 🟡 MEDIUM

| Attribute | Value |
|-----------|-------|
| ID | GAP-09 |
| Classification | `NEEDS ADAPTATION` |
| Severity | 🟡 MEDIUM |
| Component | `SaveOutfitRequest` |

**V0:** `'recommendation_reasons' => ['required', 'array']` — empty array rejected
**V2:** `'recommendation_reasons' => ['present', 'array']` — empty array allowed

**Impact for V0:** `rec.reasons` from V0 `RecommendationItem.reasons[]` is always populated (non-empty strings from scoring engine), so this doesn't cause a runtime failure. However, it's an inconsistency and V0 could fail if reasons are empty in edge cases.

---

### GAP-10 — No `catalog_version` Conditional in History/Show Rendering 🟡 MEDIUM

| Attribute | Value |
|-----------|-------|
| ID | GAP-10 |
| Classification | `NEEDS ADAPTATION` |
| Severity | 🟡 MEDIUM |
| Component | `history.tsx`, `show.tsx` |

**Problem:** Backend returns `catalog_version` in both `index()` and `show()` responses, but frontend never reads it. When both V0 and V2 outfits coexist in history, there's no visual differentiation and V2 cards appear broken.

---

## 3. Low-Severity Gaps

### GAP-11 — 0 Products with `verified_eligible` Status 🟢 LOW

| Attribute | Value |
|-----------|-------|
| ID | GAP-11 |
| Classification | `DATA INTEGRITY RISK` |
| Severity | 🟢 LOW |
| Component | `v2_products` DB table |

All V2 products have `formal_verification_status = 'valid_unverified'`. No product is `verified_eligible`. The `V2EligibilityGate` accepts both states, so recommendations function correctly. However, any filtering or display logic that distinguishes verification status would show no formally verified products.

---

### GAP-12 — Wayfinder Route for `/planner/v2/recommendations` Is Named `generate` 🟢 LOW

| Attribute | Value |
|-----------|-------|
| ID | GAP-12 |
| Classification | `NEEDS ADAPTATION` |
| Severity | 🟢 LOW |
| Component | `routes/outfits/v2/index.ts` |

**Observation:** The Wayfinder export name `generate` for V2 recommendations is the same as the V0 export name in `outfits/index.ts`. Accessed as `v2.generate` vs `generate`, which is correct. However, the JSDoc comment references `OutfitRecommendationController::generate` (line 74) for V2 when the actual action is `recommendV2()`. This is a documentation error in the generated file.

---

### GAP-13 — `ComfortProfile` TypeScript Interface Missing Material Fields 🟢 LOW

| Attribute | Value |
|-----------|-------|
| ID | GAP-13 |
| Classification | `NEEDS ADAPTATION` |
| Severity | 🟢 LOW |
| Component | `types/skin-aware.ts::ComfortProfile` |

**Current type (`skin-aware.ts:52-59`):**
```typescript
export interface ComfortProfile {
    id?: number;
    user_id?: number;
    trigger_preferences: TriggerPreference[];
    other_trigger_note?: string | null;
    fit_preferences: FitPreference[];
    notes?: string | null;
}
```

**Missing fields from DB model:**
- `preferred_materials?: string[]`
- `avoided_materials?: string[]`
- `preferred_colors?: string[]`
- `max_price?: number | null`
- `strict_price_filter?: boolean`
- `strict_exclude_all_layers?: boolean`

---

## 4. Ready Items (No Action Needed)

| ID | Component | Status | Notes |
|----|-----------|--------|-------|
| R01 | `POST /planner/v2/recommendations` backend | ✅ READY | Full V2 logic, Stage 14+15 tested |
| R02 | `POST /outfits/v2` backend | ✅ READY | V2OutfitPersistenceService complete |
| R03 | `GET /outfits` backend | ✅ READY | Returns `catalog_version`, `v2_context`, `selected_v2_product_ids` |
| R04 | `GET /outfits/{id}` backend | ✅ READY | Eagerly loads `v2_products.sections.components` |
| R05 | `POST /feedback` for V2 outfits | ✅ READY | Works via integer `outfit_id` PK |
| R06 | `DELETE /outfits/{id}` for V2 | ✅ READY | Works via integer PK |
| R07 | V2 EligibilityGate | ✅ READY | Fail-closed, tested |
| R08 | MaterialTextNormalizer | ✅ READY | 196 aliases, 136 tests PASS |
| R09 | V2MaterialMatcher avoided check | ✅ READY | Integrated into persistence |
| R10 | V0 backward compatibility | ✅ READY | V0 flows fully preserved |
| R11 | Database migration | ✅ READY | `catalog_version`, `selected_v2_product_ids`, `v2_context`, `v2_fingerprint` |
| R12 | Outfit ownership security | ✅ READY | Gates on view/delete |
| R13 | Rate limiting | ✅ READY | V2 endpoints throttled |
| R14 | Do-No-Harm disclaimer | ✅ READY | UI shows safety disclaimer |

---

## 5. Priority Fix Roadmap for Stage 17

```
Priority 1 (Blocker — V2 feature non-functional):
  GAP-01: V2 save handler in recommend.tsx
  GAP-02: RecommendationItem TypeScript type for V2

Priority 2 (High — V2 outfits unreadable):
  GAP-04: history.tsx V2 rendering
  GAP-05: show.tsx V2 rendering
  GAP-03: Wayfinder storeV2 route

Priority 3 (Medium — UX/safety):
  GAP-06: Comfort profile UI for avoided_materials
  GAP-07: unresolved_material_terms warning
  GAP-10: catalog_version conditional rendering

Priority 4 (Nice to have — P1):
  GAP-08: Feedback loop to preference update
  GAP-09: Request validation alignment
  GAP-11: Product verification status display
  GAP-13: TypeScript type completeness
```

---

## 6. Summary Matrix

| ID | Component | Classification | Severity | Action Owner |
|----|-----------|---------------|----------|-------------|
| GAP-01 | `recommend.tsx::handleSaveOutfit` | CONTRACT MISMATCH | 🔴 CRITICAL | Frontend Dev |
| GAP-02 | `types/skin-aware.ts::RecommendationItem` | CONTRACT MISMATCH | 🔴 CRITICAL | Frontend Dev |
| GAP-03 | Wayfinder `storeV2` route | BACKEND GAP | 🟠 HIGH | Backend Dev |
| GAP-04 | `history.tsx` V2 rendering | NEEDS ADAPTATION | 🟠 HIGH | Frontend Dev |
| GAP-05 | `show.tsx` V2 rendering | NEEDS ADAPTATION | 🟠 HIGH | Frontend Dev |
| GAP-06 | `edit.tsx` material preference UI | NEEDS ADAPTATION | 🟡 MEDIUM | Frontend Dev |
| GAP-07 | Unresolved material warning UI | NEEDS ADAPTATION | 🟡 MEDIUM | Frontend Dev |
| GAP-08 | Feedback-to-preference loop | BACKEND GAP | 🟡 MEDIUM | Backend Dev |
| GAP-09 | V0 `recommendation_reasons` rule | NEEDS ADAPTATION | 🟡 MEDIUM | Backend Dev |
| GAP-10 | `catalog_version` conditional render | NEEDS ADAPTATION | 🟡 MEDIUM | Frontend Dev |
| GAP-11 | No `verified_eligible` products | DATA INTEGRITY RISK | 🟢 LOW | Data/Dataset |
| GAP-12 | Wayfinder JSDoc comment error | NEEDS ADAPTATION | 🟢 LOW | Dev tooling |
| GAP-13 | `ComfortProfile` TS type incomplete | NEEDS ADAPTATION | 🟢 LOW | Frontend Dev |

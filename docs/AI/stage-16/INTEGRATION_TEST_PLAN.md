# Stage 16 — Integration Test Plan

**Project:** Skin-Aware Fashion Assistant (Techcompfest 2027)
**Branch:** `feat/data-normalization`
**HEAD Commit:** `c202ff938dde9f27727d92d5926fdd281c5ac07b`
**Date:** 2026-11-26
**Existing PHPUnit Coverage:** 136 tests, 979 assertions — all PASS

---

## 1. Existing Test Coverage (Verified)

| Test File | Tests | Assertions | Coverage |
|-----------|-------|-----------|----------|
| `tests/Feature/MaterialTextNormalizerTest.php` | ~40 | ~290 | MaterialTextNormalizer: normalization, aliases, edge cases |
| `tests/Feature/V2OutfitPersistenceTest.php` | ~30 | ~200 | V2OutfitPersistenceService: save, dedup, eligibility, avoided_materials, composition |
| Other Feature tests | ~66 | ~489 | V0 flows, V2 recommendation engine, etc. |

---

## 2. Test Plan Structure

Each test case has:
- **ID**: Unique identifier
- **Phase**: Grouping
- **Scenario**: What is being tested
- **Input**: Data sent to the system
- **Expected Output**: What should be returned
- **PHPUnit Coverage**: Whether an existing test covers this
- **Status**: `COVERED` / `PARTIAL` / `MISSING` / `MANUAL_ONLY`

---

## Phase A: Backend Unit Tests

### A1 — `MaterialTextNormalizer` Normalization

| ID | Scenario | Input | Expected | Coverage | Status |
|----|----------|-------|----------|----------|--------|
| A1-01 | Resolve common alias | `'katun'` | `{canonical: 'cotton', status: 'resolved'}` | ✅ MaterialTextNormalizerTest | COVERED |
| A1-02 | Resolve English alias | `'cotton'` | `{canonical: 'cotton', status: 'resolved'}` | ✅ | COVERED |
| A1-03 | Resolve polyester aliases | `'poly'`, `'poliester'` | `{canonical: 'polyester', status: 'resolved'}` | ✅ | COVERED |
| A1-04 | Unknown input | `'lycra'` | `{input: 'lycra', status: 'unknown'}` | ✅ | COVERED |
| A1-05 | Ambiguous input | `'tencel'` | status `resolved` or `ambiguous` (config-dependent) | ⚠️ | PARTIAL |
| A1-06 | Case insensitive | `'KATUN'`, `'Katun'` | `{canonical: 'cotton'}` | ✅ | COVERED |
| A1-07 | Whitespace trimmed | `' katun '` | `{canonical: 'cotton'}` | ✅ | COVERED |
| A1-08 | Empty string | `''` | status `unknown` | ✅ | COVERED |
| A1-09 | Very long string (>64 chars) | `'a'.repeat(65)` | Rejected by validation | ✅ | COVERED |
| A1-10 | Batch normalize | `['katun', 'lycra', 'polyester']` | mixed resolved/unknown | ✅ | COVERED |

---

### A2 — `V2MaterialMatcher` Matching

| ID | Scenario | Input | Expected | Coverage | Status |
|----|----------|-------|----------|----------|--------|
| A2-01 | Exact canonical match | avoided=`cotton`, product has `cotton` 100% | `isAvoided = true` | ✅ V2OutfitPersistenceTest | COVERED |
| A2-02 | No avoided materials | profile has no avoided_materials | `isAvoided = false` | ✅ | COVERED |
| A2-03 | Partial composition match | avoided=`polyester`, product has `polyester 30% + cotton 70%` | `isAvoided = true` | ⚠️ | PARTIAL |
| A2-04 | Non-canonical material in product | product material name not in aliases | match attempt, fail-closed | ⚠️ | PARTIAL |
| A2-05 | Multiple avoided materials | avoided=`[cotton, polyester]`, product has `nylon` | `isAvoided = false` | ✅ | COVERED |

---

### A3 — `V2EligibilityGate`

| ID | Scenario | Input | Expected | Coverage | Status |
|----|----------|-------|----------|----------|--------|
| A3-01 | `valid_unverified` product | `formal_verification_status = 'valid_unverified'` | Eligible | ✅ V2OutfitPersistenceTest | COVERED |
| A3-02 | `formally_eligible` product | `formal_verification_status = 'formally_eligible'` | Eligible | ❌ | MISSING |
| A3-03 | `rejected` product | `formal_verification_status = 'rejected'` | Not eligible | ✅ | COVERED |
| A3-04 | `pending_review` product | `formal_verification_status = 'pending_review'` | Not eligible (fail-closed) | ⚠️ | PARTIAL |
| A3-05 | Mixed batch | some eligible, some not | Returns false for batch | ✅ | COVERED |

---

## Phase B: Backend Feature Tests — V2 Recommendation API

### B1 — `POST /planner/v2/recommendations`

| ID | Scenario | Input | Expected HTTP | Expected Body | Coverage | Status |
|----|----------|-------|--------------|---------------|----------|--------|
| B1-01 | Valid region + activity, has ComfortProfile | `{region_code, activity}` | 200 | `{status: 'success', recommendations: [...]}` | ✅ | COVERED |
| B1-02 | No ComfortProfile | user has no profile | 200 | `{status: 'profile_incomplete'}` | ✅ | COVERED |
| B1-03 | No eligible products pass filter | over-constrained profile | 200 | `{status: 'empty', limiting_factors: [...]}` | ⚠️ | PARTIAL |
| B1-04 | Invalid region_code | `{region_code: 'INVALID'}` | 422 | Validation error | ✅ | COVERED |
| B1-05 | Invalid activity | `{activity: 'disco'}` | 422 | Validation error | ✅ | COVERED |
| B1-06 | With resolved avoided material | profile has `avoided_materials: ['cotton']` | 200 | `avoided_preference_safety: 'checked'`, cotton products excluded | ⚠️ | PARTIAL |
| B1-07 | With unresolved avoided material | profile has `avoided_materials: ['lycra']` | 200 | `avoided_preference_safety: 'unchecked'`, `unresolved_material_terms: ['lycra']` | ⚠️ | PARTIAL |
| B1-08 | Throttle exceeded | >30 requests in 1 min | 429 | Too Many Requests | ❌ | MISSING |
| B1-09 | Unauthenticated | No session | 302/401 | Redirect to login | ❌ | MISSING |
| B1-10 | Returns `weather` object | Valid request | 200 | `weather.temperature`, `weather.humidity` present | ⚠️ | PARTIAL |
| B1-11 | Returns `outfit_type` values | Valid request | 200 | outfit_type ∈ enum values | ⚠️ | PARTIAL |
| B1-12 | `recommendation_reasons` can be `[]` | V2 returns empty reasons | 200 | `recommendation_reasons: []` allowed | ✅ | COVERED |

---

## Phase C: Backend Feature Tests — V2 Persistence

### C1 — `POST /outfits/v2` Save Outfit

| ID | Scenario | Input | Expected HTTP | Expected Body | Coverage | Status |
|----|----------|-------|--------------|---------------|----------|--------|
| C1-01 | Valid V2 outfit save (top_bottom) | `{v2_product_ids: [t, b], outfit_type: 'top_bottom', ...}` | 201 | `{status: 'saved', outfit_id, v2_fingerprint}` | ✅ V2OutfitPersistenceTest | COVERED |
| C1-02 | Duplicate fingerprint | Same products, same user, same activity+region | 200 | `{status: 'already_saved', outfit_id}` | ✅ | COVERED |
| C1-03 | Ineligible product included | product with `rejected` status | 422 | Eligibility error | ✅ | COVERED |
| C1-04 | Product in avoided_materials | user avoids cotton, product has cotton | 422 | Avoided material error | ✅ | COVERED |
| C1-05 | Unresolved avoided material (fail-closed) | user avoids `'unknownfabric'` | 422 | Cannot verify avoided material | ✅ | COVERED |
| C1-06 | Wrong composition (top_bottom_outer missing outer) | `{v2_product_ids: [t, b], outfit_type: 'top_bottom_outer'}` | 422 | Composition rule violation | ✅ | COVERED |
| C1-07 | `recommendation_reasons: []` | Empty reasons array | 201 | Saved successfully | ✅ | COVERED |
| C1-08 | Missing required field `v2_product_ids` | `{}` | 422 | Validation error | ✅ | COVERED |
| C1-09 | Non-existent product_id | `{v2_product_ids: ['FAKE-ID']}` | 422 | Validation error | ✅ | COVERED |
| C1-10 | Too many products (>8) | `{v2_product_ids: Array(9)}` | 422 | Validation error | ⚠️ | PARTIAL |
| C1-11 | Duplicate product_ids in request | `{v2_product_ids: ['P1', 'P1']}` | 422 | Distinct rule violation | ⚠️ | PARTIAL |
| C1-12 | Invalid outfit_type | `{outfit_type: 'full_body'}` | 422 | Validation error | ✅ | COVERED |
| C1-13 | Throttle exceeded | >30 requests in 1 min | 429 | Too Many Requests | ❌ | MISSING |
| C1-14 | Unauthenticated | No session | 302/401 | Redirect | ❌ | MISSING |
| C1-15 | `catalog_version` set to `v2` in DB | Inspect DB after save | — | `catalog_version = 'v2'` | ✅ | COVERED |
| C1-16 | `v2_fingerprint` correct format | Inspect response | — | SHA-256 hex string (64 chars) | ⚠️ | PARTIAL |
| C1-17 | `v2_context` saved with outfit_type | Inspect DB after save | — | `v2_context.outfit_type` present | ✅ | COVERED |
| C1-18 | Different user, same products | Different user sends same products | 201 | New record (different user_id in fingerprint) | ⚠️ | PARTIAL |

---

## Phase D: Backend Feature Tests — Outfit History & Detail

### D1 — `GET /outfits`

| ID | Scenario | Expected | Coverage | Status |
|----|----------|----------|----------|--------|
| D1-01 | Lists V0 outfits with garments | `items[].garments[]` present | ✅ | COVERED |
| D1-02 | Lists V2 outfits with `catalog_version = v2` | `items[].catalog_version = 'v2'` | ⚠️ | PARTIAL |
| D1-03 | Paginated (10/page) | `links.next` present if >10 | ❌ | MISSING |
| D1-04 | Excludes other users' outfits | Only user's own outfits returned | ✅ | COVERED |
| D1-05 | Returns `feedback` when present | `items[].feedback.comfort_status` | ⚠️ | PARTIAL |

---

### D2 — `GET /outfits/{id}`

| ID | Scenario | Expected | Coverage | Status |
|----|----------|----------|----------|--------|
| D2-01 | V0 outfit detail | `outfit.garments[]` present | ✅ | COVERED |
| D2-02 | V2 outfit detail | `outfit.v2_products[]` present with sections | ⚠️ | PARTIAL |
| D2-03 | Unauthorized user access | 403 | ✅ | COVERED |
| D2-04 | Non-existent outfit | 404 | ⚠️ | PARTIAL |
| D2-05 | Recommendation reasons present | `outfit.recommendation_reasons` | ⚠️ | PARTIAL |

---

## Phase E: Backend Feature Tests — Feedback

### E1 — `POST /feedback`

| ID | Scenario | Input | Expected | Coverage | Status |
|----|----------|-------|----------|----------|--------|
| E1-01 | Save comfort feedback for V0 outfit | `{outfit_id, comfort_status: 'comfortable'}` | 302 redirect, DB record | ✅ | COVERED |
| E1-02 | Save comfort feedback for V2 outfit | `{outfit_id (V2), comfort_status: 'uncomfortable'}` | 302 redirect, DB record | ⚠️ | PARTIAL |
| E1-03 | Save with reason_tags | `{reason_tags: ['heat', 'texture']}` | Stored in DB | ✅ | COVERED |
| E1-04 | Unauthorized (other user's outfit) | Different user submits | 403 | ✅ | COVERED |
| E1-05 | Invalid comfort_status | `{comfort_status: 'maybe'}` | 422 | ⚠️ | PARTIAL |
| E1-06 | Feedback does NOT update ComfortProfile | Submit uncomfortable feedback | `comfort_profiles` table unchanged | ❌ | MISSING |
| E1-07 | Update existing feedback | POST twice for same outfit | Updates existing record | ⚠️ | PARTIAL |

---

## Phase F: Backend Feature Tests — Comfort Profile

### F1 — `PUT /profile/comfort`

| ID | Scenario | Input | Expected | Coverage | Status |
|----|----------|-------|----------|----------|--------|
| F1-01 | Update trigger + fit preferences | `{trigger_preferences: [...], fit_preferences: [...]}` | Saved, 302 redirect | ✅ | COVERED |
| F1-02 | Update with avoided_materials | `{avoided_materials: ['katun', 'polyester']}` | Normalized + saved | ✅ | COVERED |
| F1-03 | Update with unknown avoided material | `{avoided_materials: ['lycra']}` | Saved with unknown status, `unresolved_material_terms` in response | ✅ | COVERED |
| F1-04 | Invalid trigger_preference value | `{trigger_preferences: ['invisible_trigger']}` | 422 | ✅ | COVERED |
| F1-05 | Preferred materials set | `{preferred_materials: ['silk']}` | Normalized + saved | ⚠️ | PARTIAL |
| F1-06 | Reset profile | `DELETE /profile/comfort` | Profile deleted | ⚠️ | PARTIAL |

---

## Phase G: Integration / End-to-End Tests (Manual or E2E)

### G1 — Full V2 Recommendation → Save → View Flow

| ID | Scenario | Steps | Expected | Type | Status |
|----|----------|-------|----------|------|--------|
| G1-01 | Full V2 happy path | 1. POST /planner/v2/recommendations → 2. POST /outfits/v2 → 3. GET /outfits/{id} | Outfit saved, visible in history, V2 products shown | Manual / E2E | 🚫 NOT IMPLEMENTED (frontend blocker) |
| G1-02 | V0 save still works | 1. GET /planner → 2. Click save → 3. Redirect to /outfits/{id} | V0 outfit saved and displayed | Manual | ✅ IMPLEMENTED |
| G1-03 | V2 save with avoided material conflict | User has avoided materials → V2 save attempted | 422 returned, outfit not saved | Manual | ✅ BACKEND READY |
| G1-04 | Avoided material in recommendation | User avoids cotton → V2 recommendations exclude cotton products | Cotton products absent from recommendations[] | Manual | ✅ BACKEND READY |
| G1-05 | Unresolved avoided material warning | User profile has `lycra` as avoided → GET /planner/v2/recommendations | `avoided_preference_safety: 'unchecked'`, warning displayed | Manual | ⚠️ BACKEND READY, UI MISSING |

---

### G2 — Comfort Profile → Recommendation Chain

| ID | Scenario | Steps | Expected | Status |
|----|----------|-------|----------|--------|
| G2-01 | Profile affects recommendations | 1. Set avoided_materials → 2. POST recommendations | Avoided materials excluded | ✅ BACKEND READY |
| G2-02 | No profile → profile_incomplete | 1. No profile → 2. POST recommendations | `status: 'profile_incomplete'` | ✅ BACKEND READY |
| G2-03 | Profile with unknown avoided → warning | 1. Set `avoided_materials: ['lycra']` → 2. POST recommendations | `avoided_preference_safety: 'unchecked'` returned | ✅ BACKEND READY |

---

### G3 — Feedback Flow

| ID | Scenario | Steps | Expected | Status |
|----|----------|-------|----------|--------|
| G3-01 | Feedback for V0 outfit | 1. Save V0 outfit → 2. POST /feedback → 3. GET /outfits/{id} | Feedback badge shown | ✅ IMPLEMENTED |
| G3-02 | Feedback for V2 outfit | 1. Save V2 outfit (API) → 2. POST /feedback | Feedback saved, returned in GET /outfits/{id} | ⚠️ BACKEND READY, frontend can't save V2 yet |
| G3-03 | Delete feedback | 1. POST /feedback → 2. DELETE /feedback/{id} | Feedback removed from outfit | ✅ IMPLEMENTED |

---

## 3. Missing Test Coverage Summary

### Critical Missing Tests (Must Add for Stage 17)

| Test | Reason | File to Create/Extend |
|------|--------|----------------------|
| `POST /planner/v2/recommendations` with resolved avoided_materials | Verify `avoided_preference_safety = 'checked'` and products excluded | `V2RecommendationTest.php` |
| `POST /planner/v2/recommendations` with unresolved avoided_materials | Verify `avoided_preference_safety = 'unchecked'` returned | `V2RecommendationTest.php` |
| `POST /outfits/v2` - same products, different user = new outfit | Different fingerprint logic | `V2OutfitPersistenceTest.php` |
| `POST /feedback` does NOT modify ComfortProfile | Safety regression test | `FeedbackControllerTest.php` |
| `GET /outfits` returns `catalog_version` per item | V2/V0 coexistence | `OutfitHistoryTest.php` |
| `GET /outfits/{id}` returns `v2_products` for V2 outfit | V2 detail API contract | `OutfitHistoryTest.php` |
| Auth required on all V2 endpoints | Security regression | `AuthorizationTest.php` |

---

## 4. Test Execution Instructions

```bash
# Run full test suite
cd /home/lalita/Projects/Techcompfest-2027
php artisan test

# Run specific test files
php artisan test tests/Feature/MaterialTextNormalizerTest.php --verbose
php artisan test tests/Feature/V2OutfitPersistenceTest.php --verbose

# Run with coverage (requires Xdebug or PCOV)
php artisan test --coverage

# Run and filter by test name
php artisan test --filter="avoided_material"
php artisan test --filter="V2Outfit"

# Run with parallel workers
php artisan test --parallel
```

**Expected baseline:** 136 tests, 979 assertions, 0 failures, 0 errors.

---

## 5. Test Environment Requirements

| Requirement | Status |
|-------------|--------|
| PHP 8.5.4+ | ✅ Installed |
| Laravel 13.17+ | ✅ |
| SQLite in-memory (testing) | ✅ (assumed from `phpunit.xml`) |
| `DB_CONNECTION=sqlite` for tests | ✅ VERIFIED (runs clean) |
| `config/material_aliases.php` present | ✅ |
| V2 product seed data for tests | ✅ (factory/fixture in test helpers) |
| `ComfortProfile` test helper with all columns | ✅ Fixed in Stage 15 |

---

## 6. Regression Risk Assessment

| Risk | Likelihood | Impact | Mitigation |
|------|-----------|--------|-----------|
| V0 save flow broken by V2 changes | Low | Critical | 136 tests all pass, V0 path unchanged |
| V2 eligibility gate over-blocks | Low | High | Tests cover rejected/valid_unverified cases |
| MaterialTextNormalizer returns wrong canonical | Very Low | High | 40+ tests covering aliases |
| avoided_materials fail-closed causes false rejections | Low | Medium | Known behavior, documented and tested |
| V2 fingerprint collision | Very Low | Low | SHA-256 of deterministic payload |
| DB migration fails on existing V0 records | Very Low | Critical | Migration uses `default('v0')`, backward compatible |

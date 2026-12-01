# Pull Request Draft — `feat/data-normalization` $\rightarrow$ `main`

## 1. Title
`feat: integrate Material Schema V2 recommendation, persistence, and UI workflows`

---

## 2. Summary
Pull Request ini mengintegrasikan alur **Recommendation Engine V2** (berbasis `Material Schema V2`, `MaterialTextNormalizer`, `V2EligibilityGate`, `V2MaterialMatcher`, dan `V2OutfitPersistenceService`) ke antarmuka web React/TypeScript (Inertia.js), sambil menjaga kompatibilitas penuh terhadap alur katalog **V0** yang sudah ada.

---

## 3. Main Changes
- **Backend & Routing:**
  - Menambahkan route `GET /planner/v2` (`outfits.planner-v2`) dan `OutfitRecommendationController::plannerV2()` untuk menyajikan halaman perencana V2.
- **Frontend V2 Integration:**
  - `resources/js/pages/outfits/planner-v2.tsx`: Halaman perencana V2 berbasis AJAX ke `POST /planner/v2/recommendations` (via Wayfinder `generate.url()`) dan simpan idempoten ke `POST /outfits/v2` (via Wayfinder `store.url()`), lengkap dengan `WeatherWidget`, null guard cuaca fallback, peringatan `unsafe_unresolved_avoided_terms`, badge verifikasi formal (`ratified` / `not_ratified`), dan disclaimer Do-No-Harm non-lab.
  - `resources/js/types/skin-aware.ts`: Penambahan tipe V2 dan penyelarasan `MissingDataItem` agar kompatibel dengan `FormDataConvertible` (`0` TypeScript errors).
  - `resources/js/pages/outfits/history.tsx` & `show.tsx`: Rendering kondisional `catalog_version === 'v2'` vs `'v0'` (menampilkan `v2_products`, `sections[].components[]`, dan `MissingDataAlert` untuk notice V2 maupun item V0).
  - `resources/js/pages/comfort-profile/edit.tsx`: Input tag `avoided_materials` dengan peringatan mengenai istilah `unresolved`.
  - `resources/js/pages/outfits/recommend.tsx`: Tautan navigasi `Coba V2 (AI)` ke `/planner/v2`.
- **Tests & Documentation:**
  - `tests/Feature/V2OutfitPersistenceTest.php`: Uji integrasi E2E Inertia + JSON API V2 dan kompatibilitas V0.
  - `docs/AI/README.md` serta laporan audit/evaluasi Stage 16–20 (`docs/AI/stage-16/` s.d. `stage-20/`).

---

## 4. V2 Integration
1. **Profil Kenyamanan (`/profile/comfort`):** Pengguna mengelola `avoided_materials`; backend menormalisasi via `MaterialTextNormalizer`.
2. **Rekomendasi V2 (`/planner/v2` $\rightarrow$ `POST /planner/v2/recommendations`):** Menampilkan produk lolos `V2EligibilityGate`, menyingkirkan `avoided_materials`, serta menampilkan `unresolved_material_terms` bila ada istilah yang tidak dikenali.
3. **Simpan Idempoten (`POST /outfits/v2`):** Mengembalikan `201 Created` (`status: 'created'`) atau `200 OK` (`status: 'existing'`) berdasarkan `v2_fingerprint` SHA-256 per user.
4. **Riwayat & Detail (`/outfits`, `/outfits/{id}`):** Menampilkan outfit V2 beserta komposisi `sections.components` dan mendukung check-in feedback (`POST /feedback`).

---

## 5. V0 Compatibility
- Seluruh alur V0 (`GET /planner`, `POST /planner/recommendations`, `POST /outfits`, `selected_garment_ids`, `garments[]`, `GarmentCard`, dan `FeedbackController`) tidak diubah kontraknya.
- Record V0 tetap bertanda `catalog_version = 'v0'` dan dirender menggunakan komponen V0 tanpa tercampur dengan struktur V2.

---

## 6. Tests and Validation
- **PHPUnit (`php artisan test --no-ansi`):** **137/137 PASS** (`1.039` assertions), mencakup seluruh test V0, Normalizer, Importer, Engine V2, Persistence V2, dan integrasi Inertia/API.
- **TypeScript (`npm run types:check`):** **PASS (`0` errors)**.
- **Production Build (`npm run build`):** **PASS** (`built in 5.19s`).
- **Git Diff Check (`git diff --check`):** **PASS**.
- **Browser E2E (`Chrome/153.0.8010.47` via CDP pada server terisolasi):** **7/7 alur PASS** (`login`, `/profile/comfort`, `/planner/v2`, simpan V2 + idempotensi, `/planner` V0, `/outfits` history, `/outfits/{id}` detail + refresh) dengan `0` console errors dan `0` HTTP 4xx/5xx errors.

---

## 7. Security Considerations
- **Fail-Closed `V2EligibilityGate`:** Produk `quarantined_unresolved`, `insufficient_material_data`, `requires_schema_support`, `source_error_blocked`, atau status tak dikenal ditolak mutlak sebelum ranking dan dievaluasi ulang saat save.
- **Fail-Closed `avoided_materials`:** Pada `POST /outfits/v2`, jika `avoided_materials` user mengandung istilah `unresolved`, penyimpanan ditolak (`422`) karena keamanan penghindaran tidak dapat dijamin.
- **Transparansi Non-Medis:** UI secara eksplisit menyatakan bahwa komposisi berasal dari ekstraksi vendor dan belum diverifikasi secara formal/laboratorium.

---

## 8. Known Limitations
- Metadata konteks (`mode`, `weather_source_type`, `weather_tag`) pada `POST /outfits/v2` masih diterima dari payload client tervalidasi oleh `SaveV2OutfitRequest`.
- UI `comfort-profile/edit.tsx` memfokuskan input interaktif pada `avoided_materials` (input terpisah `preferred_materials` belum ditambahkan).
- `FeedbackController` belum memperbarui `ComfortProfile` secara otomatis (sudah diinformasikan di UI).

---

## 9. Dataset Limitations
- Katalog V2 (`result_unified_data_v2.json`) memiliki **`0` produk `verified_eligible`** dan **`28.746` produk `valid_unverified`**.
- Kategori **`hijab = 0`** dan **`shoes = 3`** (tidak dirakit sebagai slot outfit wajib); atribut `fit_type` hanya tersedia pada `5,58%` produk; tidak tersedia data fisik kain (GSM/tenunan/ketebalan).
- Belum tersedia dataset ground-truth klinis/dermatologis untuk mengukur `precision@K`.

---

## 10. Reviewer Checklist
- [ ] Tidak ada file non-proyek/sensitif (`bandit14.key`, `.env`) yang ikut ter-commit.
- [ ] Alur V0 (`/planner`, `/outfits`, `/outfits/{id}`) tetap berfungsi normal tanpa regresi.
- [ ] Alur V2 (`/planner/v2` $\rightarrow$ `POST /outfits/v2` $\rightarrow$ `/outfits/{id}`) terverifikasi tanpa klaim verifikasi lab palsu.
- [ ] `php artisan test`, `npm run types:check`, dan `npm run build` seluruhnya lulus bersih.

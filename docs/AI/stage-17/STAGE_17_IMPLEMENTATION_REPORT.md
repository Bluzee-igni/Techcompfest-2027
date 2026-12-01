# Stage 17 — Frontend V2 Integration Implementation Report

**Tanggal:** 2026-11-27
**Branch:** `feat/data-normalization`
**Base Commit:** `c202ff9` (`docs: record v2 persistence and integration roadmap`)
**Status:** **COMPLETED WITH LIMITATIONS** *(perubahan lokal, belum di-commit/push)*

---

## 1. Ringkasan Eksekutif

Tahap 17 menghubungkan antarmuka React/TypeScript (Inertia.js) dengan backend AI Recommendation Engine V2 (`POST /planner/v2/recommendations`, `POST /outfits/v2`) serta riwayat/detail outfit V2 (`GET /outfits`, `GET /outfits/{id}`) dan profil bahan yang dihindari (`PUT /profile/comfort`), tanpa merusak alur V0 yang sudah ada.

Seluruh 136 test PHPUnit (`979` assertions) dan production Vite build (`npm run build`) lolos setelah perubahan terakhir.

---

## 2. Perubahan File

### File Baru
- [`resources/js/pages/outfits/planner-v2.tsx`](../../../resources/js/pages/outfits/planner-v2.tsx) — Halaman perencana busana V2 berbasis AJAX (`fetch`) yang memanggil `POST /planner/v2/recommendations` dan menyimpan outfit terpilih ke `POST /outfits/v2`.
- [`docs/AI/stage-17/STAGE_17_IMPLEMENTATION_REPORT.md`](STAGE_17_IMPLEMENTATION_REPORT.md) — Laporan implementasi Tahap 17 ini.

### File Dimodifikasi
- [`resources/js/types/skin-aware.ts`](../../../resources/js/types/skin-aware.ts) — Penambahan tipe TypeScript V2 (`V2ProductCategory`, `V2OutfitType`, `WeatherSourceType`, `V2RecommendationMode`, `V2AvoidedPreferenceSafety`, `V2FormalVerificationStatus`, `CatalogVersion`, `V2MaterialComponent`, `V2MaterialSection`, `V2ProductSummary`, `V2ProductDetail`, `V2VerificationNotice`, `V2RecommendationItem`, `V2RecommendationResponse`, `V2SaveOutfitPayload`, `V2SaveOutfitResponse`, `V2OutfitContext`, `UnresolvedMaterialTerm`, `SavedOutfitDetail`) serta perluasan aditif pada `ComfortProfile` dan `SavedOutfitItem`.
- [`routes/web.php`](../../../routes/web.php) — Penambahan route `GET /planner/v2` (`outfits.planner-v2`).
- [`app/Http/Controllers/OutfitRecommendationController.php`](../../../app/Http/Controllers/OutfitRecommendationController.php) — Penambahan method `plannerV2()` untuk merender halaman Inertia `outfits/planner-v2` dengan daftar `regions`, `selectedRegionCode`, `selectedActivity`, dan `hasComfortProfile`.
- [`resources/js/pages/outfits/recommend.tsx`](../../../resources/js/pages/outfits/recommend.tsx) — Penambahan tombol navigasi ke `/planner/v2` tanpa mengubah alur V0.
- [`resources/js/pages/outfits/history.tsx`](../../../resources/js/pages/outfits/history.tsx) — Rendering kondisional `catalog_version === 'v2'` (badge `Katalog V2`, `outfit_type`, dan jumlah produk V2) sambil mempertahankan rendering `garments[]` V0.
- [`resources/js/pages/outfits/show.tsx`](../../../resources/js/pages/outfits/show.tsx) — Rendering kondisional `catalog_version === 'v2'` untuk menampilkan kartu `v2_products` (gambar, merek, kategori, status verifikasi formal, harga, serta rincian `sections[].components[]` dan disclaimer vendor/non-lab) sambil mempertahankan `GarmentCard` V0 dan form feedback `POST /feedback`.
- [`resources/js/pages/comfort-profile/edit.tsx`](../../../resources/js/pages/comfort-profile/edit.tsx) — Penambahan field `preferred_materials` & `avoided_materials` pada `useForm` serta UI input tag untuk `avoided_materials` lengkap dengan peringatan terkait istilah `unresolved`.
- [`docs/AI/README.md`](../README.md) — Pembaruan roadmap dan pencatatan Tahap 17.

---

## 3. Integrasi API & Alur Data

### A. Rekomendasi V2 (`POST /planner/v2/recommendations`)
- **Pemanggil:** `resources/js/pages/outfits/planner-v2.tsx` via `fetch('/planner/v2/recommendations', { method: 'POST', ... })` dengan CSRF token dari meta/cookie.
- **Payload:** `region_code`, `activity` (sesuai kontrak `recommendV2()`).
- **Rendering Response:**
  - `weather` (via `WeatherWidget`) dan `weather_source_type` (`actual` vs `fallback_mild`).
  - Banner peringatan apabila `avoided_preference_safety === 'unsafe_unresolved_avoided_terms'` disertai daftar `unresolved_material_terms`.
  - Kartu rekomendasi per item: `products[]` (gambar, `product_name`, `brand`, `price_amount`, status `formal_verification_status`), `reasons[]`, `warnings[]`, `missing_data_notices[]`, serta `verification_notice`.
  - Disclaimer Do-No-Harm yang menyatakan secara eksplisit bahwa komposisi diekstrak dari vendor dan belum diverifikasi secara formal/laboratorium.

### B. Simpan Outfit V2 (`POST /outfits/v2`)
- **Payload yang dikirim (`V2SaveOutfitPayload`):**
  - `v2_product_ids`: `rec.products.map(p => p.product_id)`
  - `outfit_type`: `rec.outfit_type`
  - `region_code`, `activity`, `mode`, `weather_source_type`, `weather_tag`
  - `weather_snapshot_id`: `null`
  - `recommendation_reasons`: `rec.reasons` (boleh `[]`)
  - `missing_data`: `rec.missing_data_notices ?? []`
- **Penanganan Response & Error:**
  - `201 Created` (`status: 'created'`) dan `200 OK` (`status: 'existing'`) ditangani dengan state tersimpan & tautan ke `/outfits/{outfit_id}`.
  - Error `422` (validasi/avoided/eligibility), `429` (rate limit), `401`/`403`, dan kegagalan jaringan ditangani dengan pesan informatif dan pencegahan double-submit via state `saving`.

### C. Riwayat & Detail Outfit (`GET /outfits`, `GET /outfits/{outfit}`)
- `history.tsx` dan `show.tsx` membedakan record berdasarkan `catalog_version === 'v2'` vs `'v0'`.
- Record V0 tetap dirender menggunakan `garments[]` / `GarmentCard`.

### D. Profil Kenyamanan (`PUT /profile/comfort`)
- `comfort-profile/edit.tsx` mengirim `avoided_materials` dan `preferred_materials` dalam payload `useForm` ke `PUT /profile/comfort`.

---

## 4. Hasil Pengujian & Verifikasi

| Pemeriksaan | Perintah | Hasil | Catatan |
| :--- | :--- | :--- | :--- |
| **PHPUnit Full Suite** | `php artisan test --no-ansi` | **PASS (136/136 tests, 979 assertions)** | Nol regresi backend V0 maupun V2. |
| **TypeScript Check** | `npm run types:check` (`tsc --noEmit`) | **1 pre-existing error di `recommend.tsx:117`** | Error `MissingDataItem[]` tidak assignable ke `FormDataConvertible` pada handler simpan V0 sudah ada sebelum Tahap 17 (terkonfirmasi via `git stash` check). Tidak ada error TS pada file baru/ubah Tahap 17. |
| **Production Build** | `npm run build` (`vp build`) | **PASS (`built in 2.89s`)** | Bundle `planner-v2-DncAd-7V.js` (`18.72 kB`), `show-uqg85cKw.js` (`18.96 kB`), `history-kIEFY052.js` (`5.78 kB`), `edit-BTw8YGoE.js` (`14.93 kB`) berhasil dibangun. |
| **Whitespace / Diff Check** | `git diff --check` | **PASS** | Tidak ada trailing whitespace atau conflict marker. |

---

## 5. Keterbatasan yang Diketahui

1. **Wayfinder route `outfits.v2.store` belum di-generate ulang:** `planner-v2.tsx` memanggil URL literal `'/outfits/v2'` melalui `fetch` (berfungsi penuh, namun belum memakai helper Wayfinder ter-generate; dapat diselesaikan dengan `php artisan wayfinder:generate`).
2. **Error TypeScript pre-existing di `recommend.tsx:117`:** Dipertahankan apa adanya karena berada di jalur simpan V0 yang tidak disentuh pada Tahap 17.
3. **UI `preferred_materials` belum diekspos terpisah di `comfort-profile/edit.tsx`:** `edit.tsx` mempertahankan nilai `preferred_materials` di state `useForm`, sementara input tag interaktif difokuskan pada `avoided_materials` (prioritas keselamatan).
4. **Batas `max:3` produk pada `SaveV2OutfitRequest`:** Sengaja dipertahankan sesuai kontrak Tahap 15 (`top_bottom_outer` tepat 3 item).
5. **Belum ada feedback-to-profile loop otomatis:** `FeedbackController` tetap mencatat pengalaman secara pribadi tanpa memodifikasi `ComfortProfile` secara otomatis (sudah diinformasikan di UI).
6. **Status material V2:** Seluruh `28.746` produk aktif berstatus `valid_unverified` (`0` `verified_eligible`); UI menampilkan notice non-lab secara eksplisit.
7. **Uji runtime browser end-to-end (Playwright/manual click-through):** Belum dijalankan secara interaktif pada tahap ini; akan menjadi bagian verifikasi integrasi final Tahap 18.

# Stage 17.1 — Integration Hardening Report

**Tanggal:** 2026-11-27
**Branch:** `feat/data-normalization`
**Base Commit:** `c202ff9` (`docs: record v2 persistence and integration roadmap`)
**Status:** **COMPLETED** *(perubahan lokal, belum di-commit/push)*

---

## 1. Kondisi Awal

Pada akhir Tahap 17 (`COMPLETED WITH LIMITATIONS`), integrasi frontend V2 telah dibuat secara lokal (`planner-v2.tsx`, `types/skin-aware.ts`, `history.tsx`, `show.tsx`, `comfort-profile/edit.tsx`, route `GET /planner/v2`), namun ditemukan beberapa catatan teknis yang memerlukan hardening sebelum masuk ke Stage 18:
- `planner-v2.tsx` masih memanggil string URL literal `'/planner/v2/recommendations'` dan `'/outfits/v2'` alih-alih route helper Wayfinder.
- `formal_verification_status`, nullability data cuaca, serta penerusan `missing_data_notices` belum diaudit ulang terhadap implementasi aktual `V2EligibilityGate`, `V2RecommendationService`, dan `OutfitHistoryController`.
- Belum ada uji integrasi otomatis yang mencakup route baru `GET /planner/v2` hingga siklus penuh `PUT /profile/comfort` $\rightarrow$ `POST /planner/v2/recommendations` $\rightarrow$ `POST /outfits/v2` $\rightarrow$ `GET /outfits` $\rightarrow$ `GET /outfits/{id}`.

---

## 2. Temuan Audit Kontrak (Phase 1–2)

| ID | Lokasi | Ketidaksesuaian yang Ditemukan | Dampak |
| :--- | :--- | :--- | :--- |
| **HARD-01** | `types/skin-aware.ts:45-49`, `planner-v2.tsx:222-226`, `show.tsx:251` | `V2FormalVerificationStatus` bertipe `'formally_eligible' \| 'valid_unverified' \| ...`, sedangkan backend (`V2EligibilityGate.php:26`) memakai `'ratified'` \| `'not_ratified'`. | Badge di `planner-v2.tsx` menampilkan teks mentah `'not_ratified'` alih-alih `'Belum diverifikasi formal'`. |
| **HARD-02** | `types/skin-aware.ts:280-282`, `planner-v2.tsx:349` | `weather.temperature` dan `weather.humidity` diketik non-null dan langsung dipanggil `Math.round(v2Data.weather.temperature)`. | Jika BMKG tidak tersedia (`null`), `Math.round(null)` merender `0°C · null% RH`. |
| **HARD-03** | `planner-v2.tsx:150`, `show.tsx:346` | `planner-v2.tsx` mengirim `missing_data: []` alih-alih `rec.missing_data_notices ?? []`, dan `show.tsx` hanya meneruskan `items={outfit.missing_data}` (bukan `notices` untuk string). | `has_missing_data` di `history.tsx` dan `MissingDataAlert` di `show.tsx` tidak muncul untuk outfit V2. |
| **HARD-04** | `planner-v2.tsx:89, 153` | Pemanggilan `fetch` memakai URL string literal, padahal `resources/js/routes/outfits/v2/index.ts` sudah memiliki helper Wayfinder `generate` & `store`. | Hilangnya type-safety rute Wayfinder. |
| **HARD-05** | `planner-v2.tsx:144` | `handleSaveV2Outfit` membaca `activity` dari state UI terbaru, bukan `v2Data?.activity`. | Jika user mengklik aktivitas lain setelah generate sebelum klik Simpan, payload `activity` tidak konsisten dengan hasil rekomendasi. |
| **HARD-06** | `recommend.tsx:117` *(Pre-existing V0)* | Error TypeScript `MissingDataItem[]` tidak assignable ke `FormDataConvertible` pada `router.post('/outfits', ...)`. | Sudah ada sebelum Tahap 17; dipertahankan sesuai aturan tidak mengubah jalur V0 yang berjalan. |

---

## 3. Perbaikan yang Dilakukan (Phase 3)

1. **[`resources/js/types/skin-aware.ts`](../../../resources/js/types/skin-aware.ts):**
   - Menyelaraskan `V2FormalVerificationStatus` menjadi `'ratified' | 'not_ratified'`.
   - Menjadikan `weather.temperature`, `weather.humidity`, dan `weather.weather_desc` nullable (`| null`).
   - Memperluas `SavedOutfitItem.missing_data` menjadi `(MissingDataItem | string)[]`.
2. **[`resources/js/pages/outfits/planner-v2.tsx`](../../../resources/js/pages/outfits/planner-v2.tsx):**
   - Menggunakan Wayfinder route helpers `generate.url()` dan `store.url()` dari `@/routes/outfits/v2`.
   - Memperbaiki `getVerificationLabel()` agar mengenali `'ratified'` dan `'not_ratified'`.
   - Menambahkan null guard pada tampilan `v2Data.weather` agar tidak merender `0°C` atau `null%`.
   - Mengirim `activity: v2Data?.activity ?? activity` dan meneruskan `missing_data: rec.missing_data_notices ?? []` dengan tipe eksplisit `V2SaveOutfitPayload`.
3. **[`resources/js/pages/outfits/show.tsx`](../../../resources/js/pages/outfits/show.tsx):**
   - Memperbaiki pengecekan badge verifikasi menjadi `product.formal_verification_status === 'ratified'`.
   - Memisahkan `items` (objek `MissingDataItem` V0) dan `notices` (string V2) pada `<MissingDataAlert>`.
4. **[`tests/Feature/V2OutfitPersistenceTest.php`](../../../tests/Feature/V2OutfitPersistenceTest.php):**
   - Menambahkan `test_end_to_end_v2_planner_page_save_history_detail_and_v0_compatibility` untuk menguji alur penuh Inertia + JSON API V2 dan kompatibilitas V0.
5. **Wayfinder Generation:**
   - Dijalankan via `npm run build` (`@laravel/vite-plugin-wayfinder` dengan dukungan `.form()`), menghasilkan route `outfits.plannerV2` serta mempertahankan `outfits.v2.generate` & `outfits.v2.store`.

---

## 4. Hasil Pengujian (Phase 4 & 5)

Pengujian dipisahkan secara tegas berdasarkan lapisannya:

| Lapisan Pengujian | Cakupan & Perintah | Hasil | Keterangan |
| :--- | :--- | :--- | :--- |
| **Unit & Feature Backend (PHPUnit)** | `php artisan test --no-ansi` | **PASS (137/137 tests, 1.039 assertions)** | Mencakup seluruh test V0, Normalizer (Tahap 14), Persistence V2 (Tahap 15), serta 1 test integrasi end-to-end baru. |
| **Integrasi API & Inertia Server-Side** | `test_end_to_end_v2_planner_page_save_history_detail_and_v0_compatibility` | **PASS** | Menguji `GET /planner/v2` $\rightarrow$ `PUT /profile/comfort` (`avoided_materials: ['wol']`) $\rightarrow$ `POST /planner/v2/recommendations` $\rightarrow$ `POST /outfits/v2` (201 + idempoten 200) $\rightarrow$ `GET /outfits` $\rightarrow$ `GET /outfits/{id}` (dengan `v2_products` + `sections.components`) $\rightarrow$ `GET /planner` (V0). |
| **TypeScript Static Check** | `npm run types:check` (`tsc --noEmit`) | **0 error baru / 1 error lama** | `0` error pada seluruh file Tahap 17 & 17.1; `1` error pre-existing di `recommend.tsx:117` (jalur simpan V0). |
| **Production Build (Vite)** | `npm run build` (`vp build`) | **PASS (`built in 3.05s`)** | Seluruh bundle frontend terkompilasi bersih. |
| **Git Diff Check** | `git diff --check` | **PASS** | Tidak ada trailing whitespace atau conflict marker. |
| **Pengujian Browser Interaktif (E2E UI)** | Klik manual / Playwright di browser nyata | **BELUM DIVERIFIKASI** | Belum dijalankan pada tahap ini; dijadwalkan pada Stage 18. |

---

## 5. Masalah yang Belum Terselesaikan

1. **Error TypeScript pre-existing di `recommend.tsx:117`:** Dipertahankan karena merupakan kode V0 yang berjalan normal di runtime.
2. **Pengujian Browser Interaktif (Playwright / Manual UI):** Belum dieksekusi untuk memverifikasi rendering DOM aktual, interaksi klik tombol, dan CSRF cookie di browser nyata.
3. **UI `preferred_materials` di `comfort-profile/edit.tsx`:** Sengaja tidak diperluas pada Stage 17.1 sesuai aturan untuk tidak memperluas UI preferensi material.

---

## 6. Status Kesiapan Stage 18

**LAYAK MEMASUKI STAGE 18 (Final Integration & Evaluation)** dengan syarat Stage 18 mencakup verifikasi browser interaktif end-to-end (manual atau Playwright) terhadap seluruh alur V2 dan V0 sebelum pembuatan PR ke `main`.

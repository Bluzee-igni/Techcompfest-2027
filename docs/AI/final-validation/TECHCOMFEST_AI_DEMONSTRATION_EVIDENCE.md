# TECHCOMFEST AI Demonstration Evidence

Tanggal: 2026-12-13 · Prinsip: demo hanya menampilkan kapabilitas **aktual** jalur produksi Laravel. Python/LensKit adalah jalur eksperimen offline — disebut sebagai riset, tidak pernah sebagai production engine. Kenyamanan kulit tidak diklaim terbukti klinis (seluruh katalog berstatus `valid_unverified`, formal verification `not_ratified`).

Untuk tiap langkah: yang ditampilkan · komponen pemroses · sumber data · bukti implementasi · keterbatasan.

## 1. Preferensi pengguna
- **Ditampilkan:** form profil kenyamanan (trigger, fit, material dihindari/disukai, warna) di UI planner/pilot.
- **Komponen:** Laravel `V2RecommendationService` + profile persisten; harness fasilitator pilot (`PilotEvaluationController`, `resources/views/pilot-eval-*.blade.php`).
- **Sumber:** input pengguna sesi itu (tanpa PII; kode responden untuk mode evaluasi).
- **Bukti:** test harness Laravel (sesi ini: `PilotEvaluationHarnessTest` bagian dari 30 passed); skema `AiUserProfile` (working tree Laravel).
- **Batas:** profil demo adalah data yang dimasukkan presenter; tidak ada data pengguna nyata di pipeline eksperimen.

## 2. Material profile
- **Ditampilkan:** komposisi material per produk (section → komponen: canonical/base fiber, %, taxonomy status, contact likelihood, modifier) sebagai `evidence[]` terstruktur + alasan Bahasa Indonesia.
- **Komponen:** `V2MaterialMatcher::buildEvidenceItem` (`app/Services/Recommendation/V2/V2MaterialMatcher.php:23-42`).
- **Sumber:** katalog V2 terimpor (`v2_material_sections/components`), dinormalisasi taxonomy terkunci (`config/material_aliases.php`).
- **Bukti:** golden material Laravel; Python taxonomy drift checks live lulus (kecuali F-07).
- **Batas:** provenance section `unverified`; contact adalah estimasi heuristik, bukan uji laboratorium.

## 3. Konteks rekomendasi
- **Ditampilkan:** cuaca skenario (hot_humid/rainy/mild), aktivitas, wilayah — pada demo memakai snapshot cuaca terkunci S1–S3 (`config/recommendation.php:126-157` Laravel) agar deterministik.
- **Komponen:** `V2RecommendationService` weather_tag + layering/trigger rules.
- **Sumber:** snapshot BMKG tertanam di DB pilot terisolasi (`pilot:prepare-db`, tanpa HTTP live) untuk demo; aplikasi umum dari layanan cuaca.
- **Batas:** konteks demo ≠ cuaca live; Python contextual inference adalah library-only dan **tidak** ditampilkan sebagai fitur aplikasi.

## 4. Rekomendasi outfit
- **Ditampilkan:** outfit hasil assembly (slot kategori + harmony), bukan daftar skor mentah.
- **Komponen:** eligibility gate fail-closed → candidate scan → matcher → `OutfitHarmonyEvaluator` (`V2EligibilityGate.php`, `V2RecommendationService.php`, `OutfitHarmonyEvaluator.php`).
- **Sumber:** katalog V2 (29.097 produk dalam dokumentasi; `valid_unverified` 28.746 kandidat).
- **Bukti:** `V2MatchingRankingEvaluationTest` (bagian dari 30 passed sesi ini, 895 assertions).
- **Batas:** ranking produksi = Laravel rule-based deterministik; Python ranker eksperimental tidak dipakai aplikasi — bila ditampilkan, labeli "jalur riset offline".

## 5. Alasan rekomendasi
- **Ditampilkan:** kalimat alasan per outfit ("Bagian … menggunakan 60% cotton …") + warnings/missing-data notices.
- **Komponen:** `V2MaterialMatcher` reasons/warnings; payload V2 `reasons[]` (`V2RecommendationService.php:1001-1133`).
- **Sumber:** hasil evaluasi matcher per section/component (bukan teks karangan).
- **Bukti:** golden G1 aktual Laravel: blend 60% cotton → `material_score=12` + reason (sesi ini, stub read-only); Python reason codes hanya untuk jalur riset.
- **Batas:** `internal_score` tidak diekspos sebagai %; alasan menjelaskan faktor material/contact, bukan klaim dermatologis.

## 6. Verification status
- **Ditampilkan:** notice `valid_unverified` / "belum terverifikasi formal" pada item, plus missing-data notices untuk atribut kosong — **tidak** ada badge "verified".
- **Komponen:** eligibility gate (`V2EligibilityGate.php:26-66`); missing data notices matcher/service.
- **Sumber:** kolom `formal_verification_status=not_ratified` katalog (0 `verified_eligible`).
- **Batas:** ini justru poin kejujuran demo: sistem menolak menyamarkan ketidakpastian; gate fail-closed menahan produk yang tidak eligible.

## 7. Missing data handling
- **Ditampilkan:** notice eksplisit saat contact `unknown`, material tak terurai, atribut null (fit/price) — tanpa mengarang nilai.
- **Komponen:** normalizer fail-closed Laravel (`V2MaterialMatcher.php:47-58` → `unknown`), penalty −2 contact unknown; Python setara konseptual (reason codes) untuk riset.
- **Bukti:** test M01–M05 + kasus null contact di suite Laravel; golden G4 sesi ini menunjukkan Laravel hard-exclude komponen `uncertain_review`.
- **Batas:** perlakuan unknown berbeda antar-engine (laporan parity) — demo memakai semantics Laravel karena itulah yang live.

## 8. Penyimpanan outfit
- **Ditampilkan:** outfit terpilih tersimpan (alur planner V2 `POST /outfits/v2` idempoten) + riwayat singkat bila tersedia di environment demo.
- **Komponen:** persistence Laravel V2; interaksi dicatat `RecommendationInteraction` (event id idempotency).
- **Sumber:** pilihan pengguna sesi demo.
- **Bukti:** suite idempotency/concurrency Laravel (working tree); harness Python `POST /rank` idempoten untuk riset.
- **Batas:** **browser E2E tidak dijalankan pada sesi audit 2026-12-13** (tidak ada server) — sebelum presentasi, presenter memverifikasi alur klik ini sekali di environment demo dan tidak mengklaim lebih dari yang terlihat di layar.

## Klaim yang didukung bukti vs tidak

| Klaim | Status |
|---|---|
| Ranking material rule-based deterministik + penjelasan per faktor | ✅ Teruji (kedua engine, golden aktual) |
| Hard constraint avoided material (dengan pengecualian contact Laravel) | ✅ Teruji (`V2MatchingRankingEvaluationTest`) |
| Fail-closed eligibility; `valid_unverified` tidak menjadi verified | ✅ Teruji (gate + data 0 verified) |
| Sistem terasa lebih relevan bagi pengguna | ❌ Belum teruji manusia (F-01: 0 responden) |
| Meningkatkan kenyamanan kulit / klaim klinis | ❌ Tidak didukung — jangan dinyatakan |
| Python/LensKit adalah engine produksi aplikasi | ❌ Salah — eksperimen offline; production = Laravel |
| Manifest reprodusibilitas eksperimen publik | ✅ F-06 closed (runner stdlib + LensKit bermanifest) |

## Urutan presentasi yang disarankan (±6 menit)

1. Masukkan preferensi (hindari satu material) → 2. Tampilkan material profile satu produk (evidence %) → 3. Ganti konteks cuaca S1→S2, tunjukkan perubahan layering → 4. Hasil outfit + alasan per faktor → 5. Sorot notice `valid_unverified` & missing-data (kejujuran sistem) → 6. Coba material terhindari: outfit menolaknya (perlihatkan hard constraint) → 7. Simpan outfit → 8. Tutup dengan batasan: butuh evaluasi pengguna nyata (10–20 responden, PRD §7) sebelum klaim manfaat.

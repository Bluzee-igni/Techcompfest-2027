# Dokumentasi Tim AI — Skin-Aware Fashion Assistant

**Proyek TECHCOMFEST 2027**

Folder `docs/AI/` berisi dokumentasi teknis jangka panjang untuk sistem AI **Skin-Aware Fashion Assistant** — mencakup spesifikasi kebutuhan, arsitektur data & mesin rekomendasi rule-based (V0 & V2), panduan operasional, serta metodologi dan hasil evaluasi.

> **Batasan Ruang Lingkup:** Dokumentasi ini berfokus pada sistem AI (kurasi & normalisasi katalog, *fail-closed eligibility gate*, mesin rekomendasi *mix-and-match*, personalisasi adaptif, normalisasi teks preferensi, eksperimen offline, dan protokol evaluasi). Dokumentasi umum infrastruktur, autentikasi, dan desain UI di luar modul AI berada di luar cakupan folder ini.
>
> **Keputusan Ruang Lingkup Kategori Hijab (MVP):**
> - Hijab **tidak termasuk kategori rekomendasi aktif dalam MVP**.
> - Alasannya: katalog V0 dan V2 belum memiliki data produk hijab yang memadai; rekomendasi hijab berpotensi membutuhkan atribut tambahan seperti gaya pemakaian, karakteristik rambut, dan bentuk wajah.
> - Aspek kenyamanan hijab memang dapat berhubungan dengan kulit, tetapi pengembangan rekomendasinya membutuhkan domain data tersendiri.
> - Tim **tidak membuat produk sintetis** atau menambahkan kategori hijab hanya untuk memenuhi kelengkapan katalog.
> - Pengembangan hijab dapat dipertimbangkan sebagai perluasan produk setelah tersedia dataset dan atribut yang dapat dipertanggungjawabkan.

---

## Navigasi Dokumentasi

| Dokumen | Fungsi |
|---|---|
| [`../architecture.md`](../architecture.md) | Batas arsitektur pemisahan layanan Laravel ↔ FastAPI (`skinfit-ai`) dan invarian keamanan. |
| [`PRD_AI.md`](PRD_AI.md) | Spesifikasi kebutuhan AI & Recommendation System (`Status: Draft`). |
| [`ARCHITECTURE.md`](ARCHITECTURE.md) | Arsitektur sistem aktual, data pipeline V1/V2 (`src/skinfit_ai/etl/`), Material Schema V2, mesin rekomendasi V2 + AI-1 s.d. AI-4, skema DB, dan kontrak API aktual. |
| [`EVALUATION.md`](EVALUATION.md) | Status pengujian aktual (`PASS`/`FAIL`/`NOT TESTED`/`UNVERIFIED`), benchmark performa, eksperimen offline (`notebooks/`), evaluasi berbasis literatur (L1–L5), protokol evaluasi manusia PRD Section 7, dan hasil audit pra-pilot harness. |

---

## Status Aktual Sistem AI

| Komponen | Prioritas | Status Aktual | Ringkasan |
|---|---|---|---|
| **Data Pipeline V1 & Material Schema V2** (`src/skinfit_ai/etl/`) | Fondasi | **Terimplementasi & Terverifikasi** | `29.097` produk (`27.148` ASOS + `1.949` WFC), `35.102` sections, `52.772` komponen; `28.746` `valid_unverified` (`28.743` kandidat outfit), `351` ditolak gate, `0` `verified_eligible`; `41/41` Python `unittest` PASS. |
| **Recommendation Engine V0 & V2** (`app/Services/Recommendation/`) | P0 | **Terimplementasi & Lulus Uji Teknis** | Rule-based deterministik dalam monolith Laravel (tanpa LLM/ML terlatih). `V2EligibilityGate` *fail-closed*, `V2MaterialMatcher`, `DB::table` chunked scan, persistence idempoten V2 (`POST /outfits/v2`), serta UI `/planner/v2`. |
| **AI-1 s.d. AI-4 (Mix & Match, Adaptif, Atribut Katalog, Normalisasi Teks)** | P0 | **Terimplementasi & Lulus Uji Teknis** | `OutfitHarmonyEvaluator`, `PreferenceAdaptationService` (5 interaksi, clamp `[-3.0, +3.0]`), `CatalogAttributeNormalizer` + `WarmthWeatherCalculator` (12 atribut PRD + `unknown`/`missing_data`), `IndonesianTextPreprocessor` + `PreferenceInterpretationService` (`50/50` kalimat benchmark PASS). |
| **Pilot Human User Evaluation Harness** (`/internal/pilot-eval/*`) | Evaluasi (Internal) | **Terimplementasi — `READY FOR SUPERVISED PILOT`** | Harness Blade terisolasi + `EnforcePilotRespondentLock` (PIN lock/unlock), `pilot:prepare-db`, draft recovery anti-refresh, idempotensi `409`, isolasi adaptif S3 per mode, verifikasi fasilitator `< 18` tahun, pemisahan fase `dry_run`/`pilot`/`main_study`, sanitasi CSV. Lulus `7/7` PHPUnit (`700+` assertions). **Bukan fitur produksi** (`PILOT_EVAL_ENABLED=false` default); uji browser interaktif nyata belum dijalankan. Detail di [`EVALUATION.md`](EVALUATION.md#52-pilot-evaluation-harness-dan-hasil-audit-pra-pilot). |
| **Evaluasi Pengguna PRD Section 7 & Anotasi Manusia** | P0 (Validasi) | **Belum Dijalankan (`UNVERIFIED`)** | `0` responden manusia nyata dan `0/169` anotasi relevansi manusia terisi (`Precision@3`/`NDCG@3` = `N/A`). Seluruh uji harness sejauh ini adalah `DRY_RUN` sintetis. |
| **Eksperimen Offline (`notebooks/experiments/`)** | Riset | **Selesai (Eksperimen Offline)** | Perbandingan *Rule-Based*, *Content-Based*, *SemanticLSA*, dan *Hybrid 70:30* pada `12` skenario. *Hybrid 70:30* adalah eksperimen riset offline, **bukan** arsitektur produksi. |
| **Clothing Image Recognition** | P1 | **Belum Diimplementasikan** | Eksperimen perbandingan *browser inference* vs *Python service* vs *vision API* (bukan dependensi MVP). |
| **Estimasi Skin Tone & Deteksi Bentuk Wajah** | P2 | **Di Luar MVP** | Tidak diimplementasikan pada tahap MVP. |

---

## Cara Menjalankan Sistem AI & Pengujian

### 1. Data Pipeline Python (`src/skinfit_ai/etl/`, Python 3 Standard Library)

```bash
# 1. Klasifikasi ulang ASOS (bila input extracted_details.json diperbarui)
python3 src/skinfit_ai/etl/sources/asos/classify_products.py

# 2. Normalisasi V1 (ASOS & WFC) dan integrasi katalog terpadu (29.097 record)
python3 src/skinfit_ai/etl/normalize.py --dataset all
python3 src/skinfit_ai/etl/integrate.py
python3 src/skinfit_ai/etl/validate.py --dataset all

# 3. Bangun dan validasi dataset Material Schema V2 (result_unified_data_v2.json)
python3 src/skinfit_ai/etl/material_v2_parser.py
python3 src/skinfit_ai/etl/validate_schema_v2.py --validate-file storage/app/datasets/unified/processed/result_unified_data_v2.json

# 4. Jalankan seluruh uji unit & regresi pipeline (41 test)
python3 -m unittest discover -s tests/etl -p "test_*.py" -v
```

### 2. Impor Katalog V2 & Pengujian Aplikasi Laravel

```bash
# Impor katalog V2 ke database Laravel (gunakan --limit=500 untuk subset cepat, 0 untuk seluruh 29.097 produk)
php artisan catalog:import-v2 --limit=0

# Jalankan seluruh pengujian otomatis Laravel (170 test)
php artisan test --no-ansi

# Cek TypeScript dan production build frontend
npm run types:check
npm run build
```

### 3. Lingkungan Pilot Evaluation Harness Terisolasi *(Evaluasi Internal Terpandu — Bukan Fitur Produksi)*

```bash
# 1. Siapkan SQLite terisolasi di luar direktori database/ (wajib --confirm-path identik)
php artisan pilot:prepare-db \
  --db=/var/tmp/pilot_eval_session.sqlite \
  --confirm-path=/var/tmp/pilot_eval_session.sqlite \
  --limit=500 \
  --email=pilot@eval.local

# 2. Jalankan server pilot terisolasi (DB utama & UI produksi tidak tersentuh; fase output terpisah di pilot/)
DB_CONNECTION=sqlite \
DB_DATABASE=/var/tmp/pilot_eval_session.sqlite \
PILOT_EVAL_ENABLED=true \
PILOT_EVAL_STUDY_PHASE=pilot \
PILOT_EVAL_FACILITATOR_EMAILS=pilot@eval.local \
php artisan serve --host=127.0.0.1 --port=8099
```

---

## Keterbatasan Utama & Risiko Aktif

1. **Verifikasi Material (`0` `verified_eligible`):** Seluruh `28.746` produk aktif V2 berstatus `valid_unverified` (`formal_verification = not_ratified`), bukan hasil uji laboratorium/dermatologi.
2. **Atribut Fisik & Asimetri Sumber:** Tidak tersedia data `GSM`, tenunan, atau uji sensitivitas kulit pada katalog e-commerce. `fit_type`, `pattern`, `style_tags`, `seasons`, dan `price_currency` bernilai `null`/kosong pada ASOS (`93,3%` katalog), sedangkan `brand` kosong pada WFC (`6,7%`).
3. **Cakupan Kategori:** `hijab = 0` (di luar MVP) dan `shoes = 3` eligible (tidak dirakit sebagai slot outfit wajib).
4. **Latensi Katalog Penuh di SQLite:** Pada `29.097` produk di SQLite, p95 turun dari `11,45 s` menjadi `0,78–1,17 s` (masih `> 200 ms`; MySQL 8.4 penuh belum di-benchmark). Pada `1.000` produk, p95 `39–66 ms`.
5. **Validasi Pengguna & Batas Kesiapan Pilot:** Belum ada data responden manusia nyata (`0` peserta) maupun anotasi manusia (`0/169`); seluruh blocker F1–F8 telah ditutup dan diverifikasi lewat uji terisolasi (**`READY FOR SUPERVISED PILOT`**), namun uji browser interaktif nyata (`bfcache`/multi-tab) dan verifikasi fisik formulir izin `< 18` di lapangan tetap menjadi prasyarat operasional sebelum pengumpulan data penuh ([`EVALUATION.md`](EVALUATION.md#52-pilot-evaluation-harness-dan-hasil-audit-pra-pilot)).

---

## Track Verifikasi Cross-Repo & Stage 4.x (`skinfit-ai`)

# SkinFit AI — Documentation Index (AI-verification track)

Index dokumen verifikasi Stage 4.x di repository Python. Dokumen stage utama ada di `docs/stage-2/`, `docs/stage-3/`, `docs/stage-4/`, dan `docs/api-audit/`; folder ini khusus laporan verifikasi/hardening.

| Dokumen | Isi | Status |
|---|---|---|
| `stage-4.1/STAGE_4_1_CRITICAL_VERIFICATION_REPORT.md` | Audit kritis + hardening idempotency/agregasi; bug terkonfirmasi diperbaiki | COMPLETE (sesi itu) |
| `stage-4.2/STAGE_4_2_FULL_PASS_VERIFICATION_REPORT.md` | Verifikasi penuh: migrasi MySQL, konkurensi awal, suite penuh kedua repo | COMPLETE WITH LIMITATIONS |
| `stage-4.2/STAGE_4_2_1_FINAL_ACCEPTANCE_REPORT.md` | Penutupan gap penerimaan terakhir Stage 4.2 | COMPLETE WITH LIMITATIONS |
| `stage-4.2/STAGE_4_2_2_RETRY_POLICY_HARDENING_REPORT.md` | Klasifikasi retry SQLSTATE/vendor; deadlock-retry terbukti | PASS |
| `stage-4/FINAL_STAGE_4_CLOSURE_REPORT.md` | Rekap akhir Stage 4 + bukti lock-wait terinstrumentasi | COMPLETE WITH LIMITATIONS |
| `stage-5-8/INTERACTION_DATA_LINEAGE_AUDIT.md` | Audit lineage sumber interaksi + klasifikasi provenance | SELESAI (read-only) |
| `stage-5-8/PRIVACY_POLICY_DECISIONS.md` | Keputusan privasi P-1..P-7 | SEBAGIAN DECIDED / OPEN |
| `stage-5-8/EVIDENCE_EXPORT_CONTRACT.md` | Kontrak ekspor evidence v1 | SELESAI (desain) |
| `stage-5-8/PRIVACY_SAFE_EXPORT_READINESS_REPORT.md` | Readiness ekspor nyata + gate checklist | READY FOR SYNTHETIC EXPORT TESTING; real export BLOCKED |
| `stage-5-8/CONTRACT_HARDENING_REPORT.md` | Hardening kontrak evidence-export-1: pairing metadata, pseudonim event per-pengguna, paritas Laravel↔Python | CONTRACT HARDENING COMPLETED |

Status keputusan yang masih terbuka (pemilik proyek): B-1 bucket adaptif HTTP, B-2 section/contact di kontrak, B-3 ambang final, B-4 feedback→adaptif, B-5 metadata sesi/exposure, B-6 tipe unlike, O-7 urutan tier fusion — dirinci di dokumen penutup §14.

| `stage-5-9/RECOMMENDATION_EVALUATION_PROTOCOL.md` | Protokol evaluasi recommender + adoption gates | SELESAI (desain) |
| `stage-5-9/EVALUATION_READINESS_MATRIX.md` | Matriks kesiapan data/evaluasi per dimensi | SELESAI (audit) |
| `stage-5-9/STAGE_5_9_1_FINALIZATION_REPORT.md` | Finalisasi konsistensi Stage 5.9: definisi completeness, terminologi verifikasi, batas klaim constraint, definisi baseline | DOCUMENTATION FINALIZED WITH LIMITATIONS |
| `stage-6/STAGE_6_SYSTEM_VALIDATION_REPORT.md` | Validasi sistem menyeluruh: inventaris, matriks paritas Laravel↔Python, benchmark lokal, kesiapan Stage 7–11 | STAGE 6 COMPLETED WITH LIMITATIONS |
| `stage-7/STAGE_7_RECOMMENDATION_ENGINE_REPORT.md` | Peningkatan recommendation engine eksperimental: contact-aware, composition-aware, contextual inferred (library-only), scoring berkontribusi + reason codes | STAGE 7 COMPLETED WITH LIMITATIONS |
| `stage-8/STAGE_8_RECOMMENDER_EXPERIMENTATION_REPORT.md` | Audit kesiapan RecBole & LensKit: format, kontrak, dependensi (metadata PyPI), ketersediaan data interaksi nyata & ground truth, kompatibilitas protokol/manifest | STAGE 8 COMPLETED AS AUDIT — BOTH NOT READY |
| `stage-8/PUBLIC_DATASET_PREPARATION.md` | Persiapan benchmark publik Amazon Fashion 2018 (McAuley Lab): sumber, ketentuan riset, statistik terukur, schema mapping `public-benchmark-1`, sizing subset RAM 12 GB, desain eksperimen | PREPARED — layak unduh riset; tanpa training/instalasi |
| `stage-8/STAGE_8_PUBLIC_BENCHMARK_STAGING_REPORT.md` | Staging deterministik Amazon Fashion (`public-benchmark-1`), temporal split, baseline popularity/item-kNN tanpa dependency baru, validasi profil sintetis, bukti resolver LensKit vs RecBole/cp312 | STAGING COMPLETED — frameworks NOT installed |
| `stage-8/STAGE_8_ADVANCED_RECOMMENDER_EXPERIMENTATION_REPORT.md` | LensKit terisolasi dijalankan (popularity/item-kNN/user-kNN/bias) dengan manifest immutable per run, robustness threshold/coverage/drift, audit komprehensif 15–20 bagian | COMPLETED WITH LIMITATIONS |
| `lightweight-ecosystem/LIGHTWEIGHT_AI_IMPLEMENTATION_REPORT.md` | Ekosistem AI ringan: baseline, arsitektur, audit dependensi, hardening pipeline material/fitur/engine/inference/kontekstual/API, benchmark aktual, kesiapan rilis | READY WITH LIMITATIONS |
| `lightweight-ecosystem/FINAL_COMPREHENSIVE_AUDIT.md` | Audit final menyeluruh (produk, data, ranking, preferensi, API, performa, validitas ilmiah, arsitektur, kesiapan kompetisi) + klasifikasi temuan | READY WITH LIMITATIONS |
| `final-validation/FINAL_PRODUCT_AI_VALIDATION_REPORT.md` | Validasi produk AI final: audit A–G pasca-gap-closure, F-06 CLOSED, status akhir & pengujian aktual | READY WITH LIMITATIONS |
| `final-validation/PYTHON_LARAVEL_PARITY_REPORT.md` | Paritas Python vs Laravel berbasis golden scenarios yang dijalankan di kedua engine (G1–G5) | SELESAI (investigasi) |
| `final-validation/B2_CONTACT_LIKELIHOOD_DECISION.md` | Keputusan B-2 contact likelihood: validasi sumber aktual (dataset terhitung), review struktur A vs B, null semantics, rekomendasi beralasan | APPROVED + IMPLEMENTED (eksperimental) |
| `final-validation/B2_OWNER_APPROVAL.md` | Keputusan pemilik B-2: struktur A, null-A, heuristik hanya eksperimental, production tidak berubah | APPROVED (2026-12-13) |
| `final-validation/B2_IMPLEMENTATION_REPORT.md` | Implementasi B-2 A+null-A: broadcast serializer, 15 golden scenarios, limitations, status berjenjang (bukan PRODUCTION) | IMPLEMENTED + TESTED + INTEGRATED (eksperimental) |
| `final-validation/HUMAN_EVALUATION_PROTOCOL.md` | Protokol evaluasi manusia PRD §7: desain, skenario S1–S3, Q1–Q6, skema data, rencana analisis, gap instrumen | INSTRUMEN SIAP — belum dijalankan (F-01 OPEN) |
| `final-validation/TECHCOMFEST_AI_DEMONSTRATION_EVIDENCE.md` | Bukti demo kompetisi 8 langkah berbasis kapabilitas aktual + tabel klaim yang didukung/tidak | READY WITH LIMITATIONS |
| `post-b2-validation/POST_B2_VALIDATION_REPORT.md` | Validasi pasca-B-2: B-2 terkonfirmasi, full PHPUnit Laravel hijau, NV-02 tertutup terisolasi, F-07/F-01 tetap OPEN, browser parsial | READY WITH LIMITATIONS |

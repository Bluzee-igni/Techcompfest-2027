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
| [`ARCHITECTURE.md`](ARCHITECTURE.md) | Arsitektur sistem aktual, data pipeline V1/V2 (`data-pipeline/`), Material Schema V2, mesin rekomendasi V2 + AI-1 s.d. AI-4, skema DB, dan kontrak API aktual. |
| [`EVALUATION.md`](EVALUATION.md) | Status pengujian aktual (`PASS`/`FAIL`/`NOT TESTED`/`UNVERIFIED`), benchmark performa, eksperimen offline (`notebooks/`), evaluasi berbasis literatur (L1–L5), protokol evaluasi manusia PRD Section 7, dan hasil audit pra-pilot harness. |

---

## Status Aktual Sistem AI

| Komponen | Prioritas | Status Aktual | Ringkasan |
|---|---|---|---|
| **Data Pipeline V1 & Material Schema V2** (`data-pipeline/`) | Fondasi | **Terimplementasi & Terverifikasi** | `29.097` produk (`27.148` ASOS + `1.949` WFC), `35.102` sections, `52.772` komponen; `28.746` `valid_unverified` (`28.743` kandidat outfit), `351` ditolak gate, `0` `verified_eligible`; `41/41` Python `unittest` PASS. |
| **Recommendation Engine V0 & V2** (`app/Services/Recommendation/`) | P0 | **Terimplementasi & Lulus Uji Teknis** | Rule-based deterministik dalam monolith Laravel (tanpa LLM/ML terlatih). `V2EligibilityGate` *fail-closed*, `V2MaterialMatcher`, `DB::table` chunked scan, persistence idempoten V2 (`POST /outfits/v2`), serta UI `/planner/v2`. |
| **AI-1 s.d. AI-4 (Mix & Match, Adaptif, Atribut Katalog, Normalisasi Teks)** | P0 | **Terimplementasi & Lulus Uji Teknis** | `OutfitHarmonyEvaluator`, `PreferenceAdaptationService` (5 interaksi, clamp `[-3.0, +3.0]`), `CatalogAttributeNormalizer` + `WarmthWeatherCalculator` (12 atribut PRD + `unknown`/`missing_data`), `IndonesianTextPreprocessor` + `PreferenceInterpretationService` (`50/50` kalimat benchmark PASS). |
| **Pilot Human User Evaluation Harness** (`/internal/pilot-eval/*`) | Evaluasi (Internal) | **Terimplementasi — `READY FOR SUPERVISED PILOT`** | Harness Blade terisolasi + `EnforcePilotRespondentLock` (PIN lock/unlock), `pilot:prepare-db`, draft recovery anti-refresh, idempotensi `409`, isolasi adaptif S3 per mode, verifikasi fasilitator `< 18` tahun, pemisahan fase `dry_run`/`pilot`/`main_study`, sanitasi CSV. Lulus `7/7` PHPUnit (`700+` assertions). **Bukan fitur produksi** (`PILOT_EVAL_ENABLED=false` default); uji browser interaktif nyata belum dijalankan. Detail di [`EVALUATION.md`](EVALUATION.md#52-pilot-evaluation-harness-dan-hasil-audit-pra-pilot). |
| **Evaluasi Pengguna PRD Section 7 & Anotasi Manusia** | P0 (Validasi) | **Belum Dijalankan (`UNVERIFIED`)** | `0` responden manusia nyata dan `0/169` anotasi relevansi manusia terisi (`Precision@3`/`NDCG@3` = `N/A`). Seluruh uji harness sejauh ini adalah `DRY_RUN` sintetis. |
| **Eksperimen Offline (`notebooks/01–03`)** | Riset | **Selesai (Eksperimen Offline)** | Perbandingan *Rule-Based*, *Content-Based*, *SemanticLSA*, dan *Hybrid 70:30* pada `12` skenario. *Hybrid 70:30* adalah eksperimen riset offline, **bukan** arsitektur produksi. |
| **Clothing Image Recognition** | P1 | **Belum Diimplementasikan** | Eksperimen perbandingan *browser inference* vs *Python service* vs *vision API* (bukan dependensi MVP). |
| **Estimasi Skin Tone & Deteksi Bentuk Wajah** | P2 | **Di Luar MVP** | Tidak diimplementasikan pada tahap MVP. |

---

## Cara Menjalankan Sistem AI & Pengujian

### 1. Data Pipeline Python (`data-pipeline/`, Python 3 Standard Library)

```bash
# 1. Klasifikasi ulang ASOS (bila input extracted_details.json diperbarui)
python3 data-pipeline/pipelines/asos/classify_products.py

# 2. Normalisasi V1 (ASOS & WFC) dan integrasi katalog terpadu (29.097 record)
python3 data-pipeline/normalize.py --dataset all
python3 data-pipeline/integrate.py
python3 data-pipeline/validate.py --dataset all

# 3. Bangun dan validasi dataset Material Schema V2 (result_unified_data_v2.json)
python3 data-pipeline/material_v2_parser.py
python3 data-pipeline/validate_schema_v2.py --validate-file storage/app/datasets/unified/processed/result_unified_data_v2.json

# 4. Jalankan seluruh uji unit & regresi pipeline (41 test)
python3 -m unittest discover -s data-pipeline -p "test_*.py" -v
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

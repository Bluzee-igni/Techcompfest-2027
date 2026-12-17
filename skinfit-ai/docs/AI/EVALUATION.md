# Evaluasi, Pengujian, & Riset AI — Skin-Aware Fashion Assistant

Dokumen ini merangkum status pengujian aktual sistem AI, benchmark performa, eksperimen riset offline (`notebooks/`), kerangka evaluasi berbasis literatur, protokol evaluasi pengguna PRD Section 7, serta hasil audit pra-pilot harness evaluasi.

> **Standar Pelaporan Jujur:** Setiap hasil dipisahkan tegas ke dalam status **`PASS`**, **`FAIL`**, **`NOT TESTED`**, atau **`UNVERIFIED`**. Data sintetis **`DRY_RUN`** tidak pernah diperlakukan atau diklaim sebagai data responden manusia nyata.

---

## 1. Matriks Status Validasi Aktual

| Area Pengujian / Evaluasi | Status | Bukti & Konteks Aktual |
|---|:---:|---|
| **PHPUnit Full Suite (V0 + V2 + P0 + Pilot Harness)** | **PASS** | `php artisan test --no-ansi`: **`170/170` tests PASS (`2.047` assertions)** — mencakup `V2EligibilityEvaluationTest`, `V2MatchingRankingEvaluationTest`, `V2CatalogImporterTest`, `V2OutfitPersistenceTest`, `MaterialTextNormalizerTest`, `PreferenceTextNormalizerTest`, `PreferenceAdaptationServiceTest`, `V2P0IntegrationTest`, `P0FullJourneyApiValidationTest` (`59` assertions), dan `PilotEvaluationHarnessTest` (`7/7`, mencakup verifikasi F1–F8). |
| **Python Data Pipeline Suite (`tests/etl/`)** | **PASS** | `python3 -m unittest discover -s tests/etl -p "test_*.py"`: **`41/41` tests PASS**. Validasi penuh `result_unified_data_v2.json`: **`29.097/29.097` PASS** (`0` error). |
| **AI-4 Benchmark Normalisasi Teks (50 Kalimat)** | **PASS** | [`tests/Fixtures/preference_normalization_50.json`](../../../Techcompfest-2027/tests/Fixtures/preference_normalization_50.json) (`10×` run = `500` panggilan): **`50/50` PASS** (formal `8/8`, informal `9/9`, singkatan `8/8`, typo `8/8`, sehari-hari `8/8`, Jawa `9/9`; exact match kalimat jelas `45/45`, konfirmasi kasus ambigu `5/5`, *intent inversion* `0%`; `p50 = 0,077 ms`, `p95 = 0,109 ms`). |
| **Static Type Check & Frontend Build** | **PASS** | `npm run types:check` (`tsc --noEmit`): **`0` error**; `npm run build` (`vp build`): **PASS**. |
| **Invarian Rekomendasi Katalog Penuh (`29.097` Produk)** | **PASS** *(Invarian)* | Pada `3` skenario × `3` mode di SQLite terisolasi: `0` eligibility violation, `0` hard-filter violation, determinisme `18/18` (`100%`), harmoni warna/pola `18/18` (`100%`), diferensiasi profil `3/3`, diferensiasi bobot adaptif `1/3` (preferensi eksplisit menang sesuai PRD AI-2). |
| **Benchmark Performa (`1.000` Produk V2 Nyata, SQLite)** | **PASS** | Pasca-optimasi `DB::table` range-chunk: Baseline `p95 = 39,23 ms`, Complete tanpa adaptif `p95 = 38,93 ms`, Complete dengan adaptif `p95 = 65,69 ms` (seluruhnya `< 200 ms`). |
| **Benchmark Performa (`29.097` Produk V2 Nyata, SQLite)** | **PASS** *(Teroptimasi)* / **Keterbatasan `> 200 ms`** | Turun **4,5×–9,8×** pasca-optimasi (`11,45 s → 1,17 s` p95 dengan adaptif; `7,61 s → 0,85 s` p95 tanpa adaptif), namun masih `> 200 ms` di SQLite (`656–675 ms` berada di query SQL SQLite). |
| **Browser E2E V0 & V2 Inti (Historis Pra-P0, `2026-11-27`)** | **PASS** *(Historis)* / **NOT TESTED** *(Pasca-P0)* | Uji Chrome CDP (`Chrome/153.0.8010.47`, server terisolasi) lulus `7/7` alur (`login`, `/profile/comfort`, `/planner/v2`, `POST /outfits/v2` + idempotensi, `/planner` V0, `/outfits`, `/outfits/{id}` + refresh; `0` console/HTTP error) pada tahap integrasi V2. Belum dijalankan ulang pasca-perubahan P0. |
| **Isolasi DB & Produksi Pilot Harness (`pilot:prepare-db`)** | **PASS** | `PILOT_EVAL_ENABLED=false` default (`404`); `pilot:prepare-db` menolak `database/database.sqlite` & *path traversal*, dan berhasil menyiapkan SQLite terisolasi `/var/tmp` berisi `500` produk V2 nyata, `27` wilayah, `3` `WeatherSnapshot` deterministik (`0` panggilan HTTP BMKG). |
| **Audit Pra-Pilot Harness Evaluasi Browser (F1–F8)** | **PASS** *(Kontrol Server & Uji Terisolasi)* / **NOT TESTED** *(Browser Interaktif Nyata)* | Seluruh 8 temuan (F1–F8) telah diperbaiki dan diverifikasi pada `PilotEvaluationHarnessTest` (`7/7` PASS): PIN lock/unlock (`EnforcePilotRespondentLock`, `403` + `Cache-Control: no-store`), recovery draft anti-refresh & idempotensi `409`, isolasi adaptif S1/S2 & per-mode S3, verifikasi fasilitator `< 18` tahun, timer/counter/same-category replacement, bahasa responden & teks Q1–Q6 verbatim, pemisahan fase `dry_run`/`pilot`/`main_study`, dan sanitasi formula CSV. Status: **`READY FOR SUPERVISED PILOT`** (bukan *full data collection*). Lihat Bagian 5.2. |
| **Benchmark Produksi pada MySQL 8.4 Penuh (`29.097` Produk)** | **NOT TESTED** | Layanan `mysql` aktif namun akses kredensial lokal belum dikonfigurasi (`.env` menggunakan `sqlite`). |
| **Browser Interaktif Nyata pada Pilot Harness (`bfcache`, Multi-Tab)** | **NOT TESTED** | Belum diuji melalui browser interaktif nyata (Chrome/Playwright). |
| **Evaluasi Pengguna PRD Section 7 (`10–20` Responden)** | **UNVERIFIED** | **`0` responden manusia nyata** disurvei; seluruh bukti harness berasal dari `DRY_RUN` sintetis. |
| **Anotasi Relevansi Manusia (`169` Item) & `Precision@3`/`NDCG@3`** | **UNVERIFIED** | **`0 / 169`** baris terisi pada `annotator_A.csv` & `annotator_B.csv`; `Precision@3` dan `NDCG@3` berstatus **`N/A`**. |
| **Verifikasi Laboratorium / Dermatologi Material** | **UNVERIFIED** | `0 / 29.097` produk berstatus `verified_eligible` (`100%` `not_ratified`). |

---

## 2. Benchmark Performa Runtime (Sebelum vs. Sesudah Optimasi)

Diukur pada SQLite terisolasi (`/var/tmp`, puncak RAM `46 → 34 MB`) setelah mengganti hidrasi penuh Eloquent (`~116k` model) di [`V2RecommendationService.php`](../../../Techcompfest-2027/app/Services/Recommendation/V2/V2RecommendationService.php) dengan `DB::table()` range-chunk (`whereBetween`) dan hidrasi khusus pemenang pool (`<= 60` item):

| Skala & Mode | Sebelum (`p50` / `p95`) | Sesudah (`p50` / `p95`) | Rincian Sesudah (SQL / PHP / Queries) |
|---|---:|---:|---|
| **`1.000` Produk V2 — Baseline** | `147,83 ms` / `148,26 ms` | **`36,97 ms` / `39,23 ms`** (`-75%`) | — |
| **`1.000` Produk V2 — Complete (Tanpa Adaptif)** | `150,51 ms` / `152,06 ms` | **`36,52 ms` / `38,93 ms`** (`-76%`) | — |
| **`1.000` Produk V2 — Complete (Dengan Adaptif)** | `220,91 ms` / `230,58 ms` | **`62,50 ms` / `65,69 ms`** (`-72%`) | — |
| **`29.097` Produk V2 — Baseline** | `4.204,5 ms` / `5.037,7 ms` | **`771,6 ms` / `781,0 ms`** (`-82%`) | `656,1 ms` SQL / `113,8 ms` PHP / `93` queries |
| **`29.097` Produk V2 — Complete (Tanpa Adaptif)** | `4.674,8 ms` / `7.614,7 ms` | **`799,2 ms` / `845,7 ms`** (`-83%`) | `671,3 ms` SQL / `143,1 ms` PHP / `94` queries |
| **`29.097` Produk V2 — Complete (Dengan Adaptif)** | `5.021,0 ms` / `11.449,6 ms` | **`1.127,6 ms` / `1.169,4 ms`** (`-78%` p50, `-90%` p95) | `674,8 ms` SQL / `454,8 ms` PHP / `94` queries |

*Cakupan atribut `unknown` pada `54` slot produk rekomendasi katalog penuh:* `color`, `texture`, `weight_class`, `breathability`, `warmth`, `weather_suitability` = `100%` (katalog e-commerce tanpa data fisik); `fit_type` & `pattern` = `55,6%`; `formality` = `31,5%`.

---

## 3. Riset & Eksperimen Offline (`notebooks/`)

> **Penting:** Eksperimen pada `notebooks/experiments/01–03` bersifat **riset offline**. Pendekatan *Hybrid 70:30* (`ContentBased` + `TF-IDF/TruncatedSVD`) **tidak di-deploy ke produksi** (produksi menggunakan rule-based deterministik Laravel sesuai PRD P0).

- **`notebooks/experiments/01_fashion_data_analysis.ipynb`** *(artefak riset offline lokal)*: EDA katalog V2 (`29.097` record, `35.102` sections, `28.743` kandidat outfit) dan audit asimetri ASOS (`93,3%`) vs WFC (`6,7%`).
- **`notebooks/experiments/02_recommendation_experiments.ipynb` & `notebooks/experiments/03_recommendation_validation.ipynb`** *(artefak riset offline lokal)*:
  - Mengaudit dan **mendiskualifikasi rubrik otomatis `0–3`** di NB02 karena dihitung oleh kode eksperimen sendiri (bukan evaluasi independen).
  - Menguji `12` skenario (`S1–S12`), sensitivitas bobot (`W0–W5`: Spearman $\rho = 0,944\text{–}0,998$), ablasi diversifikasi (`CB_NoDiv` keunikan `54,2%` $\rightarrow$ `CB_Div_Strong` `76,1%`), dan reranking semantik (`alpha_sem = 0,1–0,3` menurunkan ketergantungan *tie-break* alfabetis dari `83,3%` menjadi `0,0%` dengan `0` soft misses).

### Perbandingan Empat Pendekatan Offline (`notebooks/results/hybrid_final_evaluation.csv`, 12 Skenario)

| Metode | Elig / Hard Viol | Soft Miss (Color+Price+Ctx) | Unique (`Cov %`) | Intra-Scenario Uniqueness | Tie-Break Alfabetis | Avg Latency + Cold Index | `Precision@3` / `NDCG@3` |
|---|---:|---:|---:|---:|---:|---:|---|
| `1_RuleBaseline` | `0 / 0` | `0 + 0 + 0` | `43` (`0,15%`) | `64,8%` | `100,0%` | `61,1 ms` + `0,00 s` | **N/A (`UNVERIFIED`)** |
| `2_ContentBased` | `0 / 0` | `0 + 0 + 0` | `54` (`0,19%`) | `87,6%` | `83,3%` | `63,1 ms` + `0,00 s` | **N/A (`UNVERIFIED`)** |
| `3_SemanticLSA` | `0 / 0` | **`4 + 2 + 0`** | `52` (`0,18%`) | `85,6%` | `0,0%` | `63,3 ms` + `6,14 s` | **N/A (`UNVERIFIED`)** |
| `4_Hybrid_70_30` | `0 / 0` | `0 + 0 + 0` | `53` (`0,18%`) | `88,0%` | `0,0%` | `65,7 ms` + `6,14 s` | **N/A (`UNVERIFIED`)** |

### Paket Anotasi Relevansi Manusia Terbutakan (`UNVERIFIED` — `0 / 169` Terisi)

Untuk mengevaluasi `Precision@3` dan `NDCG@3` secara independen tanpa bias metode/urutan, disiapkan lembar terbutakan (`seed=42`, menyembunyikan metode & posisi ranking, memisahkan `hard_constraint_pass` dari `relevance_score` `0–3`):
- Lembar Penilai A & B identik (`169` pasangan unik, *artefak riset offline lokal*): `notebooks/results/human_relevance_annotation_annotator_A.csv`, `notebooks/results/human_relevance_annotation_annotator_B.csv`, dan master terbutakan `notebooks/results/human_relevance_annotation_blinded.csv`.
- Panduan penilai: `notebooks/results/ANNOTATION_GUIDE_FOR_ANNOTATORS.txt`.
- Skrip evaluasi (siap pakai, belum dijalankan): `src/skinfit_ai/evaluation/human_annotations.py` — menghitung Weighted Cohen's $\kappa$, antrean adjudikasi selisih $\ge 2$, dan `Precision@3`/`NDCG@3` (penyebut tetap `k = 3`, pembulatan `ROUND_HALF_UP`).

---

## 4. Literature-Grounded Evaluation (5 Sumber Terverifikasi)

Digunakan sebagai kerangka interpretasi awal sambil menunggu evaluasi manusia (**bukan** pengganti *ground truth* produk maupun bukti klinis):

| Kode | Sumber | Sampel & Metode | Implikasi Utama pada Dimensi Evaluasi | Keterbatasan Utama |
|---|---|---|---|---|
| **L1** | Kyriacou, Forrester-Jones, & Triantafyllopoulou (2021/2023), *J. Autism Dev. Disord.* | $N = 10$ dewasa autisme (Inggris), wawancara + uji sentuh 7 kain | Keketatan & tekstur kasar (`wool`/`polyester`/`spandex`) sering memicu ketidaknyamanan; preferensi sangat heterogen per individu. | Sampel sangat kecil ($N=10$), 1 universitas, bukan populasi umum/dermatologi. |
| **L2** | Love & Nedorost (2009), *Dermatitis* | $N = 30$ (AD/eczema & kontrol), uji silang tersamar `lyocell` vs `cotton` | Preferensi kelembutan & kontrol suhu lebih tinggi pada `lyocell` vs `cotton`, tetapi perbaikan klinis gatal/`TEWL` **tidak signifikan secara statistik**. | Sampel kecil ($N=30$), durasi 1 minggu/kain, abstrak terverifikasi via PubMed/Ovid. |
| **L3** | Jacobsen & Hur (2026), *Int. J. Fashion Des. Technol. Educ.* | Studi 1 ($N=5$), Studi 2 ($N=155$ perempuan), *mixed-methods* | Hierarki evaluasi sensori menempatkan modalitas visual (warna/gaya) di puncak sebelum sentuhan — menjelaskan risiko `soft_color_miss` pada `SemanticLSA`. | Studi 2 100% perempuan, survei online tanpa sentuhan fisik, abstrak terverifikasi. |
| **L4** | Nolan & Levine (1959), *USDA MRR No. 338* | $N = 2.133$ ibu rumah tangga (AS), survei + uji sentuh buta tenunan seragam | `wool` paling tidak disukai di kulit (`41%`), `rayon` dipilih paling lembut (`51%`) saat tenunan seragam; `85%` mengutamakan gaya, biaya tetap relevan. Membuktikan **konstruksi tenunan** amat menentukan di luar nama serat. | Data historis 1955–1959, demografi terbatas 1 kota AS. |
| **L5** | Noh, Yeo, Kim, & Han (2023), *CHI 2023 EA (MOS)* | $N = 166$ (100 *High FC*, 66 *Low FC*), eksperimen dasbor | Pakar (*High FC*) lebih memilih kemiripan ketat (`71%`), non-pakar (*Low FC*) cenderung menghargai variasi (`52%`) — mendukung diversifikasi ringan pada *Browse Mode*. | Sampel festival desain tanpa konteks kulit sensitif/serat. |

**Pemisahan Tegas Hasil:** (1) *Terukur internal*: `0` pelanggaran gate/hard filter pada seluruh 4 metode; `Hybrid_70_30` `0` soft miss & `0%` tie-break alfabetis. (2) *Diinformasikan literatur*: pentingnya menjaga `0` color miss (L3/L4) dan menahan klaim kenyamanan klinis tanpa data tenunan/GSM (L2/L4). (3) *Belum terbukti*: persepsi pengguna nyata Indonesia, kenyamanan fisik SKU V2, dan `Precision@3`/`NDCG@3`.

### Referensi Literatur & Inspirasi Teknis

1. Kyriacou, C., Forrester-Jones, R., & Triantafyllopoulou, P. (2021/2023). *Clothes, Sensory Experiences and Autism: Is Wearing the Right Fabric Important?* J. Autism Dev. Disord., 53(4), 1495–1508. DOI: `10.1007/s10803-021-05140-3` — https://pmc.ncbi.nlm.nih.gov/articles/PMC10066095/
2. Love, E. W., & Nedorost, S. T. (2009). *Fabric Preferences of Atopic Dermatitis Patients.* Dermatitis, 20(1), 29–33. DOI: `10.2310/6620.2008.08027` — https://journals.sagepub.com/doi/full/10.2310/6620.2008.08027
3. Jacobsen, C., & Hur, Y.-J. (2026). *The prioritisation of vision and touch during clothing purchase decisions.* Int. J. Fashion Des. Technol. Educ. DOI: `10.1080/17543266.2026.2729474` — https://www.tandfonline.com/doi/full/10.1080/17543266.2026.2729474
4. Nolan, F. L., & Levine, D. B. (1959). *Consumers' Concepts of Fabric.* USDA Marketing Research Report No. 338 — https://ageconsearch.umn.edu/record/311164/files/mrr338.pdf
5. Noh, T., Yeo, H., Kim, M., & Han, K. (2023). *A Study on User Perception and Experience Differences in Recommendation Results by Domain Expertise.* CHI 2023 Extended Abstracts — https://yestaehyung.github.io/lbw-mos/
6. Inspirasi arsitektur non-adopsi: CLOSETMIX (https://github.com/prashith-shetty/closetmix), VAESTA (https://github.com/paperniuk/Business-Intelligence-Project), wardrobe-ai (https://github.com/Huilin-Feng/wardrobe-ai).

---

## 5. Protokol Evaluasi Manusia PRD Section 7 & Audit Pra-Pilot Harness

### 5.1 Desain Protokol (`10–20` Responden — `UNVERIFIED`, Belum Dilaksanakan)

- **Desain:** *Within-subject randomized crossover* membandingkan `complete` vs `baseline_weather_activity` dengan label tersamar (**`Mode A`** vs **`Mode B`**) dan pengacakan urutan seimbang **50:50 (`A→B` vs `B→A`)** pada profil kenyamanan, cuaca, aktivitas, dan katalog yang identik.
- **Tiga Skenario Deterministik Terkunci:**
  - **`S1`**: `casual_outdoor` + `hot_humid` (`33.74.10.1001`, 33,5°C, kelembapan 82%).
  - **`S2`**: `casual_outdoor` + `rainy` (`32.71.01.1001`, 25,0°C, kelembapan 88%).
  - **`S3`**: `campus_work` + `mild` (`32.73.01.1001`, 26,5°C, kelembapan 65%) — iterasi preferensi adaptif (reset bobot sebelum S3 $\rightarrow$ Putaran 1 $\rightarrow$ interaksi `liked`/`rejected`/`replaced` $\rightarrow$ Putaran 2).
- **Butir Penilaian Responden (Likert `1–5` per Mode × Skenario):**
  - **`Q1. Relevansi`:** *"Rekomendasi outfit sesuai dengan kebutuhan dan preferensi saya."*
  - **`Q2. Kenyamanan`:** *"Saya memperkirakan outfit tersebut nyaman digunakan."*
  - **`Q3. Kesesuaian aktivitas dan cuaca`:** *"Outfit sesuai dengan aktivitas dan kondisi cuaca pada skenario."*
  - **`Q4. Kualitas alasan`:** *"Alasan yang diberikan sistem membantu saya memahami rekomendasi."*
  - **`Q5. Kemudahan kontrol`:** *"Saya mudah mengganti atau menolak item yang tidak saya inginkan."*
  - **`Q6. Personalisasi`:** *"Rekomendasi mempertimbangkan preferensi dan interaksi saya sebelumnya, termasuk perubahan setelah saya menyukai atau menolak item."*
- **Bagian 4 (Perbandingan Akhir Terbutakan):** Mode lebih relevan (`Mode A`/`Mode B`/`Sama saja`), mode lebih membantu, alasan utama, dan saran perbaikan (tanpa PII).
- **Template Master Fasilitator (`27` Kolom, `0` Baris Data):** `Techcompfest-2027/tests/Fixtures/human_user_evaluation_template.csv` *(artefak evaluasi offline lokal)*. Pemetaan metrik PRD Section 7.5: `Expected Comfort = q2_expected_comfort`, `Relevance = q1_relevance`, `Explanation Clarity = q4_explanation_clarity`, `Selection Time = selection_time_sec`, `Replacement Rate = items_replaced_count / recommendations_viewed_count`, `Rejection Rate = items_rejected_count / recommendations_viewed_count`, dan `hard_filter_violation_count` (wajib `0`, dicatat sebagai validitas aturan, bukan bukti manfaat pengguna).
- **Rencana Analisis Statistik:** Unit analisis utama adalah **responden ($n = N$)** (agregasi lintas skenario per responden untuk mencegah *pseudoreplication*). Uji primer (*Expected Comfort* & *Relevance*): selisih berpasangan $\Delta_i$, median/mean $\Delta$, 95% *paired bootstrap CI*, *rank-biserial* $r$, dan Wilcoxon signed-rank test dua sisi. Analisis per-skenario (termasuk `Q6` khusus S3) memakai koreksi Holm-Bonferroni; cek *order/carryover effect* (`A→B` vs `B→A`) dengan Mann-Whitney; preferensi Bagian 4 (dideduplikasi 1 baris/responden) dengan 95% Wilson CI + exact binomial test. Pada $N = 10\text{–}20$, daya ~80% hanya mendeteksi efek besar ($d_z \ge 0,66\text{–}1,00$), sehingga hasil bersifat **eksploratif**.

### 5.2 Pilot Evaluation Harness dan Hasil Audit Pra-Pilot

Komponen harness internal terpisah (nonaktif secara default via `PILOT_EVAL_ENABLED=false` $\rightarrow$ `404`; **di luar commit handoff produksi**): `app/Http/Controllers/PilotEvaluationController.php`, `app/Http/Middleware/EnforcePilotRespondentLock.php`, `app/Console/Commands/PreparePilotEvalDbCommand.php`, `resources/views/pilot-eval-facilitator.blade.php`, `resources/views/pilot-eval-respondent.blade.php`, dan `tests/Feature/PilotEvaluationHarnessTest.php`.

- **Hasil Uji Sintetis & Keamanan (`DRY_RUN` — Bukan Data Responden Nyata):** `7/7` PHPUnit PASS, `0` ketergantungan BMKG live (`Http::fake` `500`), `0` pelanggaran hard filter, header `facilitator_master.csv` identik `100%` (27 kolom) dengan template master, serta `pilot:prepare-db` menolak `database/` dan berhasil menyiapkan SQLite terisolasi `/var/tmp`.
- **Status Resolusi Temuan F1–F8 (`2026-12-08`): `READY FOR SUPERVISED PILOT`** *(belum untuk pengumpulan data penuh)*:
  1. **F1 — Kunci Sesi Fasilitator (`PASS` server/session; `NOT TESTED` `bfcache` browser nyata):** `POST /internal/pilot-eval/lock` (PIN fasilitator ter-hash) mengaktifkan `EnforcePilotRespondentLock`; selama terkunci, `/facilitator` mengembalikan `403` + `Cache-Control: no-store` tanpa data pemetaan, sementara `/facilitator-state`, `/session`, `/reset-adaptive`, `/profile/comfort/adaptive-weights`, dan `/planner/v2` mengembalikan `403` hingga dibuka dengan PIN valid di `/unlock`.
  2. **F2 — Anti-Hilang Data Saat Refresh & Idempotensi CSV (`PASS`):** `POST /internal/pilot-eval/step-draft` menyimpan progres tahap di server session (dipulihkan saat refresh), tombol submit dinonaktifkan saat kirim, dan `submitResponse()` menolak kirim ulang dengan `409 Conflict` (`0` baris duplikat).
  3. **F3 — Isolasi Bobot Adaptif S1/S2 & S3 Per Mode (`PASS`):** Interaksi S1/S2 tidak memodifikasi `user_adaptive_weights`; masuk S3 Putaran 1 pada tiap `shown_mode` otomatis me-reset bobot adaptif; `s3_adaptive_iteration_completed` hanya bernilai `TRUE` bila reset + interaksi S3 pada mode tersebut + Putaran 2 benar-benar terjadi.
  4. **F4 — Verifikasi Izin `< 18` Tahun (`PASS` kontrol perangkat lunak; `UNVERIFIED` proses formulir fisik lapangan):** Peserta `< 18` tidak lagi dapat menyetujui sendiri; wajib verifikasi fasilitator (`under_18_guardian_verified = true` + `guardian_consent_ref`), jika tidak sesi langsung berhenti (`terminated_without_collection`). Pengumpulan formulir fisik bertanda tangan tetap tanggung jawab prosedural tim.
  5. **F5 — Timer, Counter, & Pengganti Sekategori (`PASS` server & kode JS; `NOT TESTED` klik browser nyata):** Timer dimulai pasca-render & terkunci pada pilihan pertama, `viewedCount` terdeduplikasi via `Set`, server menolak `recommendations_viewed_count < 1` (`422`), dan `pickSameCategoryAlternative()` mencocokkan kesamaan kategori.
  6. **F6 — Bahasa Responden, Teks `Q1–Q6` Verbatim, & Panduan S3 (`PASS` audit teks; `NOT TESTED` keterpahaman manusia nyata):** Istilah teknis diterjemahkan ke bahasa Indonesia awam, teks `Q1–Q6` selaras kata-per-kata dengan Bagian 5.1, dan tombol Putaran 2 S3 terkunci hingga Putaran 1 + minimal 1 interaksi dilakukan.
  7. **F7 — Pemisahan Fase Output CSV (`PASS`):** Output ditulis ke subdirektori fase `<output_dir>/<dry_run|pilot|main_study>/` (default aman: `dry_run`).
  8. **F8 — Sanitasi Formula CSV (`PASS`):** `sanitizeCsvCell()` menetralkan karakter awal `=`, `+`, `-`, `@`, tab, dan CR pada teks bebas dengan prefiks `'`.

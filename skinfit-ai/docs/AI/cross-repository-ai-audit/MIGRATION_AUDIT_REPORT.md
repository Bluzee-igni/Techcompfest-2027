# SkinFit AI — Cross-Repository AI Audit & Migration Planning Report

**Status:** READ-ONLY AUDIT & MIGRATION PLAN (no source code changed, no files moved/deleted, no dependencies installed, no branches changed, no commits/pushes).  
**Target Output:** `docs/AI/cross-repository-ai-audit/MIGRATION_AUDIT_REPORT.md` in `/home/lalita/Projects/skinfit-ai`  
**Audited Repositories:**
- Laravel backend: `/home/lalita/Projects/Techcompfest-2027`
- Python AI workspace & service: `/home/lalita/Projects/skinfit-ai`

---

## 1. Executive Summary

Audit lintas-repository terhadap `Techcompfest-2027` (Laravel) dan `skinfit-ai` (Python) menunjukkan kondisi **split-brain AI implementation** yang jelas namun sangat terstruktur untuk disatukan:

1. **Pondasi Python sudah berdiri, tetapi belum terhubung ke Laravel maupun berisi engine paritas penuh:**
   - `skinfit-ai` memiliki FastAPI contract v1 (`POST /api/v1/rank`, `GET /health`, `GET /ready`), autentikasi `X-Service-Token`, validasi skema ketat, Stage 2 **Material Taxonomy & Normalizer** dengan paritas penuh terhadap Laravel (`50` canonical, `24` EN aliases, `8` ID aliases, `5` uncertain terms, SHA-256 checksum `a3db3d9b...`), serta library tahap-4 (`contextual_aggregation.py`, `preference_inference.py`).
   - Namun, `RuleBasedV2RankingService` di Python saat ini masih berupa **heuristik v1 item tunggal** (`0.30` / `0.50` / `0.80` dengan reason codes v1), **belum** memigrasikan logika lengkap `V2RecommendationService`, `V2MaterialMatcher`, `OutfitHarmonyEvaluator`, maupun `CatalogAttributeNormalizer`.
   - Modul `src/skinfit_ai/etl/__init__.py` (1 baris) dan `src/skinfit_ai/evaluation/__init__.py` (4 baris) masih berupa **placeholder kosong**.

2. **Logika AI, preprocessing, ETL, dan offline evaluation masih mayoritas berada di Laravel:**
   - **Duplicate taxonomy & material normalization:** `config/material_aliases.php`, `MaterialTextNormalizer.php`, dan `data-pipeline/mappings.py` masih aktif berdampingan dengan `skinfit-ai/src/skinfit_ai/taxonomy/`, sementara manifest taxonomy Python masih mencatat `ownership: "laravel"`.
   - **AI-4 (Preference Text Normalization):** `IndonesianTextPreprocessor.php`, `PreferenceInterpretationService.php`, dan `config/preference_lexicon.php` hanya ada di Laravel.
   - **AI-3 (Catalog Attribute Normalization & Warmth):** `CatalogAttributeNormalizer.php` dan `WarmthWeatherCalculator.php` hanya ada di Laravel (dipakai saat rekomendasi/interaksi V2, sedangkan impor JSON katalog ditangani `ImportV2CatalogCommand` + `JsonArrayStreamReader`).
   - **AI-1 & V2 Ranking Core:** `OutfitHarmonyEvaluator.php`, bobot V2 per-section (`V2MaterialMatcher.php`), dan scoring single-product / ranking outfit di `V2RecommendationService.php` masih hidup di Laravel.
   - **Entire Offline Data Pipeline & Evaluation Notebooks:** 13 file Python inti/test di `Techcompfest-2027/data-pipeline/`, 4 notebook di `data-pipeline/`, `notebooks/01–03*.ipynb`, `notebooks/evaluate_human_annotations.py`, dan `notebooks/results/*` masih tinggal di repository Laravel.

3. **Keputusan Arsitektur yang Tersinkronisasi:**
   - Laravel **harus tetap** memegang auth/identitas, persistence (`ComfortProfile`, `Outfit`, `Feedback`, `RecommendationInteraction`, `UserAdaptiveWeight`), `V2EligibilityGate`, validasi akhir `V2OutfitPersistenceService`, BMKG weather, `assembleOutfits()` (atau hingga kontrak slot `outfits[]` disetujui eksplisit), HTTP client, dan fallback safety.
   - Python **`skinfit-ai`** menjadi pusat tunggal untuk taxonomy ownership, material & text normalization, catalog attribute/warmth intelligence, candidate ranking & outfit/harmony scoring (sesuai roadmap kontrak), adaptive aggregation/preference inference, ETL (`data-pipeline/`), offline evaluation (`LensKit`), dan algorithm experimentation (`RecBole` dalam dependency group/env terisolasi).
   - **Belum ada HTTP call produksi** dari Laravel ke `skinfit-ai`: harness Stage 4.2.5 (`PythonRankRequestSerializer`, `PythonRankResponseValidator`, `config/skinfit_python.php`) baru berupa boundary adapter in-process/CLI tanpa HTTP client.

4. **Readiness RecBole & LensKit:**
   - Keduanya **tidak** boleh dipasang di core runtime dependencies FastAPI.
   - **LensKit** kompatibel dengan Python 3.12 (`>= 3.12.5`, cocok dengan CPython `3.12.16` di `skinfit-ai` dan dukungan `uv`).
   - **RecBole** memiliki friksi dependency (`ray>=1.13.0, <=2.6.3`, kebutuhan `torch>=1.10.0` dan potensi konflik NumPy 2.x) sehingga wajib diisolasi dalam optional dependency group / environment eksperimen terpisah.
   - **Blocker evaluasi aktual:** `result_unified_data_v2.json` (`29,097` produk) adalah katalog statis tanpa interaction log pengguna riil, dan template anotasi manusia (`169` baris pada skema evaluasi) masih menunggu label relevansi manusia terisi penuh. Klaim Precision@K / NDCG produksi belum dapat dibuat sebelum human relevance labels tersedia.

---

## 2. Repository Baseline

Pemeriksaan independen dilakukan secara read-only pada kondisi repository saat ini.

| Item | Laravel (`Techcompfest-2027`) | Python (`skinfit-ai`) |
|---|---|---|
| **Path** | `/home/lalita/Projects/Techcompfest-2027` | `/home/lalita/Projects/skinfit-ai` |
| **Branch** | `feat/data-normalization` | `main` |
| **HEAD Commit** | `3ef5047` (`feat(ai): finalize P0 implementation and backend handoff docs`) | Unborn HEAD (`No commits yet`) |
| **Git Working Tree** | **Dirty (harus dipertahankan penuh):** 7 file dimodifikasi (`+217 / -7` baris) + file untracked (pilot-eval, Python harness 4.2.5, concurrency tests, `PRD_AI.md`, notebooks, Postman) | Seluruh pohon file masih untracked (Stage 1 – Stage 4.4 belum di-commit) |
| **Runtime / Language** | `composer.json`: `php ^8.4`, `laravel/framework ^13.17` (`composer.lock`: `v13.43.0`, platform `^8.3`); CI `.github/workflows/ci-cd.yml:46` PHP `8.4`; `Dockerfile:1,28` `frankenphp:1-php8.4`; CLI lokal PHP `8.5.4` | `pyproject.toml`: `requires-python = ">=3.12,<3.15"`; `.venv` menjalankan CPython `3.12.16` via `uv` |
| **Dependencies Utama** | Laravel 13, MySQL 8.4 (CI), PHPUnit `^12.5.23`, Larastan, Pint | Runtime (4): `fastapi`, `pydantic`, `pydantic-settings`, `uvicorn[standard]`. Dev (4): `httpx`, `mypy`, `pytest`, `ruff` |
| **Test & Static Check Baseline** | PHP test suite **tidak dijalankan** (menghindari sentuhan DB lokal; tersedia unit & feature tests Laravel di `tests/Unit/` & `tests/Feature/`) | `SKINFIT_LARAVEL_REPO=/home/lalita/Projects/Techcompfest-2027 uv run pytest -q`: **272 passed, 1 warning** (`7.53s`). Tanpa env Laravel: **258 passed, 14 skipped, 1 warning** (`0.73s`). `uv run mypy src tests`: **Success: no issues found in 57 source files**. `uv run ruff check src`: **All checks passed!**. `uv run ruff check .`: **Found 26 errors** (E501/notebook lint pre-existing di `tests/taxonomy/*` & `notebooks/stage-4.4-*`) |

### Perubahan Lokal Sebelum Audit di `Techcompfest-2027` (Wajib Dilindungi)

- **Modified (7 files):**
  - `app/Http/Controllers/RecommendationInteractionController.php`
  - `app/Http/Requests/StoreInteractionRequest.php`
  - `app/Models/RecommendationInteraction.php`
  - `app/Services/Recommendation/PreferenceAdaptationService.php`
  - `config/recommendation.php`
  - `resources/js/app.tsx`
  - `routes/web.php`
- **Untracked AI/Integration/Eval Files:**
  - `app/Console/Commands/PreparePilotEvalDbCommand.php`
  - `app/Http/Controllers/PilotEvaluationController.php`
  - `app/Http/Middleware/EnforcePilotRespondentLock.php`
  - `app/Services/Python/PythonRankRequestSerializer.php`
  - `app/Services/Python/PythonRankResponseValidator.php`
  - `app/Services/Python/TaxonomyVersionMismatchException.php`
  - `config/skinfit_python.php`
  - `database/migrations/2026_12_12_000001_add_event_id_to_recommendation_interactions_table.php`
  - `tests/Unit/PythonContractHarnessTest.php`
  - `tests/Feature/PilotEvaluationHarnessTest.php`, `RecommendationInteraction{Concurrency,Idempotency,MySqlConcurrency}Test.php`, `tests/Unit/DatabaseRetryClassificationTest.php`
  - `docs/AI/PRD_AI.md`, `notebooks/*`, `postman/TECHCOMFEST_AI_P0_Evaluation.postman_collection.json`, `resources/views/pilot-eval-*.blade.php`

---

## 3. Laravel AI & Backend Inventory (Complete Classification Matrix)

Tabel inventaris gabungan di bawah mencakup komponen AI, preprocessing, recommendation, pipeline, notebook, kontrak integrasi, dan backend inti lintas kedua repository menggunakan klasifikasi Phase C:
- `KEEP IN LARAVEL` (A)
- `MOVE TO SKINFIT` (B)
- `ALREADY EXISTS IN SKINFIT` (C)
- `REFACTOR` (D)
- `DELETE CANDIDATE` (E)
- `KEEP AS CONTRACT` (F)

| File | Repository | Current Responsibility | Classification | Target | Dependencies | Risk |
|---|---|---|---|---|---|---|
| `config/material_aliases.php` | `Techcompfest-2027` | Kamus 50 canonical, 24 EN aliases, 8 ID aliases, 5 uncertain terms, 12 non-fibers, 8 decompositions | `ALREADY EXISTS IN SKINFIT` → `KEEP AS CONTRACT` (generated snapshot) | Generated PHP snapshot dari `skinfit-ai` `export.py` (gantikan edit manual setelah gate G1) | `MaterialTextNormalizer.php`; sumber awal `data-pipeline/mappings.py` | **High** — Drift jika diedit di Laravel tanpa sinkronisasi snapshot Python |
| `app/Services/Normalization/MaterialTextNormalizer.php` | `Techcompfest-2027` | Normalisasi teks material, alias, modifiers, decomposition, `normalizeList()` (`effective_terms`) | `ALREADY EXISTS IN SKINFIT` | `skinfit-ai`: `taxonomy/{text,normalizer,decomposer}.py` (Laravel hanya giữ thin validation helper atau generated snapshot consumer sementara) | `config/material_aliases.php`; dipanggil `ComfortProfileController`, `PreferenceInterpretationService`, `PilotEvaluationController`, `V2RecommendationService`, `V2OutfitPersistenceService` | **High** — Dipakai oleh `V2OutfitPersistenceService` untuk safety boundary; tidak boleh dihapus sebelum HTTP fallback/snapshot map aman |
| `app/Services/Normalization/IndonesianTextPreprocessor.php` | `Techcompfest-2027` | Pra-pemrosesan bahasa Indonesia/Jawa, pembersihan slang, `splitClauses()` | `MOVE TO SKINFIT` | `skinfit-ai`: `src/skinfit_ai/nlp/indonesian_preprocessor.py` (atau `features/text_preprocessor.py`) | `config/preference_lexicon.php` (`token_normalizations`); dipanggil `PreferenceInterpretationService` | **Low** — Stateless text preprocessor, mudah dipindah dengan golden tests |
| `app/Services/Normalization/PreferenceInterpretationService.php` | `Techcompfest-2027` | AI-4 stateless preference draft extractor (deteksi material avoid/prefer, comfort triggers, fit, cues) | `MOVE TO SKINFIT` | `skinfit-ai`: `src/skinfit_ai/nlp/preference_interpreter.py` + endpoint `/api/v1/preferences/interpret` | `IndonesianTextPreprocessor`, `MaterialTextNormalizer`, `config/preference_lexicon.php`; dipanggil `ComfortProfileController::interpret` | **Medium** — Butuh endpoint HTTP baru atau tetap fallback di Laravel saat Python down |
| `config/preference_lexicon.php` | `Techcompfest-2027` | 52 `token_normalizations`, 11 `avoid_cues`, 10 `prefer_cues`, 10 `comfort_rules`, 10 `suspect_material_tokens` | `MOVE TO SKINFIT` | `skinfit-ai`: versioned JSON/data di `src/skinfit_ai/nlp/data/preference_lexicon.json` | `IndonesianTextPreprocessor`, `PreferenceInterpretationService` | **Low** — Konfigurasi statis stateless |
| `app/Services/Catalog/CatalogAttributeNormalizer.php` | `Techcompfest-2027` | AI-3 normalisasi 12 atribut produk V2 & V0 (`deriveFormality`, `extractV2Materials`, warna, fit, pattern) | `MOVE TO SKINFIT` | `skinfit-ai`: `src/skinfit_ai/features/catalog_attributes.py` | `WarmthWeatherCalculator`; dipanggil `V2RecommendationService`, `PreferenceAdaptationService`, `OutfitHarmonyEvaluator` | **High** — Banyak pemanggil di Laravel (termasuk `PreferenceAdaptationService::resolveAttributeSnapshot`) |
| `app/Services/Catalog/WarmthWeatherCalculator.php` | `Techcompfest-2027` | AI-3 perhitungan `warmth` (`light\|moderate\|warm\|unknown`) & `weather_suitability` | `MOVE TO SKINFIT` | `skinfit-ai`: `src/skinfit_ai/features/warmth_weather.py` | Dipanggil `CatalogAttributeNormalizer` | **Low** — Pure function deterministik |
| `app/Services/Catalog/JsonArrayStreamReader.php` | `Techcompfest-2027` | Streaming JSON parser untuk impor katalog besar ke DB Laravel | `KEEP IN LARAVEL` | `Techcompfest-2027` | Dipanggil `ImportV2CatalogCommand` | **Low** — Utilitas impor DB spesifik Laravel |
| `app/Services/Recommendation/OutfitHarmonyEvaluator.php` | `Techcompfest-2027` | AI-1 evaluator harmoni warna & pola antar-item (`harmony_score`, `reasons`, `warnings`) | `MOVE TO SKINFIT` | `skinfit-ai`: `src/skinfit_ai/ranking/harmony.py` | `CatalogAttributeNormalizer`, `config/recommendation.php` (`harmony_weights`); dipanggil `V2RecommendationService` | **Medium** — Terikat outfit-level scoring (`rankOutfits`); perlu keputusan apakah outfit scoring masuk kontrak Python atau tetap di Laravel |
| `app/Services/Recommendation/V2/V2MaterialMatcher.php` | `Techcompfest-2027` | Evaluasi material V2 berbasis section, `contact_likelihood`, `isUncertainComponent()`, `componentMatchKeys()` | `REFACTOR` (split matching keys/scoring ke Python; pertahankan safety re-check di Laravel) | `skinfit-ai`: `taxonomy/matching.py` (sudah ada match keys) + `ranking/` (scoring section-weighted). Laravel pertahankan minimal safety guard untuk persistence | Dipanggil `V2RecommendationService`, `V2OutfitPersistenceService` | **High** — Dipakai langsung oleh `V2OutfitPersistenceService` sebagai final safety boundary |
| `app/Services/Recommendation/V2/V2RecommendationService.php` | `Techcompfest-2027` | Monolit 1135 baris: DB chunk scan, eligibility check, material/warmth/price/fit/trigger scoring, adaptive score, `assembleOutfits()`, `rankOutfits()`, explanation | `REFACTOR` | **Laravel:** DB candidate query, `V2EligibilityGate`, `assembleOutfits()`, explanation, HTTP client + fallback. **Python:** single-product ranking & scoring rules | `V2EligibilityGate`, `V2MaterialMatcher`, `MaterialTextNormalizer`, `CatalogAttributeNormalizer`, `OutfitHarmonyEvaluator`, `PreferenceAdaptationService`, `BmkgWeatherService`, `config/recommendation.php` | **Critical** — Pusat rekomendasi V2 produksi; belum memanggil `PythonRankRequestSerializer` sama sekali |
| `app/Services/Recommendation/V2/V2EligibilityGate.php` | `Techcompfest-2027` | Fail-closed eligibility & verification gate (`verified_eligible`, `valid_unverified`, `ratified` bonus) | `KEEP IN LARAVEL` | `Techcompfest-2027` | `V2Product`; dipanggil `V2RecommendationService`, `V2OutfitPersistenceService`, `OutfitHarmonyEvaluator` (docblock) | **Critical** — Invarian keamanan utama Laravel; dilarang dipindah ke Python |
| `app/Services/Recommendation/V2/V2OutfitPersistenceService.php` | `Techcompfest-2027` | Validasi ulang material/eligibility, komposisi outfit, idempotency SHA-256 `v2_fingerprint`, simpan `Outfit` | `KEEP IN LARAVEL` | `Techcompfest-2027` | `V2EligibilityGate`, `V2MaterialMatcher`, `MaterialTextNormalizer`, `Outfit` | **Critical** — Final safety boundary sebelum persistence |
| `app/Services/Recommendation/PreferenceAdaptationService.php` | `Techcompfest-2027` | AI-2 persistence interaksi (`event_id` idempotency, SQL retry), update `UserAdaptiveWeight`, `loadUserWeightMap()`, `scoreProduct()`, `resetUserWeights()` | `REFACTOR` | **Laravel:** DB persistence (`RecommendationInteraction`, `UserAdaptiveWeight`), idempotency, retry, `resetUserWeights`. **Python:** agregasi kontekstual & `infer_preferences()` (sudah ada di `features/contextual_aggregation.py` & `ranking/preference_inference.py`) | `UserAdaptiveWeight`, `RecommendationInteraction`, `CatalogAttributeNormalizer`, `config/recommendation.php` (`adaptive_weights`) | **High** — Memuat DB concurrency fixes; pemisahan scoring vs persistence harus menjaga explicit override |
| `app/Services/Recommendation/InteractionEventConflictException.php` | `Techcompfest-2027` | Exception konflik `event_id` untuk idempotency transaksi interaksi | `KEEP IN LARAVEL` | `Techcompfest-2027` | `PreferenceAdaptationService`, `RecommendationInteractionController` | **Low** — Kontrak backend persistence |
| `app/Services/Material/MaterialMatchingService.php` | `Techcompfest-2027` | Evaluasi material V0 (`Garment`/`Material` fisik: texture, weight_class, breathability_note) | `KEEP IN LARAVEL` (legacy V0, lalu `DELETE CANDIDATE` pasca-deprecate V0) | `Techcompfest-2027` sampai V0 dihentikan | `Material`, `Garment`, `MaterialController`, `OutfitFilterService`, `OutfitRankingService`, `SkinAwareBackendTest` | **Medium** — Masih terikat route aktif `/materials/match` & `/planner` V0 |
| `app/Services/Recommendation/OutfitRecommendationService.php` | `Techcompfest-2027` | Orkestrator rekomendasi V0 (`top+bottom`) & `Outfit::create` | `KEEP IN LARAVEL` (legacy V0, delete after deprecation) | `Techcompfest-2027` sampai V0 dihentikan | `OutfitFilterService`, `OutfitRankingService`, `RecommendationExplanationService`, `OutfitRecommendationController` (`/outfits/recommend`) | **Medium** — Masih aktif di route `routes/web.php` & diuji di 3 feature tests |
| `app/Services/Recommendation/OutfitFilterService.php` | `Techcompfest-2027` | Filtering & perakitan kandidat V0 | `KEEP IN LARAVEL` (legacy V0, delete after deprecation) | `Techcompfest-2027` | `MaterialMatchingService`, `OutfitRecommendationService` | **Medium** — Dependen V0 aktif |
| `app/Services/Recommendation/OutfitRankingService.php` | `Techcompfest-2027` | Ranking deterministik kombinasi V0 | `KEEP IN LARAVEL` (legacy V0, delete after deprecation) | `Techcompfest-2027` | `MaterialMatchingService`, `OutfitRecommendationService` | **Medium** — Dependen V0 aktif |
| `app/Services/Recommendation/RecommendationExplanationService.php` | `Techcompfest-2027` | Pembangun teks penjelasan rekomendasi V0 (Bahasa Indonesia) | `KEEP IN LARAVEL` (legacy V0) | `Techcompfest-2027` | `OutfitRecommendationService` | **Low** — Teks UI V0 |
| `app/Services/Python/PythonRankRequestSerializer.php` | `Techcompfest-2027` | Whitelist serializer Laravel → `RankRequest` Python (flatten sections, validasi `allowed_product_ids`, strip verification/provenance) | `KEEP AS CONTRACT` | `Techcompfest-2027` | `config/skinfit_python.php`, `PythonContractHarnessTest.php` | **Medium** — Perlu diperluas saat contract v2 mendukung percentage/sections/comfort/adaptive weights |
| `app/Services/Python/PythonRankResponseValidator.php` | `Techcompfest-2027` | Validasi respons Python (subset invariant, sequential ranks, finite scores, taxonomy version match, mapping `reason_codes` terpisah) | `KEEP AS CONTRACT` | `Techcompfest-2027` | `config/skinfit_python.php`, `TaxonomyVersionMismatchException`, `PythonContractHarnessTest.php` | **Medium** — Bagian inti final safety boundary |
| `app/Services/Python/TaxonomyVersionMismatchException.php` | `Techcompfest-2027` | Exception mismatch `taxonomy_version` fail-safe | `KEEP AS CONTRACT` | `Techcompfest-2027` | `PythonRankResponseValidator` | **Low** |
| `config/skinfit_python.php` | `Techcompfest-2027` | Pin konfigurasi `SKINFIT_TAXONOMY_VERSION` (belum ada base URL, token, timeout) | `KEEP AS CONTRACT` | `Techcompfest-2027` | `PythonRankRequestSerializer`, `PythonRankResponseValidator` | **Low** — Perlu tambahan config HTTP client (`url`, `token`, `timeout_ms`) saat integrasi |
| `config/recommendation.php` | `Techcompfest-2027` | Batas pool V2 (`15`), max outfits (`3`), `eligible_statuses`, `supported_outfit_categories`, `experimental_weights`, `harmony_weights`, `adaptive_weights`, `pilot_eval` | `REFACTOR` | Pecah: orchestration/pool limits & safety di Laravel; heuristic/model weights (`experimental_weights`, `harmony_weights`) di Python | Dipanggil `V2RecommendationService`, `OutfitHarmonyEvaluator`, `PreferenceAdaptationService`, `PilotEvaluationController` | **High** — Sedang dimodifikasi teammate (`git diff`); hati-hati konflik merge |
| Controllers, Requests, Policies, Weather, Models, Commands (`ComfortProfileController`, `OutfitRecommendationController`, `RecommendationInteractionController`, `PilotEvaluationController`, `WeatherController`, `BmkgWeatherService`, `ImportV2CatalogCommand`, `PreparePilotEvalDbCommand`, `InstallFeaturesCommand`, Models, Requests) | `Techcompfest-2027` | Auth, UI Inertia, persistence, BMKG API, validasi request HTTP, import DB V2, pilot respondent harness | `KEEP IN LARAVEL` | `Techcompfest-2027` | `routes/web.php`, DB MySQL/SQLite, Eloquent models | **Low–Medium** — Kecuali `PilotEvaluationController` & `InstallFeaturesCommand` (starter-kit Chisel command) yang tetap di Laravel selama diperlukan UI/pilot |
| `data-pipeline/mappings.py` | `Techcompfest-2027` | Master kamus taxonomy offline (duplikat `material_taxonomy.json`), category/color/fit/season/pattern mappings | `ALREADY EXISTS IN SKINFIT` (bagian material taxonomy) + `MOVE TO SKINFIT` (bagian category/attribute mappings ETL) | `skinfit-ai`: taxonomy sudah di `taxonomy/data/`; mappings non-material ke `src/skinfit_ai/etl/mappings.py` | Dipanggil `extractors.py`, `integrate.py`, `normalize.py`, `validate.py`, `test_*.py`, `config/material_aliases.php` | **High** — Duplikasi taxonomy aktif; berisiko drift |
| `data-pipeline/extractors.py`, `filter.py`, `normalize.py`, `integrate.py`, `validate.py`, `material_v2_parser.py`, `validate_schema_v2.py` | `Techcompfest-2027` | Seluruh pipeline ETL offline ASOS + WFC, deduplikasi, normalisasi material V2 & schema validator (`954` + `681` baris) | `MOVE TO SKINFIT` | `skinfit-ai`: `src/skinfit_ai/etl/` (mengisi modul placeholder saat ini) | `mappings.py`, `schemas/material_schema_v2.schema.json`, `jsonschema` | **Medium** — Berjalan sebagai skrip standalone CLI di Laravel; butuh abstraksi path dataset yang bersih |
| `data-pipeline/pipelines/asos/{audit,classify,classify_products,deduplicate,extract_details}.py` | `Techcompfest-2027` | Sub-pipeline audit & ekstraksi dataset ASOS | `MOVE TO SKINFIT` | `skinfit-ai`: `src/skinfit_ai/etl/sources/asos/` | Dataset ASOS mentah, `extractors.py` / pandas | **Low** — Pipeline offline independen |
| `data-pipeline/schemas/material_schema_v2.schema.json` | `Techcompfest-2027` | JSON Schema resmi untuk katalog V2 (`839` baris) | `MOVE TO SKINFIT` (with contract sync ke `ImportV2CatalogCommand`) | `skinfit-ai`: `src/skinfit_ai/etl/schemas/material_schema_v2.schema.json` | `validate_schema_v2.py`, `test_schema_v2.py` | **Medium** — Laravel `ImportV2CatalogCommand` membaca JSON hasil schema ini; harus tetap kompatibel |
| `data-pipeline/test_integrate.py`, `test_normalizers.py`, `test_schema_v2.py` | `Techcompfest-2027` | Unit & schema test suite ETL offline (`~3000` baris test) | `MOVE TO SKINFIT` | `skinfit-ai`: `tests/etl/` | `extractors`, `normalize`, `integrate`, `material_v2_parser`, `validate_schema_v2` | **Low** — Beri regresi ETL gratis saat dipindah |
| `data-pipeline/analysis/*.ipynb`, `data-pipeline/pipelines/womens-fashion-catalog.ipynb` | `Techcompfest-2027` | Notebook EDA katalog, audit komposisi material, evaluasi V2 awal | `MOVE TO SKINFIT` | `skinfit-ai`: `notebooks/archive/` atau `notebooks/eda/` | File dataset lokal & hasil pipeline | **Low** |
| `notebooks/01_fashion_data_analysis.ipynb`, `02_recommendation_experiments.ipynb`, `03_recommendation_validation.ipynb` | `Techcompfest-2027` | Eksperimen TF-IDF, SVD/LSA, Content-Based, Hybrid ranking & validasi awal | `MOVE TO SKINFIT` | `skinfit-ai`: `notebooks/experiments/` + ekstrak kode reusable ke `src/skinfit_ai/evaluation/` & `ranking/` | Dataset unified V2, `scikit-learn`, `pandas`, `numpy` | **Medium** — Berisi eksperimen berstatus belum terlabel (jangan klaim Precision@K/NDCG sebelum label lengkap) |
| `notebooks/evaluate_human_annotations.py` | `Techcompfest-2027` | Script penghitung metrik P@3, NDCG@3, Cohen's kappa dari CSV anotasi manusia | `MOVE TO SKINFIT` | `skinfit-ai`: `src/skinfit_ai/evaluation/human_annotations.py` | `notebooks/results/*.csv`, `numpy`, `pandas`, `scikit-learn` (`cohen_kappa_score`) | **Low** — Modul evaluasi terstruktur; butuh extra `[eval]`/`notebooks` |
| `notebooks/results/*` (`11` CSV/TXT files) | `Techcompfest-2027` | Template & hasil eksperimen/anotasi manusia | `MOVE TO SKINFIT` (kecuali jika dibutuhkan langsung oleh dokumentasi Laravel, simpan artefak di `skinfit-ai/data/experiments/` atau `notebooks/results/`) | `skinfit-ai`: `notebooks/results/` atau `experiments/results/` | `evaluate_human_annotations.py` | **Low** |
| `data-pipeline/__pycache__/*.pyc`, `notebooks/__pycache__/*.pyc` | `Techcompfest-2027` | Bytecode Python 3.14 ter-cache di working tree | `DELETE CANDIDATE` (`Safe to delete`) | Hapus / ignore | Tidak ada | **None** |
| `src/skinfit_ai/config.py` | `skinfit-ai` | `Settings` (`SKINFIT_AI_*`), validasi `MIN_SERVICE_TOKEN_LENGTH = 32`, `SecretStr` | `ALREADY EXISTS IN SKINFIT` | Tetap di `skinfit-ai` | `pydantic-settings` | **Low** |
| `src/skinfit_ai/api/*`, `dependencies/security.py`, `exceptions/errors.py`, `schemas/*` | `skinfit-ai` | FastAPI factory `create_app()`, `RequestSizeLimitMiddleware` (`1 MiB`), `/health`, `/ready`, `POST /api/v1/rank`, `X-Service-Token`, `ApiError` | `ALREADY EXISTS IN SKINFIT` | Tetap di `skinfit-ai` (perlu ekstensi terencana di Phase kontrak v2 untuk endpoint interpret/attributes/rank fields) | `fastapi`, `pydantic`, `starlette`, `uvicorn` | **Low** |
| `src/skinfit_ai/taxonomy/*` | `skinfit-ai` | Canonical taxonomy JSON v`1.0.0`, manifest SHA-256, `text.py`, `normalizer.py`, `decomposer.py`, `matching.py`, `export.py` (ownership gate) | `ALREADY EXISTS IN SKINFIT` | Tetap di `skinfit-ai`; perlu eksekusi gate G1 untuk transfer `ownership` → `skinfit-ai` & export ke Laravel | Standard library + golden PHP runner | **Low** |
| `src/skinfit_ai/features/material_features.py` | `skinfit-ai` | Ekstraksi fitur resolved material & preferensi per kandidat | `ALREADY EXISTS IN SKINFIT` (perlu ekspansi untuk persentase/section/catalog attributes) | Perluas di `skinfit-ai` saat migrasi `V2MaterialMatcher` scoring | `skinfit_ai.taxonomy`, `schemas.rank` | **Low** |
| `src/skinfit_ai/features/contextual_aggregation.py` | `skinfit-ai` | Stage 4 pure-Python contextual bucket aggregation, `event_id` dedupe, `weather_bucket`, `rollup_general` | `ALREADY EXISTS IN SKINFIT` | Tetap di `skinfit-ai`; belum dihubungkan ke HTTP `/api/v1/rank` | Standard library (`datetime`, `dataclasses`) | **Medium** — Ambang `PROPOSED_HOT_CELSIUS = 28.0` / `COLD = 12.0` masih menunggu kalibrasi & approval |
| `src/skinfit_ai/ranking/preference_inference.py` | `skinfit-ai` | Stage 4 `infer_preferences()` (min evidence `5`, dominance `0.8`, recency `90` hari) & `apply_explicit_precedence()` | `ALREADY EXISTS IN SKINFIT` | Tetap di `skinfit-ai`; belum dihubungkan ke HTTP | `contextual_aggregation.py` | **Medium** — Threshold masih berstatus PROPOSED |
| `src/skinfit_ai/ranking/rule_based.py` | `skinfit-ai` | `RuleBasedV2RankingService` (saat ini masih heuristik v1 item tunggal: `BASE_SCORE = 0.5`, `+0.30` preferred, `-0.20` unknown penalty) | `REFACTOR` (upgrade dari heuristik v1 → parity dengan V2 PHP scoring rules + section/percentage/soft signals) | `skinfit-ai`: `src/skinfit_ai/ranking/` | `features/material_features.py`, `schemas/rank.py` | **High** — Nama class `RuleBasedV2RankingService` menyesatkan jika dianggap sudah parity penuh dengan `V2RecommendationService` PHP |
| `src/skinfit_ai/ranking/service.py` | `skinfit-ai` | `RankingService` Protocol & `UnavailableRankingService` (`503`) | `ALREADY EXISTS IN SKINFIT` | Pertahankan; `UnavailableRankingService` tetap dipakai eksplisit untuk tests fail-closed `503` | `exceptions/errors.py`, diuji `tests/test_api_contract.py` & `tests/test_recommendation_engine.py` | **Low** |
| `src/skinfit_ai/etl/__init__.py` | `skinfit-ai` | Placeholder 1 baris | `REFACTOR` (isi dengan migrasi dari `Techcompfest-2027/data-pipeline/`) | `skinfit-ai`: `src/skinfit_ai/etl/` | — | **Low** |
| `src/skinfit_ai/evaluation/__init__.py` | `skinfit-ai` | Placeholder 4 baris | `REFACTOR` (isi dengan `evaluate_human_annotations.py` + adapter LensKit) | `skinfit-ai`: `src/skinfit_ai/evaluation/` | — | **Low** |
| `notebooks/stage-4.4-recommendation-evaluation.ipynb`, `stage-4.4-bias-robustness-followup.ipynb`, `.ipynb_checkpoints/*` | `skinfit-ai` | Evaluasi offline data sintetis Stage 4.4 (threshold sensitivity, bias attribution/duplicate/correlated); `.ipynb_checkpoints` ter-cache | `ALREADY EXISTS IN SKINFIT` (`.ipynb_checkpoints` → `DELETE CANDIDATE`) | Pertahankan notebook evaluasi di `notebooks/experiments/`; hapus `.ipynb_checkpoints` sebelum commit | `pandas`, `numpy`, `matplotlib` (belum ada di `pyproject.toml`, dijalankan env notebook lokal) | **Low** — Ruff melaporkan 4 warning lint pada sel notebook Stage 4.4 |

---

## 4. Python AI Inventory (`skinfit-ai` Current Implementation State)

Audit membaca langsung modul `src/skinfit_ai/` menemukan perbedaan penting antara **apa yang sudah benar-benar diimplementasikan** dan **apa yang baru berupa kerangka atau heuristik awal**:

1. **Sudah Solid & Teruji Penuh:**
   - **Stage 1 Config (`src/skinfit_ai/config.py`):** `Settings` (`SKINFIT_AI_*`), validasi panjang token minimal 32 karakter dengan `SecretStr`, wajib token di `production`.
   - **Stage 2 Taxonomy (`src/skinfit_ai/taxonomy/*`):** `material_taxonomy.json` (v`1.0.0`, SHA-256 `a3db3d9b92cb66e6699379697ea9860eb8f0376ee678d1da88db2c615061a130`), `registry.py` fail-closed integrity verification, `text.py`, `normalizer.py`, `decomposer.py`, `matching.py`, dan `export.py` (dengan gate `transfer_ownership`). Teruji parity langsung terhadap dataset nyata `result_unified_data_v2.json` (`29,097` records, `35,102` sections, `52,772` components, `87` unique tuples) dan PHP `MaterialTextNormalizer`.
   - **Stage 3 & 4.2 API Contract (`src/skinfit_ai/{api,dependencies,exceptions,schemas}/*`):**
     - `GET /health`, `GET /ready`, `POST /api/v1/rank`
     - `RequestSizeLimitMiddleware` (`MAX_BODY_BYTES = 1_048_576`)
     - Constant-time auth via `X-Service-Token`
     - `RankRequest` / `RankResponse` dengan `extra="forbid"`, subset invariant (`inline_candidates ⊆ allowed_product_ids`), `expected_taxonomy_version` pin (`409`).
     - Cross-repository harness tests (`tests/test_cross_repo_harness.py`) membuktikan bytes request dari `PythonRankRequestSerializer` Laravel diterima persis oleh FastAPI Python.

2. **Baru Library / Heuristik Awal / Placeholder:**
   - **`RuleBasedV2RankingService` (`src/skinfit_ai/ranking/rule_based.py`):** Meskipun bernama "V2", implementasi aktual baru melakukan scoring item tunggal dengan konstanta v1 (`BASE_SCORE = 0.5`, `PREFERRED_BOOST = 0.30`, `UNKNOWN_PENALTY = 0.20`) dan 4 reason codes (`preferred_material_match`, `material_unknown`, `partial_material_unknown`, `missing_material_data`). Service ini **belum** memodelkan `contact_likelihood`, `percentage`, `sourcing/treatment/fiber_variant` modifiers, `decomposition_status`, weather/warmth suitability, fit/color/price soft scoring, adaptive weights, `OutfitHarmonyEvaluator`, maupun outfit assembly.
   - **`features/contextual_aggregation.py` & `ranking/preference_inference.py`:** Selesai secara library dan teruji pada 250 baris test unit sintetis (`tests/test_contextual_preference.py`), **tetapi belum terhubung** ke `POST /api/v1/rank` atau `RankRequest` sama sekali.
   - **`etl/__init__.py` & `evaluation/__init__.py`:** Masih kosong (1 dan 4 baris). Belum ada modul ETL maupun framework evaluasi di dalam `src/`.
   - **Notebook Dependencies Tidak Tercatat di `pyproject.toml`:** `notebooks/stage-4.4-*.ipynb` mengimpor `pandas`, `numpy`, dan `matplotlib`, namun ketiga paket tersebut tidak dideklarasikan pada `pyproject.toml` maupun dev dependency group.

---

## 5. Architecture Ownership Assessment

Evaluasi terhadap kesesuaian implementasi aktual dengan target arsitektur:

1. **Boundary Violations & Kebocoran Tanggung Jawab Saat Ini:**
   - **Laravel masih menjalankan logika AI penuh secara lokal:** Pada route aktif `/planner/v2/recommendations` (`OutfitRecommendationController::recommendV2`), `V2RecommendationService::getRecommendations()` memanggil SQL query DB **sekaligus** menghitung AI material matching (`V2MaterialMatcher`), catalog normalization (`CatalogAttributeNormalizer`), harmony (`OutfitHarmonyEvaluator`), adaptive score (`PreferenceAdaptationService::scoreProduct`), dan ranking di dalam PHP.
   - **Belum ada integrasi HTTP produksi Laravel → Python:** Pencarian referensi di `app/`, `config/`, dan `routes/` membuktikan bahwa `PythonRankRequestSerializer` dan `PythonRankResponseValidator` hanya dipanggil oleh `tests/Unit/PythonContractHarnessTest.php` dan CLI bridge `skinfit-ai/tests/test_cross_repo_harness.py`.
   - **Dual-source ownership pada material taxonomy:** `material_taxonomy.manifest.json` Python masih bernilai `"ownership": "laravel"`, sementara Laravel masih membaca file konfigurasi manual `config/material_aliases.php` dan `data-pipeline/mappings.py`.

2. **Batas Kepemilikan Target (Strict Separation):**
   - **Tetap di Laravel (`Techcompfest-2027`):**
     - Autentikasi & identitas user, `ComfortProfile` CRUD, `Feedback` & `RecommendationInteraction` persistence + SQL retry/idempotency (`event_id`).
     - `V2EligibilityGate`, `V2OutfitPersistenceService` (validasi ulang & SHA-256 `v2_fingerprint`).
     - BMKG weather integration (`BmkgWeatherService`, `WeatherController`).
     - Outfit assembly (`assembleOutfits()` — sesuai keputusan Stage 4.3 bahwa komposisi slot tetap di Laravel hingga ada persetujuan ekspansi kontrak `outfits[]`).
     - HTTP Client baru ke `skinfit-ai` (timeout, retry read-only, circuit/fallback aman ke rule internal jika Python down/`503`/`409`).
   - **Dipusatkan di Python (`skinfit-ai`):**
     - Canonical Material Taxonomy ownership (gate G1 → export generated snapshot PHP ke Laravel).
     - Text & Preference NLP (AI-4: `IndonesianTextPreprocessor`, `PreferenceInterpretationService`, `preference_lexicon`).
     - Catalog Attribute Normalization & Warmth/Weather features (AI-3: `CatalogAttributeNormalizer`, `WarmthWeatherCalculator`).
     - Ranking & Scoring Engine (Rule-Based V2 parity lengkap, percentage/section-weighted scoring, AI-1 `OutfitHarmonyEvaluator` atau scoring per-kandidat/outfit sesuai kontrak, plus eksperimen Content-Based / TF-IDF / LSA / Hybrid).
     - Contextual preference inference (`contextual_aggregation.py`, `preference_inference.py`).
     - Offline ETL (`data-pipeline/`) & Offline Evaluation / Experimentation (`evaluation/`, `evaluate_human_annotations.py`, `LensKit`, `RecBole`).

---

## 6. Duplicate Implementation Findings

1. **Material Taxonomy & Alias Dictionaries (Tiga Salinan Aktif):**
   - `Techcompfest-2027/config/material_aliases.php`
   - `Techcompfest-2027/data-pipeline/mappings.py` (`CANONICAL_FIBER_TAXONOMY`, `FIBER_ALIAS_MAP`, `UNCERTAIN_FIBER_TERMS`, `UNCERTAIN_CANONICAL_DECOMPOSITIONS`, `NON_FIBER_CANONICAL_MATERIALS`)
   - `skinfit-ai/src/skinfit_ai/taxonomy/data/material_taxonomy.json`
   - **Status saat ini:** Terjaga parity lewat `tests/taxonomy/test_taxonomy_drift.py` bila `SKINFIT_LARAVEL_REPO` dipasang, **namun rentan drift** apabila pengembang mengedit salah satu file di Laravel tanpa menjalankan drift test.

2. **Material Text Normalization & Decomposition Logic:**
   - `Techcompfest-2027/app/Services/Normalization/MaterialTextNormalizer.php` vs `skinfit-ai/src/skinfit_ai/taxonomy/{text,normalizer,decomposer}.py`.
   - Sudah mencapai 100% behavioral parity di Stage 2 (`material_normalize_golden.json`, `decompose_golden.json`, `differential_fuzz_corpus.json`). Ke depan, logika di PHP cukup mengonsumsi snapshot/rule tipis untuk fallback persistence atau memanggil Python.

3. **Material Match Key Hierarchy (`base_fiber`, `canonical_material`, `material_class`):**
   - `Techcompfest-2027/app/Services/Recommendation/V2/V2MaterialMatcher.php` (`componentMatchKeys()`) vs `skinfit-ai/src/skinfit_ai/taxonomy/matching.py`.
   - Duplikasi murni dengan parity teruji via `match_keys_golden.json` dan `dataset_component_tuples.json`.

4. **Rule-Based V2 Ranking Logic (Divergensi Parsial):**
   - `Techcompfest-2027/app/Services/Recommendation/V2/V2RecommendationService.php` (`scoreSingleProduct`, bobot section/contact, trigger/fit/color/price) vs `skinfit-ai/src/skinfit_ai/ranking/rule_based.py` (`0.50 + 0.30 - 0.20`).
   - **Bukan duplikasi identik:** versi Python jauh lebih sederhana dan skala skornya tidak sebanding dengan skor V2 Laravel (lihat `STAGE_4_1_CROSS_REPOSITORY_AUDIT.md` §5).

5. **Dual Legacy vs V2 Stack di dalam Laravel sendiri:**
   - V0 (`MaterialMatchingService`, `OutfitFilterService`, `OutfitRankingService`, `OutfitRecommendationService`, `RecommendationExplanationService`) hidup paralel dengan V2 (`V2MaterialMatcher`, `V2EligibilityGate`, `V2RecommendationService`).

---

## 7. Migration Candidates (Detailed Analysis for `MOVE TO SKINFIT` & `REFACTOR`)

### A. `IndonesianTextPreprocessor` + `PreferenceInterpretationService` + `config/preference_lexicon.php` (AI-4)
- **Fungsi Aktual:** Normalisasi slang/singkatan/typo teks preferensi pengguna Indonesia/Jawa, pemisahan klausa (`splitClauses`), ekstraksi preferensi/avoid material (delegasi bigram/unigram ke `MaterialTextNormalizer`), comfort rules, fit cues.
- **Dependencies:** `MaterialTextNormalizer` (sudah tersedia 100% di `skinfit_ai.taxonomy.normalizer`), `config/preference_lexicon.php`. Dipanggil hanya oleh `ComfortProfileController::interpret`.
- **Target di `skinfit-ai`:** `src/skinfit_ai/nlp/{indonesian_preprocessor.py, preference_interpreter.py, data/preference_lexicon.json}` + endpoint `POST /api/v1/preferences/interpret`.
- **Kontrak Input/Output:** Input `{"text": str (<=500)}`; Output draft terstruktur (`preferred_materials`, `avoided_materials`, `trigger_preferences`, `fit_preferences`, `warnings`/metadata).
- **Perubahan Integrasi & Breaking Changes:** `ComfortProfileController::interpret` memanggil Python HTTP client dengan fallback lokal sementara atau mengembalikan status graceful error; harus diuji dengan seluruh kasus `tests/Unit/PreferenceTextNormalizerTest.php` dan `tests/Feature/PreferenceInterpretationApiTest.php`.

### B. `CatalogAttributeNormalizer` + `WarmthWeatherCalculator` (AI-3)
- **Fungsi Aktual:** Menormalisasi 12 atribut produk V2/V0 (`color_families`, `fit_type`, `pattern`, `seasons`, `style_tags`, `category`, `subcategory`, `formality`, `warmth`, `weather_suitability`, `material_profile`, `price_tier`).
- **Dependencies:** Tidak bergantung pada DB secara langsung (`CatalogAttributeNormalizer` hanya memproses array/model data); dipanggil oleh `V2RecommendationService`, `PreferenceAdaptationService::resolveAttributeSnapshot()`, dan `OutfitHarmonyEvaluator`.
- **Target di `skinfit-ai`:** `src/skinfit_ai/features/catalog_attributes.py` dan `src/skinfit_ai/features/warmth_weather.py`.
- **Breaking Changes & Test:** `PreferenceAdaptationService::resolveAttributeSnapshot()` menulis `attribute_snapshot` ke DB `recommendation_interactions`. Jika atribut tidak ikut dikirim ke atau dinormalisasi oleh Python pada saat penyimpanan interaksi, PHP masih perlu meneruskan snapshot bersih atau memanggil helper ringan. Wajib mem-port seluruh skenario `tests/Unit/CatalogAttributeNormalizerTest.php` sebagai golden tests Python.

### C. `OutfitHarmonyEvaluator` (AI-1)
- **Fungsi Aktual:** Evaluasi harmoni warna & pola antar-item dalam sebuah kandidat outfit (`harmony_score`, `reasons`, `warnings`).
- **Dependencies:** `CatalogAttributeNormalizer`, `config/recommendation.php['harmony_weights']`; dipanggil oleh `V2RecommendationService::rankOutfits()`.
- **Target di `skinfit-ai`:** `src/skinfit_ai/ranking/harmony.py`.
- **Catatan Arsitektur Penting:** Selama `assembleOutfits()` tetap berada di Laravel (Stage 4.3), ada dua opsi transisi:
  1. Jangka pendek: Laravel tetap menjalankan `OutfitHarmonyEvaluator` untuk kombinasi outfit hasil `assembleOutfits`, sementara Python meranking produk tunggal per pool kategori.
  2. Jangka menengah (jika evaluasi outfit dipindah ke Python): Tambahkan endpoint/field `POST /api/v1/outfits/rank` atau ekspansi kontrak Stage 5 agar Python menilai harmony kombinasi outfit tanpa mengambil alih persistence.

### D. `V2RecommendationService` Scoring Core & `V2MaterialMatcher` Scoring (`REFACTOR`)
- **Fungsi Aktual:** Menghitung skor kesesuaian material berbasis `section_role` + `contact_likelihood` (`high/medium/low`), persentase komponen, `sourcing/treatment/fiber_variant` modifiers, `decomposition_status`, serta skor lunak (`warmth`, `fit`, `preferred_colors`, `max_price`, `trigger_preferences`).
- **Kekosongan di `skinfit-ai` saat ini:** `schemas/rank.py` (`MaterialInput`) belum menampung `percentage`, modifiers, `decomposition_status`, maupun `sections[]` (keputusan B-2 & B-6 sebelumnya masih DEFERRED ke Stage 5), dan `RuleBasedV2RankingService` baru mengimplementasikan v1 diskret (`0.3 / 0.5 / 0.8`).
- **Perubahan Integrasi:**
  1. Fase 1 integrasi (kontrak v1 saat ini): Laravel tetap menjalankan `V2EligibilityGate` + `assembleOutfits()`, memanggil `POST /api/v1/rank` per kategori menggunakan `PythonRankRequestSerializer`, dan menggabungkan skor Python secara *opaque ordering* atau fusion Stage 4.4 dengan fallback ke scoring internal Laravel.
  2. Fase 2 (Stage 5 Parity Upgrade): Buka kembali keputusan B-2/B-6 untuk memasukkan `sections[]`, `percentage`, dan comfort preferences ke kontrak v2 `RankRequest`, lalu migrasi penuh logika scoring `V2RecommendationService::scoreSingleProduct()` ke `skinfit-ai` dengan golden test parity PHP↔Python.

### E. Offline ETL Pipeline (`Techcompfest-2027/data-pipeline/*`)
- **Fungsi Aktual:** Ekstraksi ASOS & WFC, normalisasi kategori/atribut/material V2, deduplikasi, integrasi ke `result_unified_data_v2.json`, validasi `material_schema_v2.schema.json`.
- **Target di `skinfit-ai`:** `src/skinfit_ai/etl/` (ekstrak reusable logic) + `tests/etl/` (port `test_integrate.py`, `test_normalizers.py`, `test_schema_v2.py`).
- **Kompatibilitas Kontrak:** Output JSON pipeline ini dikonsumsi oleh Laravel `ImportV2CatalogCommand` + `JsonArrayStreamReader`. Schema `material_schema_v2.schema.json` dan bentuk output JSON **tidak boleh berubah secara diam-diam** selama migrasi.

### F. Offline Notebooks & Annotation Evaluation (`Techcompfest-2027/notebooks/*`)
- **Fungsi Aktual:** Eksperimen TF-IDF/LSA/Content-Based/Hybrid (`01–03*.ipynb`) dan evaluasi anotasi manusia (`evaluate_human_annotations.py`).
- **Target di `skinfit-ai`:**
  - `evaluate_human_annotations.py` → `src/skinfit_ai/evaluation/human_annotations.py` (membutuhkan `numpy`, `pandas`, `scikit-learn`, siap dipindah ke modul evaluasi).
  - `01–03*.ipynb` + `data-pipeline/analysis/*.ipynb` + `results/*` → `notebooks/experiments/` & `data/experiments/`.

---

## 8. Deletion Safety Analysis (Phase E)

Berdasarkan penelusuran referensi `rg -n` pada `app/`, `config/`, `routes/`, `tests/`, `database/`, `resources/`, `app/Providers/`, dan `routes/console.php` di `Techcompfest-2027` serta `skinfit-ai`:

| Kategori Safety (Phase E) | File / Direktori | Bukti Referensi Aktual | Prasyarat / Aksi Aman |
|---|---|---|---|
| **Safe to delete** | `Techcompfest-2027/data-pipeline/__pycache__/*`, `Techcompfest-2027/notebooks/__pycache__/*`, `skinfit-ai/notebooks/.ipynb_checkpoints/*` | Tidak direferensikan kode atau test mana pun; merupakan artefak cache IDE/Python lokal | Dapat langsung dihapus / ditambahkan ke `.gitignore` kedua repo (tetap minta izin sebelum menyentuh tree) |
| **Delete after migration** | `Techcompfest-2027/data-pipeline/*` (13 `.py` scripts/tests, `schemas/`, 4 `.ipynb`), `Techcompfest-2027/notebooks/*` (`01–03*.ipynb`, `evaluate_human_annotations.py`, `results/*`) | Tidak ada referensi runtime dari `app/`, `routes/`, `config/` (hanya `config/material_aliases.php` menyebut komentar asal `data-pipeline/mappings.py`, dan `tests/taxonomy/test_taxonomy_drift.py` di `skinfit-ai` membaca `data-pipeline/mappings.py`) | Hapus dari Laravel **hanya setelah**: (1) seluruh kode & test ETL/eval dipindahkan dan lulus di `skinfit-ai`, (2) `test_taxonomy_drift.py` disesuaikan pasca gate G1, (3) tim menyepakati penutupan direktori riset di repo Laravel |
| **Delete after migration** | `IndonesianTextPreprocessor.php`, `PreferenceInterpretationService.php`, `config/preference_lexicon.php` | Direferensikan oleh `ComfortProfileController::interpret`, `PreferenceTextNormalizerTest`, `PreferenceInterpretationApiTest` | Hapus dari Laravel **hanya setelah** endpoint interpret di `skinfit-ai` terintegrasi HTTP + kontrak fallback ditentukan (atau pertahankan sebagai fallback jika policy mewajibkan degrade locally) |
| **Delete after migration** | `WarmthWeatherCalculator.php`, `CatalogAttributeNormalizer.php` (atau sebagian fungsi) | Direferensikan oleh `V2RecommendationService`, `PreferenceAdaptationService`, `OutfitHarmonyEvaluator`, `CatalogAttributeNormalizerTest` | Jangan dihapus sebelum `V2RecommendationService` & `OutfitHarmonyEvaluator` berhenti bergantung padanya dan `PreferenceAdaptationService::resolveAttributeSnapshot` memiliki kontrak snapshot baru |
| **Requires replacement** | `Techcompfest-2027/config/material_aliases.php` | Dibaca oleh `MaterialTextNormalizer.php` (`7` titik `config(...)`) | Jangan dihapus; **ganti** dengan file PHP hasil generate otomatis dari `skinfit-ai` (`taxonomy/export.py`) saat gate G1 dieksekusi |
| **Requires replacement** | Logika scoring pada `V2RecommendationService.php` & `OutfitHarmonyEvaluator.php` | Dipanggil aktif di `OutfitRecommendationController::recommendV2`, `PilotEvaluationController`, dan 6+ feature test files | Refactor menjadi orkestrator + HTTP client ke `skinfit-ai`, namun **pertahankan fallback internal** (atau mode degraded eksplisit) sebelum menghapus scoring lokal |
| **Must retain** | `V2EligibilityGate.php`, `V2OutfitPersistenceService.php`, `MaterialTextNormalizer.php` (selama dipakai `V2OutfitPersistenceService` / profile), `PreferenceAdaptationService.php` (bagian DB/idempotency/reset), `PythonRankRequestSerializer.php`, `PythonRankResponseValidator.php`, `TaxonomyVersionMismatchException.php`, `config/skinfit_python.php`, `JsonArrayStreamReader.php`, `BmkgWeatherService.php`, seluruh Controllers/Models/Requests/Commands | Merupakan source of truth Laravel, final safety boundary, DB persistence, atau kontrak integrasi lintas-repo. Di `skinfit-ai`: `UnavailableRankingService` wajib dipertahankan karena diuji secara eksplisit oleh `tests/test_api_contract.py` & `tests/test_recommendation_engine.py` | Pertahankan permanen (lakukan refactor internal terarah saja pada `PreferenceAdaptationService` & `V2RecommendationService`) |
| **Uncertain — requires manual review** | Stack V0 Laravel: `MaterialMatchingService.php`, `OutfitFilterService.php`, `OutfitRankingService.php`, `OutfitRecommendationService.php`, `RecommendationExplanationService.php`, serta endpoint `/planner`, `/outfits/recommend`, `/materials/match` | Masih terikat pada `routes/web.php`, `OutfitRecommendationController`, `MaterialController`, dan diuji aktif oleh `SkinAwareBackendTest.php`, `Fase1AndFase2HardeningTest.php`, `MaterialTextNormalizerTest.php` | Perlu keputusan pemilik proyek: apakah jalur V0 akan segera di-deprecate setelah V2 + Python aktif, atau harus tetap dipertahankan untuk kompatibilitas backward |

---

## 9. Dependency and Integration Analysis

1. **Peta Kesenjangan Kontrak Integrasi Online (Laravel ↔ `skinfit-ai`):**
   - **Belum ada HTTP Client di Laravel:** `config/skinfit_python.php` baru memuat `python_taxonomy_version`. Belum ada `SkinfitPythonClient` (Guzzle / Laravel `Http::`), konfigurasi `base_url`, `service_token`, timeout, maupun retry policy untuk request idempotent.
   - **Data Mismatch Kontrak v1 (`RankRequest`):**
     - `product_id` DB Laravel hingga `255` karakter, sedangkan `CandidateInput.product_id` Python membatasi `<= 128` karakter (penyesuaian batas ini penting bila ada ID > 128).
     - `MaterialInput` Python belum memakai `percentage`, `sourcing/treatment/fiber_variant` modifiers, `decomposition_status`, maupun `sections[]` / `contact_likelihood` (B-2 & B-6 masih DEFERRED ke Stage 5).
     - `PreferenceInput` belum membawa `trigger_preferences`, `fit_preferences`, `avoided_fits`, `breathability_preference`, `preferred_colors`, `weather_tag`, maupun agregat adaptif terverifikasi.
   - **Ketidakseimbangan Skala Skor:** Skor `0.30 / 0.50 / 0.80` di Python v1 tidak sebanding dengan skala skor V2 PHP atau adaptive `[-3.0, +3.0]`. Laravel wajib memperlakukan skor v1 sebagai *opaque rank signal* atau menggunakan normalisasi fusion yang disetujui (seperti desain Stage 4.4) sampai engine V2 parity selesai.

2. **Dependency Audit Python (`skinfit-ai`):**
   - Saat ini `pyproject.toml` sangat ramping dan aman: hanya `fastapi`, `pydantic`, `pydantic-settings`, `uvicorn[standard]` di runtime, tanpa DB driver (`sqlalchemy`/`pymysql`) sesuai invarian Stage 1.
   - **Hutang Dependency untuk Migrasi ETL & Notebooks:**
     - `data-pipeline/validate_schema_v2.py` membutuhkan `jsonschema`.
     - `notebooks/stage-4.4-*.ipynb` dan `notebooks/01–03*.ipynb` membutuhkan `pandas`, `numpy`, `matplotlib`, dan `scikit-learn` (untuk eksperimen TF-IDF/LSA).
     - Paket riset/ETL tersebut **wajib** dipisahkan ke optional dependency groups (misalnya `[dependency-groups] etl`, `eval`, `notebooks`) agar container FastAPI produksi tetap kecil, cepat startup, dan bebas dependensi ML berat.
   - **Starlette / `httpx` Warning:** `uv run pytest -q` memunculkan 1 `StarletteDeprecationWarning` terkait `httpx` vs `httpx2` di dev-dependency `TestClient` (`fastapi 0.167.0` / `starlette 1.10.0` di venv). Tidak memengaruhi runtime FastAPI.

---

## 10. RecBole and LensKit Readiness (Phase F)

Evaluasi kesiapan untuk menggunakan **RecBole** (eksperimen algoritma offline / collaborative filtering / hyperparameter) dan **LensKit** (`lenskit` — evaluasi pipeline rekomendasi offline & metrik ranking) sebagai **offline tooling**, bukan pengganti engine produksi SkinFit:

| Dimensi Evaluasi | RecBole Readiness | LensKit (`lenskit`) Readiness |
|---|---|---|
| **Kompatibilitas Python 3.12 (`3.12.16` di `.venv`)** | **BERSYARAT (Perlu Isolasi).** Baseline docs mensyaratkan Python `>=3.7` & `torch>=1.10.0`. Pada Python 3.12 wajib memakai PyTorch modern (`>=2.2.0`, disarankan `2.4+`/`2.6+` agar mendukung Py 3.12) dan diinstal *sebelum* atau menimpa kompatibilitas pin lama. | **SIAP (Native).** Rilis modern `lenskit` di PyPI mengadopsi standar SPEC 0 dengan syarat **`Python >= 3.12.5`** (cocok langsung dengan `cpython 3.12.16` di `skinfit-ai`) dan mendukung pengelolaan lewat **`uv`**. |
| **Konflik Dependency dengan `skinfit-ai`** | **TINGGI jika disatukan ke runtime.** `setup.py` RecBole membatasi **`ray>=1.13.0, <=2.6.3`**, `torch>=1.10.0`, `numpy>=1.17.2`, `scipy>=1.6.0`. Kombinasi `ray<=2.6.3` dan NumPy 2.x kerap bentrok pada Python 3.12. Menggabungkan RecBole ke environment yang sama dengan runtime FastAPI atau `lenskit` modern berisiko memecahkan resolusi dependency. | **RENDAH–SEDANG (jika memakai optional group).** Bergantung pada `numpy`, `pandas`, `scipy`, `pyarrow`, dan `torch` (tersedia mirror PyTorch CPU/GPU resmi `pypi.lenskit.org/torch/cpu/` yang ramah `uv`). Tidak berkonflik dengan FastAPI/Pydantic jika ditaruh di group `eval`. |
| **Kesesuaian Dataset (`result_unified_data_v2.json` & DB)** | **BELUM MEMADAI untuk CF murni.** RecBole berpusat pada matriks interaksi `(user_id, item_id, timestamp/rating)` atau `.inter`/`.item`. Katalog `result_unified_data_v2.json` (`29,097` item) **hanya data item tanpa histori interaksi user nyata**. CF RecBole hanya bisa dijalankan secara *meaningful* setelah ada log `recommendation_interactions` nyata yang memadai (bukan sintetis) atau memakai skenario content/hybrid item-side di luar CF klasik. | **TINGGI untuk Evaluasi Pipeline.** Struktur `ItemList` / `ItemListCollection` LensKit cocok untuk mengevaluasi output `ranked[]` (`RankResponse`) terhadap set kandidat per skenario (`Top-N` metrics seperti NDCG, Recall, HitRate, MRR) dan membandingkan Rule-Based V2 vs eksperimen TF-IDF/Hybrid. |
| **Ketersediaan Ground-Truth & Protokol Evaluasi** | Sama: tanpa human relevance labels atau real implicit feedback yang tervalidasi, eksperimen hyperparameter RecBole tidak boleh diklaim sebagai bukti performa produksi. | Modul `evaluate_human_annotations.py` di Laravel sudah menyediakan template skema anotasi manusia (`169` baris × `2` penilai, `human_relevance_annotation_*.csv`) yang menolak dijalankan sebelum skor terisi lengkap. Adapter LensKit dapat membaca output `ranked[]` dari `RuleBasedV2RankingService` begitu human relevance labels tersedia. |
| **Boundary Integrasi yang Disarankan** | **Strict Offline Isolated Environment** (`experiments/recbole/` atau venv terpisah / `--extra recbole` di luar lockfile utama jika pin Ray/NumPy bentrok). **Dilarang keras** diimpor oleh kode `skinfit_ai/api/` atau runtime inference. | **Optional Group `[dependency-groups] eval`** di `pyproject.toml`, diakses melalui `src/skinfit_ai/evaluation/lenskit_runner.py` hanya untuk CLI/test/notebook evaluasi offline. |

**Kesimpulan Phase F:**
- **LensKit** siap diadopsi lebih dulu di `skinfit-ai/src/skinfit_ai/evaluation/` (optional group `eval`) untuk menstandarkan evaluasi pipeline offline terhadap output `RuleBasedV2RankingService` dan eksperimen Content-Based/Hybrid.
- **RecBole** sebaiknya diisolasi pada environment riset terpisah (agar `ray<=2.6.3` dan `torch` tidak mencemari lockfile `skinfit-ai`) dan hanya digunakan untuk eksperimen CF offline setelah tersedia data interaksi riil atau skema `.inter`/`.item` tervalidasi.

---

## 11. Proposed Python Directory Structure (`skinfit-ai`)

Struktur yang diusulkan mempertahankan seluruh layout Stage 1–4 yang sudah teruji sembari mengisi kekosongan `etl/`, `evaluation/`, `nlp/`, dan `ranking/` tanpa memasukkan dependency berat ke jalur online FastAPI:

```text
skinfit-ai/
├── pyproject.toml                       # Core minimal (fastapi, pydantic, uvicorn); extra groups: etl, eval, notebooks
├── docs/
│   └── AI/cross-repository-ai-audit/
│       └── MIGRATION_AUDIT_REPORT.md
├── src/skinfit_ai/
│   ├── config.py                        # Stage 1 Settings (unchanged boundary)
│   ├── api/                             # FastAPI factory, middleware, /health, /ready, /api/v1/{rank,preferences/interpret,...}
│   ├── dependencies/                    # Auth & DI providers
│   ├── exceptions/                      # Structured ApiError responses
│   ├── schemas/                         # Pydantic v2 contracts (v1 frozen + v2 extensions)
│   ├── taxonomy/                        # Stage 2 Canonical Taxonomy Owner + export.py (PHP snapshot generator)
│   ├── nlp/                             # [MIGRATED AI-4] indonesian_preprocessor.py, preference_interpreter.py, data/preference_lexicon.json
│   ├── features/
│   │   ├── material_features.py         # Existing + percentage/modifier/section extractors
│   │   ├── catalog_attributes.py        # [MIGRATED AI-3] CatalogAttributeNormalizer
│   │   ├── warmth_weather.py            # [MIGRATED AI-3] WarmthWeatherCalculator
│   │   └── contextual_aggregation.py    # Existing Stage 4 contextual aggregation
│   ├── ranking/
│   │   ├── service.py                   # RankingService protocol + UnavailableRankingService
│   │   ├── rule_based.py                # Upgrade from v1 heuristic -> V2 parity engine (with Laravel golden parity)
│   │   ├── harmony.py                   # [MIGRATED AI-1] OutfitHarmonyEvaluator
│   │   ├── preference_inference.py      # Existing Stage 4 adaptive threshold inference
│   │   └── experiments/                 # [MIGRATED/ISOLATED] Content-Based, TF-IDF/LSA, Hybrid (experimental only)
│   ├── etl/                             # [MIGRATED data-pipeline]
│   │   ├── mappings.py                  # Non-material catalog mappings (reads taxonomy from skinfit_ai.taxonomy)
│   │   ├── extractors.py
│   │   ├── filter.py
│   │   ├── normalize.py
│   │   ├── integrate.py
│   │   ├── validate.py
│   │   ├── material_v2_parser.py
│   │   ├── validate_schema_v2.py
│   │   ├── schemas/material_schema_v2.schema.json
│   │   └── sources/asos/                # audit.py, classify.py, classify_products.py, deduplicate.py, extract_details.py
│   └── evaluation/                      # [MIGRATED + NEW]
│       ├── human_annotations.py         # From Techcompfest-2027/notebooks/evaluate_human_annotations.py
│       ├── lenskit_runner.py            # Offline ranking evaluation pipeline (requires [eval] extra)
│       └── recbole_bridge.py            # Offline .inter/.item exporter for isolated RecBole workspace
├── tests/
│   ├── taxonomy/                        # Existing Stage 2 golden & parity tests
│   ├── etl/                             # [MIGRATED] test_integrate.py, test_normalizers.py, test_schema_v2.py
│   ├── nlp/                             # Parity tests vs PHP PreferenceTextNormalizerTest
│   ├── features/                        # Parity tests vs PHP CatalogAttributeNormalizerTest
│   ├── evaluation/                      # Tests untuk human_annotations + LensKit offline wrapper
│   ├── test_api_contract.py             # Existing Stage 3 frozen contract tests
│   ├── test_cross_repo_harness.py       # Existing Stage 4.2.5 CLI bridge
│   ├── test_contextual_preference.py    # Existing Stage 4 unit tests
│   └── test_recommendation_engine.py    # Expand with V2 PHP parity golden tests
├── notebooks/
│   ├── experiments/                     # [MIGRATED] 01–03, stage-4.4-*, data-pipeline/analysis/*.ipynb
│   └── results/                         # Annotation templates & evaluation CSVs
├── experiments/
│   └── recbole/                         # Isolated RecBole pyproject/venv & configs (terpisah dari runtime dependency lock)
└── tools/golden/                        # Existing PHP-Python golden extraction & generation tools
```

---

## 12. Recommended Safe Migration Sequence

Urutan migrasi dirancang bertahap agar fungsi produksi di `Techcompfest-2027` tidak pernah putus dan pekerjaan lokal teammate tidak tertimpa:

1. **Step 0 — Commit Hygiene & Baseline Lock (Prasyarat Sebelum Migrasi):**
   - Koordinasikan commit/staging terpisah atas pekerjaan lokal yang belum di-commit di `Techcompfest-2027` (khususnya `config/recommendation.php`, `PreferenceAdaptationService.php`, `routes/web.php`, pilot-eval) serta initial commit baseline `skinfit-ai`.

2. **Step 1 — Migrasi Offline ETL, Notebooks & Evaluation (`Techcompfest-2027` → `skinfit-ai`):** *(Risiko terendah terhadap produksi Laravel)*
   - Pindahkan `data-pipeline/*`, `notebooks/*`, `evaluate_human_annotations.py`, dan `notebooks/results/*` ke `skinfit-ai/src/skinfit_ai/etl/`, `tests/etl/`, `src/skinfit_ai/evaluation/`, `notebooks/experiments/`.
   - Hubungkan `etl/mappings.py` agar membaca kamus material dari `skinfit_ai.taxonomy` (menghapus duplikasi kamus Python).
   - Pastikan output `result_unified_data_v2.json` tetap 100% sesuai `material_schema_v2.schema.json` dan `ImportV2CatalogCommand` Laravel.
   - Verifikasi seluruh test ETL + drift lulus di `skinfit-ai` sebelum menandai direktori lama di Laravel sebagai deprecated.

3. **Step 2 — Gate G1 Ownership Transfer Taxonomy & Snapshot Generation:**
   - Jalankan workflow `skinfit_ai.taxonomy.export` (dengan approval G1) untuk memindahkan `ownership` pada `material_taxonomy.manifest.json` ke `"skinfit-ai"`.
   - Generate ulang `Techcompfest-2027/config/material_aliases.php` dari JSON canonical `skinfit-ai` dan tandai file PHP tersebut sebagai generated read-only snapshot.

4. **Step 3 — Migrasi Stateless Feature & NLP Modules (AI-3 & AI-4) dengan Golden Parity:**
   - Port `IndonesianTextPreprocessor`, `PreferenceInterpretationService`, `preference_lexicon` ke `skinfit_ai.nlp` dan buktikan 100% parity terhadap `PreferenceTextNormalizerTest` via golden fixtures dari PHP.
   - Port `CatalogAttributeNormalizer` + `WarmthWeatherCalculator` ke `skinfit_ai.features` dan buktikan parity terhadap `CatalogAttributeNormalizerTest`.
   - Tambahkan endpoint internal terautentikasi (mis. `POST /api/v1/preferences/interpret` & `POST /api/v1/catalog/normalize`) dengan skema Pydantic ketat.

5. **Step 4 — Laravel HTTP Client Integration (Ranking-Only v1 + Safe Fallback):**
   - Implementasikan `SkinfitPythonClient` di Laravel (konfigurasi URL, `X-Service-Token`, timeout pendek, fallback ke ranking internal Laravel jika timeout/`503`/`409`).
   - Sambungkan `V2RecommendationService` (jalur pool ranking) menggunakan `PythonRankRequestSerializer` & `PythonRankResponseValidator` yang sudah teruji di harness 4.2.5.
   - Pertahankan `V2EligibilityGate`, `assembleOutfits()`, dan `V2OutfitPersistenceService` sepenuhnya di Laravel.

6. **Step 5 — Rule-Based V2 Full Parity Upgrade + Contract v2 (`sections`, `percentage`, `comfort`, `adaptive`):**
   - Setelah kontrak v1 stabil di integrasi nyata, buka keputusan B-2/B-5/B-6 bersama pemilik proyek untuk mengirim `sections[]`, `percentage`, modifiers, dan ringkasan adaptif agregat (`contextual_aggregation` + `preference_inference`).
   - Implementasikan engine parity penuh di `RuleBasedV2RankingService` (termasuk material weighting `V2MaterialMatcher` dan jika disepakati `OutfitHarmonyEvaluator`) dan buktikan kesamaan deterministik dengan `V2RecommendationService` PHP.

7. **Step 6 — Offline Evaluation Framework (`LensKit`) & Experimentation (`RecBole`):**
   - Aktifkan optional group `[eval]` (`lenskit`) di `skinfit-ai` dan integrasikan dengan `evaluation/human_annotations.py`.
   - Gunakan `experiments/recbole/` terpisah hanya setelah tersedia data interaksi atau skema eksperimen offline yang valid, serta kumpulkan **human relevance labels** sebelum melaporkan metrik efektivitas seperti Precision@K atau NDCG@K.

8. **Step 7 — Controlled Cleanup di `Techcompfest-2027`:**
   - Hapus `data-pipeline/`, `notebooks/`, serta class AI yang telah sepenuhnya digantikan + memiliki fallback aman di Laravel (kecuali V0 jika masih disepakati dipertahankan sementara).

---

## 13. Risk Assessment

1. **Conflation of Heuristic v1 with Full V2 Parity (Critical):** `RuleBasedV2RankingService` di `skinfit-ai` saat ini hanya memberi skor `0.3 / 0.5 / 0.8` berdasarkan ada/tidaknya term preferred/unknown. Jika langsung disambungkan ke Laravel tanpa diperlakukan sebagai opaque score atau sebelum Stage 5 parity selesai, kualitas rekomendasi akan turun dibanding `V2RecommendationService` PHP (yang sudah memakai persentase, section contact likelihood, trigger, fit, warna, harga, dan harmony).
2. **Taxonomy & Lexicon Drift Selama Transisi (High):** Selama `config/material_aliases.php`, `data-pipeline/mappings.py`, dan `material_taxonomy.json` masih ada berdampingan tanpa CI lintas-repo otomatis, pengeditan di satu repo dapat memicu mismatch (`409 taxonomy_version_mismatch`) atau celah avoided materials.
3. **Konflik Merge dengan Local Uncommitted Work di `Techcompfest-2027` (High):** `config/recommendation.php`, `PreferenceAdaptationService.php`, `routes/web.php`, dan modul pilot-eval belum di-commit. Refactoring di Laravel sebelum commit/freeze dapat menimpa perubahan P0/idempotency.
4. **Dependency Bloat & Konflik RecBole `ray<=2.6.3` / `torch` (High):** Memasang RecBole ke environment utama FastAPI akan membawa PyTorch, Ray lama, dan potensi konflik NumPy 2.x pada Python 3.12, meningkatkan ukuran image dan risiko crash dependency.
5. **Erosi Safety Boundary jika Python Dipanggil Tanpa Re-Validation (Critical):** Jika panggilan HTTP Laravel ke `skinfit-ai` tidak selalu melewati `V2EligibilityGate`, `PythonRankResponseValidator`, dan `V2OutfitPersistenceService`, kandidat tidak terverifikasi atau mengandung avoided material bisa lolos ke user.
6. **Klaim Metrik Evaluasi Prematur (Medium):** Template anotasi manusia (`169` baris × `2` penilai) mensyaratkan kelengkapan label manusia sebelum menghitung Precision@3/NDCG@3; mempublikasikan angka metrik efektivitas dari data sintetis atau mock akan menyesatkan validasi riset.
7. **Ketiadaan Test Runtime Laravel di Lingkungan Audit Ini (Medium):** Suite PHPUnit Laravel belum dieksekusi dalam audit ini demi menjaga DB development; diperlukan eksekusi terisolasi sebelum dan sesudah tiap langkah refactor di `Techcompfest-2027`.

---

## 14. Required Regression Tests

Setiap tahap migrasi wajib menjaga dan menambah test regresi berikut:

1. **Di `skinfit-ai` (Existing & New):**
   - Pertahankan 100% pass pada `tests/taxonomy/*` (termasuk `test_dataset_parity.py` dan `test_taxonomy_drift.py` dengan `SKINFIT_LARAVEL_REPO`), `tests/test_api_contract.py`, `tests/test_cross_repo_harness.py`, `tests/test_contextual_preference.py`, `tests/test_recommendation_engine.py`.
   - **Baru (`tests/etl/`):** Port `test_integrate.py`, `test_normalizers.py`, `test_schema_v2.py` untuk menjamin output JSON katalog tetap valid terhadap `material_schema_v2.schema.json`.
   - **Baru (`tests/nlp/`):** Golden parity test `IndonesianTextPreprocessor` + `PreferenceInterpretationService` terhadap expected outputs dari `PreferenceTextNormalizerTest.php`.
   - **Baru (`tests/features/`):** Golden parity test `CatalogAttributeNormalizer` + `WarmthWeatherCalculator` terhadap `CatalogAttributeNormalizerTest.php`.
   - **Baru (`tests/ranking/`):** Parity test V2 scoring lengkap (section weighting, contact likelihood, percentage, soft signals, tie-break deterministik) terhadap output aktual `V2RecommendationService` PHP.
   - **Static Gates:** `uv run ruff check src tests` (resolusi 26 E501/lint debt di `tests/taxonomy` & `notebooks`), `uv run mypy src tests` (`strict` zero errors).

2. **Di `Techcompfest-2027` (Laravel):**
   - Pertahankan dan jalankan di CI/isolasi DB: `PythonContractHarnessTest`, `V2EligibilityEvaluationTest`, `V2MatchingRankingEvaluationTest`, `V2OutfitPersistenceTest`, `V2RecommendationEngineTest`, `V2P0IntegrationTest`, `RecommendationInteraction{Idempotency,Concurrency,MySqlConcurrency}Test`, `PreferenceTextNormalizerTest`, `CatalogAttributeNormalizerTest`, `OutfitHarmonyEvaluatorTest`, `PilotEvaluationHarnessTest`.
   - **Baru (Saat Step 4 Integrasi):** HTTP fake tests (`Http::fake`) untuk `SkinfitPythonClient`: timeout fallback, `503` fallback ke ranking internal, `409 taxonomy_version_mismatch` fail-safe logging & fallback, `401` handling, dan verifikasi invariant bahwa produk ineligible/avoided tidak pernah dikembalikan ke user meski disisipkan pada mock response Python.

---

## 15. Final Recommendations & Decisions Requiring Approval

### Rekomendasi Tindakan Segera
1. **Jangan jalankan RecBole di environment runtime `skinfit-ai`:** Gunakan `experiments/recbole/` terpisah, sedangkan **LensKit (`lenskit`)** ditempatkan pada `[dependency-groups] eval` untuk evaluasi ranking offline.
2. **Mulai migrasi dari modul paling rendah risiko dan bebas ketergantungan HTTP online:** pindahkan `data-pipeline/` dan `notebooks/` + `evaluate_human_annotations.py` ke `skinfit-ai` terlebih dahulu (Step 1), lalu aktifkan gate G1 ownership taxonomy (Step 2).
3. **Pisahkan kontrak v1 (ranking pool + fallback) dari upgrade V2 parity penuh (Stage 5):** sambungkan Laravel HTTP client dengan fallback aman terlebih dahulu sebelum merombak `MaterialInput` dan scoring V2, agar integrasi end-to-end segera teruji tanpa memblokir stabilitas backend.

### Daftar Keputusan yang Membutuhkan Persetujuan Pemilik Proyek
1. **Status Git Baseline Sebelum Eksekusi:** Persetujuan strategi commit untuk mengamankan perubahan lokal (`feat/data-normalization`) di `Techcompfest-2027` dan membuat initial commit di `skinfit-ai` sebelum memindahkan file apa pun.
2. **Deprecate vs Retain Legacy V0 Stack:** Apakah layanan & route V0 (`MaterialMatchingService`, `OutfitRecommendationService`, `OutfitFilterService`, `OutfitRankingService`, `/planner`, `/materials/match`) dipertahankan selama transisi atau dijadwalkan untuk dihapus pasca-integrasi V2 + Python.
3. **Waktu Eksekusi Gate G1 (`ownership = "skinfit-ai"`):** Persetujuan memindahkan master edit taxonomy ke `skinfit-ai/src/skinfit_ai/taxonomy/` dan mengonversi `Techcompfest-2027/config/material_aliases.php` menjadi file generated read-only.
4. **Batas Penempatan AI-4 (`PreferenceInterpretationService`) & Fallback:** Apakah saat Python service tidak tersedia (`503`/timeout), endpoint `/profile/comfort/interpret` boleh mengembalikan pesan layanan interpretasi sementara tidak tersedia (UI tetap memungkinkan input profil manual), atau apakah copy tipis PHP harus dipertahankan sebagai fallback.
5. **Kontrak HTTP v2 (Membuka Kembali B-2, B-5, B-6, & O-2):** Persetujuan pengiriman `sections[]`, `percentage`, modifiers, `comfort_preferences`, dan agregat `UserAdaptiveWeight` ke `POST /api/v1/rank`, serta batas maksimum `product_id` (`255` vs `128`).
6. **Kepemilikan Jangka Panjang `OutfitHarmonyEvaluator` (AI-1):** Apakah AI-1 tetap dipanggil oleh `assembleOutfits()` di Laravel atau akan dibungkus ke kontrak `outfits/rank` di Python pada Stage 5+.
7. **Jadwal Penghapusan `data-pipeline/` dan `notebooks/` dari `Techcompfest-2027`:** Persetujuan kapan direktori offline Python di repo Laravel aman dihapus setelah lulus verifikasi penuh di `skinfit-ai`.

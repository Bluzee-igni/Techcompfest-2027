# Arsitektur Sistem AI — Skin-Aware Fashion Assistant

Dokumen ini menjelaskan arsitektur aktual sistem AI (ETL katalog V1/V2 yang kini berada di `skinfit-ai/src/skinfit_ai/etl/`, Material Schema V2, serta mesin rekomendasi rule-based V0/V2 + AI-1 s.d. AI-4 yang saat ini masih berjalan di Laravel `Techcompfest-2027`). Untuk batas target arsitektur pemisahan Laravel ↔ FastAPI, lihat [`../architecture.md`](../architecture.md).

---

## 1. Diagram Alur Data Aktual (End-to-End)

```mermaid
flowchart TD
    subgraph OFFLINE ["Offline Data Pipeline (Python 3 — src/skinfit_ai/etl/)"]
        RAW["ASOS CSV (30.845) & WFC JSON (2.938)"] --> NORM["normalize.py + integrate.py"]
        NORM --> V1["unified_catalog.json (29.097 V1)"]
        V1 --> V2PARSE["material_v2_parser.py + validate_schema_v2.py"]
        V2PARSE --> V2JSON["result_unified_data_v2.json (29.097 V2)"]
    end

    subgraph LARAVEL ["Monolith Laravel (Rule-Based AI Engine)"]
        V2JSON -->|"catalog:import-v2 (streaming + flock)"| DB_V2["v2_products / sections / components"]
        USER["User Browser (React + Inertia)"] -->|"POST /profile/comfort/interpret"| AI4["AI-4: IndonesianTextPreprocessor + PreferenceInterpretationService"]
        AI4 -->|"Stateless draft (konfirmasi user)"| USER
        USER -->|"PUT /profile/comfort"| PROF_CTRL["ComfortProfileController + MaterialTextNormalizer"]
        PROF_CTRL --> DB_PROF["comfort_profiles"]

        USER -->|"POST /planner/v2/recommendations"| REC_SVC["V2RecommendationService"]
        DB_PROF --> REC_SVC
        DB_V2 -->|"DB::table range-chunk scan"| REC_SVC
        BMKG["BmkgWeatherService / weather_snapshots"] --> REC_SVC
        REC_SVC --> GATE["V2EligibilityGate (Fail-Closed)"]
        GATE --> MATCH["V2MaterialMatcher (Contact Likelihood)"]
        MATCH --> AI3["AI-3: CatalogAttributeNormalizer + WarmthWeatherCalculator"]
        AI3 --> AI2_SCORE["AI-2: PreferenceAdaptationService (Bounded [-3,+3])"]
        AI2_SCORE --> AI1["AI-1: OutfitHarmonyEvaluator + Deterministic Ranking"]
        AI1 -->|"JSON (reasons, warnings, missing_data, evidence)"| USER

        USER -->|"POST /recommendations/interactions"| AI2_INT["RecommendationInteractionController"]
        AI2_INT --> DB_ADAPT["recommendation_interactions + user_adaptive_weights"]
        DB_ADAPT --> AI2_SCORE

        USER -->|"POST /outfits/v2"| PERSIST["V2OutfitPersistenceService (Re-verify Gate + Avoided + SHA-256)"]
        PERSIST --> DB_OUT["outfits (catalog_version = v2)"]
    end
```

---

## 2. Data Pipeline & Material Schema V2 (`src/skinfit_ai/etl/`)

### 2.1 Sumber Dataset & Prinsip *No Guessing*

| Dataset | Lokasi Mentah | Input | Output Terproses |
|---|---|---:|---|
| **Baseline V0** | `database/data/{garments,materials,regions}.json` | 18 pakaian, 12 material, 27 wilayah | Seed aktif V0 (`garments`, `materials`, `regions`). |
| **ASOS E-Commerce** | `storage/app/datasets/asos/raw/products_asos.csv` | `30.845` baris (`29.757` unik) | **`27.148`** accepted (`one_piece`: `10.884`, `top`: `7.806`, `outer`: `6.203`, `bottom`: `2.255`), `2.591` excluded, `18` `review.json` (17 *corset*, 1 *co-ord* ambigu). |
| **Women's Fashion Catalog (WFC)** | `storage/app/datasets/womens-fashion-catalog/raw/products.json` | `2.938` produk | **`1.949`** filtered (`one_piece`: `820`, `top`: `451`, `outer`: `341`, `bottom`: `284`, `shoes`: `53`), `989` rejected. |
| **Unified V1 & V2** | `storage/app/datasets/unified/processed/` | `29.097` produk (`0` duplikat terkonfirmasi) | `unified_catalog.json` (V1, 22 key) & `result_unified_data_v2.json` (V2, 26 key, `35.102` sections, `52.772` komponen). |

**Prinsip Kualitas Ketat:**
1. **Tanpa Tebakan (*No Guessing*):** Atribut kosong tetap `null`/`[]`; `texture`, `weight_class`, dan `breathability_note` **tidak pernah disimpulkan** dari nama kain atau foto.
2. **Pemisahan Provenance 4 Tingkat:** (1) diekstrak sumber (`source_text`, `source_url`), (2) dinormalisasi pipeline (`canonical_material`, `taxonomy_status`), (3) diverifikasi manual (`verified_at` + `verification_evidence`), (4) belum memadai (`unverifiable`/`needs_review`).
3. **Asimetri Lintas Sumber (Dipertahankan Apa Adanya):** ASOS (`93,3%`) memiliki `brand` `99,90%` namun `0%` untuk `fit_type`, `pattern`, `style_tags`, `seasons`, dan `price_currency`; WFC (`6,7%`) memiliki `price_currency = USD`, `fit_type` (`90,2%`), `pattern` (`97,2%`), `style_tags` (`100%`), `seasons` (`99,3%`), namun `brand = null` (`vendor = Trendsi` adalah agregator).

### 2.2 Komponen Pipeline Python

| File | Fungsi |
|---|---|
| [`src/skinfit_ai/etl/mappings.py`](../../src/skinfit_ai/etl/mappings.py) | Skema 22 atribut V1, `CANONICAL_FIBER_TAXONOMY`, `FIBER_ALIAS_MAP`, `UNCERTAIN_FIBER_TERMS`, `MATERIAL_CLASS_MAP` (9 kelas), `FIBER_DECOMPOSITION_MAP` (modifier `sourcing`, `treatment`, `fiber_variant`), dan `decompose_canonical_fiber()`. |
| [`src/skinfit_ai/etl/extractors.py`](../../src/skinfit_ai/etl/extractors.py) | Pembersihan HTML/teks, ekstraksi atribut murni, dan resolusi provenance serat. |
| [`src/skinfit_ai/etl/normalize.py`](../../src/skinfit_ai/etl/normalize.py) & [`integrate.py`](../../src/skinfit_ai/etl/integrate.py) | Normalisasi ASOS/WFC, penggabungan deterministik, deteksi duplikasi 3-tingkat, dan pembentukan `material_review_queue.json` (`26` item tinjauan manual: `18` `elastane >= 50%`, `5` WFC `>100%`, `2` duplikat komponen, `1` multi-panel). |
| [`src/skinfit_ai/etl/material_v2_parser.py`](../../src/skinfit_ai/etl/material_v2_parser.py) & [`validate_schema_v2.py`](../../src/skinfit_ai/etl/validate_schema_v2.py) | Parser multi-section deterministik dan validator 4-kategori terhadap [`material_schema_v2.schema.json`](../../src/skinfit_ai/etl/schemas/material_schema_v2.schema.json) (JSON Schema Draft 2020-12). |
| [`tests/etl/test_normalizers.py`](../../src/skinfit_ai/etl/test_normalizers.py), [`test_integrate.py`](../../src/skinfit_ai/etl/test_integrate.py), [`test_schema_v2.py`](../../src/skinfit_ai/etl/test_schema_v2.py) | Suite `41` unit/regression tests. |

### 2.3 Taksonomi Material & Aturan Non-Kolisi

- **Alias Terverifikasi (`0` ko-okurensi intra-record):** `spandex → elastane`, `metallised fibres → metallic fibres`, `real leather → leather`, `vegan leather → faux leather`, `Tencel lyocell → lyocell`, `flax → linen`, `cellulose acetate → acetate`, `polyvinylchloride → pvc`, `polybutylene terephthalate → pbt`, `pu → polyurethane`, `lurex metallic fibre → metallic fibres`.
- **Istilah Tidak Digabung Otomatis (`UNCERTAIN_FIBER_TERMS` / Collision Guard):**
  - `rayon` tidak digabung ke `viscose` (ko-okurensi pada `10` produk berjumlah `100%`).
  - `nylon` tidak digabung ke `polyamide` (ko-okurensi pada `20` produk ASOS).
  - `tencel` tanpa kata `lyocell` ditahan (dapat berarti Lyocell atau Modal).
  - `lycra` / `lycra elastane` dan `elastic` ditolak dari auto-alias karena ko-okurensi intra-produk dengan `elastane` (`asos_121184336`, `asos_128138941`).
  - `faux suede` dipisahkan tegas dari `suede`.

### 2.4 Material Schema V2 (`material_sections[]` & `eligibility`)

- **Pemetaan `section_role`:** `primary_shell` (`Main`, `Body`, `Shell`, `Self`), `outer_panel` (`Shell 1/2/3`, `Main 2/3`, `Top`, `Bottom`, `Sleeve`, `Skirt`, `Bodice`), `lining` (`Lining`, `Body lining`, `Sleeve lining`, `Inner`, `Cup/Gusset/Hood liner`), `insulation` (`Padding`, `Insulation`, `Wadding`, `Filling`), `coating_or_backing` (`Coating`, `Backing`), `trim_or_detail` (`Trim`, `Collar`, `Cuff`, `Rib`, `Embroidery`, `Elastic`, `Waistband`, dll.), `footwear_part` (`Upper`, `Sole`), dan `unknown` untuk label tidak dikenal.
- **Estimasi `contact_likelihood` (Konservatif):** `likely_direct`, `possible_direct`, `unlikely_direct`, `unknown`.
- **Distribusi `material_eligibility` pada `29.097` Produk Aktual:**
  - Lolos Eligibility Gate: `verified_eligible` = **`0`**, `valid_unverified` = **`28.746`** (`28.743` kategori outfit + `3` `shoes`).
  - Ditolak Gate (`351` produk): `insufficient_material_data` (`240`), `quarantined_unresolved` (`95`), `requires_schema_support` (`9`), `source_error_blocked` (`7`).
- **Syarat Wajib `verified_eligible`:** Minimal `1` section, seluruh section `verified_manual` dan `complete_100`, `0` komponen `uncertain`/`unrecognized`, `0` `unmapped_fragments`, `verification_method` sah, `verified_at` ISO-8601, `verification_evidence` nyata, serta `formal_verification.status == "ratified"` (tidak aktif pada fixture simulasi).

---

## 3. Arsitektur Mesin Rekomendasi & Komponen P0 (Monolith Laravel)

Seluruh logika AI produksi berjalan di dalam monolith Laravel tanpa LLM, tanpa deep learning, dan tanpa microservice Python terpisah.

### 3.1 Importer Katalog & Guardrail Inti V2

- **Streaming Importer ([`ImportV2CatalogCommand.php`](../../../Techcompfest-2027/app/Console/Commands/ImportV2CatalogCommand.php), [`JsonArrayStreamReader.php`](../../../Techcompfest-2027/app/Services/Catalog/JsonArrayStreamReader.php)):** Membaca `result_unified_data_v2.json` (`~171 MB`) secara streaming 64 KB per chunk, menyimpan secara atomik dalam satu `DB::transaction()` via bulk upsert/insert, serta dilindungi `flock` untuk mencegah konkurensi impor ganda.
- **Eligibility Gate ([`V2EligibilityGate.php`](../../../Techcompfest-2027/app/Services/Recommendation/V2/V2EligibilityGate.php)):** *Fail-closed*; hanya meloloskan `verified_eligible` (wajib `formal_verification_status === 'ratified'`) dan `valid_unverified` (dengan `verification_notice` non-lab eksplisit). Semua status lain, `null`, atau tak dikenal ditolak sebelum seleksi kandidat.
- **Material Matcher ([`V2MaterialMatcher.php`](../../../Techcompfest-2027/app/Services/Recommendation/V2/V2MaterialMatcher.php)):** Mengevaluasi `avoided_materials` dan `preferred_materials` per section. Material dihindari pada `likely_direct`, `possible_direct`, atau `unknown` selalu memicu *hard exclude*; pada `unlikely_direct` memberi penalti `-10.0` (atau *hard exclude* jika `strict_exclude_all_layers = true`). Komponen `uncertain` ditolak secara konservatif.
- **Orkestrator V2 ([`V2RecommendationService.php`](../../../Techcompfest-2027/app/Services/Recommendation/V2/V2RecommendationService.php)):**
  - Memindai `v2_products` secara bertahap dengan `DB::table()` range-chunk (`whereBetween`, ukuran chunk `1000`), menerapkan Eligibility Gate + seluruh hard filter sebelum seleksi top-`M` (`M = 15` per kategori `top`, `bottom`, `outer`, `one_piece`), lalu menghidrasi Eloquent penuh hanya untuk `<= 60` kandidat pemenang pool.
  - Merakit outfit anti-duplikasi (`product_id` unik), mengurutkan secara deterministik (`internal_score DESC`, `sort_key ASC`), dan **tidak pernah** menampilkan skor internal sebagai persentase kenyamanan.
  - Mendukung `mode`: `personalized` vs `browse`, serta `evaluation_mode`: `complete` vs `baseline_weather_activity` (mode baseline menonaktifkan preferensi lunak, harmoni, dan bobot adaptif, tetapi tetap menegakkan `V2EligibilityGate` dan seluruh hard filter keamanan).
  - Konteks cuaca berasal dari [`BmkgWeatherService.php`](../../../Techcompfest-2027/app/Services/Weather/BmkgWeatherService.php) (`weather_tag`: `hot_humid`, `mild`, `cool_windy`, `rainy`; `weather_source_type`: `actual` vs `fallback_mild`).

### 3.2 Implementasi Kebutuhan P0 (AI-1 s.d. AI-4)

| Modul | Layanan & Konfigurasi | Ringkasan Logika |
|---|---|---|
| **AI-1: Rule-Based Mix & Match** | [`OutfitHarmonyEvaluator.php`](../../../Techcompfest-2027/app/Services/Recommendation/OutfitHarmonyEvaluator.php), [`config/recommendation.php`](../../../Techcompfest-2027/config/recommendation.php) | Evaluasi harmoni warna & pola antar-item (`harmony_weights` dalam `[-3.0, +2.5]`), selalu subordinat terhadap bobot material (`20.0`) dan layering konteks (`5.0`), dijalankan setelah hard filter (`avoided_materials`, `avoided_fits`, `strict_price_filter`, `exclude_product_ids`). Atribut `unknown` netral (`0` penalti). |
| **AI-2: Personalisasi Adaptif** | [`PreferenceAdaptationService.php`](../../../Techcompfest-2027/app/Services/Recommendation/PreferenceAdaptationService.php), [`RecommendationInteractionController.php`](../../../Techcompfest-2027/app/Http/Controllers/RecommendationInteractionController.php) | Mendukung 5 interaksi (`selected: +0.50`, `liked: +0.75`, `replaced_source: -0.50`, `replaced_target: +0.50`, `rejected: -0.50`, `disliked: -0.75`). Penolakan tunggal ringan; penolakan beruntun (`consecutive_negative_count >= 3`) menerapkan langkah `-1.00`; interaksi positif me-reset hitungan negatif. Di-clamp pada `[-3.00, +3.00]` per atribut dan per produk. **Tidak pernah mengubah `comfort_profiles` atau hard filter**; preferensi eksplisit user selalu menang atas bobot adaptif negatif. |
| **AI-3: Normalisasi Atribut Katalog** | [`CatalogAttributeNormalizer.php`](../../../Techcompfest-2027/app/Services/Catalog/CatalogAttributeNormalizer.php), [`WarmthWeatherCalculator.php`](../../../Techcompfest-2027/app/Services/Catalog/WarmthWeatherCalculator.php) | Memetakan 12 atribut PRD AI-3 dengan provenance (`catalog` / `computed` / `unknown`) + `missing_data[]`. `warmth` $\in$ `{light, moderate, warm, unknown}`; `weather_suitability` $\in$ `{suitable, caution, unsuitable, unknown}`. Pada V2, atribut fisik yang tidak ada di sumber (`texture`, `weight_class`, `breathability`, `warmth`, `weather_suitability`) konsisten bernilai `unknown`. |
| **AI-4: Normalisasi Teks Preferensi** | [`IndonesianTextPreprocessor.php`](../../../Techcompfest-2027/app/Services/Normalization/IndonesianTextPreprocessor.php), [`PreferenceInterpretationService.php`](../../../Techcompfest-2027/app/Services/Normalization/PreferenceInterpretationService.php), [`MaterialTextNormalizer.php`](../../../Techcompfest-2027/app/Services/Normalization/MaterialTextNormalizer.php), [`config/preference_lexicon.php`](../../../Techcompfest-2027/config/preference_lexicon.php), [`config/material_aliases.php`](../../../Techcompfest-2027/config/material_aliases.php) | Menangani 6 ragam bahasa Indonesia (formal, informal, singkatan, typo non-material, sehari-hari, Jawa), deteksi negasi klausa, dan deteksi ambiguitas (`needs_confirmation = true`). Token serat didelegasikan ke `MaterialTextNormalizer` secara *fail-closed* (typo material seperti `polyestr` atau istilah `lycra` tidak ditebak otomatis). Bersifat stateless pra-simpan. |

### 3.3 Persistence V2 & Kompatibilitas V0

- [`V2OutfitPersistenceService.php`](../../../Techcompfest-2027/app/Services/Recommendation/V2/V2OutfitPersistenceService.php) mengevaluasi ulang `V2EligibilityGate`, `avoided_materials` (fail-closed `422` bila ada istilah `unresolved`), dan aturan komposisi 7 `outfit_type` (`top_bottom`, `top_bottom_outer`, `one_piece`, `one_piece_outer`, `top`, `bottom`, `outer`) sebelum menyimpan ke `outfits` (`catalog_version = 'v2'`).
- Idempotensi dijaga oleh `v2_fingerprint` (SHA-256 unik per user, daftar `v2_product_ids` terurut, `activity`, `region_code`) di dalam `DB::transaction()` (`201 Created` `status: 'created'` / `200 OK` `status: 'existing'`).
- Seluruh alur V0 (`GET /planner`, `POST /outfits`, `selected_garment_ids`, `GarmentCard`, `POST /feedback`) tetap terisolasi dengan `catalog_version = 'v0'`.

---

## 4. Skema Database & Kontrak API Aktual

### 4.1 Tabel Database Utama AI

| Tabel | Kolom Kunci AI |
|---|---|
| `v2_products` | `product_id` (unik), `source_dataset`, `category`, `brand`, `price_amount`, `price_currency`, `color_families` (JSON), `fit_type`, `pattern`, `style_tags`, `seasons`, `material_eligibility`, `catalog_eligibility`, `formal_verification_status`. |
| `v2_material_sections` & `v2_material_components` | `section_id`, `section_role`, `contact_likelihood`, `composition_total`, `composition_completeness`, `verification_status`; `canonical_material`, `material_class`, `percentage`, `base_fiber`, modifier (`sourcing`, `treatment`, `fiber_variant`), `taxonomy_status`, `decomposition_status`. |
| `comfort_profiles` | `trigger_preferences`, `fit_preferences`, `avoided_fits`, `breathability_preference`, `preferred_materials`, `avoided_materials`, `preferred_colors`, `max_price`, `strict_price_filter`, `strict_exclude_all_layers`, `notes`. |
| `outfits` | `catalog_version` (`v0` \| `v2`), `selected_garment_ids` (V0), `selected_v2_product_ids` (V2), `v2_context` (JSON), `v2_fingerprint` (SHA-256 unik), `recommendation_reasons`, `has_missing_data`, `missing_data`. |
| `recommendation_interactions` & `user_adaptive_weights` | 5 `interaction_type`, `item_identifier`, `replacement_item_identifier`, `attribute_snapshot`, `replacement_attribute_snapshot`; `attribute_type`, `attribute_value`, `weight` (`[-3.0, +3.0]`), `positive_count`, `negative_count`, `consecutive_negative_count`. |
| `regions`, `weather_snapshots`, `feedbacks` | `adm4_code`, parameter cuaca BMKG (`temperature`, `humidity`, `weather_desc`, `wind_speed`, `fetched_at`, `raw_payload`), check-in `comfort_status` & `reason_tags`. |

### 4.2 Endpoint HTTP AI Aktual ([`routes/web.php`](../../../Techcompfest-2027/routes/web.php) & [`public/openapi.yaml`](../../../Techcompfest-2027/public/openapi.yaml))

Seluruh endpoint di bawah berada di dalam middleware `auth` (dan CSRF untuk metode mutasi):

| Method & Path | Rate Limit Bucket | Controller | Fungsi & Kontrak Utama |
|---|---|---|---|
| `GET /planner/v2` | — | `OutfitRecommendationController::plannerV2` | Halaman Inertia UI perencana V2 (`planner-v2.tsx`). |
| `POST /planner/v2/recommendations` | `throttle:30,1,planner_v2_rec` | `OutfitRecommendationController::recommendV2` | Rekomendasi V2 JSON. Input: `region_code?`, `activity?` (`campus_work`, `casual_outdoor`, `indoor_ac`, `light_exercise`, `formal`), `category?`, `max_price?`, `strict_price_filter?`, `preferred_colors?`, `preferred_materials?`, `avoided_materials?`, `exclude_product_ids[]?`, `evaluation_mode?` (`complete` \| `baseline_weather_activity`). Output: `status`, `mode` (`personalized` \| `browse`), `evaluation_mode`, `weather`, `weather_tag`, `weather_source_type` (`actual` \| `fallback_mild`), `avoided_preference_safety`, `unresolved_material_terms[]`, `recommendations[]` (`products[]`, `normalized_attributes`, `attribute_sources`, `reasons[]`, `harmony_reasons[]`, `warnings[]`, `missing_data[]`, `missing_data_notices[]`, `adaptive_signals_used[]`, `verification_notice`, `evidence[]`). |
| `POST /outfits/v2` | `throttle:30,1` | `OutfitRecommendationController::storeV2` | Simpan outfit V2 idempoten (`SaveV2OutfitRequest`: `v2_product_ids` `min:1|max:3`, `outfit_type`, `activity`, `mode`, `weather_source_type`, `recommendation_reasons` `present|array`, `missing_data`). Response: `201` (`created`) / `200` (`existing`) / `422`. |
| `POST /profile/comfort/interpret` | `throttle:30,1,comfort_interpret` | `ComfortProfileController::interpret` | Interpretasi teks bebas AI-4 stateless (mengembalikan draf preferensi + `needs_confirmation` sebelum user menyimpan). |
| `PUT /profile/comfort` | — | `ComfortProfileController::update` | Simpan profil kenyamanan (partial-update safe; menormalisasi material via `MaterialTextNormalizer`). |
| `GET /profile/comfort/adaptive-weights` | `throttle:60,1,adaptive_weights_read` | `ComfortProfileController::adaptiveWeights` | Inspeksi bobot adaptif AI-2 milik user. |
| `DELETE /profile/comfort/adaptive-weights` | `throttle:20,1,adaptive_weights_reset` | `ComfortProfileController::resetAdaptiveWeights` | Reset seluruh bobot adaptif AI-2 milik user. |
| `POST /recommendations/interactions` | `throttle:60,1,rec_interactions` | `RecommendationInteractionController::store` | Catat interaksi (`selected`, `replaced`, `rejected`, `liked`, `disliked`) & perbarui bobot adaptif atomik (`201`). |
| `GET /outfits`, `GET /outfits/{outfit}`, `DELETE /outfits/{outfit}` | — | `OutfitHistoryController` | Riwayat & detail V0/V2 (ownership-guarded), memuat `v2_products.sections.components` untuk V2. |
| `POST /feedback`, `DELETE /feedback/{feedback}` | `throttle:20,1` | `FeedbackController` | Check-in kenyamanan pasca-pakai (belum memodifikasi `comfort_profiles` secara otomatis). |
| `/internal/pilot-eval/*` | `throttle:60,1,pilot_eval` | `app/Http/Controllers/PilotEvaluationController.php`, `app/Http/Middleware/EnforcePilotRespondentLock.php` *(artefak evaluasi internal, di luar handoff produksi)* | Harness evaluasi pilot **internal** (`PILOT_EVAL_ENABLED=false` default $\rightarrow$ `404`, `auth` + allowlist email $\rightarrow$ `403`, kunci PIN responden `lock`/`unlock` $\rightarrow$ `403` seluruh endpoint fasilitator & aplikasi utama, `step-draft`, idempotensi `409`, pemisahan fase `PILOT_EVAL_STUDY_PHASE`). Bukan fitur produksi; tidak diekspos di `public/openapi.yaml` ([`EVALUATION.md`](EVALUATION.md#52-pilot-evaluation-harness-dan-hasil-audit-pra-pilot)). |

> **Catatan Keterbatasan Kontrak API:** Pada `POST /outfits/v2`, metadata konteks (`mode`, `weather_source_type`, `weather_tag`) masih diterima dari payload client tervalidasi (tidak dihitung ulang di server saat simpan), endpoint `POST /outfits/v2` belum tercantum pada [`public/openapi.yaml`](../../../Techcompfest-2027/public/openapi.yaml) (seluruh endpoint P0 AI-1..AI-4 lainnya sudah tercantum), dan `comfort-profile/edit.tsx` baru mengekspos input tag interaktif untuk `avoided_materials` (bukan `preferred_materials`).

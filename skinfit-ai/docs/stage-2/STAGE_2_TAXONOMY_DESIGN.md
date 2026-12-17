# STAGE 2 — TAXONOMY & MATERIAL NORMALIZATION DESIGN
## Phase 2.0: Read-Only Audit & Cross-Language Parity Specification

> **DIREVISI:** Bagian §8–§13 dokumen ini digantikan oleh [STAGE_2_TAXONOMY_DESIGN_REV2.md](STAGE_2_TAXONOMY_DESIGN_REV2.md) dan [STAGE_2_IMPLEMENTATION_PLAN.md](STAGE_2_IMPLEMENTATION_PLAN.md). Bagian audit §1–§7 tetap berlaku. Perubahan utama: AI-4 dipindah ke Stage 3; `CatalogAttributeNormalizer` diusulkan ke Stage 4; kepemilikan taxonomy berpindah ke `skinfit-ai` melalui gerbang G1.

- **Status:** Draft — Menunggu Persetujuan Implementasi Stage 2
- **Tanggal Audit:** 2026-12-11
- **Repository Target (Python):** `/home/lalita/Projects/skinfit-ai` (branch `main`)
- **Repository Acuan Read-Only (Laravel):** `/home/lalita/Projects/Techcompfest-2027` (branch `feat/data-normalization`, HEAD `3ef5047`)

---

## 1. Executive Summary

Dokumen ini menyajikan hasil audit *read-only* menyeluruh terhadap implementasi taksonomi, normalisasi material, normalisasi atribut katalog, serta dataset aktual pada aplikasi utama Laravel (`Techcompfest-2027`), sekaligus merancang arsitektur modul Python Stage 2 pada `skinfit-ai` yang menjaga kompatibilitas perilaku (*deterministic parity*) terhadap PHP.

Temuan kunci dari audit kode dan data aktual:

1. **Dua Bidang Normalisasi di Repository Laravel:**
   - **Bidang Runtime PHP (`app/Services/Normalization/*`, `app/Services/Catalog/*`, `config/material_aliases.php`, `config/preference_lexicon.php`):** Menangani input preferensi pengguna secara *fail-closed* (`MaterialTextNormalizer`), interpretasi teks bahasa Indonesia/Jawa pra-simpan (`IndonesianTextPreprocessor` + `PreferenceInterpretationService`), serta pemetaan 12 atribut katalog PRD AI-3 (`CatalogAttributeNormalizer` + `WarmthWeatherCalculator`).
   - **Bidang Offline Catalog Pipeline (`data-pipeline/*` + `ImportV2CatalogCommand`):** Memproses dataset mentah ASOS (`30.845` baris CSV $\rightarrow$ `27.148` accepted) dan Women's Fashion Catalog / WFC (`2.938` produk JSON $\rightarrow$ `1.949` filtered) menjadi `result_unified_data_v2.json` (`29.097` produk, `35.102` `material_sections`, `52.772` komponen material) yang diimpor ke tabel `v2_products`, `v2_material_sections`, dan `v2_material_components`.
2. **Kontrak Konservatif (*Fail-Closed & No Guessing*):**
   - Taksonomi runtime terdiri atas **`50` material kanonik**, **`24` alias bahasa Inggris**, **`8` alias bahasa Indonesia**, **`5` istilah ambigu (`uncertain_terms`)**, **`2` material kanonik dengan dekomposisi belum pasti (`polyethylene`, `polyethersulfone`)**, **`12` material non-serat (`base_fiber = null`)**, dan **`8` aturan dekomposisi modifier** (`sourcing`, `treatment`, `fiber_variant`).
   - Istilah yang berpotensi kolisi intra-produk (`lycra`, `lycra elastane`, `elastic`), istilah payung tanpa kualifikasi (`tencel`), serta salah ketik nama bahan (`coton`, `polyestr`, `spandx`) **tidak pernah ditebak otomatis**. Pada `normalizeList()`, istilah yang tidak terselesaikan tetap dipertahankan di `effective_terms` sekaligus dicatat pada `unresolved_terms` untuk memicu status keamanan `unsafe_unresolved_avoided_terms` (pada rekomendasi) atau penolakan `422` (pada penyimpanan outfit V2).
3. **Realitas Dataset (`29.097` Produk V2):**
   - Tidak seluruh data sumber dapat dinormalisasi otomatis menjadi kandidat rekomendasi: `28.746` produk berstatus `valid_unverified` (`0` produk `verified_eligible`), sedangkan **`351` produk ditahan secara sengaja** (`240` `insufficient_material_data`, `95` `quarantined_unresolved`, `9` `requires_schema_support`, `7` `source_error_blocked`), termasuk `143` kemunculan (`60` variasi unik) fragmen material yang tidak terpetakan (`unmapped_fragments`).
4. **Strategi Migrasi Stage 2 di `skinfit-ai`:**
   - Memisahkan dengan tegas kontrak **normalisasi teks preferensi runtime** (`MaterialTextNormalizer` parity) dari **dekomposisi komponen katalog** (`CatalogMaterialDecomposer` parity) dan **normalisasi 12 atribut produk** (`CatalogAttributeNormalizer` parity), namun ketiganya membaca satu bundel data taksonomi JSON ber-versi dan ber-checksum SHA-256 (`material_taxonomy_v2.json`).
   - Laravel tetap menjadi *source of truth* dan *final safety boundary*; `skinfit-ai` tidak pernah mengakses database Laravel dan memvalidasi kesamaan perilaku melalui *golden test corpus* yang diekspor langsung dari eksekusi aktual PHP.

---

## 2. Repository Baseline

Pemeriksaan kondisi Git dan workspace dilakukan secara *read-only* sebelum audit dimulai:

### 2.1 Repository Python (`/home/lalita/Projects/skinfit-ai`)
- **Branch Aktif:** `main`
- **HEAD:** Belum memiliki commit (*unborn HEAD* — `No commits yet`).
- **Perubahan Lokal Pra-Audit (Dipertahankan Utuh):** `23` file *untracked* hasil Stage 1 (`.env.example`, `.gitignore`, `.python-version`, `README.md`, `docs/architecture.md`, `pyproject.toml`, `uv.lock`, `13` file di `src/skinfit_ai/`, dan `3` file di `tests/`).

### 2.2 Repository Laravel (`/home/lalita/Projects/Techcompfest-2027`)
- **Branch Aktif:** `feat/data-normalization` *(dipertahankan sesuai ketentuan)*.
- **HEAD:** `3ef5047` (`feat(ai): finalize P0 implementation and backend handoff docs`), sinkron dengan `origin/feat/data-normalization`.
- **File Terlacak yang Termodifikasi (`3` file lokal belum di-commit):**
  - `config/recommendation.php`
  - `resources/js/app.tsx`
  - `routes/web.php`
- **File Untracked Lokal (`26` file belum di-commit):**
  - Harness evaluasi pilot (`app/Console/Commands/PreparePilotEvalDbCommand.php`, `app/Http/Controllers/PilotEvaluationController.php`, `app/Http/Middleware/EnforcePilotRespondentLock.php`, `resources/views/pilot-eval-*.blade.php`, `tests/Feature/PilotEvaluationHarnessTest.php`), dokumen `docs/AI/PRD_AI.md`, artefak riset `notebooks/*`, dan koleksi Postman `postman/TECHCOMFEST_AI_P0_Evaluation.postman_collection.json`.
- **Tindakan Pengamanan:** Tidak ada perpindahan branch, perubahan file, penghapusan, maupun operasi Git mutatif apa pun yang dijalankan pada repository Laravel.

---

## 3. Existing Laravel Architecture

### 3.1 Arsitektur Dua Bidang (Offline ETL vs Runtime Laravel)

```mermaid
flowchart TD
    subgraph OFFLINE ["Bidang 1: Offline Catalog ETL (Techcompfest-2027/data-pipeline/)"]
        ASOS_RAW["ASOS Raw CSV (30.845 baris)"] --> PIPE_V1["extractors.py + normalize.py + integrate.py"]
        WFC_RAW["WFC Raw JSON (2.938 produk)"] --> PIPE_V1
        MAP_PY["mappings.py (Taxonomy, Aliases, Classes, Decompositions)"] --> PIPE_V1
        PIPE_V1 --> V1_CAT["unified_catalog.json (29.097 item V1)"]
        PIPE_V1 --> REV_Q["material_review_queue.json (26 item anomali)"]
        V1_CAT --> V2_PARSER["material_v2_parser.py + validate_schema_v2.py"]
        REV_Q --> V2_PARSER
        MAP_PY --> V2_PARSER
        V2_PARSER --> V2_JSON["result_unified_data_v2.json (29.097 item, 35.102 sections, 52.772 components)"]
    end

    subgraph RUNTIME ["Bidang 2: Runtime Laravel (app/Services/ & config/)"]
        V2_JSON -->|"ImportV2CatalogCommand (catalog:import-v2)"| DB_V2["Tabel v2_products, v2_material_sections, v2_material_components"]
        CFG_MAT["config/material_aliases.php"] --> MTN["MaterialTextNormalizer"]
        CFG_LEX["config/preference_lexicon.php"] --> ITP["IndonesianTextPreprocessor + PreferenceInterpretationService"]
        MTN --> ITP
        MTN --> CPC["ComfortProfileController::update"]
        MTN --> PEV["PilotEvaluationController::configureSession"]
        MTN --> V2REC["V2RecommendationService::getRecommendations"]
        MTN --> V2PER["V2OutfitPersistenceService::saveOutfit"]
        DB_V2 --> V2GATE["V2EligibilityGate + V2MaterialMatcher"]
        V2GATE --> V2REC
        V2GATE --> V2PER
        DB_V2 --> CAN["CatalogAttributeNormalizer + WarmthWeatherCalculator"]
        CAN --> V2REC
        CAN --> PAS["PreferenceAdaptationService"]
        CAN --> OHE["OutfitHarmonyEvaluator"]
    end
```

### 3.2 Pemisahan Katalog V0 vs Katalog V2
- **Alur V0 (Legacy Baseline):** Menggunakan tabel `garments` (`18` item) dan `materials` (`12` item dari `database/data/materials.json`) dengan pencocokan fisik berbasis `MaterialMatchingService` (`texture`, `weight_class`, `breathability_note`, `source_conflict_note`). Alur V0 **tidak** memanggil `MaterialTextNormalizer` saat memfilter pakaian, tetapi atribut V0 dapat diproyeksikan ke 12 atribut standar melalui `CatalogAttributeNormalizer::normalizeV0Garment()`.
- **Alur V2 (Active Material Schema V2):** Menggunakan `v2_products`, `v2_material_sections`, dan `v2_material_components`. Atribut fisik kain yang tidak tersedia pada e-commerce (`texture`, `weight_class`, `breathability`) secara konsisten dipertahankan sebagai `'unknown'` oleh `CatalogAttributeNormalizer::normalizeV2Product()` tanpa pernah ditebak dari foto atau nama serat.

### 3.3 Daftar File Laravel Sumber Acuan (Class & Method Relevan)

| File Laravel (`Techcompfest-2027`) | Class / Konfigurasi | Method / Kunci Utama & Peran |
| --- | --- | --- |
| `app/Services/Normalization/MaterialTextNormalizer.php` | `MaterialTextNormalizer` | `normalize(string $rawInput)` (L25–86), `normalizeList(array $inputs)` (L99–151), `buildResolvedResult(...)` (L157–201) — normalisasi istilah material tunggal & daftar preferensi pengguna. |
| `config/material_aliases.php` | Array konfigurasi `material_aliases` | `canonical_taxonomy` (50), `aliases` (24), `indonesian_aliases` (8), `uncertain_terms` (5), `uncertain_canonical_decompositions` (2), `non_fiber_materials` (12), `decompositions` (8). |
| `app/Services/Normalization/IndonesianTextPreprocessor.php` | `IndonesianTextPreprocessor` | `preprocess(string $rawInput)` (L11–39), `splitClauses(string $preprocessed)` (L46–63) — normalisasi token informal/singkatan/Jawa & pemisahan klausa polaritas. |
| `app/Services/Normalization/PreferenceInterpretationService.php` | `PreferenceInterpretationService` | `interpret(string $rawInput)` (L35–196), `extractMaterialsInClause(...)` (L205–250), `assignMaterial(...)` (L257–295) — ekstraksi draf profil dari teks bebas & delegasi bigram/unigram ke `MaterialTextNormalizer`. |
| `config/preference_lexicon.php` | Array konfigurasi `preference_lexicon` | `token_normalizations` (52), `avoid_cues` (11), `prefer_cues` (10), `comfort_rules` (10), `suspect_material_tokens` (10). |
| `app/Services/Catalog/CatalogAttributeNormalizer.php` | `CatalogAttributeNormalizer` | `normalizeV2Product(V2Product $product, ?string $weatherTag)` (L36–139), `normalizeV0Garment(Garment $garment, ?string $weatherTag)` (L150–234), `deriveFormality(...)` (L239–275), `extractV2Materials(...)` (L280–296). |
| `app/Services/Catalog/WarmthWeatherCalculator.php` | `WarmthWeatherCalculator` | `calculateWarmth(?string $weightClass, ?string $breathability, ?string $category)` (L17–46), `calculateWeatherSuitability(string $warmth, ?string $weatherTag)` (L53–79). |
| `app/Services/Recommendation/V2/V2MaterialMatcher.php` | `V2MaterialMatcher` | `evaluate(...)` (L75–178), `normalizeContactLikelihood(?string $rawContact)` (L47–58), `isUncertainComponent(...)` (L180–185), `componentMatchKeys(...)` (L190–204), `buildEvidenceItem(...)` (L23–42). |
| `app/Services/Recommendation/V2/V2EligibilityGate.php` | `V2EligibilityGate` | `evaluate(V2Product $product)` (L20–67), `isEligible(V2Product $product)` (L69–72) — gerbang kelayakan *fail-closed*. |
| `app/Http/Controllers/ComfortProfileController.php` | `ComfortProfileController` | `update(ComfortProfileRequest $request, MaterialTextNormalizer $normalizer)` (L50–115), `interpret(...)` (L121–128). |
| `app/Services/Recommendation/V2/V2OutfitPersistenceService.php` | `V2OutfitPersistenceService` | `saveOutfit(...)` (L43–189) — validasi ulang *fail-closed* `unresolved_terms`, `V2EligibilityGate`, dan `V2MaterialMatcher` sebelum simpan. |
| `app/Http/Controllers/PilotEvaluationController.php` | `PilotEvaluationController` | `configureSession(...)` (L172–300), `recommend(...)` (L430–555), `interact(...)` (L561–648). |
| `app/Services/Recommendation/PreferenceAdaptationService.php` | `PreferenceAdaptationService` | `recordInteraction(...)` (L37–121), `scoreProduct(...)` (L154–205), `resolveAttributeSnapshot(...)` (L279–310), `extractAttributePairs(...)` (L318–366). |
| `app/Services/Recommendation/V2/V2RecommendationService.php` | `V2RecommendationService` | `getRecommendations(...)` (L46–339), `scoreSingleProduct(...)` (L391–471), `scanAndRankCandidatePools(...)` (L547–834), `buildOutfitExplanation(...)` (L1001–1134). |
| `app/Services/Recommendation/OutfitHarmonyEvaluator.php` | `OutfitHarmonyEvaluator` | `evaluate(array $itemsNormalizedAttributes)` (L34–137) — memakai `CatalogAttributeNormalizer::UNKNOWN`. |
| `app/Services/Material/MaterialMatchingService.php` | `MaterialMatchingService` | `evaluate(Garment $garment, ?ComfortProfile $profile)` (L33–117), `evaluateMaterial(...)` (L140–292) — pencocokan V0 & pelaporan `source_conflict_note`. |
| `app/Console/Commands/ImportV2CatalogCommand.php` | `ImportV2CatalogCommand` | `handle(...)` (L24–120), `persistChunk(...)` (L128–299) — impor streaming JSON V2 ke 3 tabel relasional V2. |
| `app/Models/V2Product.php`, `V2MaterialSection.php`, `V2MaterialComponent.php` | Model Eloquent V2 | Relasi `sections()` dan `components()`, cast JSON `provenance`, `color_families`, `eligibility_reasons`. |
| `data-pipeline/mappings.py` | Modul Python Offline | `CANONICAL_FIBER_TAXONOMY`, `FIBER_ALIAS_MAP`, `UNCERTAIN_FIBER_TERMS`, `MATERIAL_CLASS_MAP`, `FIBER_DECOMPOSITION_MAP`, `UNCERTAIN_CANONICAL_DECOMPOSITIONS`, `NON_FIBER_CANONICAL_MATERIALS`, `decompose_canonical_fiber()` (L975–1029). |
| `data-pipeline/material_v2_parser.py` & `validate_schema_v2.py` | Parser & Validator Schema V2 | `build_v2_record()` (L605–815), `_resolve_pu_context()` (L145–189), `_resolve_contact_likelihood()` (L297–326), `resolve_section_role_in_context()` (L169–282), `validate_v2_record()` (L613–645). |
| `data-pipeline/schemas/material_schema_v2.schema.json` | JSON Schema Draft 2020-12 | Kontrak formal 26 field produk V2, `MaterialSection`, `MaterialComponent`, `ProductMaterialProvenance`, dan `EligibilityBlock`. |
| `tests/Feature/MaterialTextNormalizerTest.php`, `tests/Unit/CatalogAttributeNormalizerTest.php`, `tests/Unit/PreferenceTextNormalizerTest.php`, `data-pipeline/test_normalizers.py`, `data-pipeline/test_schema_v2.py` | Suite Pengujian Eksisting | Bukti kontrak perilaku aktual PHPUnit dan `unittest` data-pipeline. |

---

## 4. Material Normalization Flow

Penelusuran alur data aktual dari input hingga hasil akhir pada kelima pemanggil utama menunjukkan siklus **normalisasi ganda (*double-normalization lifecycle*)** yang harus dijaga idempotensinya:

```mermaid
sequenceDiagram
    participant U as User / Facilitator
    participant CPC as ComfortProfileController / PilotEvaluationController
    participant MTN as MaterialTextNormalizer
    participant DB as comfort_profiles (DB Laravel)
    participant REC as V2RecommendationService
    participant MAT as V2MaterialMatcher + CatalogAttributeNormalizer
    participant PER as V2OutfitPersistenceService

    U->>CPC: Input preferred_materials=["  Katun  "], avoided_materials=["Spandex", "Lycra"]
    CPC->>MTN: normalizeList(inputs)
    MTN-->>CPC: effective_terms=["elastane", "lycra"], unresolved_terms=[{raw_input:"Lycra", status:"unknown"}]
    Note over CPC,DB: Saat simpan profil, hanya effective_terms yang disimpan ke JSON kolom DB (unresolved tidak dibuang!)
    CPC->>DB: Save preferred=["cotton"], avoided=["elastane", "lycra"]

    U->>REC: POST /planner/v2/recommendations
    REC->>DB: Baca profile->preferred_materials & avoided_materials (atau request overrides)
    REC->>MTN: normalizeList(["elastane", "lycra"])
    MTN-->>REC: effective_terms=["elastane", "lycra"], unresolved_terms=[{raw_input:"lycra", status:"unknown"}]
    Note over REC: avoided_preference_safety = "unsafe_unresolved_avoided_terms"
    REC->>MAT: Scan & match komponen V2 via [base_fiber, canonical_material, material_class]
    MAT-->>REC: Hard-exclude produk ber-elastane; hydrate <=60 kandidat & normalizeV2Product()
    REC-->>U: JSON rekomendasi + unresolved_material_terms[] + PERINGATAN KESELAMATAN

    U->>PER: POST /outfits/v2 (simpan kombinasi)
    PER->>DB: Baca profile->avoided_materials
    PER->>MTN: normalizeList(["elastane", "lycra"])
    MTN-->>PER: unresolved_terms != []
    PER-->>U: Fail-closed 422 ValidationException (menolak simpan jika ada avoided term unresolved)
```

### 4.1 `ComfortProfileController` (`app/Http/Controllers/ComfortProfileController.php`)
1. **`update()` (L50–115):**
   - Menerima `preferred_materials` dan `avoided_materials` tervalidasi dari `ComfortProfileRequest` (`nullable|array`, elemen `string|max:64`).
   - Memanggil `$normalizer->normalizeList(...)['effective_terms']` hanya jika key tersebut dikirim pada request (mendukung *partial update* tanpa menimpa field lama).
   - **Perilaku Penting:** `ComfortProfileController::update()` tidak menolak istilah `unknown`/`ambiguous` saat penyimpanan profil dan tidak menyimpan `unresolved_terms` ke kolom terpisah; istilah tersebut disimpan sebagai string ternormalisasi huruf kecil di dalam `effective_terms` (misalnya `'Lycra'` disimpan sebagai `'lycra'`) agar terdeteksi kembali ketika `normalizeList()` dipanggil saat rekomendasi atau persistensi outfit.
2. **`interpret()` (L121–128):**
   - Meneruskan teks bebas `text` ke `PreferenceInterpretationService::interpret()`.
   - `IndonesianTextPreprocessor` mengubah `&` menjadi ` dan `, menghapus `™`/`®`, menyamakan pemisah klausa (`[,;.!?]+` $\rightarrow$ ` , `), menghapus karakter selain `[a-z0-9,\-\s]`, memetakan singkatan/kata fungsi Jawa/typo non-material (`config/preference_lexicon.php`), lalu memecah klausa pada koma atau kata hubung kontras (`tapi`, `tetapi`, `namun`).
   - Di tiap klausa, `extractMaterialsInClause()` menguji **bigram (2 kata)** lebih dulu; jika `MaterialTextNormalizer::normalize($bigram)` menghasilkan `normalization_status === 'resolved'`, kedua token ditandai terpakai. Token sisa diuji sebagai **unigram (1 kata)**: jika masuk `suspect_material_tokens` (`polyestr`, `coton`, dll.), langsung dicatat ke `unknown_segments` (`needs_confirmation = true`); jika `resolved`, dimasukkan ke `avoided_materials` (bila klausa punya `avoid_cues`, termasuk jika `avoid_cues` dan `prefer_cues` muncul bersamaan seperti `"tidak suka wol"`) atau `preferred_materials`; jika `ambiguous` (misalnya `tencel`, `fleece`, `polyethylene`), dimasukkan ke `ambiguous_segments` (`needs_confirmation = true`).

### 4.2 `V2RecommendationService` (`app/Services/Recommendation/V2/V2RecommendationService.php`)
1. **Normalisasi Preferensi Runtime (L70–88):**
   - Pada `evaluation_mode === 'baseline_weather_activity'`, `preferred_materials` dikosongkan (`[]`), tetapi **`avoided_materials` tetap aktif** demi keamanan.
   - Memanggil `$this->textNormalizer->normalizeList()` untuk `rawPreferredMaterials` dan `rawAvoidedMaterials` (yang bisa berasal dari `$overrides` request API atau `$profile` database).
   - Menambahkan tag `'source_field' => 'preferred_materials' | 'avoided_materials'` pada setiap elemen `unresolved_terms`. Jika ada satu saja item di `avoidUnresolved`, status `avoided_preference_safety` menjadi `'unsafe_unresolved_avoided_terms'` (jika kosong: `'guaranteed'`).
2. **Pemindaian Pool & Pencocokan Komponen (L150–286, L547–834):**
   - Memindai `v2_products` dalam chunk `1.000` baris, menegakkan `V2EligibilityGate` (`verified_eligible` + `ratified` mendapat bonus `+1000.0`; `valid_unverified` mendapat `0.0`; status lain ditolak), `avoided_fits`, dan pencocokan komponen identik dengan `V2MaterialMatcher`.
   - Setiap komponen dicocokkan terhadap himpunan `effective_terms` melalui **3 kunci sekaligus**: `base_fiber`, `canonical_material`, dan `material_class`.
   - Komponen dengan `taxonomy_status === 'uncertain_review'`, `decomposition_status` $\in$ `{'uncertain', 'unsupported'}`, atau `material_class === 'uncertain'` **selalu memicu `hard_excluded = true`**.
   - Untuk `avoided_materials`: kontak `likely_direct`, `possible_direct`, atau `unknown` memicu `hard_excluded = true`; kontak `unlikely_direct` memberi penalti lunak `-10.0` kecuali `strict_exclude_all_layers === true` (yang mengubahnya menjadi `hard_excluded = true`).
   - Untuk `preferred_materials`: skor per section dihitung sebesar $\sum (\text{clamp}(\text{percentage}/100, 0, 1) \times \text{contact\_weight} \times 20.0)$, lalu **dirata-ratakan lintas section** (`round(sum / count, 4)`) agar pakaian multi-section tidak mendapat inflasi skor aditif.
3. **Normalisasi Atribut Katalog, Bobot Adaptif, Harmoni, & Penjelasan (L257–338, L1001–1134):**
   - Hanya `<= 60` kandidat pemenang pool (`M = 15` $\times$ `4` kategori) yang dihidrasi penuh dengan Eloquent dan dinormalisasi menggunakan `CatalogAttributeNormalizer::normalizeV2Product($product, $weatherTag)`.
   - Output `catalogNorm['attributes']` dikonsumsi oleh `PreferenceAdaptationService::scoreProduct()` dan `OutfitHarmonyEvaluator::evaluate()`.
   - `buildOutfitExplanation()` menyuntikkan teks `PERINGATAN KESELAMATAN` eksplisit untuk setiap `unresolved_material_terms` dari `avoided_materials`.

### 4.3 `V2OutfitPersistenceService` (`app/Services/Recommendation/V2/V2OutfitPersistenceService.php`)
- Pada `saveOutfit()` (L57–114), service membaca ulang `$user->comfortProfile` di sisi server dan memanggil `$this->textNormalizer->normalizeList($profile?->avoided_materials ?? [])`.
- **Perbedaan Kritis dibanding `V2RecommendationService`:** Jika `$avoidNorm['unresolved_terms']` **tidak kosong**, `V2OutfitPersistenceService` bersifat *hard fail-closed* — langsung melempar `ValidationException` (`HTTP 422`) dan menolak menyimpan outfit karena keamanan bahan yang dihindari tidak dapat dijamin.
- Selanjutnya service memverifikasi ulang `V2EligibilityGate::evaluate()` dan `V2MaterialMatcher::evaluate()` untuk setiap `product_id` sebelum menulis ke tabel `outfits` dengan `v2_fingerprint` SHA-256.

### 4.4 `PilotEvaluationController` (`app/Http/Controllers/PilotEvaluationController.php`)
- Pada `configureSession()` (L215–258), fasilitator mengonfigurasi profil kenyamanan responden studi; `preferred_materials` dan `avoided_materials` dinormalisasi menggunakan `$normalizer->normalizeList(...)['effective_terms']` lalu disimpan ke `ComfortProfile` milik *dedicated isolated evaluation user* (`pilot-eval-<uuid>@evaluation.invalid`).
- Pada `recommend()` (L480–544), controller memanggil `V2RecommendationService::getRecommendations()`, menjalankan audit server `countHardFilterViolations()` atas rekomendasi yang dihasilkan, dan menyensor seluruh indikator mode evaluasi sambil meneruskan `normalized_attributes` produk ke antarmuka responden terbutakan.

### 4.5 `PreferenceAdaptationService` (`app/Services/Recommendation/PreferenceAdaptationService.php`)
- **Tidak memanggil `MaterialTextNormalizer`**, melainkan bergantung pada `CatalogAttributeNormalizer`.
- Saat mencatat interaksi (`recordInteraction()`, L47–62 & L279–310), bila client tidak menyertakan `attribute_snapshot`, service memuat `V2Product::with('sections.components')` dan memanggil `CatalogAttributeNormalizer::normalizeV2Product($product)` untuk mengekstrak `canonical_materials` (dari `attributes['material']`), `color_families`, `pattern`, `fit_type`, dan `outfit_type`.
- `extractAttributePairs()` (L318–366) menyaring keluar semua nilai kosong atau `'unknown'` (`CatalogAttributeNormalizer::UNKNOWN`), sehingga atribut `'unknown'` tidak pernah menghasilkan bobot adaptif palsu di `user_adaptive_weights`.
- Saat memberi skor (`scoreProduct()`, L163–195), bobot adaptif negatif (`$w < 0.0`) **diabaikan** apabila nilai atribut tersebut terdapat di daftar preferensi eksplisit pengguna (`$profile->preferred_materials`, `preferred_colors`, `fit_preferences`). Catatan penting: perbandingan ini menggunakan `strtolower()` langsung terhadap isi `$profile->preferred_materials` yang sudah dinormalisasi menjadi `effective_terms` sewaktu profil disimpan.

---

## 5. Existing Taxonomy and Aliases

Sumber taksonomi saat ini tersebar di dua file yang saling berkorespondensi namun belum disatukan menjadi satu artefak lintas-bahasa:
1. `Techcompfest-2027/data-pipeline/mappings.py` (dipakai saat membangun `result_unified_data_v2.json`).
2. `Techcompfest-2027/config/material_aliases.php` (dipakai saat runtime oleh `MaterialTextNormalizer`).

### 5.1 Inventaris Taksonomi Material (`50` Canonical Materials & `9` Material Classes)

| Kelompok / `material_class` | Jumlah | Daftar `canonical_material` Aktual | Aturan `base_fiber` |
| --- | ---: | --- | --- |
| **Natural Plant Fibers** (`fiber`) | 8 | `cotton`, `organic cotton`, `recycled cotton`, `waxed cotton`, `linen`, `hemp`, `jute`, `ramie` | Base fiber terisi (`cotton` untuk 4 varian katun; identitas sendiri untuk lainnya). |
| **Natural Animal Fibers** (`fiber`) | 7 | `wool`, `merino wool`, `mohair`, `alpaca`, `cashmere`, `yak`, `silk` | `wool` untuk `merino wool`; identitas sendiri untuk lainnya. |
| **Semi-Synthetic / Regenerated Cellulose** (`fiber`) | 7 | `viscose`, `rayon`, `lyocell`, `modal`, `cupro`, `acetate`, `triacetate` | Identitas sendiri (ISO 2076: `rayon` dan `viscose` sengaja **tidak** digabung). |
| **Synthetic Textile Fibers** (`fiber`) | 14 | `polyester`, `recycled polyester`, `polyamide`, `recycled polyamide`, `nylon`, `recycled nylon`, `acrylic`, `modacrylic`, `elastane`, `recycled elastane`, `elastomultiester`, `elastodiene`, `polypropylene`, `pbt` | Base fiber sesuai dekomposisi; `nylon` dan `polyamide` sengaja **tidak** digabung. |
| **Animal Hides** (`hide` — non-fiber) | 2 | `leather`, `suede` | Selalu `null`. |
| **Avian Plumage** (`plumage` — non-fiber) | 3 | `down`, `duck down`, `feather` | Selalu `null`. |
| **Non-Spun Elastomers** (`elastomer` — non-fiber) | 2 | `latex`, `rubber` | Selalu `null`. |
| **Synthetic Coatings / Imitations** (`synthetic_material` — non-fiber) | 4 | `faux leather`, `faux suede`, `polyurethane`, `pvc` | Selalu `null` (`faux leather` $\neq$ `leather`; `faux suede` $\neq$ `suede`). |
| **Composite Metallic Yarns** (`composite_material` — non-fiber) | 1 | `metallic fibres` | Selalu `null`. |
| **Uncertain Canonical Polymers** (`uncertain`) | 2 | `polyethylene`, `polyethersulfone` | Selalu `null` (`uncertain_canonical_decompositions`). |

*(Catatan: `MATERIAL_CLASS_MAP` di `mappings.py` juga memetakan 5 `uncertain_terms` ke kelasnya: `tencel` $\rightarrow$ `fiber`, `fleece` $\rightarrow$ `fabric_or_construction`, `other fibres` & `other materials` $\rightarrow$ `other_material`, `thermoplastic polyurethane` $\rightarrow$ `uncertain`.)*

### 5.2 Alias Terverifikasi (`24` Inggris + `8` Indonesia)

- **Alias Bahasa Inggris (`24` entri — identik antara `mappings.py::FIBER_ALIAS_MAP` dan `config/material_aliases.php::aliases`):**
  - `spandex` $\rightarrow$ `elastane`
  - `flax` $\rightarrow$ `linen`
  - `real leather` $\rightarrow$ `leather`
  - `vegan leather` $\rightarrow$ `faux leather`
  - `tencel lyocell` $\rightarrow$ `lyocell`
  - `cellulose acetate` $\rightarrow$ `acetate`
  - `polyvinylchloride` $\rightarrow$ `pvc`
  - `polybutylene terephthalate` $\rightarrow$ `pbt`
  - `polyacrylic` $\rightarrow$ `acrylic`
  - `pu` $\rightarrow$ `polyurethane`
  - `14` variasi ejaan Inggris/AS & merek metalik (`metallised fibres`, `metallised fibers`, `metallised fiber`, `metallic fibers`, `metallic fiber`, `metallic fibre`, `metallized fibres`, `metallized fibers`, `metallized fibre`, `metallized fiber`, `lurex metallic fibre`, `lurex metallic fibres`, `lurex metallic fiber`, `lurex metallic fibers`) $\rightarrow$ `metallic fibres`.
- **Alias Bahasa Indonesia (`8` entri — saat ini HANYA ada di `config/material_aliases.php::indonesian_aliases`, belum ada di `data-pipeline/mappings.py`):**
  - `katun` $\rightarrow$ `cotton`
  - `katun organik` $\rightarrow$ `organic cotton`
  - `poliester` $\rightarrow$ `polyester`
  - `wol` $\rightarrow$ `wool`
  - `wol merino` $\rightarrow$ `merino wool`
  - `sutra` $\rightarrow$ `silk`
  - `sutera` $\rightarrow$ `silk`
  - `nilon` $\rightarrow$ `nylon`

### 5.3 Dekomposisi Modifier (`8` Entri)

| `canonical_material` | `base_fiber` | `sourcing_modifier` | `treatment_modifier` | `fiber_variant_modifier` |
| --- | --- | --- | --- | --- |
| `recycled polyester` | `polyester` | `recycled` | `null` | `null` |
| `recycled polyamide` | `polyamide` | `recycled` | `null` | `null` |
| `recycled nylon` | `nylon` | `recycled` | `null` | `null` |
| `recycled cotton` | `cotton` | `recycled` | `null` | `null` |
| `organic cotton` | `cotton` | `organic` | `null` | `null` |
| `recycled elastane` | `elastane` | `recycled` | `null` | `null` |
| `waxed cotton` | `cotton` | `null` | `waxed` | `null` |
| `merino wool` | `wool` | `null` | `null` | `merino` |

### 5.4 Istilah Ambigu & Eksklusi Anti-Kolisi
- **`uncertain_terms` (`5` entri):** `tencel` (merek payung Lenzing untuk Lyocell maupun Modal), `thermoplastic polyurethane`, `fleece` (konstruksi kain, bukan spesies serat kimia), `other fibres`, `other materials`.
- **Sengaja Ditolak dari Auto-Alias (Collision Guard Stage 10):**
  - `lycra` & `lycra elastane` — ko-okurensi dalam satu klausa yang sama dengan `elastane` pada `asos_121184336` (`Main: 75% Polyester, 19% Lycra elastane, 6% Elastane`).
  - `elastic` — ko-okurensi dengan `elastane` pada `asos_128138941` (`Main: 68% Elastic, 32% Elastane`).
  - Non-tekstil & placeholder (`wood`, `aluminium`, `metal`, `glass`, `plastic`, `polycarbonate`, `bamboo`, `canvas`, `shell`, `tbc`, `eva`, `span`, `polyacrylate`).
- **Indikator Salah Ketik Keamanan (`config/preference_lexicon.php::suspect_material_tokens`, `10` entri):** `polyestr`, `polyster`, `poliesterx`, `coton`, `katunn`, `spandx`, `nyln`, `wooll`, `akrilk`, `viskosa`.

### 5.5 Taksonomi Pendukung Katalog Lainnya (`mappings.py` & `validate_schema_v2.py`)
- **Kategori (`6` kanonik, `4` aktif outfit MVP):** `top`, `bottom`, `outer`, `one_piece` (aktif); `shoes`, `hijab` (non-aktif pada `V2RecommendationService`, dengan normalisasi `'outerwear'` $\rightarrow$ `'outer'`).
- **Kelompok Warna (`15` kanonik):** `black`, `white`, `gray`, `neutral`, `brown`, `blue`, `green`, `red`, `pink`, `purple`, `yellow`, `orange`, `metallic`, `multicolor`, `other` (label pola/intensitas pada `NON_COLOR_LABELS` seperti `medium`, `dark`, `check`, `plaid`, `floral`, `leopard print` sengaja tidak dipetakan ke warna).
- **Potongan / `fit_type` (`3` kanonik):** `regular`, `loose`, `fitted` (`WFC_FIT_MAP`).
- **Motif / `pattern` (`20` kanonik):** `solid`, `floral`, `striped`, `plaid`, `printed`, `geometric`, `animal_print`, `tie_dye`, `lace`, `polka_dot`, `paisley`, `embellished`, `textured`, `letter_print`, `graphic`, `color_block`, `abstract`, `camouflage`, `crochet`, `embroidered`, `acid_wash` (istilah konstruksi seperti `openwork`, `mesh`, `eyelet`, `melange`, `sequin`, `woven` sengaja dipetakan ke `null`).
- **Section Role (`8` enum) & Contact Likelihood (`4` enum):**
  - `section_role` $\in$ `{'primary_shell', 'outer_panel', 'lining', 'insulation', 'coating_or_backing', 'trim_or_detail', 'footwear_part', 'unknown'}` (dipetakan dari `19` label dasar + `33` label konfirmasi Stage 12.4B.2A + aturan kontekstual sibling di `resolve_section_role_in_context()`).
  - `contact_likelihood` $\in$ `{'likely_direct', 'possible_direct', 'unlikely_direct', 'unknown'}`.

---

## 6. Dataset Findings

Pemeriksaan statistik *read-only* langsung terhadap file dataset pada `Techcompfest-2027/storage/app/datasets/` dan `database/data/materials.json` menghasilkan temuan faktual berikut:

### 6.1 Volume & Format Sumber

| Dataset | Lokasi File | Format Sumber | Jumlah Record | Struktur Material Sumber |
| --- | --- | --- | ---: | --- |
| **ASOS Raw** | `storage/app/datasets/asos/raw/products_asos.csv` | CSV (`url`, `name`, `size`, `category`, `price`, `color`, `sku`, `description`, `images`) | `30.845` baris (`27.148` accepted, `2.591` excluded, `18` `review.json`) | String Python-literal list-of-dicts di kolom `description` yang memuat kunci `'About Me'`, mis. `"Jersey: soft and stretchyMain: 95% Cotton, 5% Elastane."` (sering tanpa spasi antara teks naratif dan header `Main:`/`Shell:`/`Fabric:`). |
| **WFC Raw** | `storage/app/datasets/womens-fashion-catalog/raw/products.json` | JSON Array objek produk Shopify/Trendsi | `2.938` produk (`1.949` filtered, `989` rejected) | Tersebar di 3 lokasi: `description` (HTML/teks storefront), `metafields.supplier_description` (HTML `<ul><li>` / `<p>` supplier), dan `metafields.material` / `metafields.fabric` (label kualitatif tanpa `%`, mis. `"Cotton"`, `"PU leather"`, `"Cotton blend"`). |
| **Unified V1** | `storage/app/datasets/unified/processed/unified_catalog.json` | JSON Array (`22` key) | `29.097` produk (`27.148` ASOS + `1.949` WFC; `0` duplikat terkonfirmasi) | Flat `material_composition_raw` + `material_fibers: [{fiber, percentage}]` (hanya section utama). |
| **Unified V2** | `storage/app/datasets/unified/processed/result_unified_data_v2.json` | JSON Array (`26` key, valid terhadap Draft 2020-12 `material_schema_v2.schema.json`) | `29.097` produk, **`35.102` sections**, **`52.772` komponen** | Multi-section `material_sections[]` + `material_provenance` 3-lapis + `eligibility`. |
| **Seed V0** | `database/data/materials.json` | JSON Array (`12` material kurasi) | `12` material (`18` `garments.json`) | Deskriptif (`composition`, `texture`, `weight_class`, `breathability_note`, `source_conflict_note`). |

### 6.2 Asimetri Kelengkapan Atribut Antar-Sumber (`integration_summary.json`)
- **ASOS (`27.148` produk / `93,3%` katalog):** Memiliki `brand` (`99,90%`), namun **`0,0%`** untuk `price_currency`, `fit_type`, `pattern`, `style_tags`, dan `seasons`. Sebanyak `1.470` produk ASOS (`5,41%`) memiliki `colors_raw` yang merupakan nama motif/intensitas (`NON_COLOR_LABELS`), sehingga `color_families` sengaja dibiarkan `[]`.
- **WFC (`1.949` produk / `6,7%` katalog):** Memiliki `price_currency = "USD"` (`100%`), `fit_type` (`90,20%`), `pattern` (`97,18%`), `style_tags` (`100%`), dan `seasons` (`99,28%`), namun **`0,0%` `brand`** (`vendor = "Trendsi"` adalah agregator, bukan merek).
- **Atribut Fisik Kain V2:** `100%` produk V2 tidak memiliki pengukuran `texture`, `weight_class`, maupun `breathability` pada sumbernya.

### 6.3 Distribusi Status Kelayakan, Section, dan Komponen pada `result_unified_data_v2.json`

**a. `eligibility.material_eligibility` (`29.097` Produk):**
- `valid_unverified`: **`28.746`** (`26.962` ASOS + `1.784` WFC) — seluruh section lengkap `100%` tanpa komponen `uncertain`.
- `verified_eligible`: **`0`** — belum ada produk yang diratifikasi manual/laboratorium (`100%` `formal_verification.status = "not_ratified"`).
- `insufficient_material_data`: **`240`** (`99` ASOS + `141` WFC) — tanpa teks material, hanya label kualitatif tanpa `%` (`76` section `qualitative_only`), placeholder seperti `"100% TBC"` / `"See product label"` (`43` section `missing_or_unparseable`), atau total terpetakan `< 100%` (`113` section `partial_under_100`).
- `quarantined_unresolved`: **`95`** (`87` ASOS + `8` WFC) — struktur `100%` terekstrak, tetapi memuat istilah `uncertain_review` (`46` komponen), dekomposisi `uncertain` (`69` komponen), *context downgrade* `polyurethane` (`13` komponen), atau anomali Stage 11 seperti `elastane >= 50%` (`18` produk).
- `requires_schema_support`: **`9`** (`0` ASOS + `9` WFC) — komposisi berbeda antar-varian warna dalam satu produk (mis. `Black and White:` vs `Other Colors:` pada `wfc_7820167217291`: `"80% Cotton, 20% Polyester, 54% Polyester, 40% Cotton"`) atau segmen multi-100% tanpa label section.
- `source_error_blocked`: **`7`** (`0` ASOS + `7` WFC) — kesalahan matematis/duplikasi pada sumber asli: `5` produk dengan jumlah persentase `> 100%` (mis. `wfc_10338384707723`: `"95% Polyester, 50% Spandex"` = `145%`; `wfc_8041123840139`: `"75% Nylon, 26% Elastane"` = `101%`) dan `2` produk dengan duplikasi serat kanonik dalam satu section (`wfc_7820147622027`: `"21% Polyester, 11% Polyester, 8% Wool"`; `wfc_8166986350731`: `"65% polyester, 35% polyester"`).

**b. Statistik `35.102` Sections & `52.772` Komponen:**
- `section_role`: `primary_shell` (`28.819`), `lining` (`4.112`), `coating_or_backing` (`667`), `unknown` (`544`), `trim_or_detail` (`418`), `insulation` (`301`), `outer_panel` (`234`), `footwear_part` (`7`).
- `contact_likelihood`: `likely_direct` (`18.734`), `possible_direct` (`9.803`), `unlikely_direct` (`3.943`), `unknown` (`2.622`).
- `taxonomy_status` komponen: `canonical` (`51.610`), `mapped_alias` (`1.116`), `uncertain_review` (`46`), `unrecognized` (`0` di dalam `materials[]` karena token tak dikenal ditahan di `unmapped_fragments[]`).
- `decomposition_status` komponen: `exact_base` (`51.627`), `non_fiber` (`952`), `decomposed` (`124`), `uncertain` (`69`).
- `provenance.class_resolution`: `global_taxonomy` (`52.198`), `product_context_confirmed` (`561` kasus `polyurethane` pada konteks coating/faux-leather), `product_context_downgrade` (`13` kasus konflik `polyurethane` pada teks `"Plain-woven fabric"` / `"Woven fabric"`, mis. `asos_116769311`, `asos_115963533`, `asos_117769912`).

### 6.4 Nilai yang Tidak Dapat Dinormalisasi & Konflik Antar-Sumber
1. **`143` Fragmen Tidak Terpetakan (`60` Variasi Unik di `unmapped_fragments`):**
   - Paling dominan: `'PU leather'` (`15`), variasi `'Lycra elastane'` (`3%`–`24%`, total `37` kemunculan), `'Cotton blend'` (`9`), `'Denim'` (`8`), variasi `'Elastic'` (`1%`–`68%`, `9` kemunculan), `'Lace'` (`5`), material keras non-tekstil (`'10% Metal'`, `'100% Metal'`, `'40% Plastic'`, `'100% Aluminium'`, `'100% Glass'`, `'9% Wood'`, `'62% Polycarbonate'`, `'EVA'`), konstruksi kain (`'Satin'`, `'Mesh'`, `'Knit'`), serta placeholder (`'100% Shell'`, `'See product label'`, `'100% TBC'`).
2. **Konflik Internal Sumber WFC & ASOS:**
   - Pada WFC, teks `description` storefront kerap memotong angka desimal atau kata pertama nama serat daur ulang (mis. `"91.2% Cotton, 8.8% Polyester"` di `supplier_description` terpotong menjadi `"2% Cotton, 8% Polyester"` di `description`; `"85% Recycled Nylon"` terpotong menjadi `"85% Recycled"`), atau konflik langsung antara `description` (`"65% polyester, 35% polyester"`) dan `metafields.material` (`"Cotton blend"` pada `wfc_8166986350731`).
   - Pada ASOS, `13` produk menunjukkan indikasi kuat inversi persentase sumber (`Elastane 76%–100%` pada kain tenun/plisse/sequin non-elastomer, mis. `asos_122695383`: `"Plisse: lightweight, tightly pleated fabricShell: 100% Elastane."`).
   - Pada katalog V0 (`database/data/materials.json`), terdapat pencatatan eksplisit `source_conflict_note` pada `"Campuran Poliester Katun (TC)"` yang diteruskan ke pengguna oleh `MaterialMatchingService` tanpa disembunyikan.

**Kesimpulan Dataset:** Mengasumsikan seluruh string material dapat dinormalisasi otomatis menjadi serat kanonik akan memalsukan komposisi pada minimal `351` produk V2. Desain Python Stage 2 **wajib** mempertahankan mekanisme *fail-closed*, pelaporan `unmapped_fragments` / `unresolved_terms`, dan status ketidakpastian sebagaimana adanya.

---

## 7. Current PHP Contract

Bagian ini mendokumentasikan kontrak aktual kode PHP di `Techcompfest-2027`, memisahkan fakta kode dari potensi salah tafsir.

### 7.1 `MaterialTextNormalizer::normalize(string $rawInput): array`

- **Langkah Pra-Pemrosesan Teks (L27–28):**
  1. Hapus karakter `™` dan `®` (`str_replace(['™', '®'], '', $rawInput)`). *(Catatan: simbol `©` atau tanda baca lain seperti `-`, `/`, `%` **tidak** dihapus).*
  2. Ganti urutan ASCII whitespace dengan satu spasi via `preg_replace('/\s+/', ' ', $cleaned)` (tanpa modifier `/u`), lalu `trim(...)`, lalu `mb_strtolower(...)`.
- **Urutan Evaluasi (*Lookup Precedence*, L36–85):**
  1. Jika `$normalizedInput === ''` $\rightarrow$ `taxonomy_status: 'invalid'`, `normalization_status: 'invalid'`, `canonical_material: null`, `base_fiber: null`.
  2. Jika key ada di `config('material_aliases.aliases')` $\rightarrow$ `buildResolvedResult(..., $target, 'mapped_alias')`.
  3. Jika key ada di `config('material_aliases.indonesian_aliases')` $\rightarrow$ `buildResolvedResult(..., $target, 'mapped_alias')`.
  4. Jika elemen ada di `config('material_aliases.canonical_taxonomy')` (`strict = true`) $\rightarrow$ `buildResolvedResult(..., $normalizedInput, 'canonical')`.
  5. Jika key ada di `config('material_aliases.uncertain_terms')` $\rightarrow$ `taxonomy_status: 'uncertain_review'`, `normalization_status: 'ambiguous'`, `canonical_material: null`, `base_fiber: null`.
  6. Selain itu $\rightarrow$ `taxonomy_status: 'unrecognized'`, `normalization_status: 'unknown'`, `canonical_material: null`, `base_fiber: null`.
- **Aturan `buildResolvedResult()` (L157–201):**
  1. Jika `$canonicalMaterial` ada di `decompositions` (`8` entri) $\rightarrow$ mengisi `base_fiber` dan ketiga key `modifiers`, `normalization_status: 'resolved'`.
  2. Jika tidak ada di `decompositions`:
     - `base_fiber` bernilai `null` apabila `$canonicalMaterial` termasuk `non_fiber_materials` (`12` entri) **atau** `uncertain_canonical_decompositions` (`2` entri: `polyethylene`, `polyethersulfone`); selain itu `base_fiber = $canonicalMaterial`.
     - `normalization_status` bernilai **`'ambiguous'`** apabila `$canonicalMaterial` termasuk `uncertain_canonical_decompositions`, dan `'resolved'` untuk lainnya.

#### Matriks Status Lengkap `MaterialTextNormalizer::normalize()`

| Kategori Input | Contoh Input | `canonical_material` | `base_fiber` | `modifiers` | `taxonomy_status` | `normalization_status` |
| --- | --- | --- | --- | --- | --- | --- |
| Kosong / whitespace / simbol `™®` saja | `"   "`, `"™®"` | `null` | `null` | semua `null` | `'invalid'` | `'invalid'` |
| Kanonik serat murni | `"Cotton"` | `'cotton'` | `'cotton'` | semua `null` | `'canonical'` | `'resolved'` |
| Kanonik serat ber-modifier | `"Recycled Nylon™"` | `'recycled nylon'` | `'nylon'` | `sourcing: 'recycled'` | `'canonical'` | `'resolved'` |
| Kanonik non-serat | `"Faux Leather"` | `'faux leather'` | `null` | semua `null` | `'canonical'` | `'resolved'` |
| Alias Inggris ke serat | `"Spandex"` | `'elastane'` | `'elastane'` | semua `null` | `'mapped_alias'` | `'resolved'` |
| Alias Inggris ke non-serat | `"PU"`, `"Real Leather"` | `'polyurethane'` / `'leather'` | `null` | semua `null` | `'mapped_alias'` | `'resolved'` |
| Alias Indonesia ke serat ber-modifier | `"Katun Organik"` | `'organic cotton'` | `'cotton'` | `sourcing: 'organic'` | `'mapped_alias'` | `'resolved'` |
| Kanonik dengan dekomposisi belum pasti | `"polyethylene"`, `"polyethersulfone"` | `'polyethylene'` *(non-null!)* | `null` | semua `null` | `'canonical'` | **`'ambiguous'`** |
| Istilah `uncertain_terms` | `"Tencel"`, `"Fleece"` | `null` | `null` | semua `null` | `'uncertain_review'` | `'ambiguous'` |
| Tidak dikenal / typo / eksklusi kolisi | `"Lycra"`, `"coton"`, `"bamboo"` | `null` | `null` | semua `null` | `'unrecognized'` | `'unknown'` |

### 7.2 `MaterialTextNormalizer::normalizeList(array $inputs): array`

- **Input:** `array` (secara PHPDoc `array<int, string>`, tetapi implementasi aktual L106–129 menangani elemen non-string secara defensif tanpa melempar exception).
- **Perilaku per Elemen:**
  - **Elemen non-string (`null`, `int`, `bool`, `array`, `object`):** Tidak memanggil `normalize()`. Menghasilkan item `'invalid'` dengan `raw_input = is_scalar($raw) ? (string) $raw : get_debug_type($raw)` (catatan PHP: `null`, `array`, `object` menghasilkan `'null'`, `'array'`, nama class; integer `123` menghasilkan `'123'`; boolean `true`/`false` menghasilkan `'1'`/`''`), **tidak** ditambahkan ke `effective_terms`, dan **ditambahkan** ke `unresolved_terms`.
  - **String kosong / whitespace (`""`, `"   "`):** `normalize()` mengembalikan `'invalid'` dengan `normalized_input === ''`. Masuk ke `items[]`, tetapi **tidak** masuk ke `effective_terms` dan **tidak** masuk ke `unresolved_terms` (karena cabang `elseif ($result['normalized_input'] !== '')` bernilai `false`!).
  - **String `resolved` (`normalization_status === 'resolved'` dan `canonical_material !== null`):** `canonical_material` ditambahkan ke `effective_terms`; tidak masuk `unresolved_terms`.
  - **String `ambiguous` atau `unknown` (`normalized_input !== ''`):** `normalized_input` tetap ditambahkan ke `effective_terms` **dan** ringkasan `{raw_input, normalized_input, normalization_status, taxonomy_status}` ditambahkan ke `unresolved_terms` (termasuk `polyethylene` dan `polyethersulfone` karena `normalization_status === 'ambiguous'`!).
- **Deduplikasi Output:**
  - `effective_terms` dideduplikasi dengan urutan kemunculan pertama (`array_values(array_unique($effectiveTerms))`).
  - `items` dan `unresolved_terms` **tidak** dideduplikasi (menyimpan jejak 1:1 terhadap elemen input yang memicunya).

### 7.3 `CatalogAttributeNormalizer` & `WarmthWeatherCalculator`
- **Output `normalizeV2Product()`:** Array dengan 3 kunci: `attributes` (12 key tetap: `category`, `color`, `color_family`, `pattern`, `formality`, `fit_type`, `material`, `texture`, `weight_class`, `breathability`, `warmth`, `weather_suitability`), `attribute_sources` (`'catalog'|'computed'|'unknown'`), dan `missing_data` (`list<array{product_id, product_name, attribute, status: 'unknown', reason}>`).
- **Detail Kontrak Fakta vs Asumsi:**
  - `color` pada produk V2 **selalu** `'unknown'` (dan selalu menambah 1 entri `missing_data`), sedangkan `color_family` bertipe `list<string>` (bernilai `['unknown']` bila kosong).
  - `material` pada produk V2 bertipe **polimorfik** `list<string>|'unknown'`: menghasilkan daftar unik lowercased `canonical_material` lintas section bila relasi `sections.components` dimuat dan tidak kosong, atau string `'unknown'` bila relasi belum dimuat / kosong.
  - `texture`, `weight_class`, `breathability`, `warmth`, dan `weather_suitability` pada produk V2 **selalu** `'unknown'` karena `WarmthWeatherCalculator::calculateWarmth()` menolak menebak jika `weight_class` atau `breathability` bernilai `'unknown'`/`null`.
  - `deriveFormality()` menggunakan pencocokan substring `str_contains(' '.implode(' ', $parts).' ', $token)` terhadap 3 tier (`formal`, `smart_casual`, `casual`) dan hanya mengeluarkan nilai jika **tepat 1 tier** cocok; jika 0 atau $\ge 2$ tier cocok, hasilnya `'unknown'`.
  - Jika `price_amount !== null` namun `price_currency` kosong/`'unknown'`, ditambahkan entri ke-13 pada `missing_data` dengan `attribute: 'price_currency'` (meskipun `price_currency` bukan salah satu dari 12 key `attributes`).

### 7.4 Fakta Kode vs Asumsi yang Harus Dihindari

| Aspek | Fakta Aktual Kode PHP / Pipeline | Asumsi Keliru yang Harus Dihindari |
| --- | --- | --- |
| `polyethylene` & `polyethersulfone` | `canonical_material` terisi, `taxonomy_status = 'canonical'`, tetapi `normalization_status = 'ambiguous'` sehingga masuk `unresolved_terms` di `normalizeList()`. | Menganggap semua anggota `canonical_taxonomy` otomatis berstatus `normalization_status = 'resolved'`. |
| String kosong `""` vs non-string `123` di `normalizeList()` | `""` **tidak** masuk `unresolved_terms`, sedangkan non-string (`null`, `123`) **masuk** `unresolved_terms` dengan `status = 'invalid'`. | Menganggap semua item `'invalid'` diperlakukan identik di `unresolved_terms`. |
| Kontrak `MaterialTextNormalizer` vs `mappings.py::decompose_canonical_fiber()` | PHP mengembalikan `canonical_material = null` untuk istilah `uncertain_review`/`unrecognized` dan mendukung `indonesian_aliases`; `mappings.py` mengembalikan `canonical_fiber = norm` (string) dan hanya memuat alias Inggris. | Menggabungkan kedua fungsi menjadi satu output tanpa membedakan mode *runtime user text* vs *catalog component ETL*. |
| Pencocokan komponen `V2MaterialMatcher` | Mencocokkan terhadap `[base_fiber, canonical_material, material_class]`. Menghindari `'cotton'` otomatis mengecualikan `'organic cotton'`, `'recycled cotton'`, dan `'waxed cotton'`. | Mencocokkan hanya string `canonical_material` secara eksak. |
| Regex whitespace `MaterialTextNormalizer` | Memakai `preg_replace('/\s+/', ' ', ...)` tanpa `/u` (hanya ASCII whitespace). | Mengasumsikan NBSP (`\u00A0`) otomatis diubah menjadi spasi biasa oleh PHP tanpa pengujian eksplisit. |

---

## 8. Python Module Design

Untuk Stage 2 di `/home/lalita/Projects/skinfit-ai`, seluruh implementasi ditempatkan di bawah paket `src/skinfit_ai/taxonomy/` (serta kontrak tipe lintas-modul di `src/skinfit_ai/schemas/taxonomy.py`) dengan pemisahan tanggung jawab tunggal (*Single Responsibility*), tanpa database driver, dan tanpa logika ranking Stage 3+.

### 8.1 Rancangan Struktur Direktori Stage 2

```text
skinfit-ai/
├── docs/
│   ├── architecture.md
│   └── stage-2/
│       └── STAGE_2_TAXONOMY_DESIGN.md
├── src/
│   └── skinfit_ai/
│       ├── schemas/
│       │   ├── __init__.py
│       │   └── taxonomy.py               # Pydantic immutable contracts (PHP-compatible field names)
│       └── taxonomy/
│           ├── __init__.py               # Public facade exports
│           ├── data/
│           │   ├── material_taxonomy_v2.json   # Canonical taxonomy, aliases (EN+ID), classes, decompositions
│           │   └── preference_lexicon_v1.json  # Strictly isolated ID/JV preference lexicon (AI-4)
│           ├── version.py                # TaxonomyVersionInfo + deterministic SHA-256 checksum verifier
│           ├── registry.py               # Frozen loader + startup invariant checks (disjointness, base_fiber rules)
│           ├── text_normalizer.py        # Exact PHP-compatible string cleaning & lookup-key normalizers
│           ├── material_normalizer.py    # Parity port of PHP MaterialTextNormalizer (normalize & normalize_list)
│           ├── decomposer.py             # Catalog component decomposer, PU context resolver & match-key builder
│           ├── catalog_normalizer.py     # Parity port of CatalogAttributeNormalizer + WarmthWeatherCalculator
│           └── preference_interpreter.py # Parity port of IndonesianTextPreprocessor + PreferenceInterpretationService
└── tests/
    ├── fixtures/
    │   └── golden/
    │       ├── material_text_normalizer_golden.json
    │       ├── catalog_attribute_normalizer_golden.json
    │       └── preference_interpretation_50_golden.json
    └── taxonomy/
        ├── test_registry_invariants.py
        ├── test_material_normalizer_parity.py
        ├── test_decomposer_parity.py
        ├── test_catalog_normalizer_parity.py
        └── test_preference_interpreter_parity.py
```

### 8.2 Tanggung Jawab Masing-Masing Modul

1. **`data/material_taxonomy_v2.json` & `registry.py` (Canonical Taxonomy & Aliases):**
   - Memuat `canonical_taxonomy` (`50`), `material_class_map` (`55`), `aliases_en` (`24`), `aliases_id` (`8`), `uncertain_terms` (`5`), `uncertain_canonical_decompositions` (`2`), `non_fiber_materials` (`12`), `decompositions` (`8`), `collision_excluded_terms` (daftar dokumentatif seperti `lycra`, `lycra elastane`, `elastic`), serta kamus atribut katalog (`categories`, `color_families`, `wfc_fit_map`, `wfc_pattern_map`, `section_role_map`, `contact_likelihoods`).
   - Saat dimuat oleh `TaxonomyRegistry`, dilakukan validasi invarian otomatis: himpunan `canonical_taxonomy`, `aliases_en`, `aliases_id`, dan `uncertain_terms` wajib saling lepas (*mutually disjoint*); setiap target alias wajib anggota `canonical_taxonomy`; setiap `base_fiber` pada `decompositions` wajib anggota `canonical_taxonomy` dengan `material_class == "fiber"`; dan seluruh `non_fiber_materials` wajib tidak memiliki `base_fiber`.
2. **`text_normalizer.py` (Text Normalization):**
   - Menyediakan fungsi murni `normalize_material_input_php(raw_input: str) -> str` yang mereplikasi `str_replace(['™', '®'], '', $rawInput)` + ASCII whitespace collapse `re.sub(r"[ \t\n\r\f\v]+", " ", cleaned).strip().lower()` agar `100%` identik dengan perilaku PCRE PHP tanpa `/u` (serta fungsi opsional terpisah untuk ETL offline bila diperlukan).
3. **`material_normalizer.py` (Runtime User/Profile Material Normalizer):**
   - Porting presisi `MaterialTextNormalizer::normalize()` dan `MaterialTextNormalizer::normalizeList()` lengkap dengan:
     - Precedence lookup: `empty -> aliases_en -> aliases_id -> canonical_taxonomy -> uncertain_terms -> unrecognized`.
     - Penanganan khusus `uncertain_canonical_decompositions` (`canonical_material` non-null + `normalization_status = "ambiguous"`).
     - Pemeliharaan istilah belum terselesaikan di dalam `effective_terms` dan pencatatan di `unresolved_terms`, termasuk replikasi perilaku input kosong vs input tipe non-string untuk kompatibilitas kontrak JSON.
4. **`decomposer.py` (Catalog Material Component Decomposition):**
   - Porting presisi `mappings.py::decompose_canonical_fiber()`, `material_v2_parser.py::_resolve_pu_context()`, `V2MaterialMatcher::normalizeContactLikelihood()`, `V2MaterialMatcher::isUncertainComponent()`, dan `V2MaterialMatcher::componentMatchKeys()` (`[base_fiber, canonical_material, material_class]`).
   - Memastikan logika komponen katalog tidak tercampur dengan `indonesian_aliases` pada jalur ETL e-commerce Inggris kecuali diaktifkan secara eksplisit, sekaligus menjaga invarian `material_schema_v2.schema.json`.
5. **`catalog_normalizer.py` (12-Attribute Catalog Normalizer):**
   - Porting `WarmthWeatherCalculator` dan `CatalogAttributeNormalizer::normalizeV2Product()` yang menerima model Pydantic produk kandidat (bukan model Eloquent/DB), menghasilkan 12 `attributes`, `attribute_sources`, dan pesan `missing_data` berbahasa Indonesia yang identik dengan PHP.
6. **`preference_interpreter.py` & `data/preference_lexicon_v1.json` (Material & Comfort Preference Interpretation):**
   - Porting terisolasi `IndonesianTextPreprocessor` dan `PreferenceInterpretationService` yang mendelegasikan bigram lalu unigram ke `MaterialTextNormalizer` serta memelihara daftar `suspect_material_tokens` tanpa mencemari normalizer serat dengan kamus typo umum.
7. **`version.py` (Versioning & Integrity):**
   - Menghitung SHA-256 kanonik (`json.dumps(..., sort_keys=True, separators=(",", ":"), ensure_ascii=False)`) atas isi kamus taksonomi sehingga setiap perubahan sekecil satu karakter terdeteksi oleh pengujian parity.

### 8.3 Dependency Tambahan untuk Stage 2
- **Nol dependency runtime baru:** Seluruh modul Stage 2 cukup menggunakan Python 3.12 standard library (`json`, `hashlib`, `re`, `unicodedata`, `dataclasses`, ` importlib.resources`) dan `pydantic` yang sudah terpasang di Stage 1. Tidak perlu `pandas`, `numpy`, `scikit-learn`, maupun library fuzzy-matching (`rapidfuzz` sengaja **dilarang** karena melanggar prinsip *no aggressive fuzzy guessing*).

---

## 9. Shared Taxonomy Strategy

### 9.1 Format & Sumber Kebenaran (*Source of Truth*)
- **Format Terpilih:** **UTF-8 JSON (`material_taxonomy_v2.json`)**.
  - *Alasan teknis:* Didukung secara native oleh PHP (`json_decode`) dan Python (`json` + `pydantic`) tanpa parser pihak ketiga (tidak seperti YAML), mendukung validasi ketat JSON Schema Draft 2020-12, dan memungkinkan kanonikalisasi deterministik untuk hashing SHA-256.
- **Otoritas Sistem:**
  - **Laravel tetap menjadi *source of truth* domain & *final safety boundary***.
  - Selama fase pengembangan terpisah (ketika repository Laravel tidak diubah), `material_taxonomy_v2.json` di `skinfit-ai` diturunkan 1:1 secara verbatim dari `Techcompfest-2027/config/material_aliases.php` + `Techcompfest-2027/data-pipeline/mappings.py`.
  - Pada tahap integrasi HTTP Laravel $\leftrightarrow$ FastAPI nanti, file `material_taxonomy_v2.json` yang sama menjadi *single shared artifact*: `config/material_aliases.php` di Laravel dapat membaca langsung JSON tersebut (atau diverifikasi identik melalui CI checksum test), dan Laravel menyertakan `taxonomy_version` pada payload request ke Python.

### 9.2 Strategi Versioning (SemVer + Content Checksum)
Setiap bundel `material_taxonomy_v2.json` memiliki blok header:
```json
{
  "schema_version": "skinfit_material_taxonomy_v2",
  "taxonomy_version": "2.0.0",
  "source_laravel_commit": "3ef5047",
  "content_sha256": "<64-hex-sha256>"
}
```
- **MAJOR (`X.0.0`):** Penghapusan istilah kanonik, perubahan target pemetaan alias yang sudah ada, perubahan definisi `base_fiber`, atau perubahan semantik status (`resolved` $\leftrightarrow$ `ambiguous`) yang memengaruhi *hard filter* keamanan.
- **MINOR (`2.Y.0`):** Penambahan istilah kanonik baru yang lulus audit bebas-kolisi atau penambahan alias baru yang belum pernah dipetakan sebelumnya.
- **PATCH (`2.0.Z`):** Perbaikan deskripsi alasan dokumentatif (`reason` / `notes`) tanpa mengubah perilaku normalisasi maupun pencocokan.

### 9.3 Pencegahan Drift PHP vs Python
1. **Hash Lock Test:** Unit test di Python memverifikasi `compute_taxonomy_sha256()` cocok dengan `content_sha256` yang tercatat di manifest.
2. **Version Handshake (Persiapan Stage Inference):** Respons `skinfit-ai` menyertakan `taxonomy_version` & `taxonomy_sha256`; jika kelak terjadi ketidakcocokan versi antara Laravel dan Python saat rolling deploy, Laravel sebagai *final safety boundary* tetap memvalidasi ulang `avoided_materials` dan `V2EligibilityGate` secara lokal.
3. **Cross-Language Golden Parity Runner:** Setiap pembaruan taksonomi wajib lulus eksekusi golden corpus terhadap output aktual PHP sebelum versi dinaikkan.

---

## 10. Golden Test Strategy

Prinsip utama: **Tidak ada *expected output* pada golden corpus yang ditulis dari tebakan manual.** Seluruh *expected output* wajib dihasilkan dari eksekusi aktual class PHP pada `Techcompfest-2027` (`feat/data-normalization`, HEAD `3ef5047`) secara *read-only* (tanpa memodifikasi file apa pun di repository Laravel), lalu dibekukan beserta metadata commit sumbernya di `tests/fixtures/golden/`.

### 10.1 Cara Menghasilkan Golden Fixtures Secara Read-Only dari PHP
Tanpa menulis file ke dalam `/home/lalita/Projects/Techcompfest-2027`, generator verifikasi menjalankan `php` CLI *one-liner* yang mem-bootstrap autoload/container Laravel secara *read-only*, memanggil `app(MaterialTextNormalizer::class)->normalize(...)`, `normalizeList(...)`, `app(CatalogAttributeNormalizer::class)->normalizeV2Product(...)`, dan `app(PreferenceInterpretationService::class)->interpret(...)` terhadap daftar input uji, lalu menulis JSON hasil aktualnya langsung ke `/home/lalita/Projects/skinfit-ai/tests/fixtures/golden/*.json`.

### 10.2 Cakupan Wajib 11 Kategori Golden Corpus

| No | Kategori Kasus Uji | Contoh Input Nyata yang Wajib Tercakup | Tujuan Verifikasi Parity |
| ---: | --- | --- | --- |
| 1 | **Material Umum (Canonical Fibers & Non-Fibers)** | `"cotton"`, `"polyester"`, `"wool"`, `"linen"`, `"silk"`, `"viscose"`, `"rayon"`, `"nylon"`, `"polyamide"`, `"lyocell"`, `"modal"`, `"leather"`, `"suede"`, `"faux leather"`, `"faux suede"`, `"metallic fibres"` | Memastikan pemisahan ISO 2076 (`rayon` $\neq$ `viscose`, `nylon` $\neq$ `polyamide`, `faux suede` $\neq$ `suede`) dan `base_fiber = null` pada 12 material non-serat. |
| 2 | **Material Campuran & Ber-Modifier** | `"recycled polyester"`, `"organic cotton"`, `"waxed cotton"`, `"merino wool"`, `"recycled nylon"`, `"recycled elastane"`, `"recycled polyamide"`, `"recycled cotton"`, produk multi-section (`asos_120643060`: Collar + Main Waxed Cotton + Sleeve lining + Inner 65/35), blend `55% Rayon + 45% Viscose`, `61% Viscose + 20% Nylon + 19% Polyamide` | Memastikan pemisahan `sourcing_modifier`, `treatment_modifier`, `fiber_variant_modifier`, serta urutan ekstraksi `CatalogAttributeNormalizer::extractV2Materials()`. |
| 3 | **Sinonim & Alias (24 Inggris + 8 Indonesia)** | Seluruh 24 alias Inggris (`"spandex"`, `"flax"`, `"real leather"`, `"vegan leather"`, `"tencel lyocell"`, `"pu"`, `"polybutylene terephthalate"`, 14 varian `"metallised/metallic/lurex..."`) + seluruh 8 alias Indonesia (`"katun"`, `"katun organik"`, `"poliester"`, `"wol"`, `"wol merino"`, `"sutra"`, `"sutera"`, `"nilon"`) | `100%` kecocokan `canonical_material`, `base_fiber`, `modifiers`, dan `taxonomy_status = 'mapped_alias'`. |
| 4 | **Variasi Kapitalisasi, Whitespace, & Simbol Merek** | `"  ReCyClEd   NyLoN™  \t"`, `"SPANDEX®"`, `"  Katun   Organik\n"`, `"TENCEL   LYOCELL™"`, serta kasus uji batas Unicode NBSP `"\u00a0Katun\u00a0"` | Memastikan perilaku penghapusan `™`/`®`, pelipatan whitespace ASCII vs Unicode, dan `mb_strtolower` identik dengan PHP. |
| 5 | **Variasi Salah Ketik (Typographical Variations)** | Kesepuluh `suspect_material_tokens` (`"polyestr"`, `"polyster"`, `"poliesterx"`, `"coton"`, `"katunn"`, `"spandx"`, `"nyln"`, `"wooll"`, `"akrilk"`, `"viskosa"`) + typo bebas (`"elstane"`, `"linnen"`) | Memastikan `MaterialTextNormalizer` mengembalikan `unrecognized`/`unknown` (`canonical_material = null`) tanpa koreksi fuzzy agresif, dan `PreferenceInterpretationService` menandai `needs_confirmation = true`. |
| 6 | **Material Tidak Dikenal & Eksklusi Anti-Kolisi** | `"lycra"`, `"lycra elastane"`, `"elastic"`, `"bamboo"`, `"wood"`, `"metal"`, `"aluminium"`, `"glass"`, `"plastic"`, `"polycarbonate"`, `"canvas"`, `"shell"`, `"tbc"`, `"eva"`, `"pineapple leaf"` | Memastikan istilah yang diblokir audit kolisi Stage 10 tetap `unrecognized`/`unknown`. |
| 7 | **Preferred Materials (`normalizeList`)** | `["  Katun  ", "cotton", "COTTON™", "Wol Merino", "Tencel Lyocell"]` | Memastikan deduplikasi urutan pertama di `effective_terms` (`["cotton", "merino wool", "lyocell"]`) dan `unresolved_terms = []`. |
| 8 | **Avoided Materials (`normalizeList` Safety Escalation)** | `["Spandex", "Lycra"]`, `["poliester", "Tencel"]`, `["cotton", "polyestr"]` | Memastikan istilah tak terselesaikan tetap masuk `effective_terms` (`["elastane", "lycra"]`) **dan** masuk `unresolved_terms` dengan status akurat. |
| 9 | **Unresolved & Invalid Inputs** | `""`, `"   "`, `"™®"`, serta list campuran `["", "   ", null, 123, true, false, "Katun"]` | Memastikan replikasi presisi perbedaan `""` (tidak masuk `unresolved_terms`) vs elemen non-string (masuk `unresolved_terms` dengan `status = 'invalid'`), serta idempotensi `normalizeList(normalizeList(x)['effective_terms'])`. |
| 10 | **Deskripsi Material Ambigu** | Kelima `uncertain_terms` (`"tencel"`, `"fleece"`, `"thermoplastic polyurethane"`, `"other fibres"`, `"other materials"`) + kedua `uncertain_canonical_decompositions` (`"polyethylene"`, `"polyethersulfone"`) + kasus konteks `polyurethane` (`asos_116769311`: `"Plain-woven fabricMain: 100% Polyurethane."` vs `asos_105737825`: `"Coating: 100% Polyurethane coating"`) | Memastikan perbedaan antara `uncertain_review` (`canonical_material = null`) dan `uncertain_canonical_decompositions` (`canonical_material != null`, `normalization_status = 'ambiguous'`) terjaga `100%`. |
| 11 | **Edge Cases Aktual Dataset ASOS & WFC** | `asos_121184336` (`19% Lycra elastane + 6% Elastane`), `asos_128138941` (`68% Elastic + 32% Elastane`), `wfc_10338384707723` (`95% Polyester + 50% Spandex` = `145%`), `wfc_8166986350731` (duplikat `65% + 35% polyester`), `wfc_7821994492043` (multi-panel `Top/Bottom/Lining`), `wfc_8166982516875` (kualitatif `"Cotton"`), `asos_2043096` (`"Main: 100% TBC."`), `asos_122695383` (`100% Elastane` plisse), `wfc_7820167217291` (split varian warna), serta seluruh `50` kalimat benchmark AI-4 (`preference_normalization_50.json`) | Memastikan tidak ada regresi pada kasus nyata paling ekstrem di katalog maupun benchmark bahasa daerah/informal. |

---

## 11. Migration Risks

| ID | Risiko Kompatibilitas | Tingkat Risiko | Akar Masalah yang Ditemukan di Kode | Mitigasi pada Desain Python Stage 2 |
| --- | --- | :---: | --- | --- |
| **R1** | Salah menangani status hibrida `polyethylene` & `polyethersulfone` | **Tinggi** | Di PHP, keduanya berada di `canonical_taxonomy` (`taxonomy_status = 'canonical'`, `canonical_material` terisi), tetapi `buildResolvedResult()` memberi `normalization_status = 'ambiguous'` sehingga `normalizeList()` memasukkannya ke `unresolved_terms`. | Uji eksplisit di golden corpus; implementasikan cabang `uncertain_canonical_decompositions` identik dengan `MaterialTextNormalizer.php:185-200`. |
| **R2** | Mencampur kontrak runtime user-input dengan kontrak komponen ETL katalog | **Tinggi** | `MaterialTextNormalizer` mengembalikan `canonical_material = null` untuk istilah `unknown`/`ambiguous` dan memakai `indonesian_aliases`, sedangkan `mappings.py::decompose_canonical_fiber()` mengembalikan `canonical_fiber = norm` (string) dan hanya memakai alias Inggris. | Pisahkan `material_normalizer.py` (kontrak runtime user/profile) dari `decomposer.py` (kontrak komponen katalog), namun baca definisi dasar dari satu `TaxonomyRegistry`. |
| **R3** | Perbedaan perilaku whitespace Unicode (`\u00A0` NBSP) antara PCRE PHP dan Python `str.split()` | **Menengah** | `MaterialTextNormalizer.php:28` memakai `preg_replace('/\s+/', ' ', ...)` tanpa `/u` (hanya ASCII `\x09-\x0D, \x20`), sementara Python `.split()` memecah seluruh Unicode whitespace termasuk `\u00A0`. | Gunakan regex ASCII eksplisit `[ \t\n\r\f\v]+` pada mode parity PHP `text_normalizer.py`, dan masukkan kasus `"\u00a0"` di golden test untuk mengunci perilaku aktual PHP. |
| **R4** | Ketidakkonsistenan tipe `attributes['material']` pada `CatalogAttributeNormalizer` | **Menengah** | Pada PHP `CatalogAttributeNormalizer.php:82-90`, `material` bertipe `list<string>` jika ada komponen, tetapi berubah menjadi string skalar `'unknown'` jika kosong (berbeda dari `color_family` yang tetap list `['unknown']`). | Definisikan tipe Pydantic `list[str] | Literal["unknown"]` pada `NormalizedCatalogAttributes` dan uji kedua kondisi (komponen tersedia vs kosong) pada golden test. |
| **R5** | Drift taksonomi antara `config/material_aliases.php` dan `skinfit-ai` | **Tinggi** | Pembaruan alias di satu repository tanpa pembaruan di repository lain dapat membuat istilah yang lolos sebagai `resolved` di Python ditolak `422` oleh `V2OutfitPersistenceService` di Laravel (atau sebaliknya). | Gunakan `material_taxonomy_v2.json` dengan `taxonomy_version` + `content_sha256`, validasi hash di test suite, dan pertahankan validasi akhir di Laravel. |
| **R6** | Hierarki pencocokan `[base_fiber, canonical_material, material_class]` terlewat saat migrasi ke Stage 3 | **Tinggi** | `V2MaterialMatcher::componentMatchKeys()` mencocokkan ketiga level sekaligus; jika Python hanya mencocokkan `canonical_material`, pengguna yang menghindari `'cotton'` akan bocor menerima `'organic cotton'`. | Sediakan fungsi kanonik `component_match_keys()` sejak Stage 2 di `decomposer.py` lengkap dengan unit test hierarki base-vs-variant. |
| **R7** | Ketidaksengajaan mengaktifkan koreksi typo pada nama serat kimia | **Tinggi** | `config/preference_lexicon.php` mengoreksi typo kata sifat kenyamanan (`gerha` $\rightarrow$ `gerah`), tetapi secara ketat menolak menebak `polyestr` atau `coton`. | Pisahkan `preference_lexicon_v1.json` dari `material_taxonomy_v2.json` dan larang penggunaan fuzzy string matching pada modul `taxonomy/`. |

---

## 12. Implementation Sequence

Setelah dokumen desain Phase 2.0 ini disetujui, implementasi Stage 2 pada `skinfit-ai` akan dijalankan secara bertahap dengan TDD ketat (tanpa menyentuh repository Laravel dan tanpa masuk ke ranking Stage 3+):

1. **Phase 2.1 — Shared Taxonomy Bundle & Registry Invariants:**
   - Menyusun `src/skinfit_ai/taxonomy/data/material_taxonomy_v2.json` dan `preference_lexicon_v1.json` dari sumber aktual Laravel.
   - Mengimplementasikan `version.py`, `schemas/taxonomy.py`, dan `registry.py` beserta `test_registry_invariants.py` (verifikasi jumlah item, himpunan saling lepas, validitas `base_fiber`, dan checksum SHA-256).
2. **Phase 2.2 — Golden Fixture Extraction (Read-Only PHP Truth):**
   - Mengekstrak output aktual PHP dari `Techcompfest-2027` secara *read-only* untuk ke-11 kategori kasus uji ke `tests/fixtures/golden/*.json`.
3. **Phase 2.3 — Runtime `MaterialTextNormalizer` & `CatalogMaterialDecomposer` Parity:**
   - Mengimplementasikan `text_normalizer.py`, `material_normalizer.py` (`normalize`, `normalize_list`), dan `decomposer.py` (`decompose_canonical_fiber`, `resolve_pu_context`, `normalize_contact_likelihood`, `is_uncertain_component`, `component_match_keys`) hingga `100%` lulus terhadap golden fixtures.
4. **Phase 2.4 — `CatalogAttributeNormalizer`, `WarmthWeatherCalculator`, & `PreferenceInterpretationService` Parity:**
   - Mengimplementasikan `catalog_normalizer.py` (12 atribut PRD AI-3 + `attribute_sources` + `missing_data`) dan `preference_interpreter.py` (lulus benchmark `50/50` kalimat `preference_normalization_50_golden.json` dengan `0%` *intent inversion*).
5. **Phase 2.5 — Full Quality Gate Verification:**
   - Menjalankan `uv run ruff check .`, `uv run ruff format --check .`, `uv run mypy src tests`, dan `uv run pytest -v` hingga seluruh pemeriksaan hijau tanpa menyentuh repository Laravel dan tanpa melakukan commit/push tanpa izin.

---

## 13. Acceptance Criteria

### 13.1 Kriteria Penerimaan Phase 2.0 (Audit & Desain Saat Ini)
- [x] Seluruh implementasi normalizer dan pemanggil utama di Laravel (`MaterialTextNormalizer`, `CatalogAttributeNormalizer`, `WarmthWeatherCalculator`, `IndonesianTextPreprocessor`, `PreferenceInterpretationService`, `V2MaterialMatcher`, `V2EligibilityGate`, `ComfortProfileController`, `V2OutfitPersistenceService`, `PilotEvaluationController`, `PreferenceAdaptationService`, `V2RecommendationService`, serta `data-pipeline/*`) telah ditelusuri dari input hingga output akhir.
- [x] Kontrak aktual PHP (termasuk kasus tepi `polyethylene`/`polyethersulfone`, `normalizeList` pada input kosong vs non-string, tipe polimorfik `attributes['material']`, dan pencocokan 3-kunci komponen) terdokumentasi secara faktual.
- [x] Sumber taksonomi (`config/material_aliases.php`, `config/preference_lexicon.php`, `data-pipeline/mappings.py`, `validate_schema_v2.py`, `material_schema_v2.schema.json`) dan statistik dataset aktual (`ASOS`, `WFC`, `result_unified_data_v2.json`, `materials.json`) teridentifikasi tanpa asumsi normalisasi otomatis `100%`.
- [x] Risiko kompatibilitas PHP–Python serta strategi shared taxonomy & golden testing telah dirancang secara konkret dan dapat dieksekusi.
- [x] Tidak ada kode aplikasi, konfigurasi, maupun dataset pada repository Laravel maupun Python yang diubah.

### 13.2 Kriteria Penerimaan Implementasi Stage 2 (Phase 2.1–2.5 Mendatang)
1. **100% Parity Golden Corpus:** `0` perbedaan output antara PHP dan Python untuk seluruh kasus uji pada ke-11 kategori `MaterialTextNormalizer`, `CatalogMaterialDecomposer`, `CatalogAttributeNormalizer`, dan `50/50` benchmark `PreferenceInterpretationService` (`0%` *intent inversion*).
2. **Integritas Taksonomi Terkunci:** `TaxonomyRegistry` memvalidasi seluruh invarian struktural dan SHA-256 checksum saat startup.
3. **Kepatuhan Batas Arsitektur:** Nol database driver/ORM, nol koneksi ke database Laravel, nol perubahan pada repository Laravel, dan belum mengimplementasikan endpoint/mesin ranking Stage 3+.
4. **Quality Gates Bersih:** `ruff check`, `ruff format --check`, `mypy --strict`, dan `pytest` seluruhnya lulus dengan exit code `0`.

---

## 14. Status Implementasi — Milestone 1 (Golden Harness + Q1–Q7)

> Bagian ini mencatat status **aktual** sesi implementasi pertama. Dokumen REV2 dan
> `STAGE_2_IMPLEMENTATION_PLAN.md` tetap menjadi dokumentasi historis dan tidak digabung.

### 14.1 Status

- **Milestone 1 selesai:** golden test harness tervalidasi terhadap kode Laravel asli,
  fixture Q1–Q7 terkunci oleh test eksplisit, dan satu bug parity Unicode diperbaiki.
- Seluruh test taxonomy hijau (lihat §14.6). Tidak ada commit/push; working tree masih
  berisi file untracked seperti sebelumnya (repository belum punya commit).

### 14.2 Keputusan desain yang dikonfirmasi di sesi ini

- Baseline Laravel terverifikasi read-only: branch `feat/data-normalization`, HEAD
  `3ef5047e39e21ffe109ae8fcff92845dd6cc5858`, dan **empat blob sumber persis** sama dengan
  manifest (`material_aliases.php`, `mappings.py`, `MaterialTextNormalizer.php`,
  `V2MaterialMatcher.php`). Tiga file kotor yang diketahui (`config/recommendation.php`,
  `resources/js/app.tsx`, `routes/web.php`) tetap **bukan** sumber acuan.
- Golden dibuat oleh kode PHP/mappings asli dan dibekukan; `pytest` tidak pernah
  meregenerasi fixture.
- `php_runner.php` memakai shim `config()` + `require` file asli tanpa bootstrap Laravel,
  sesuai REV2 §6 (menggantikan deskripsi lama §10.1 yang menyebut bootstrap container).
- Taxonomy version tetap `1.0.0`; `ownership=laravel`; tidak ada taxonomy versi baru.
- Python tidak mengakses DB/kredensial Laravel; fail-closed dipertahankan.

### 14.3 File yang dibuat/diubah pada sesi ini

- **Dibuat:** `tests/taxonomy/test_golden_quirks.py` — mengunci Q1–Q7; expected value
  dibaca dari fixture golden (tanpa angka manual), plus guard cakupan agar fixture yang
  kehilangan quirk langsung gagal.
- **Diubah:** `src/skinfit_ai/taxonomy/text.py` — menghapus override `mb_strtolower`
  yang keliru (`İ`→`i`, `Σ`→`σ` kontekstual). PHP 8.5.4 `mb_strtolower` melakukan
  lowercasing Unicode penuh (`İ`→`i`+combining dot, sigma akhir `ς`), identik dengan
  `str.lower()`; override lama menyebabkan 40 mismatch.
- File prior-session dipertahankan tanpa perubahan perilaku lain (registry, normalizer,
  decomposer, matching, tools/golden, fixtures).

### 14.4 Golden fixtures (dibekukan, header provenance)

| ID | File | Jumlah kasus | Sumber |
| --- | --- | ---: | --- |
| G1 | `laravel_source_inventory.json` | 9 koleksi | PHP config + mappings.py |
| G2 | `material_normalize_golden.json` | 175 | `MaterialTextNormalizer::normalize` |
| G3 | `material_normalize_list_golden.json` | 55 | `normalizeList` |
| G4 | `decompose_golden.json` | 100 | `mappings.py::decompose_canonical_fiber` |
| G5 | `match_keys_golden.json` | 42 komponen + matriks istilah×kunci | `V2MaterialMatcher` |
| G7 | `differential_fuzz_corpus.json` | 500 seed tetap | PHP `normalize` |

Semua header mencatat `laravel_commit`, 4 blob sumber, dan `php_version=8.5.4`.
Q1–Q7 tercakup eksplisit (lihat `test_golden_quirks.py`).

### 14.5 Perintah pengujian

```bash
# Tanpa PHP/Laravel: test PHP di-skip
uv run pytest tests/taxonomy -q

# Dengan kode Laravel asli (read-only)
SKINFIT_LARAVEL_REPO=/home/lalita/Projects/Techcompfest-2027 uv run pytest tests/taxonomy -q

# Quality gate
uv run ruff check <file-yang-diubah>
uv run ruff format --check <file-yang-diubah>
uv run mypy src tests
```

### 14.6 Hasil aktual (dijalankan pada sesi ini)

- Sebelum perbaikan: `4 failed, 72 passed, 3 skipped` (mismatch Unicode `İ`/`Σ`).
- Sesudah perbaikan, tanpa env: `83 passed, 3 skipped`.
- Sesudah perbaikan, `SKINFIT_LARAVEL_REPO` diset: **`86 passed`** (termasuk runner PHP
  yang mereproduksi oracle `MaterialTextNormalizerTest` dan drift check).
- `mypy src tests`: **Success, 33 files**.
- `ruff check` + `ruff format --check` pada file yang diubah: **lulus**.
- **Catatan jujur:** `ruff check .` dan `ruff format --check .` masih gagal karena
  **utang pra-sesi** pada file prior-session (15 `E501` di test/helpers + 11 file perlu
  diformat), bukan akibat perubahan sesi ini. Belum dibersihkan agar tidak memperluas
  scope; kandidat untuk milestone berikutnya.

### 14.7 Keterbatasan baseline

- R1 tetap **OPEN**: versi PHP produksi Laravel belum diketahui; golden dibuat dengan PHP
  8.5.4. Paritas lintas versi PHP tidak diklaim.
- Lingkungan: sistem punya Python 3.14.4, tetapi proyek memakai `.venv` Python 3.12.16
  (`.python-version=3.12`); semua perintah lewat `uv run`/venv.
- Test PHP memerlukan `SKINFIT_LARAVEL_REPO`; tanpa itu 3 test di-skip (bukan gagal).

### 14.8 Pekerjaan berikutnya

1. Putuskan apakah utang `ruff/format` pra-sesi dibersihkan (mekanis, tanpa ubah perilaku).
2. Lanjutkan Task 1–9 sesuai `STAGE_2_IMPLEMENTATION_PLAN.md` (registry sudah ada;
   berikutnya G6 dataset parity, export snapshot, drift/ownership gate).
3. Jangan commit/push dan jangan lanjut ke Stage 3 tanpa persetujuan.

---

## 15. Status Implementasi — Milestone 2 (Drift, Dataset Parity, Export)

### 15.1 Status

- **Milestone 2 selesai.** Taxonomy drift G1, dataset parity G6, snapshot export, dan
  ownership/drift gate diimplementasikan dan diuji.
- Tidak ada commit/push; repository Laravel dan source dataset **tidak diubah** (dataset
  dibaca read-only via streaming; SHA-256 tercatat di header G6).
- Golden Q1–Q7 tidak diubah.

### 15.2 Taxonomy drift G1

- Sumber yang dibandingkan: `config/material_aliases.php` + `data-pipeline/mappings.py`
  (via G1 `laravel_source_inventory.json`) vs `material_taxonomy.json`.
- `tests/taxonomy/test_taxonomy_drift.py` menyediakan `taxonomy_drift()` yang
  mengembalikan `{koleksi: (actual, expected)}` untuk 9 koleksi: `canonical_taxonomy`,
  `aliases_en`, `aliases_id`, `uncertain_terms`,
  `uncertain_canonical_decompositions`, `non_fiber_materials`, `decompositions`,
  `material_class_map`, `material_classes`.
- Hasil: **0 selisih** di semua 9 koleksi; dua sumber Laravel saling konsisten;
  baseline manifest = header G1 (commit penuh + 4 blob). Dengan `SKINFIT_LARAVEL_REPO`
  diset, dump PHP live juga **0 drift** terhadap G1.

### 15.3 Dataset parity G6

- `tools/golden/extract_dataset_tuples.py` membaca
  `result_unified_data_v2.json` (±171 MB) secara **streaming** (object per object),
  tanpa memuat seluruh file dan tanpa menulis ke dataset; output dibekukan ke
  `tests/fixtures/golden/dataset_component_tuples.json` (±40 KB, 87 tuple unik).
- Angka terukur (dataset SHA-256 `a806a9a1…bbec396c`):
  - **29.097** produk (ASOS 27.148 + WFC 1.949), **35.102** sections, **52.772** komponen.
  - `taxonomy_status`: canonical 51.610, mapped_alias 1.116, uncertain_review 46.
  - `decomposition_status`: exact_base 51.627, non_fiber 952, decomposed 124, uncertain 69.
  - `class_resolution`: global_taxonomy 52.198, product_context_confirmed 561,
    product_context_downgrade **13**.
  - `unmapped_fragments`: 143 total, 60 label unik; 50 canonical material unik.
  - `eligibility`: valid_unverified 28.746, quarantined 95, insufficient 240,
    source_error 7, requires_schema 9.
- Paritas Python: **0 mismatch** untuk `component_match_keys` (87 tuple), dan
  **0 mismatch** dekomposisi dari `raw_label` untuk semua tuple **kecuali** 13 komponen
  `product_context_downgrade` (D2, dikecualikan eksplisit sesuai AC-22).
- `test_live_recount_matches_frozen_fixture` (gated `SKINFIT_LARAVEL_REPO`) menghitung
  ulang dataset nyata dan mencocokkan seluruh header + tuple; `test_live_counts_match_integration_summary`
  mencocokkan 29.097/27.148/1.949 dan `accounting_balanced=true`.
- Regenerasi G6 dua kali → **byte-identical** (`sha256=47b1d12d…`).

### 15.4 Snapshot export

- `src/skinfit_ai/taxonomy/export.py`:
  - `export_snapshot(out_dir, *, force=False, taxonomy_path=None, manifest_path=None)`
    → `ExportResult{json_path, manifest_path, sha256, version}`.
  - Menyalin JSON **byte-identik**, menulis manifest deterministik
    (`sort_keys`, `indent=2`, newline akhir), memverifikasi checksum + invarian sumber
    lebih dulu (fail-closed; sumber rusak → `TaxonomyIntegrityError`).
  - Idempoten (2× byte-identik); menolak menimpa artifact berbeda tanpa `force`
    (`ExportError`); `force=True` menimpa.
  - CLI: `python -m skinfit_ai.taxonomy.export --out DIR [--force]`.
- Versi tetap **1.0.0**; `ownership`/`baseline` hanya di manifest, **tidak** di JSON
  ter-hash (checksum JSON tidak berubah saat kepemilikan berubah).

### 15.5 Ownership & drift gate

- `transfer_ownership(manifest_path, *, gate_g1_approved)`:
  - `gate_g1_approved=False` → `ExportError`, manifest **tidak berubah** (diuji byte-level).
  - `True` → `ownership="skinfit-ai"`, `baseline` utuh, `sha256` JSON tetap sama, JSON
    tidak disentuh; idempoten bila sudah `skinfit-ai`.
- `tests/taxonomy/test_boundaries.py` (AC-51): runtime deps tepat
  `{fastapi, pydantic, pydantic-settings, uvicorn}`; `uv.lock` bebas
  sqlalchemy/pymysql/mysqlclient/psycopg/psycopg2/asyncpg/rapidfuzz/thefuzz; package
  tidak mengimpor DB/fuzzy/`tools`.

### 15.6 File baru/diubah (Milestone 2)

- **Baru:** `src/skinfit_ai/taxonomy/export.py`,
  `tests/taxonomy/test_export.py`, `tests/taxonomy/test_boundaries.py`,
  `tests/taxonomy/test_taxonomy_drift.py`, `tests/taxonomy/test_dataset_parity.py`,
  `tests/taxonomy/test_dataset_stream.py`, `tools/golden/extract_dataset_tuples.py`,
  `tests/fixtures/golden/dataset_component_tuples.json`.
- **Diubah:** dokumen ini (§15), serta `tools/golden/generate_golden.py` (`cmd_dataset`
  kini mendelegasikan ke satu generator streaming). Tidak ada perubahan pada `text.py`,
  normalizer, decomposer, matching, registry, atau fixture Q1–Q7.

### 15.7 Hasil pengujian aktual

- `uv run pytest tests/taxonomy -q` (tanpa env): **164 passed, 6 skipped**.
- `SKINFIT_LARAVEL_REPO=… uv run pytest tests/taxonomy -q`: **170 passed** (±3,8 s,
  termasuk re-ekstraksi dataset live).
- `uv run mypy src tests`: **Success, 39 files**.
- `ruff check` + `ruff format --check` pada **semua file yang disentuh**: **lulus**.
- `generate_golden.py dataset` dan `extract_dataset_tuples.py` menghasilkan fixture G6
  **byte-identik** (`sha256=47b1d12d…`).
- Utang `ruff/format` pra-sesi pada file lain tetap **tidak dibersihkan** (sesuai
  instruksi) dan masih membuat `ruff check .` gagal.

### 15.8 Review hardening (pasca code-review)

- **Export transaksional:** seluruh target di-preflight sebelum menulis; penulisan via
  temp + `os.replace` dan manifest ditulis terakhir. Bila artifact berbeda tanpa
  `--force`, **tidak ada** file yang setengah-tertulis (regression test ditambahkan).
- **`transfer_ownership` fail-closed:** memvalidasi schema/ownership/baseline/entry_counts,
  mencocokkan checksum + versi JSON pendamping sebelum flip, dan menulis manifest secara
  atomik. JSON ter-hash tidak disentuh.
- **Satu generator G6:** `cmd_dataset` di `generate_golden.py` kini memanggil
  `extract_dataset_tuples.summarize` + `add_php_match_keys`; tidak ada lagi jalur yang
  memuat 171 MB ke memori atau menulis header parsial.
- **Provenance G6 dikunci:** `test_frozen_counts_match_real_dataset` memanggil
  `assert_header_matches_baseline` dan memastikan `generator == extract_dataset_tuples.py`.
- **Parser streaming diuji unit:** `iter_array(chunk_size=…)` diuji untuk chunk 1–1 MiB,
  escape/koma/kurung di dalam string, Unicode, array kosong, serta input malformed
  (tanpa array, unterminated, JSON invalid, chunk_size non-positif).
- **Boundary test lebih ketat:** pencocokan paket terlarang memakai prefix
  (`psycopg-binary`, `sqlalchemy-utils`, dst.), bukan hanya nama persis.

### 15.9 Keterbatasan & pekerjaan tersisa

- R1 masih OPEN: PHP produksi belum diketahui; paritas hanya diklaim untuk PHP 8.5.4.
- `product_context_downgrade` (13 komponen) dan resolver PU tetap ditunda ke ETL (D2).
- Dataset parity bergantung pada dataset lokal; di CI tanpa dataset, 2 test di-skip
  (fixture G6 tetap membekukan hasil terukur).
- Belum ada: adopsi snapshot di sisi Laravel (R4/R5, di luar Stage 2), pembersihan utang
  lint, dan Stage 3.
- Langkah berikutnya: tinjau/approve G1, putuskan pembersihan lint, lalu integrasi
  konsumen Laravel sebelum `transfer_ownership` produksi.

---

## 16. Finalisasi Stage 2 — Audit Independen, R1, Consumer Readiness, Acceptance

### 16.1 Executive Summary

- **Implementasi Stage 2: COMPLETE.** Golden Q1–Q7, drift G1, parity G6, snapshot export,
  ownership gate, dan boundary AC-51 terverifikasi terhadap oracle Laravel nyata.
- **Production parity readiness: TERMINAL TAPI TERBATAS (R1 exact-patch OPEN).** Keluarga
  versi production teridentifikasi sebagai **PHP 8.4** (FrankenPHP `1-php8.4`); patch persis
  dan digest image deployed belum dapat dibuktikan, sehingga parity hanya diklaim untuk
  PHP 8.5.4 lokal.
- **Status akhir: STAGE 2 COMPLETE WITH LIMITATIONS** (lihat §16.16).

### 16.2 Scope dan Arsitektur

- Scope: taxonomy & material normalization Python yang mereplikasi kontrak Laravel
  (`MaterialTextNormalizer`, `V2MaterialMatcher`, `data-pipeline/mappings.py`), tanpa DB,
  tanpa ETL resolver PU (D2), tanpa adopsi Laravel (R4/R5).
- Arsitektur: `registry` (cek versi+checksum, fail-closed) → `text` (primitif PHP) →
  `normalizer`/`decomposer` → `matching` (3 kunci) → `export` (snapshot+manifest+gate).
  `tools/golden/*` dev-only (oracle + generator streaming), tidak diimpor runtime.

### 16.3 Taxonomy Contract

- `taxonomy_version = 1.0.0`; matching keys tetap
  `(base_fiber, canonical_material, material_class)`; unknown/ambiguous/unresolved
  fail-closed; avoided terms unresolved dipertahankan.
- `ownership`/`baseline` hanya di manifest; checksum JSON tidak berubah saat ownership flip.
- Laravel tetap source of truth selama migrasi; Python tidak mengakses DB Laravel.
  `ownership` produksi **tidak** ditransfer pada finalisasi ini (tetap `laravel`).

### 16.4 Golden Harness dan PHP Parity

- Audit M1 (finalisasi): `test_golden_quirks.py` membaca expected dari fixture (bukan
  buatan Python) dan mengunci Q1–Q7 secara struktural; header semua fixture memuat
  `generator`, `laravel_commit=3ef5047…`, 4 `source_blobs`, `php_version=8.5.4`
  (kecuali `decompose_golden` yang oracle-nya `mappings.py`, `php=null`).
- Klaim “40 mismatch” (§14.3) terkonfirmasi arahnya: override `mb_strtolower` lama
  (`İ`→`i`, `Σ`→`σ`) salah; `str.lower()` penuh cocok dengan PHP 8.5.4
  (`İ`→`i`+U+0307, `Σ` akhir→`ς`). Live harness (9 test quirks+harness) hijau.
- Regenerasi **seluruh** fixture via `generate_golden.py all` → **byte-identical**
  (7 file, sha256 tidak berubah).

### 16.5 Material Normalization

- `clean_material_text` mereplikasi `str_replace({™,®})` + `/\s+/` (ASCII, tanpa `/u`) +
  `trim` mask PHP eksplisit + `mb_strtolower` Unicode penuh; `strtolower` matching tetap
  ASCII-only (Q4). NBSP (`\u00a0`) lolos sebagai `unknown`; NUL/VT ter-trim (Q3).

### 16.6 Decomposition dan Matching

- Decomposer mereplikasi `mappings.py::decompose_canonical_fiber`; matching 3 kunci
  terurut ter-dedup dengan `empty("0")` PHP terbuang (Q5/Q7) dan kelas sebagai term cocok
  seluruh kelas (Q6). Resolver PU konteks-produk tetap di ETL (D2).

### 16.7 G1 Taxonomy Drift

- 9 koleksi dibandingkan taxonomy JSON vs G1 (config PHP + mappings): **0 drift**.
- Finalisasi menambahkan **live `mappings.py` dump test** (8 kunci: canonical, alias,
  decomposition, class map/values, non-fiber, uncertain-decomp, uncertain-terms):
  semua **MATCH** terhadap G1. `KNOWN_FIBERS` (79) adalah kosakata lookup superset;
  canonical (50) ⊆ di dalamnya — konsisten, bukan drift.
- `collision_excluded_terms` bersifat dokumentatif/turunan (bukan koleksi sumber Laravel)
  sehingga di luar 9 koleksi drift, sesuai desain.

### 16.8 G6 Dataset Parity

- 87 tuple unik dari 52.772 komponen (29.097 produk) terekstraksi streaming; header
  provenance dikunci baseline; regenerasi dua jalur **byte-identical**
  (`sha256=47b1d12d…`).
- **13 downgrade ditelusuri penuh** (semua ASOS, `raw_label="Polyurethane"`,
  `material_class=uncertain`, `base_fiber=None`, `quarantined_unresolved`; parser
  `_resolve_pu_context` men-*downgrade* karena deskriptor woven/knit bertentangan dengan
  asumsi film faux-leather — perilaku **benar/intensional**, selaras validator):
  `asos_115963533, asos_116769311, asos_117769912, asos_119704591, asos_119894105,
  asos_120646833, asos_121661837, asos_122695233, asos_123111141, asos_123373898,
  asos_124343370, asos_125825152, asos_125825153`.
  Daftar ini dibekukan oleh `test_live_downgrade_product_ids_are_traceable`; agregasi G6
  tidak menghilangkan informasi audit karena ID dapat ditelusuri di dataset.
- Python global untuk `Polyurethane` adalah `synthetic_material/non_fiber`; hasil dataset
  `uncertain` adalah efek konteks ETL (D2), bukan kesalahan normalizer.

### 16.9 Snapshot Export dan Manifest

- Export menyalin JSON byte-identik (`sha256=a3db3d9b…`), manifest deterministik
  (`sort_keys`, `indent=2`); dua export → **identik**; checksum manifest = terhitung =
  sumber. Penulisan transaksional (preflight + temp + `os.replace`, manifest terakhir,
  tanpa partial snapshot valid).

### 16.10 Ownership dan Integrity Gate

- `transfer_ownership` memvalidasi schema/ownership/baseline/entry_counts serta
  checksum+versi JSON pendamping sebelum flip; mismatch/missing → fail-closed tanpa
  mengubah manifest; tulis atomik. Gate `False` tidak pernah mengubah file.

### 16.11 Runtime Dependency Boundary

- Runtime deps tepat `{fastapi, pydantic, pydantic-settings, uvicorn}`; `uv.lock` bebas
  sqlalchemy/pymysql/mysqlclient/psycopg*/asyncpg/rapidfuzz/thefuzz (termasuk varian
  prefix); taxonomy tidak mengimpor DB/fuzzy/`tools`.

### 16.12 Laravel Consumer Readiness (read-only, bukan implementasi)

- **Titik adopsi snapshot:** `MaterialTextNormalizer` (membaca
  `config('material_aliases.*')` per panggilan) dan/atau generasi
  `config/material_aliases.php`. Pemakai: `V2RecommendationService`,
  `V2OutfitPersistenceService`, `ComfortProfileController`, dan
  `PilotEvaluationController` (via `normalizeList` preferred/avoided);
  `PreferenceInterpretationService` (via `normalize()` per token/bigram).
- **Kontrak:** input teks material mentah. `normalize()` mengembalikan
  `raw_input`, `normalized_input`, `canonical_material`, `base_fiber`,
  `modifiers{sourcing_modifier, treatment_modifier, fiber_variant_modifier}`,
  `taxonomy_status`, `normalization_status` (tanpa `material_class` — field itu milik
  decomposer/komponen V2 tersimpan); `normalizeList()` menambahkan `effective_terms`
  dan `unresolved_terms`. Kontrak ini identik dengan paritas Python yang terbukti.
- **`V2MaterialMatcher`** memakai field komponen tersimpan (bukan config teks) dengan
  kunci yang sama; **`CatalogAttributeNormalizer` jalur V2** memakai
  `canonical_material` DB dan **jalur V0** memakai field relasi `$garment->material` —
  keduanya tidak bergantung pada normalizer teks, sehingga snapshot terutama berdampak
  pada normalisasi preferensi V2 (bukan V0).
- **Risiko & mekanisme yang harus ditambahkan saat adopsi:** saat ini Laravel **belum**
  memiliki verifikasi checksum/versi taxonomy; adopsi wajib fail-closed (snapshot
  hilang/rusak/mismatch → tolak/error ter-log, jangan fallback diam-diam ke data basi),
  dengan pin `taxonomy_version` + `sha256` manifest. Dampak version mismatch harus
  memblokir pemuatan normalizer, bukan menurunkan kualitas secara senyap.

### 16.13 Test Results (finalisasi)

- `uv run pytest tests/taxonomy -q`: **164 passed, 8 skipped**.
- `SKINFIT_LARAVEL_REPO=… uv run pytest tests/taxonomy -q`: **172 passed**.
- `uv run mypy src tests`: **Success, 39 files**.
- `ruff check` + `ruff format --check` pada 8 file yang diubah: **lulus**.
  Utang `ruff check .` pra-sesi (15 E501) tetap, tidak dibersihkan.
- Regenerasi semua fixture + determinisme export + checksum snapshot: **lulus**
  (byte-identical, `a3db3d9b…`).

### 16.14 Known Limitations

- Parity PHP hanya dibuktikan pada **8.5.4 lokal**, bukan patch production 8.4.x.
- Resolver PU produk-kontekstual (561 confirmed + 13 downgrade) berada di ETL, bukan
  normalizer Stage 2.
- Test live (PHP/dataset/mappings) di-skip tanpa `SKINFIT_LARAVEL_REPO`/dataset.

### 16.15 Unresolved Issues

- **R1 (exact patch OPEN, family RESOLVED ke PHP 8.4):** bukti —
  `composer.json: php ^8.4`, `Dockerfile: dunglas/frankenphp:1-php8.4` (builder+production),
  CI `php-version: '8.4'`, `docker-compose.prod.yml` me-`build:` Dockerfile tersebut
  (`image: skin-aware-fashion:latest`);
  `composer.lock platform ^8.3` kedaluwarsa. Informasi yang masih diperlukan: digest/tag
  image ter-deploy atau output `php -v` production untuk mengunci patch 8.4.x dan
  mereplikasi harness di 8.4. Docker lokal tidak dapat diakses (permission), sehingga
  pengujian 8.4 tidak dijalankan. **Jangan klaim production parity.**
- Adopsi snapshot Laravel (R4/R5) dan pembersihan lint: luar scope finalisasi.

### 16.16 Stage 2 Acceptance Assessment

- Kriteria terpenuhi: Q1–Q7 lulus; drift reproducible (termasuk live mappings + live PHP
  config); seluruh sumber relevan diaudit; dataset parity reproducible; 13 downgrade
  tertelusur per-ID; export deterministik; checksum/manifest tervalidasi; ownership
  fail-closed; boundary tervalidasi; consumer readiness terdokumentasi; pengujian relevan
  hijau; tanpa perubahan tidak sah pada Laravel/dataset.
- **Implementasi Stage 2: COMPLETE.**
- **Production parity readiness: INCOMPLETE (R1 exact-patch OPEN).**
- **Status akhir: STAGE 2 COMPLETE WITH LIMITATIONS.**



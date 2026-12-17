# 03 — Data Pipeline and Taxonomy

**Tujuan:** Mendokumentasikan pipeline data offline (ETL), skema katalog V1/V2, taksonomi material, mekanisme integritas, serta batas reproduktibilitas.  
**Sumber:** `src/skinfit_ai/etl/`, `src/skinfit_ai/taxonomy/`, `tests/taxonomy/`, `tests/etl/`, dan dokumentasi stage terkait.

---

## 1. Pemisahan Runtime vs Offline

| Area | Runtime API | Offline ETL |
|---|---|---|
| Taksonomi | Ya | Ya (sumber yang sama) |
| Normalisasi material request | Ya | Ya |
| Parsing katalog produk | Tidak | Ya |
| Validasi schema V2 | Tidak | Ya |
| Akses dataset eksternal | Tidak | Ya |

ETL **tidak dijalankan** oleh API. Ia adalah proses terpisah untuk membangun katalog dan review queue. Bukti: tidak ada import `skinfit_ai.etl` di `src/skinfit_ai/api/`.

---

## 2. Resolusi Lokasi Dataset

`resolve_datasets_root()` (`src/skinfit_ai/etl/paths.py:14-42`) memakai prioritas:

1. `SKINFIT_DATASETS_DIR`
2. `SKINFIT_LARAVEL_REPO/storage/app/datasets`
3. `<skinfit-ai>/storage/app/datasets`
4. `../Techcompfest-2027/storage/app/datasets`
5. Fallback `<skinfit-ai>/storage/app/datasets`

Konsekuensi: **tidak ada dataset di dalam repositori**; pipeline tidak dapat dijalankan pada clone bersih tanpa menyediakan dataset eksternal.

---

## 3. Tahapan ETL

Alur konseptual:

```mermaid
flowchart LR
    A[Raw ASOS / WFC] --> B[extractors.py]
    B --> C[normalize.py]
    C --> D[filter.py]
    D --> E[integrate.py]
    E --> F[unified_catalog.json V1]
    F --> G[material_v2_parser.py]
    G --> H[result_unified_data_v2.json V2]
    H --> I[validate_schema_v2.py]
    G --> J[material_review_queue.json]
```

| Modul | Peran | Catatan |
|---|---|---|
| `etl/extractors.py` | Ekstraksi field dari sumber | ±655 baris; regex pembersihan judul/atribut |
| `etl/normalize.py` | Normalisasi teks/atribut | ±358 baris |
| `etl/filter.py` | Filter kandidat produk | — |
| `etl/mappings.py` | Pemetaan serat/istilah | ±1029 baris; `decompose_canonical_fiber` |
| `etl/integrate.py` | Deduplikasi & integrasi ASOS + WFC | ±856 baris; analisis duplikat berbasis URL/gambar/jaccard |
| `etl/material_v2_parser.py` | Konversi V1 → V2 dengan section material | ±958 baris; menghasilkan `result_unified_data_v2.json` |
| `etl/validate_schema_v2.py` | Validator JSON Schema Draft 2020-12 + konsistensi lintas field | Membutuhkan `jsonschema` |
| `etl/validate.py` | Validasi katalog V1 | — |
| `etl/sources/asos/*` | Klasifikasi, dedup, ekstraksi detail, audit | Tooling sumber ASOS |

Dokumentasi kode menyebut output V2 mencakup **29.097 produk** (`src/skinfit_ai/etl/material_v2_parser.py:1-8`). Angka ini konsisten dengan dokumentasi stage (`docs/AI/ARCHITECTURE.md`, `docs/AI/README.md`), tetapi **tidak diverifikasi ulang** dalam audit ini karena dataset tidak tersedia.

---

## 4. Skema Katalog V2

File schema: `src/skinfit_ai/etl/schemas/material_schema_v2.schema.json`.

- `$schema`: `https://json-schema.org/draft/2020-12/schema`
- `title`: `Unified Product Catalog — Material Sections Schema V2`
- **26 properti**, semuanya `required`.
- `additionalProperties` dan `allOf`/`$defs` dipakai untuk aturan turunan.

Properti utama:

```text
product_id, source_dataset, source_url, product_name, category, subcategory,
brand, price_amount, price_currency, colors_raw, color_families, fit_type,
pattern, style_tags, seasons, description, material_composition_raw,
material_fibers, care_notes, material_id, image_urls, provenance_checked_at,
schema_version, material_sections, material_provenance, eligibility
```

`build_v2_record()` (`src/skinfit_ai/etl/material_v2_parser.py:609-825`):

- Tidak memutasi input V1.
- Menghasilkan `material_sections` dengan `section_role`, `materials`, `composition_total`, `composition_completeness`, `verification_status`, `contact_likelihood`.
- Menetapkan `schema_version = "unified_catalog_v2"` (`:789`).
- Menetapkan `material_provenance.formal_verification.status = "not_ratified"` dan `verification_method = "unverified"`.
- Menetapkan `eligibility` dengan `catalog_eligibility`, `material_eligibility`, `eligibility_reasons`, `evaluated_at`.

Nilai `material_eligibility` yang mungkin:

- `valid_unverified`
- `quarantined_unresolved`
- `insufficient_material_data`
- `source_error_blocked`
- `requires_schema_support`

Logika keputusan terlihat pada `src/skinfit_ai/etl/material_v2_parser.py:730-780`.

---

## 5. Taksonomi Material

### 5.1 Data

File: `src/skinfit_ai/taxonomy/data/material_taxonomy.json`

- `taxonomy_version`: **1.0.0**
- `schema_version`: `skinfit_material_taxonomy`
- Jumlah entri:

| Koleksi | Jumlah |
|---|---:|
| `canonical_taxonomy` | 50 |
| `aliases_en` | 24 |
| `aliases_id` | 8 |
| `material_classes` | 9 |
| `material_class_map` | 55 |
| `decompositions` | 8 |
| `non_fiber_materials` | 12 |
| `uncertain_terms` | 5 |
| `uncertain_canonical_decompositions` | 2 |
| `collision_excluded_terms` | 3 |

Contoh alias penting: `spandex → elastane`, `pu → polyurethane`, `katun → cotton`, `sutera/sutra → silk`, `wol → wool`.

Contoh `uncertain_terms`: `fleece`, `other fibres`, `other materials`, dan istilah sejenis yang tidak dipaksa menjadi kanonik.

### 5.2 Manifest dan kepemilikan

File: `src/skinfit_ai/taxonomy/data/material_taxonomy.manifest.json`

- `ownership`: **`laravel`**
- `manifest_schema`: `skinfit_material_taxonomy_manifest_v1`
- `sha256`: `a3db3d9b92cb66e6699379697ea9860eb8f0376ee678d1da88db2c615061a130`
- `taxonomy_version`: `1.0.0`
- Baseline commit Laravel: `3ef5047e39e21ffe109ae8fcff92845dd6cc5858` (tercatat di manifest).

Implikasi: **sumber kebenaran taksonomi berada di Laravel**; Python menyimpan salinan yang harus konsisten secara checksum/versi. Perubahan sepihak di Python berisiko drift.

### 5.3 Integritas saat runtime

`load_taxonomy()` (`src/skinfit_ai/taxonomy/registry.py:120-140`):

- Membaca bytes JSON dan manifest.
- Memvalidasi `manifest_schema`.
- Menghitung SHA-256 dan membandingkan dengan manifest.
- Memastikan `taxonomy_version` manifest = data.
- Gagal → `TaxonomyIntegrityError`.
- Registry di-cache per proses via `@functools.cache` (`src/skinfit_ai/taxonomy/registry.py:141-143`).

### 5.4 Modul taksonomi

| Modul | Tanggung jawab |
|---|---|
| `models.py` | Tipe/struktur registry |
| `registry.py` | Pemuatan + validasi manifest/checksum |
| `text.py` | Pembersihan teks material |
| `normalizer.py` | Normalisasi label → canonical/base fiber |
| `decomposer.py` | Dekomposisi serat (mis. blended/coated) |
| `matching.py` | Pencocokan istilah/preferensi |
| `export.py` | Ekspor dengan gate `transfer_ownership` |
| `errors.py` | `TaxonomyIntegrityError` dan error terkait |

Status yang dipakai:

- `TaxonomyStatus`: `canonical | mapped_alias | uncertain_review | unrecognized | invalid`
- `NormalizationStatus`: `resolved | ambiguous | unknown | invalid`
- `DecompositionStatus`: `exact_base | decomposed | non_fiber | uncertain | unsupported`

Prinsip penting pada feature extraction: **hanya hasil `resolved` yang dihitung sebagai match**; unknown/ambiguous tidak pernah menjadi match (`src/skinfit_ai/features/material_features.py:1-10`).

---

## 6. Relasi Taksonomi ke Ranking

1. Material kandidat dinormalisasi lewat registry (`src/skinfit_ai/features/material_features.py:44-70`).
2. Preferensi eksplisit dinormalisasi ke himpunan `preferred_terms`/`avoided_terms`, termasuk base fiber.
3. Avoided term yang tidak dikenal **tidak** menghasilkan hard exclusion (karena tidak ter-resolve); ini perilaku aman tetapi dapat mengejutkan pengguna.
4. Percentage dan `contact_likelihood` (jika ada) memodulasi boost preferensi (`src/skinfit_ai/ranking/rule_based.py:146-180`).

---

## 7. Validasi Schema V2

`validate_schema_v2.py`:

- Memakai `Draft202012Validator` + `FormatChecker` dari `jsonschema`.
- Memetakan label section mentah ke `section_role` melalui `CANONICAL_SECTION_ROLE_MAP` (gabungan base + konfirmasi Stage 12.4B.2A).
- Memvalidasi konsistensi material lintas field dan menjamin aturan P0.
- Menyediakan `BASE_CANONICAL_SECTION_ROLE_MAP` dan `STAGE_12_4B_2A_CONFIRMED_SECTION_ROLE_MAP` (`src/skinfit_ai/etl/validate_schema_v2.py:27-91`).

Karena `jsonschema` berada di kelompok dependensi `etl` (bukan `dev`), test schema V2 di-skip bila environment test tidak memasang kelompok tersebut. Ini yang terjadi pada audit (`tests/etl/test_schema_v2.py` skip).

---

## 8. Sumber ASOS

`src/skinfit_ai/etl/sources/asos/`:

- `classify.py`
- `classify_products.py`
- `deduplicate.py`
- `extract_details.py`
- `audit.py`

Modul ini berorientasi tooling/eksperimen dan tidak menjadi jalur runtime. Ketergantungan pada file mentah membuatnya tidak dapat diuji tanpa dataset.

---

## 9. Dataset Publik Amazon Fashion 2018

- Lokasi: `data/public/amazon2018/` (gitignored).
- Kontrak benchmark: `public-benchmark-1`.
- SHA-256 dataset: `c72e84207601cd00840a91b9b4433c60b8be800a27aa86991f5cb57f29b99825`.
- Catatan penting: **tidak ada lisensi terbuka**; rating bukan label kenyamanan kulit.
- Hasil eksperimen di `data/public/amazon2018/runs/lenskit-*` dan `staging/benchmark_summary.json`.
- Ringkasan hasil: itemknn NDCG@10 ≈ `0.00131`, popularity NDCG@10 ≈ `7.15e-05`, global-mean RMSE ≈ `1.29`, bias RMSE ≈ `1.33`.
- Baseline bukan bukti kualitas ranking material; hanya pembanding eksperimen.

---

## 10. Keterbatasan dan Risiko Data

| Risiko | Dampak | Bukti |
|---|---|---|
| Dataset tidak ada di repo | Pipeline tidak reproducible dari clone bersih | `src/skinfit_ai/etl/paths.py:14-42` |
| `jsonschema` tidak di dev group | Validasi schema V2 tidak berjalan di test default | `pyproject.toml:24-27`; test skip |
| Taksonomi milik Laravel | Drift bila salah satu sisi berubah tanpa sinkronisasi | manifest `ownership: laravel` |
| Checksum hanya saat startup | Perubahan file saat runtime tidak terdeteksi | `registry.py:141-143` |
| Tidak ada commit git | Sulit melacak perubahan data/taksonomi | git status |
| Anotasi manusia belum terisi | Klaim kualitas tidak dapat divalidasi | `notebooks/results/human_relevance_annotation_*.csv` |
| Lisensi dataset publik tidak jelas | Risiko legal/distribusi | metadata benchmark |

---

## 11. Kesimpulan

Pipeline data dan taksonomi **terimplementasi serius** dan memiliki mekanisme integritas yang baik (checksum, manifest, ownership). Namun, pipeline berada di luar cakupan runtime dan **tidak dapat direproduksi tanpa dataset eksternal**. Untuk audit lanjutan, prioritaskan: (1) dokumentasi prosedur pengadaan dataset, (2) pemasangan `jsonschema` di CI, dan (3) sinkronisasi taksonomi lintas repo dengan test parity yang benar-benar berjalan.

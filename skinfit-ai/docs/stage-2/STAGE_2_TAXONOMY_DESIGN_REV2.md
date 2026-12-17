# STAGE 2 — TAXONOMY & MATERIAL NORMALIZATION: DESIGN REVISION 2

- **Status:** Final design, menunggu persetujuan sebelum implementasi
- **Menggantikan (sebagian):** [STAGE_2_TAXONOMY_DESIGN.md](STAGE_2_TAXONOMY_DESIGN.md) (rev 1). Bagian audit rev 1 (§2–§7: baseline repo, arsitektur Laravel, alur data, taksonomi, dataset, kontrak PHP) **tetap berlaku dan tidak diulang di sini**. Yang digantikan: §8 (modul), §9 (taxonomy), §10 (golden), §11 (risiko), §12 (urutan), §13 (acceptance).
- **Rencana eksekusi:** [STAGE_2_IMPLEMENTATION_PLAN.md](STAGE_2_IMPLEMENTATION_PLAN.md)
- **Baseline Laravel:** branch `feat/data-normalization`, HEAD `3ef5047`. Diverifikasi bersih (working tree = HEAD) untuk empat sumber acuan:

| File sumber | Git blob (HEAD) |
| --- | --- |
| `config/material_aliases.php` | `89e694c202f61e643c0916ea14a2c45a15e480e6` |
| `data-pipeline/mappings.py` | `fcc5476229e73db9a1a60dcad3b66aefb84c0f15` |
| `app/Services/Normalization/MaterialTextNormalizer.php` | `c771734c94147bb2ba5be6e04502bc2527ae5a49` |
| `app/Services/Recommendation/V2/V2MaterialMatcher.php` | `9ff31b504304dc3e13a86afd92651f4e99637088` |

Tiga file Laravel lain yang kotor di working tree (`config/recommendation.php`, `resources/js/app.tsx`, `routes/web.php`) **tidak** menjadi sumber acuan Stage 2.

---

## 1. Keputusan dan Dampaknya pada Desain

| # | Keputusan (ditetapkan pengguna) | Dampak konkret pada desain |
| ---: | --- | --- |
| 1 | Laravel = baseline perilaku saat migrasi | Semua *expected output* berasal dari eksekusi aktual kode PHP/`mappings.py` pada blob di atas. Quirk PHP direplikasi apa adanya (*bug-for-bug*) selama Fase A. Penyimpangan dilarang kecuali dicatat sebagai deviasi terdokumentasi + disetujui. |
| 2 | Setelah parity, `skinfit-ai` memiliki canonical taxonomy | Kepemilikan berpindah lewat **gerbang G1** (§4.3), bukan otomatis. Sebelum G1: JSON turunan Laravel (`ownership=laravel`). Sesudah G1 + persetujuan eksplisit: `ownership=skinfit-ai`. |
| 3 | Laravel memakai *generated snapshot* | Satu perintah `export` menghasilkan salinan byte-identik + manifest. Laravel tidak boleh mengedit snapshot. Adopsi di sisi Laravel = permintaan perubahan terpisah (di luar Stage 2, butuh izin mengubah repo Laravel). |
| 4 | Versi + SHA-256 | Checksum dihitung atas **byte file JSON** (bukan JSON hasil re-serialisasi) agar PHP dan Python memverifikasi dengan `hash_file('sha256')` / `hashlib` tanpa masalah kanonikalisasi lintas-bahasa. |
| 5 | Normalizer, decomposition, matching keys diuji terpisah | Tiga modul, tiga file golden, tiga file test, tanpa saling impor kecuali via `TaxonomyRegistry`. |
| 6 | AI-4 pindah ke Stage 3 | `preference_interpreter.py`, `preference_lexicon_*.json`, `suspect_material_tokens`, benchmark 50 kalimat **dikeluarkan** dari Stage 2. |
| 7 | Hierarki matching keys | Fungsi tunggal menghasilkan tuple berurut `(base_fiber, canonical_material, material_class)`. |
| 8 | Fail-closed unknown/ambiguous/unresolved | Invarian I1–I7 (§3.4) diuji sebagai properti, bukan hanya contoh. |

### 1.1 Keputusan turunan (usulan saya — mohon konfirmasi saat menyetujui)

| ID | Usulan | Alasan |
| --- | --- | --- |
| D1 | `CatalogAttributeNormalizer` + `WarmthWeatherCalculator` (12 atribut AI-3) **keluar dari Stage 2**, masuk Stage 4 (`features/`). | Bukan taxonomy/normalisasi material; tidak disebut pada keputusan 1–8; mencampurnya melanggar prinsip keputusan 5/6 (satu stage satu kontrak). |
| D2 | Resolver konteks `polyurethane` (`_resolve_pu_context`) dan resolusi `section_role` **ditunda ke stage ETL**. | Bergantung pada parsing section teks mentah; kandidat dari Laravel sudah membawa `material_class`/`base_fiber` final. Konsekuensi: 13 komponen `product_context_downgrade` dikecualikan dari AC-22 dan didaftar eksplisit. |
| D3 | Versi taxonomy awal = `1.0.0` ("parity dengan Laravel `3ef5047`"). | Menghindari kesan ada "taxonomy v2" ganda dengan Material Schema V2. |
| D4 | `ownership`, `baseline` disimpan di **manifest**, bukan di JSON ter-hash. | Membalik kepemilikan bukan perubahan perilaku; tidak boleh mengubah checksum data. |

---

## 2. Cakupan Stage 2

**Dalam cakupan:** `TaxonomyRegistry` (data+versi+checksum+invarian); `clean_material_text`; `normalize_material` / `normalize_material_list` (parity `MaterialTextNormalizer`); `decompose_canonical_fiber` (parity `mappings.py`); `component_match_keys` + `terms_match_keys` (parity `V2MaterialMatcher::componentMatchKeys` + `array_intersect`); `export` snapshot; harness golden (PHP runner + extractor).

**Di luar cakupan (jangan dikerjakan di Stage 2):** AI-4 (Stage 3); atribut katalog/warmth (D1); PU-context & section role (D2); `V2EligibilityGate`; `V2MaterialMatcher::evaluate` (skor/hard-exclude); endpoint/schema request; middleware token; ranking; perubahan repo Laravel; perubahan dataset.

---

## 3. Arsitektur Revisi

### 3.1 Struktur berkas

```text
src/skinfit_ai/taxonomy/
├── __init__.py            # facade publik
├── data/
│   ├── material_taxonomy.json            # data perilaku + taxonomy_version (ter-hash)
│   └── material_taxonomy.manifest.json   # sha256, versi, baseline, ownership (tidak ter-hash)
├── errors.py              # TaxonomyIntegrityError
├── models.py              # kontrak pydantic frozen (nama field = kunci PHP)
├── registry.py            # load + verifikasi checksum + invarian; TaxonomyRegistry immutable
├── text.py                # clean_material_text, php_empty, ascii_lower
├── normalizer.py          # normalize_material, normalize_material_list
├── decomposer.py          # decompose_canonical_fiber
├── matching.py            # component_match_keys, terms_match_keys
└── export.py              # snapshot generator (python -m skinfit_ai.taxonomy.export)
tools/golden/              # BUKAN bagian paket; dev-only
├── php_runner.php         # shim config(), memuat file PHP asli apa adanya
├── extract_inventory.py   # dump data sumber Laravel -> G1
├── extract_dataset_tuples.py  # baca dataset read-only -> G6
└── generate_golden.py     # orkestrasi + header provenance
tests/taxonomy/            # satu file test per modul
tests/fixtures/golden/     # G1..G7 (dibekukan)
```

Tidak ada dependency runtime baru. `tools/` tidak diimpor oleh paket.

### 3.2 Kontrak (nama field identik dengan PHP agar diff golden langsung)

- `MaterialNormalization`: `raw_input: str`, `normalized_input: str`, `canonical_material: str|None`, `base_fiber: str|None`, `modifiers: Modifiers`, `taxonomy_status ∈ {canonical, mapped_alias, uncertain_review, unrecognized, invalid}`, `normalization_status ∈ {resolved, ambiguous, unknown, invalid}`.
- `MaterialListNormalization`: `items`, `effective_terms: tuple[str,...]`, `unresolved_terms: tuple[UnresolvedTerm,...]` (`raw_input, normalized_input, normalization_status, taxonomy_status`).
- `Decomposition`: `canonical_fiber, material_class, base_fiber, sourcing_modifier, treatment_modifier, fiber_variant_modifier, taxonomy_status, decomposition_status`.
- `component_match_keys(base_fiber, canonical_material, material_class) -> tuple[str, ...]`.
- `terms_match_keys(terms: Sequence[str], keys: Sequence[str]) -> bool`.

### 3.3 Tiga lapisan, tiga perilaku yang sengaja berbeda

| Lapisan | Sumber paritas | Alias dipakai | `canonical` saat tak dikenal | Konsumen |
| --- | --- | --- | --- | --- |
| `normalizer` | `MaterialTextNormalizer.php` | EN **+ ID** | `None` | profil/override user |
| `decomposer` | `mappings.py::decompose_canonical_fiber` | **EN saja** | string `norm` (bukan `None`) | ETL / audit komponen |
| `matching` | `V2MaterialMatcher::componentMatchKeys` + `array_intersect` | — | — | evaluasi komponen |

Registry menyimpan `aliases_en` dan `aliases_id` terpisah agar perbedaan ini tidak bisa terhapus tanpa sengaja.

### 3.4 Invarian fail-closed (diuji sebagai properti)

- **I1** Input tidak dikenal/ambigu/invalid tidak pernah `normalization_status="resolved"`. Satu-satunya kasus `canonical_material != None` bersama `ambiguous` adalah `polyethylene`/`polyethersulfone` (kontrak Laravel).
- **I2** Setiap input string non-kosong yang tidak `resolved` muncul di `effective_terms` **dan** `unresolved_terms`. Tidak ada istilah dibuang diam-diam.
- **I3** Tidak ada fuzzy/koreksi typo; tidak ada dependency fuzzy (`rapidfuzz`, `thefuzz`) di `uv.lock`.
- **I4** Fungsi total: tidak melempar untuk `str`, `None`, `bool`, `int`, `float`, `list`, `dict`.
- **I5** Murni dan deterministik (tanpa I/O, jam, acak) setelah registry dimuat.
- **I6** Registry gagal dimuat (checksum salah, invarian rusak, file hilang) ⇒ `TaxonomyIntegrityError`; **tidak ada fallback** ke taxonomy kosong/bawaan.
- **I7** Registry immutable (tipe `Mapping` read-only/`frozenset`/tuple); mutasi menimbulkan error.

### 3.5 Quirk PHP yang wajib direplikasi (ditemukan saat audit; dikunci oleh golden)

| ID | Quirk | Implementasi Python |
| --- | --- | --- |
| Q1 | `polyethylene`/`polyethersulfone`: `taxonomy=canonical`, `normalization=ambiguous`, `canonical` terisi, `base_fiber=None` | cabang eksplisit |
| Q2 | String kosong/whitespace di `normalize_list`: masuk `items`, **tidak** ke `effective_terms` maupun `unresolved_terms` | replikasi |
| Q3 | Item non-string: `raw_input = (string)` untuk skalar, `get_debug_type` untuk lainnya (`null`→`"null"`, array→`"array"`); masuk `unresolved_terms`, **tidak** ke `effective_terms` | replikasi; float dibatasi (R3) |
| Q4 | `trim()` PHP hanya memangkas `" \t\n\r\0\x0B"`; `\s+` tanpa `/u` hanya whitespace ASCII | `text.py` pakai set eksplisit, bukan `str.strip()`/`\s` Unicode |
| Q5 | `mb_strtolower` (Unicode) untuk normalizer, tetapi `strtolower` (ASCII-only sejak PHP 8) untuk matching | `clean_material_text` Unicode-lower; `ascii_lower` terpisah untuk matching |
| Q6 | `empty()` PHP benar untuk `""`, `"0"`, `null`, `0`, `false`, `[]` | `php_empty()`; `base_fiber="0"` tidak masuk keys |
| Q7 | Matching memakai 3 kunci sekaligus; istilah yang sama dengan nilai `material_class` (mis. `fiber`, `uncertain`) akan cocok ke semua komponen kelas itu | replikasi + golden |

---

## 4. Taxonomy: Versi, Checksum, Kepemilikan, Snapshot

### 4.1 Artefak

- `material_taxonomy.json` — UTF-8, `indent=2`, kunci terurut, tanpa timestamp (reproducible). Memuat: `taxonomy_version`, `canonical_taxonomy`, `material_class_map`, `aliases_en`, `aliases_id`, `uncertain_terms`, `uncertain_canonical_decompositions`, `non_fiber_materials`, `decompositions`, `collision_excluded_terms` (dokumentatif, tidak dipakai logika).
- `material_taxonomy.manifest.json` — `manifest_schema`, `taxonomy_version`, `file`, `sha256`, `entry_counts`, `baseline{laravel_branch, laravel_commit, source_blobs{...}}`, `ownership ∈ {laravel, skinfit-ai}`.

### 4.2 Aturan checksum & versi

- `sha256 = SHA-256(bytes file JSON)`. Manifest wajib sama dengan hasil hitung ulang; `taxonomy_version` di manifest wajib sama dengan di JSON.
- SemVer: **MAJOR** = hapus istilah kanonik / ubah target alias / ubah `base_fiber` / ubah status yang memengaruhi filter keamanan; **MINOR** = tambah istilah atau alias lolos audit kolisi; **PATCH** = hanya teks dokumentatif (tetap mengubah checksum; manifest wajib diperbarui).
- Setiap perubahan MAJOR/MINOR wajib melewati tinjauan keselamatan (§7, R9) dan memperbarui golden.

### 4.3 Siklus kepemilikan

```mermaid
flowchart LR
    A["Fase A: ownership=laravel<br/>JSON diturunkan dari blob Laravel 3ef5047"] -->|"Gerbang G1:<br/>AC-01..AC-31 hijau<br/>+ persetujuan eksplisit"| B["Fase B: ownership=skinfit-ai<br/>export -> snapshot -> Laravel"]
    B -->|"perubahan taxonomy"| C["bump versi + regenerate golden<br/>+ tinjauan keselamatan"]
    C --> B
```

- **Fase A:** uji drift membandingkan JSON dengan data sumber Laravel (G1) dan, bila `SKINFIT_LARAVEL_REPO` tersedia, dengan eksekusi PHP langsung.
- **Fase B:** arah uji drift terbalik — snapshot di Laravel harus byte-identik dengan hasil `export`.
- **Snapshot:** `python -m skinfit_ai.taxonomy.export --out <dir>` menulis JSON + manifest; idempoten; menolak menimpa file yang checksum-nya berbeda tanpa `--force`.
- **Kontrak sisi Laravel (belum dikerjakan):** muat snapshot dari berkas, verifikasi `hash_file('sha256') === manifest.sha256`, gagal-tutup bila tidak cocok, dan larang edit manual (uji CI). Dua konsumen Laravel harus diumpani: `config/material_aliases.php` **dan** `data-pipeline/mappings.py` (R4).

---

## 5. Acceptance Criteria (terukur)

Perintah verifikasi default: `uv run pytest tests/taxonomy -v`. Semua AC harus hijau; "mismatch" = beda pada perbandingan *deep equality* seluruh field.

| ID | Kriteria | Ambang | Verifikasi |
| --- | --- | --- | --- |
| **AC-01** | Jumlah entri taxonomy | `canonical=50`, `material_class_map=55`, `aliases_en=24`, `aliases_id=8`, `uncertain_terms=5`, `uncertain_canonical_decompositions=2`, `non_fiber_materials=12`, `decompositions=8`, 9 nilai `material_class` | `test_registry.py` |
| **AC-02** | Invarian struktural (`canonical`, `aliases_en`, `aliases_id`, `uncertain_terms` saling lepas; target alias ∈ canonical; `base_fiber` dekomposisi ∈ canonical & kelas `fiber`; `non_fiber` ⊂ canonical) | ≥ 8 mutasi merusak, masing-masing → `TaxonomyIntegrityError` | `test_registry.py` |
| **AC-03** | Checksum | manifest = SHA-256 byte file; regenerasi 2× → byte-identik; ubah 1 byte → load gagal; versi JSON = versi manifest | `test_registry.py`, `test_export.py` |
| **AC-04** | Drift vs sumber Laravel (G1) | 0 selisih pada 9 koleksi | `test_taxonomy_drift.py` |
| **AC-05** | Baseline tercatat | `baseline.laravel_commit` penuh + 4 blob hash = nilai §header; generator menolak jalan bila blob sumber berbeda | `test_taxonomy_drift.py` |
| **AC-10** | `normalize_material` parity (G2) | 0 mismatch pada ≥ 150 kasus, 9 field | `test_normalizer.py` |
| **AC-11** | Cakupan G2 | tiap istilah registry (50 canonical, 24 EN, 8 ID, 5 uncertain) muncul ≥ 1× | `test_normalizer.py` |
| **AC-12** | `normalize_material_list` parity (G3) | 0 mismatch pada ≥ 40 daftar; urutan `items`/`effective_terms`/`unresolved_terms` ikut dibandingkan | `test_normalizer.py` |
| **AC-13** | Differential fuzz (G7) | 0 mismatch dan 0 exception pada 500 string seed tetap | `test_normalizer.py` |
| **AC-14** | Invarian I1–I5 | lulus atas seluruh istilah registry + korpus G7 | `test_normalizer_invariants.py` |
| **AC-20** | `decompose_canonical_fiber` parity (G4) | 0 mismatch pada ≥ 94 kasus (55 kunci `material_class_map` + 24 alias + ≥ 15 tambahan: tak dikenal, kapital, spasi, ™/®, non-string, kosong) | `test_decomposer.py` |
| **AC-21** | Invarian dekomposisi | `base_fiber≠None ⇒ class=fiber ∧ status∈{exact_base,decomposed}`; 12 non-fiber ⇒ `base_fiber=None`; atas 79 istilah | `test_decomposer.py` |
| **AC-22** | Paritas data nyata (G6) | 100% tuple unik `(canonical, class, base_fiber, 3 modifier, taxonomy_status, decomposition_status)` dari dataset V2 direproduksi dari `raw_label`; pengecualian hanya `class_resolution=product_context_downgrade` (13 komponen, D2) yang didaftar eksplisit | `test_decomposer.py` |
| **AC-30** | `component_match_keys` parity (G5) | 0 mismatch pada ≥ 40 kasus (termasuk `"0"`, `None`, kapital, non-ASCII) + seluruh tuple G6 | `test_matching.py` |
| **AC-31** | Hierarki kunci | urutan `(base_fiber, canonical_material, material_class)`; dedupe; `ascii_lower`; kosong/`php_empty` dibuang. Kasus hasil PHP: hindari `cotton` ⇒ cocok `organic/recycled/waxed cotton`; hindari `organic cotton` ⇒ **tidak** cocok `cotton`; hindari `wool` ⇒ cocok `merino wool`; hindari `polyamide` ⇒ **tidak** cocok `nylon`; hindari `viscose` ⇒ **tidak** cocok `rayon` | `test_matching.py` |
| **AC-40** | Export | salinan byte-identik + manifest; jalan 2× idempoten; menolak timpa tanpa `--force` | `test_export.py` |
| **AC-41** | Kepemilikan | Fase A: `ownership="laravel"`; mengganti ke `skinfit-ai` tanpa flag gerbang → ditolak oleh generator | `test_export.py` |
| **AC-50** | Gerbang kualitas | `ruff check`, `ruff format --check`, `mypy --strict`, `pytest` semua exit 0; warning pytest tetap 1 (Starlette/httpx yang sudah diketahui) | perintah standar |
| **AC-51** | Batas arsitektur | `pyproject` dependency runtime tak berubah; `uv.lock` tanpa `sqlalchemy, pymysql, mysqlclient, psycopg, asyncpg, rapidfuzz, thefuzz` | `test_boundaries.py` |
| **AC-52** | Repo Laravel & dataset tak tersentuh | output `git status --porcelain` Laravel dan SHA-256 `result_unified_data_v2.json` identik sebelum/sesudah | skrip verifikasi di laporan akhir |
| **AC-53** | Fail-closed pemuatan | tiap kegagalan pemuat (file hilang, JSON rusak, checksum salah, invarian rusak) → exception; 0 jalur fallback | `test_registry.py` |

---

## 6. Golden Fixtures

Aturan umum: dihasilkan **sekali** oleh generator dari kode asli (PHP atau `mappings.py`), dibekukan, tidak pernah dibuat ulang oleh `pytest`. Setiap file memuat header provenance (`laravel_commit`, blob hash sumber, versi PHP/Python generator, skrip generator) dan tanpa timestamp. Tes memeriksa header cocok dengan `manifest.baseline`.

**Cara PHP dijalankan tanpa menyentuh repo Laravel:** `tools/golden/php_runner.php` (di repo `skinfit-ai`) mendefinisikan shim `config()` yang membaca array dari `config/material_aliases.php` asli, lalu `require`-memuat kelas **asli tanpa modifikasi** (`MaterialTextNormalizer.php`; untuk G5, stub `App\Models\V2MaterialComponent` dengan properti publik lalu `V2MaterialMatcher.php` asli dipanggil via `ReflectionMethod` karena `componentMatchKeys` bersifat `protected`). Tanpa `artisan`/bootstrap ⇒ tidak ada penulisan log/cache ke repo Laravel. `mappings.py` dijalankan dengan `python -B` (`PYTHONDONTWRITEBYTECODE=1`). PHP 8.5.4 tersedia di mesin ini.

| ID | File | Sumber kebenaran | Isi / jumlah minimum | Dipakai oleh |
| --- | --- | --- | --- | --- |
| G1 | `laravel_source_inventory.json` | dump `config/material_aliases.php` + `mappings.py` | 9 koleksi lengkap | AC-04, AC-05 |
| G2 | `material_normalize_golden.json` | `MaterialTextNormalizer::normalize` | ≥ 150 kasus: semua 87 istilah registry (50+24+8+5); variasi kapital/spasi/tab/newline/™/®/NBSP/NUL (≥ 20); 10 typo (`polyestr`, `coton`, `spandx`, …); 15 istilah eksklusi-kolisi (`lycra`, `lycra elastane`, `elastic`, `bamboo`, `wood`, `tbc`, …); kosong/whitespace; `fiber`, `uncertain` (Q7) | AC-10, AC-11 |
| G3 | `material_normalize_list_golden.json` | `normalizeList` | ≥ 40 daftar: preferred/avoided realistis; duplikat; campuran resolved+unresolved; `["", "   ", null, 123, true, false, "Katun"]`; list/dict bersarang; float terbatas (R3) | AC-12 |
| G4 | `decompose_golden.json` | `mappings.py::decompose_canonical_fiber` | 79 istilah + ≥ 15 tambahan (non-string, kosong, tak dikenal, alias ID — harus tak dikenal di jalur ini) | AC-20, AC-21 |
| G5 | `match_keys_golden.json` | `V2MaterialMatcher::componentMatchKeys` + `array_intersect` | ≥ 40 komponen (`base_fiber="0"`, `None`, `""`, kapital, `É`, nilai kelas sebagai istilah) + matriks istilah×kunci | AC-30, AC-31 |
| G6 | `dataset_component_tuples.json` | `result_unified_data_v2.json` (dibaca read-only sekali) | tuple unik + hitungan kemunculan + `raw_label` + `class_resolution`; daftar 13 pengecualian downgrade | AC-22, AC-30 |
| G7 | `differential_fuzz_corpus.json` | `normalize` PHP | 500 string seed tetap: Unicode, kontrol, panjang ekstrem, campuran ™®, kapital acak, kombinasi istilah sah | AC-13, AC-14 |

---

## 7. Risiko yang Belum Terselesaikan

Status: **OPEN** = butuh keputusan/aksi di luar Stage 2; **PARTIAL** = dimitigasi sebagian; **ACCEPTED** = diterima eksplisit.

| ID | Risiko | Dampak | Mitigasi saat ini | Status |
| --- | --- | :---: | --- | :---: |
| R1 | Versi PHP produksi Laravel belum diketahui; golden dibuat dengan PHP 8.5.4. `mb_strtolower`/PCRE/`strtolower` dapat berbeda antar versi. | Tinggi | Header golden mencatat versi PHP; periksa `composer.json`/server sebelum G1 | **OPEN** |
| R2 | Unicode di tepi (NBSP, NUL, kapitalisasi non-ASCII, surrogate JSON) berpotensi beda PHP vs Python. | Sedang | Q4/Q5, G2/G7 memuat kasus ini; perbedaan yang ditemukan dicatat sebagai deviasi, bukan disembunyikan | PARTIAL |
| R3 | Stringifikasi float/bool/objek di `normalize_list` (`1.0` → PHP `"1"`, Python `"1.0"`). | Rendah | Batasi golden ke skalar yang teruji; payload Laravel tervalidasi `string`; dokumentasikan sebagai deviasi bila beda | PARTIAL |
| R4 | Laravel punya **dua** salinan taxonomy (`config/material_aliases.php` dan `data-pipeline/mappings.py`). Snapshot yang hanya mengumpani satu akan drift. | Tinggi | Kontrak §4.3 mewajibkan kedua konsumen; butuh perubahan di repo Laravel | **OPEN** |
| R5 | Mekanisme adopsi snapshot di Laravel belum diputuskan (loader config vs perintah artisan; interaksi `config:cache`). | Sedang | Kontrak verifikasi checksum terdefinisi, implementasi belum | **OPEN** |
| R6 | CI tanpa repo Laravel/PHP tidak bisa menjalankan drift langsung. | Sedang | G1 dibekukan sebagai pengganti; uji langsung dilewati bila `SKINFIT_LARAVEL_REPO` tak ada | PARTIAL |
| R7 | Pengguna kerja di working tree Laravel yang berubah → fixture dibuat dari sumber tak murni. | Sedang | Generator memverifikasi blob hash = manifest sebelum menjalankan | PARTIAL |
| R8 | `indonesian_aliases` hanya ada di PHP; `mappings.py` tidak memilikinya. Jalur ETL dan runtime menormalkan berbeda. | Sedang | Registry memisahkan `aliases_en`/`aliases_id`; golden mengunci keduanya | ACCEPTED |
| R9 | Taxonomy baseline mengandung keputusan produk yang memengaruhi keselamatan: `nylon≠polyamide`, `rayon≠viscose`, `lycra`/`elastic` tak dipetakan, `faux leather≠leather`. Pengguna yang menghindari `polyamide` tetap dapat produk `nylon`. | Tinggi (produk) | Dipertahankan apa adanya (keputusan 1/8); perubahan = MAJOR + tinjauan keselamatan | **OPEN** (keputusan produk) |
| R10 | Quirk Q7: istilah bernilai sama dengan `material_class` (`fiber`) mengecualikan seluruh kelas. | Rendah (arah aman) | Direplikasi + golden; perlu keputusan apakah dipertahankan setelah Fase B | **OPEN** |
| R11 | 13 komponen `product_context_downgrade` dan resolver PU ditunda (D2). | Sedang | Dikecualikan eksplisit dari AC-22; wajib masuk stage ETL | OPEN |
| R12 | D1 (CatalogAttributeNormalizer keluar dari Stage 2) belum dikonfirmasi. | Sedang | Diajukan sebagai keputusan turunan | **OPEN** |
| R13 | Dependensi dev lokal: generator butuh `php`; mesin lain tanpa PHP tak bisa meregenerasi golden. | Rendah | Fixture dibekukan; regenerasi hanya lokal & eksplisit | ACCEPTED |
| R14 | 143 `unmapped_fragments` dataset (`Lycra elastane`, `Elastic`, `PU leather`, …) tetap tak terpetakan; menambah alias butuh audit kolisi ulang. | Sedang | Di luar Stage 2; tercatat sebagai backlog taxonomy MINOR/MAJOR | ACCEPTED |
| R15 | Pembagian kerja Claude/Gemini via Antigravity belum punya mekanisme tinjauan silang otomatis yang terverifikasi. | Rendah | Tugas dibuat mandiri (interface eksplisit) agar dapat dikerjakan dan ditinjau agen berbeda; reviewer manusia pada gerbang G1 | PARTIAL |
| R16 | Penomoran stage setelah Stage 3 masih tentatif (§8). | Rendah | Hanya Stage 2–3 mengikat | ACCEPTED |

---

## 8. Peta Jalan Tentatif (hanya Stage 2–3 yang mengikat)

| Stage | Isi | Prasyarat |
| --- | --- | --- |
| 2 | Taxonomy + normalizer + decomposer + matching keys + snapshot (dokumen ini) | persetujuan desain |
| 3 | AI-4: preprocessor + lexicon (`suspect_material_tokens`) + interpretasi preferensi; benchmark 50 kalimat | Stage 2 selesai (memakai `normalize_material`) |
| 4 | Atribut katalog 12-field, warmth, harmony (D1) | Stage 2 |
| 5 | Kontrak request/response Laravel↔Python + middleware service token | Stage 2, 4 |
| 6 | Rule-Based V2 ranking parity vs PHP (golden dari PHP) | Stage 2, 4, 5 |
| 7 | Endpoint inferensi + gerbang kompatibilitas versi taxonomy | Stage 5, 6 |
| 8 | ETL port (+ PU-context/section role, D2) dan evaluasi; model eksperimen; tanpa klaim Precision@K/NDCG sebelum label manusia | Stage 6 |

---

## 9. Gerbang Sebelum Implementasi

Implementasi dimulai hanya setelah pengguna: (a) menyetujui dokumen ini dan rencana; (b) mengonfirmasi **D1–D4**; (c) menjawab R1 (versi PHP target). R4, R5, R9, R10 boleh tetap terbuka selama Stage 2 tetap pada Fase A.

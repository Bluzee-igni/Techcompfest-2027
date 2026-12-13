# Stage 2 Taxonomy & Material Normalization Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Membangun `TaxonomyRegistry` ber-versi/ber-checksum, `normalize_material(_list)`, `decompose_canonical_fiber`, dan `component_match_keys` di `skinfit-ai` dengan parity terhadap Laravel `3ef5047`, plus snapshot export.

**Architecture:** Satu `material_taxonomy.json` (ter-hash byte) + manifest; tiga modul perilaku yang terpisah (normalizer, decomposer, matching) hanya berbagi `TaxonomyRegistry`. Expected output berasal dari eksekusi kode asli Laravel secara read-only lewat runner di luar repo Laravel.

**Tech Stack:** Python 3.12, pydantic (sudah ada), pytest, ruff, mypy strict; PHP CLI hanya untuk generator golden (dev-only).

**Spec:** [STAGE_2_TAXONOMY_DESIGN_REV2.md](STAGE_2_TAXONOMY_DESIGN_REV2.md) (merujuk audit di [STAGE_2_TAXONOMY_DESIGN.md](STAGE_2_TAXONOMY_DESIGN.md) §2–§7)

## Global Constraints

- Jangan mengubah `/home/lalita/Projects/Techcompfest-2027` (termasuk `__pycache__`, log, cache) dan jangan mengubah dataset.
- **Jangan `git add`, `git commit`, atau `git push`** di repo mana pun. Langkah "verifikasi status" menggantikan langkah commit.
- Tidak ada dependency runtime baru; tidak ada DB driver/ORM; tidak ada fuzzy matcher.
- Baseline: Laravel branch `feat/data-normalization`, commit `3ef5047`; blob `config/material_aliases.php`=`89e694c2…`, `data-pipeline/mappings.py`=`fcc54762…`, `MaterialTextNormalizer.php`=`c771734c…`, `V2MaterialMatcher.php`=`9ff31b50…`.
- Menjalankan `mappings.py`: selalu `python -B` (atau `PYTHONDONTWRITEBYTECODE=1`).
- Menjalankan PHP: hanya `php tools/golden/php_runner.php …` dari repo `skinfit-ai`; dilarang `artisan`/`tinker`/bootstrap Laravel.
- Semua perintah Python lewat `uv run`; lulus `ruff check`, `ruff format --check`, `mypy src tests`, `pytest`.
- Nama field kontrak identik dengan kunci PHP (`raw_input`, `normalized_input`, `canonical_material`, …).
- Golden tidak pernah dibuat ulang oleh `pytest`; regenerasi hanya via `tools/golden/generate_golden.py`.

## Review Focus

1. String kosong/whitespace/NUL/NBSP: PHP `trim` vs `strip` Unicode; `""` tidak boleh masuk `unresolved_terms` (Q2) tetapi non-string harus (Q3).
2. Daftar campuran tipe (`None`, `True`, `123`, list, dict) tidak boleh melempar dan tidak boleh menghilangkan istilah avoided.
3. Matching non-ASCII: `ascii_lower` (strtolower) harus berbeda dari lower Unicode normalizer (Q5); `base_fiber="0"` harus dibuang (Q6).
4. Taxonomy rusak/terubah satu byte/sebagian termuat → harus menolak start, bukan fallback kosong (I6, AC-53).
5. Istilah pengguna yang sama dengan nilai `material_class` (`fiber`, `uncertain`) mencocokkan seluruh kelas (Q7) — harus terkunci golden, bukan terjadi tanpa sengaja.

---

### Task 0: Golden harness & verifikasi runner

**Files:**
- Create: `tools/golden/php_runner.php`, `tools/golden/generate_golden.py`, `tools/golden/common.py`
- Create: `tests/taxonomy/__init__.py`, `tests/taxonomy/test_golden_harness.py`

**Interfaces:**
- Produces: `generate_golden.py <fixture-id>` menulis `tests/fixtures/golden/<file>.json` dengan header `{laravel_commit, source_blobs, php_version, python_version, generator}`; menolak jalan jika blob sumber di working tree ≠ blob yang dicatat. `php_runner.php --op normalize|normalize_list|match_keys` membaca JSON dari stdin, menulis JSON ke stdout.

- [ ] **Step 1: Tulis test gagal** `test_runner_reproduces_laravel_test_oracles`: untuk input `spandex`, `PU`, `Katun`, `"  ReCyClEd   NyLoN™  \t"`, `Tencel`, `lycra`, jalankan runner dan assert nilai persis seperti yang ditegaskan `tests/Feature/MaterialTextNormalizerTest.php` Laravel (mis. `spandex`→`elastane`/`mapped_alias`/`resolved`; `Tencel`→`canonical_material=None`/`uncertain_review`/`ambiguous`). Test dilewati (`skipif`) jika `php` atau `SKINFIT_LARAVEL_REPO` tak ada.
- [ ] **Step 2: Jalankan** `uv run pytest tests/taxonomy/test_golden_harness.py -v` → Expected: FAIL (runner belum ada).
- [ ] **Step 3: Implementasikan** `php_runner.php`: definisikan `config(string $key, $default)` yang membaca `require "$REPO/config/material_aliases.php"`; `require_once` file `MaterialTextNormalizer.php` asli; tidak menulis apa pun ke `$REPO`. Untuk `match_keys`: definisikan stub `App\Models\V2MaterialComponent` (properti publik `base_fiber, canonical_material, material_class`), `require_once V2MaterialMatcher.php` asli, panggil `componentMatchKeys` via `ReflectionMethod`.
- [ ] **Step 4: Implementasikan** `generate_golden.py` skeleton (header + verifikasi blob via `git hash-object`/`git rev-parse HEAD:<path>` read-only).
- [ ] **Step 5: Jalankan** test → Expected: PASS. Lalu `git -C Techcompfest-2027 status --porcelain | sha256sum` sama dengan sebelum Task 0 (catat di log pelaksana).
- [ ] **Step 6: Verifikasi status**: `git status --short` di `skinfit-ai` hanya menampilkan file Task 0. Jangan commit.

---

### Task 1: Taxonomy JSON, manifest, versi, checksum

**Files:**
- Create: `tools/golden/extract_inventory.py`, `src/skinfit_ai/taxonomy/data/material_taxonomy.json`, `src/skinfit_ai/taxonomy/data/material_taxonomy.manifest.json`, `src/skinfit_ai/taxonomy/errors.py`, `tests/fixtures/golden/laravel_source_inventory.json` (G1)
- Test: `tests/taxonomy/test_taxonomy_data.py`

**Interfaces:**
- Produces: `TaxonomyIntegrityError(Exception)` di `errors.py`. Skema JSON/manifest sesuai REV2 §4.1. Fungsi `compute_sha256(data: bytes) -> str` di `registry.py` (dibuat kosong-signature di Task 2; di sini hanya dipakai generator).

- [ ] **Step 1: Test gagal** `test_counts_match_ac01` (50/55/24/8/5/2/12/8) dan `test_manifest_sha_matches_file_bytes` terhadap file yang belum ada.
- [ ] **Step 2: Jalankan** → FAIL (file tidak ada).
- [ ] **Step 3: Implementasikan** `extract_inventory.py`: (a) `php_runner.php --op dump_config` mencetak 8 array `config/material_aliases.php`; (b) impor `mappings.py` dengan `python -B` untuk `CANONICAL_FIBER_TAXONOMY`, `FIBER_ALIAS_MAP`, `UNCERTAIN_FIBER_TERMS`, `MATERIAL_CLASS_MAP`, `FIBER_DECOMPOSITION_MAP`, `UNCERTAIN_CANONICAL_DECOMPOSITIONS`, `NON_FIBER_CANONICAL_MATERIALS`; tulis G1. Susun `material_taxonomy.json` dari G1 (`indent=2`, kunci terurut, daftar kanonik terurut, tanpa timestamp), `taxonomy_version="1.0.0"`, lalu manifest dengan `sha256` byte file, `ownership="laravel"`.
- [ ] **Step 4: Jalankan** test → PASS. Jalankan generator kedua kali; `sha256sum` file sama (reproducible).
- [ ] **Step 5: Verifikasi status**; jangan commit.

---

### Task 2: `TaxonomyRegistry` + invarian + tamper

**Files:**
- Create: `src/skinfit_ai/taxonomy/registry.py`, `src/skinfit_ai/taxonomy/models.py` (hanya tipe registry), `src/skinfit_ai/taxonomy/__init__.py`
- Test: `tests/taxonomy/test_registry.py`

**Interfaces:**
- Produces: `load_taxonomy(path: Path | None = None, manifest_path: Path | None = None) -> TaxonomyRegistry`; `TaxonomyRegistry` (frozen) dengan atribut `version: str`, `sha256: str`, `canonical: frozenset[str]`, `aliases_en: Mapping[str,str]`, `aliases_id: Mapping[str,str]`, `uncertain_terms: Mapping[str,str]`, `uncertain_canonical_decompositions: frozenset[str]`, `non_fiber_materials: frozenset[str]`, `decompositions: Mapping[str, DecompositionSpec]`, `material_class_map: Mapping[str,str]`; `compute_sha256(data: bytes) -> str`; `default_registry() -> TaxonomyRegistry` (cache, tanpa fallback).

- [ ] **Step 1: Test gagal** untuk AC-02/03/53: (a) tiap dari ≥ 8 mutasi (irisan canonical∩alias, target alias tak dikenal, `base_fiber` bukan fiber, non-fiber tak ada di canonical, dst.) → `TaxonomyIntegrityError`; (b) ubah 1 byte → error; (c) manifest hilang / JSON rusak / versi beda → error; (d) mutasi atribut registry → `TypeError`/`AttributeError`.
- [ ] **Step 2: Jalankan** → FAIL.
- [ ] **Step 3: Implementasikan** loader: baca byte → verifikasi `sha256` manifest → parse → cek versi sama → validasi invarian → bangun struktur immutable. Tidak ada `try/except` yang menelan error.
- [ ] **Step 4: Jalankan** → PASS; `mypy` bersih.
- [ ] **Step 5: Verifikasi status**; jangan commit.

---

### Task 3: Primitif teks (`clean_material_text`, `php_empty`, `ascii_lower`)

**Files:**
- Create: `src/skinfit_ai/taxonomy/text.py`
- Test: `tests/taxonomy/test_text.py`

**Interfaces:**
- Produces: `clean_material_text(raw: str) -> str` (hapus `™`,`®`; lipat `[ \t\n\r\f\v]+`→spasi; pangkas hanya `" \t\n\r\0\x0B"`; Unicode lower); `ascii_lower(s: str) -> str`; `php_empty(v: object) -> bool` (`None, "", "0", 0, 0.0, False, [], {}`).

- [ ] **Step 1: Test gagal**: tabel kasus `(input → output)` yang nilainya diambil dari G2 untuk bagian pembersihan (NBSP, NUL, tab, newline, `™®`, kapital `İ`/`É`) dan `ascii_lower("ÉCOTTON") == "École"`-style (hanya A–Z berubah); `php_empty("0") is True`, `php_empty("00") is False`.
- [ ] **Step 2: Jalankan** → FAIL.
- [ ] **Step 3: Generate G2 bagian cleaning** lewat `generate_golden.py material_normalize` untuk kasus kategori pembersihan (PHP asli), lalu implementasikan fungsi.
- [ ] **Step 4: Jalankan** → PASS.
- [ ] **Step 5: Verifikasi status**; jangan commit.

---

### Task 4: `normalize_material`

**Files:**
- Create: `src/skinfit_ai/taxonomy/normalizer.py`; tambah `MaterialNormalization`, `Modifiers` ke `models.py`
- Create fixture: `tests/fixtures/golden/material_normalize_golden.json` (G2), `differential_fuzz_corpus.json` (G7)
- Test: `tests/taxonomy/test_normalizer.py`, `tests/taxonomy/test_normalizer_invariants.py`

**Interfaces:**
- Consumes: `TaxonomyRegistry`, `clean_material_text`.
- Produces: `normalize_material(raw: str, registry: TaxonomyRegistry | None = None) -> MaterialNormalization`. Urutan lookup: kosong→`aliases_en`→`aliases_id`→`canonical`→`uncertain_terms`→`unrecognized`; cabang `uncertain_canonical_decompositions` (Q1) dan `non_fiber`/dekomposisi sesuai REV2 §3.2.

- [ ] **Step 1: Generate G2 (≥150 kasus, cakupan AC-11) dan G7 (500 seed tetap)** dari PHP asli.
- [ ] **Step 2: Test gagal** `test_all_cases_equal_golden` (deep equality 9 field), `test_registry_coverage_in_golden` (tiap istilah registry ada), `test_fuzz_corpus_equal_and_no_exception`; `test_invariants` I1, I3, I4, I5 atas semua istilah registry + G7.
- [ ] **Step 3: Jalankan** → FAIL.
- [ ] **Step 4: Implementasikan** `normalize_material` dengan signature di atas.
- [ ] **Step 5: Jalankan** → PASS (0 mismatch).
- [ ] **Step 6: Verifikasi status**; jangan commit.

---

### Task 5: `normalize_material_list`

**Files:**
- Modify: `src/skinfit_ai/taxonomy/normalizer.py`, `models.py` (`UnresolvedTerm`, `MaterialListNormalization`)
- Create fixture: `material_normalize_list_golden.json` (G3)
- Test: `tests/taxonomy/test_normalizer.py` (tambahan), `test_normalizer_invariants.py` (I2)

**Interfaces:**
- Produces: `normalize_material_list(inputs: Sequence[object], registry: TaxonomyRegistry | None = None) -> MaterialListNormalization`. Q2/Q3: kosong → hanya `items`; non-string → item `invalid` + `unresolved_terms`, tidak ke `effective_terms`; dedupe `effective_terms` urutan-pertama; `items`/`unresolved_terms` tidak dideduplikasi.

- [ ] **Step 1: Generate G3 (≥40 daftar)** dari PHP asli termasuk `["", "   ", None, 123, True, False, "Katun"]`.
- [ ] **Step 2: Test gagal**: parity (urutan ikut dibandingkan) + I2: untuk daftar acak berseed dari istilah registry+G7, setiap string non-kosong non-resolved ada di `effective_terms` **dan** `unresolved_terms`.
- [ ] **Step 3: Jalankan** → FAIL.
- [ ] **Step 4: Implementasikan.**
- [ ] **Step 5: Jalankan** → PASS.
- [ ] **Step 6: Verifikasi status**; jangan commit.

---

### Task 6: `decompose_canonical_fiber`

**Files:**
- Create: `src/skinfit_ai/taxonomy/decomposer.py`; tambah `Decomposition` ke `models.py`
- Create fixture: `decompose_golden.json` (G4)
- Test: `tests/taxonomy/test_decomposer.py`

**Interfaces:**
- Produces: `decompose_canonical_fiber(value: object, registry: TaxonomyRegistry | None = None) -> Decomposition`. Alias **EN saja**; istilah tak dikenal → `canonical_fiber=norm`, `material_class="uncertain"`, `taxonomy_status="unrecognized"`, `decomposition_status="unsupported"`; non-string/kosong → `invalid`/`unsupported`. Lookup key = pembersihan `normalize_material_lookup_key` milik `mappings.py` (bukan `clean_material_text`; catat selisihnya di docstring).

- [ ] **Step 1: Generate G4 (≥94 kasus)** lewat `python -B` atas `mappings.py` asli.
- [ ] **Step 2: Test gagal**: parity 0 mismatch; invarian AC-21 atas 79 istilah; alias ID (`katun`) → `unrecognized` di jalur ini.
- [ ] **Step 3: Jalankan** → FAIL.
- [ ] **Step 4: Implementasikan.**
- [ ] **Step 5: Jalankan** → PASS.
- [ ] **Step 6: Verifikasi status**; jangan commit.

---

### Task 7: Matching keys

**Files:**
- Create: `src/skinfit_ai/taxonomy/matching.py`
- Create fixture: `match_keys_golden.json` (G5)
- Test: `tests/taxonomy/test_matching.py`

**Interfaces:**
- Produces: `component_match_keys(base_fiber: object, canonical_material: object, material_class: object) -> tuple[str, ...]` (urutan `base_fiber, canonical_material, material_class`; buang `php_empty`; `ascii_lower`; dedupe urutan-pertama); `terms_match_keys(terms: Sequence[str], keys: Sequence[str]) -> bool` (`terms` di-`ascii_lower`+dedupe; benar bila irisan tak kosong).

- [ ] **Step 1: Generate G5 (≥40 komponen + matriks istilah×kunci)** via `php_runner.php --op match_keys`.
- [ ] **Step 2: Test gagal**: parity; hierarki AC-31 (5 skenario cotton/organic cotton/wool/polyamide-nylon/viscose-rayon, nilai harapan diambil dari G5, bukan ditulis tangan); Q6 (`"0"`), Q7 (`fiber`).
- [ ] **Step 3: Jalankan** → FAIL.
- [ ] **Step 4: Implementasikan.**
- [ ] **Step 5: Jalankan** → PASS.
- [ ] **Step 6: Verifikasi status**; jangan commit.

---

### Task 8: Paritas dataset nyata (G6)

**Files:**
- Create: `tools/golden/extract_dataset_tuples.py`, `tests/fixtures/golden/dataset_component_tuples.json` (G6)
- Modify: `tests/taxonomy/test_decomposer.py`, `tests/taxonomy/test_matching.py`

**Interfaces:**
- Produces: G6 berisi tuple unik `(canonical_material, material_class, base_fiber, sourcing_modifier, treatment_modifier, fiber_variant_modifier, taxonomy_status, decomposition_status, raw_label, class_resolution, count)`.

- [ ] **Step 1: Ekstraksi read-only** `result_unified_data_v2.json` (stream; tanpa tulis); catat SHA-256 dataset sebelum/sesudah di log.
- [ ] **Step 2: Test gagal** `test_every_dataset_tuple_reproduced` (kecuali `product_context_downgrade`, daftar eksplisit 13) dan `test_match_keys_for_dataset_tuples`; assert semua `canonical_material` dataset ∈ registry.
- [ ] **Step 3: Jalankan** → FAIL/PASS sesuai fixture; perbaiki hanya jika selisih nyata (catat sebagai deviasi, jangan menyesuaikan golden).
- [ ] **Step 4: Verifikasi status** + SHA-256 dataset identik; jangan commit.

---

### Task 9: Export snapshot + drift + gerbang kepemilikan

**Files:**
- Create: `src/skinfit_ai/taxonomy/export.py`
- Test: `tests/taxonomy/test_export.py`, `tests/taxonomy/test_taxonomy_drift.py`, `tests/taxonomy/test_boundaries.py`

**Interfaces:**
- Produces: `export_snapshot(out_dir: Path, *, force: bool = False) -> ExportResult` dan CLI `python -m skinfit_ai.taxonomy.export --out DIR [--force]`; `ExportResult{json_path, manifest_path, sha256, version}`. Mengubah `ownership` ke `skinfit-ai` hanya via fungsi `transfer_ownership(manifest_path, *, gate_g1_approved: bool)` yang menolak bila `False`.

- [ ] **Step 1: Test gagal**: byte-identik, idempoten 2×, tolak timpa beda-checksum tanpa `--force` (AC-40); `transfer_ownership(..., gate_g1_approved=False)` → error, manifest tak berubah (AC-41); drift vs G1 = 0 selisih (AC-04/05), uji langsung PHP `skipif` bila env tak ada; `test_boundaries` memeriksa dependency & `uv.lock` (AC-51).
- [ ] **Step 2: Jalankan** → FAIL.
- [ ] **Step 3: Implementasikan.**
- [ ] **Step 4: Jalankan** → PASS.
- [ ] **Step 5: Verifikasi status**; jangan commit.

---

### Task 10: Gerbang akhir & laporan

**Files:**
- Modify: `README.md` (bagian struktur & perintah), `docs/architecture.md` (status Stage 2)
- Create: `docs/stage-2/STAGE_2_VERIFICATION_REPORT.md`

- [ ] **Step 1: Jalankan** `uv sync && uv run ruff check . && uv run ruff format --check . && uv run mypy src tests && uv run pytest -v`; Expected: exit 0, warning tetap 1.
- [ ] **Step 2: Verifikasi AC-52**: `git status --porcelain` Laravel (hash sama dengan Task 0) dan SHA-256 dataset identik.
- [ ] **Step 3: Tulis laporan**: tabel AC-01…AC-53 dengan hasil aktual, daftar deviasi (diharapkan kosong), status R1–R16.
- [ ] **Step 4: Verifikasi status** `skinfit-ai`; **berhenti dan minta persetujuan G1** sebelum `transfer_ownership` atau Stage 3.

---

## Self-Review

- **Cakupan spec:** keputusan 1→Global Constraints+T0; 2/3/4→T1,T2,T9; 5→T4/T6/T7 terpisah; 6→dikeluarkan (REV2 §2); 7→T7; 8→T4/T5 (I1–I5) + T2 (I6/I7). AC-01…AC-53 masing-masing dimiliki satu task (AC-01–05→T1/T2/T9; 10–14→T4/T5; 20–22→T6/T8; 30–31→T7/T8; 40–41,51→T9; 50,52→T10; 53→T2).
- **Konsistensi tipe:** `TaxonomyRegistry`, `MaterialNormalization`, `MaterialListNormalization`, `UnresolvedTerm`, `Decomposition`, `component_match_keys`, `terms_match_keys` dipakai dengan nama sama di semua task.
- **Proporsi:** tidak ada badan fungsi; hanya signature, test, dan nilai dari spec.
- **Risiko yang diuji oleh task:** R2/R3→G2/G3/G7 (T3–T5); R7→T0 (verifikasi blob); R6→T9 `skipif`; R1/R4/R5/R9–R12 tidak dapat diselesaikan oleh kode Stage 2 dan tetap di REV2 §7.

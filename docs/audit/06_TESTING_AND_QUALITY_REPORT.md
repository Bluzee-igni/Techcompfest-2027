# 06 — Testing and Quality Report

**Tujuan:** Menyajikan bukti kualitas aktual: hasil test, type checking, lint, cakupan, dan gap kualitas.  
**Tanggal eksekusi:** 13 Desember 2026  
**Environment:** `.venv` lokal (Python 3.12), tanpa `jsonschema`, tanpa PHP, tanpa `SKINFIT_LARAVEL_REPO`.

---

## 1. Ringkasan Hasil

| Pemeriksaan | Perintah | Hasil | Status |
|---|---|---|---|
| Unit/kontrak test | `.venv/bin/python -m pytest -q` | **481 passed, 18 skipped, 0 failed** | PASS (dengan skip) |
| Type check sumber | `.venv/bin/python -m mypy src` | **Success: no issues found in 62 source files** | PASS |
| Type check seluruhnya | `.venv/bin/python -m mypy src tests` | **24 error** (di test) | FAIL |
| Lint | `.venv/bin/python -m ruff check .` | **474 error** (29 fixable) | FAIL |
| Coverage | — | Tidak dikonfigurasi | UNKNOWN |

Tidak ada CI yang menjalankan pemeriksaan ini secara otomatis; hasil di atas adalah eksekusi manual audit.

---

## 2. Test Suite

### 2.1 Skala

| Metrik | Nilai |
|---|---:|
| File test `test_*.py` | 35 |
| Fungsi `def test_` | 319 |
| Dekorator `@pytest.mark.parametrize` | 18 |
| Test lulus | 481 (termasuk parameterisasi) |
| Test skip | 18 |

Struktur:

- `tests/test_*.py` — test aplikasi/domain/kontrak.
- `tests/taxonomy/*` — normalizer, matcher, decomposer, registry, drift, parity.
- `tests/etl/*` — normalizer ETL, integrasi, schema V2.

### 2.2 Konfigurasi pytest

`pyproject.toml:38-40`:

```toml
testpaths = ["tests"]
addopts = ["-ra", "--strict-markers", "--strict-config"]
```

- `--strict-markers` dan `--strict-config` mencegah marker/konfigurasi yang tidak dikenal.
- Tidak ada konfigurasi coverage, timeout, atau xdist.

### 2.3 Area yang diuji (contoh)

| File | Fokus |
|---|---|
| `tests/test_api_contract.py` | Kontrak envelope, subset candidate, error |
| `tests/test_health.py` | Liveness/readiness, docs policy |
| `tests/test_config.py` | Validasi settings/token |
| `tests/test_recommendation_engine.py` | Skor, reason code, tie-break, exclusion |
| `tests/test_contract_finalization.py` | Finalisasi kontrak |
| `tests/test_profile_endpoint.py` | Endpoint inferensi, validasi, 413, no PII |
| `tests/test_inference_contract.py` | Tier inferensi, boundary, precedence |
| `tests/test_b2_contact_contract.py` | Kontrak contact likelihood |
| `tests/test_cross_repo_harness.py` | Parity lintas repo (butuh PHP/Laravel) |
| `tests/test_experiment_dataset.py` | Dataset eksperimen |
| `tests/test_snapshot_reconciliation.py` | Rekonsiliasi snapshot |
| `tests/test_synthetic_profile_validation.py` | Validasi profil sintetis |
| `tests/taxonomy/*` | Registry, normalizer, matcher, decomposer, drift, parity |
| `tests/etl/*` | Schema V2, normalizer, integrasi |

### 2.4 Test yang di-skip (18)

Penyebab utama:

1. **`jsonschema` tidak terpasang** → seluruh modul `tests/etl/test_schema_v2.py` di-skip (`tests/etl/test_schema_v2.py:19-22`).
2. **PHP tidak tersedia** → test golden harness dan live PHP config di-skip (`tests/taxonomy/test_golden_harness.py:8,28`; `tests/taxonomy/test_taxonomy_data.py:81`; `tests/taxonomy/test_taxonomy_drift.py:142`).
3. **`SKINFIT_LARAVEL_REPO`/dataset tidak tersedia** → test parity dataset dan drift di-skip (`tests/taxonomy/test_dataset_parity.py:38-39,145,175,211`; `tests/taxonomy/test_taxonomy_drift.py:32-34`; `tests/test_cross_repo_harness.py:29-31,132,177,196`).

Implikasi:

- **Klaim parity dengan Laravel tidak terverifikasi** dalam environment audit.
- **Validasi schema V2 tidak berjalan** pada test default.
- Test suite hijau, tetapi sebagian jaminan integrasi belum diuji.

### 2.5 Fixture dan golden corpus

| Fixture | Ukuran/peran |
|---|---|
| `tests/fixtures/golden/differential_fuzz_corpus.json` | ±401 KB, corpus differential |
| `tests/fixtures/golden/material_normalize_golden.json` | Golden normalisasi |
| `tests/fixtures/golden/material_normalize_list_golden.json` | Golden normalisasi list |
| `tests/fixtures/golden/match_keys_golden.json` | Golden match keys |
| `tests/fixtures/golden/decompose_golden.json` | Golden dekomposisi |
| `tests/fixtures/golden/dataset_component_tuples.json` | Tuple komponen dataset |
| `tests/fixtures/golden/laravel_source_inventory.json` | Inventaris sumber Laravel |
| `tests/fixtures/contract/golden_contract_cases.json` | Kasus kontrak |
| `tests/fixtures/experiments/synthetic_interactions.json` | Interaksi sintetis |

Golden corpus menunjukkan pendekatan serius terhadap determinisme dan parity, tetapi efektivitasnya bergantung pada PHP/Laravel yang tersedia saat test dijalankan.

---

## 3. Type Checking

### 3.1 `mypy src`

Hasil: **Success: no issues found in 62 source files**.

Konfigurasi:

- `strict = true` (`pyproject.toml:50-54`).
- `mypy_path = ["src"]`.
- Plugin `pydantic.mypy`.
- Override mengabaikan error untuk `skinfit_ai.etl.*` dan `skinfit_ai.evaluation.human_annotations` (`pyproject.toml:57-64`).

Implikasi:

- Inti runtime (API, ranking, taxonomy, experiments) type-safe di bawah strict mode.
- Pengecualian pada ETL dan evaluasi berarti area tersebut **tidak** memperoleh jaminan strict.

### 3.2 `mypy src tests`

Hasil: **24 error**, semuanya di test (mis. fungsi test tanpa anotasi, generic container tanpa parameter).

Implikasi:

- Test suite tidak strict-type-safe.
- Pipeline ideal (CI) sebaiknya menjalankan `mypy src` minimal; `mypy src tests` perlu perbaikan bertahap.

---

## 4. Lint (Ruff)

### 4.1 Hasil

`ruff check .` → **474 error**, **29 fixable**.

Distribusi dominan (berdasarkan file):

| File | Perkiraan error |
|---|---:|
| `notebooks/experiments/03_recommendation_validation.ipynb` | 113 |
| `notebooks/eda/material_composition_audit.ipynb` | 102 |
| `notebooks/experiments/02_recommendation_experiments.ipynb` | 85 |
| `notebooks/eda/unified_catalog_eda.ipynb` | 48 |
| `notebooks/experiments/01_fashion_data_analysis.ipynb` | 47 |
| `notebooks/eda/v2_recommendation_evaluation.ipynb` | 40 |
| `tests/taxonomy/*` | E501 dan sejenis |

### 4.2 Interpretasi

- Mayoritas error berasal dari **notebook**, yang wajar karena lint tidak dirancang untuk sel eksploratif.
- Namun `ruff check .` secara harfiah **gagal**, sehingga tidak bisa dijadikan gate CI tanpa pengecualian eksplisit.
- Tidak ada konfigurasi `extend-exclude` untuk `notebooks/` di `pyproject.toml:42-50`.
- Perbaikan yang disarankan:
  1. Kecualikan `notebooks/` dari lint (atau gunakan konfigurasi khusus).
  2. Perbaiki E501 pada `tests/taxonomy/*`.
  3. Jalankan `ruff check src tests` sebagai gate minimal.

---

## 5. Cakupan (Coverage)

- Tidak ada `pytest-cov`, `.coveragerc`, atau `[tool.coverage]` di `pyproject.toml`.
- Tidak ada laporan coverage yang tersimpan di repositori.
- **Cakupan baris/cabang tidak diketahui.**

Implikasi: 481 test lulus tidak menjamin semua jalur kode teruji, terutama error path, edge case ETL, dan integrasi eksternal.

---

## 6. CI/CD dan Gate Kualitas

Tidak ditemukan:

- `.github/workflows/`
- `.gitlab-ci.yml`
- `Jenkinsfile`
- Makefile
- pre-commit config
- Dockerfile/docker-compose

Konsekuensi:

- Tidak ada gate otomatis untuk test/mypy/ruff.
- Regresi hanya terdeteksi bila developer menjalankan test manual.
- Tidak ada artefak build/rilis.

---

## 7. Kualitas Test: Kekuatan

1. **Kontrak ketat diuji**: batas ukuran, subset candidate, error code, auth, docs policy.
2. **Domain ranking diuji**: formula, reason code, tie-break, exclusion, contact/composition weighting.
3. **Inferensi diuji**: boundary dominance 0.8, konflik, stale, validasi timestamp/count/scope.
4. **Golden/differential corpus** memberi perlindungan terhadap regresi normalisasi.
5. **Test endpoint profile** memverifikasi tidak ada token/PII di response dan 413 untuk body besar.
6. **Strict markers/config** mencegah konfigurasi test yang tidak sah.

---

## 8. Kualitas Test: Kelemahan

1. **18 test di-skip** pada environment audit; parity Laravel dan schema V2 tidak terbukti.
2. **Tidak ada coverage**; sulit menilai kelengkapan.
3. **Tidak ada CI**, sehingga hasil di atas tidak otomatis dijaga.
4. **`mypy src tests` gagal**; kualitas tipe test rendah.
5. **`ruff` gagal**; gate lint tidak hijau.
6. **Tidak ada test beban/kinerja** (latensi, throughput, konkurensi).
7. **Tidak ada test keamanan dinamis** (fuzzing HTTP, rate limit, header abuse).
8. **Tidak ada test end-to-end dengan Laravel nyata**; hanya harness opsional.
9. **Tidak ada test untuk deployment/production config** selain validasi settings.
10. **Anotasi manusia kosong**, sehingga test evaluasi kualitas tidak bermakna.

---

## 9. Rekomendasi Prioritas

| Prioritas | Tindakan | Alasan |
|---|---|---|
| P0 | Buat commit pertama dan CI minimal (pytest + mypy src + ruff src/tests) | Baseline & gate |
| P0 | Pasang `jsonschema` di environment CI/test | Mengaktifkan 1 modul test penting |
| P1 | Jalankan parity Laravel di CI dengan `SKINFIT_LARAVEL_REPO` + PHP | Menutup 18 skip |
| P1 | Tambahkan coverage dan target minimum | Mengukur kelengkapan |
| P2 | Perbaiki `mypy tests` dan E501 | Kualitas kode |
| P2 | Kecualikan notebook dari lint atau bersihkan | Gate lint realistis |
| P3 | Tambahkan test beban/keamanan | Kesiapan produksi |

---

## 10. Kesimpulan

Dari sisi **domain dan kontrak**, kualitas test tergolong kuat. Dari sisi **operasional**, kualitas belum terjaga: tidak ada CI, lint gagal, coverage tidak diketahui, dan sejumlah test integrasi selalu di-skip tanpa environment pendukung. Status yang adil: **PARTIALLY VERIFIED** — bukan “semua berjalan”, bukan pula “tidak teruji”.

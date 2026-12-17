# 01 — Repository Structure

**Tujuan:** Memetakan struktur repositori, tanggung jawab tiap direktori, titik masuk eksekusi, serta artefak pendukung.  
**Bukti:** Inventaris file aktual per 13 Desember 2026.

---

## 1. Kondisi Git

```text
Branch : main
Commit : (belum ada)
Remote : https://github.com/nathavielathalitaaa/skinfit-ai.git
Status : seluruh entri berstatus untracked (??)
```

Implikasi:

- Tidak ada baseline historis, diff, tag, atau rollback.
- `git status` tidak dapat membedakan “perubahan” dari “isi awal”.
- Praktik yang lazim (branch per fitur, review PR, changelog) belum dapat berjalan sampai commit pertama dibuat.

Bukti: keluaran `git status --short` (semua `??`), `git log --oneline` gagal dengan `your current branch 'main' does not have any commits yet`.

---

## 2. Peta Direktori Tingkat Atas

```text
skinfit-ai/
├── .env.example
├── .gitignore
├── .python-version
├── README.md
├── pyproject.toml
├── uv.lock
├── src/skinfit_ai/          # paket Python utama
├── tests/                   # test suite (unit/kontrak/parity)
├── tools/                   # skrip eksperimen & golden harness
├── notebooks/               # notebook analisis/eksperimen
├── data/                    # data publik & lokal (gitignored)
├── docs/                    # dokumentasi (termasuk audit ini)
└── postman/                 # koleksi & environment Postman
```

Ukuran direktori (pendekatan):

| Direktori | Ukuran |
|---|---:|
| `docs` | ~1.2 MB |
| `notebooks` | ~3.3 MB |
| `src` | ~1.6 MB |
| `tests` | ~2.4 MB |
| `data` | ~47 MB |

File terbesar berada di `data/public/amazon2018/` (mis. `raw/AMAZON_FASHION_ratings.csv` ~36.9 MB, `staging/subset_public_benchmark_1.csv` ~11.8 MB). `data/public/` dan `data/local/` di-*gitignore*.

---

## 3. `src/skinfit_ai/` — Paket Utama

| Path | Tanggung jawab | Status runtime |
|---|---|---|
| `src/skinfit_ai/__init__.py` | Metadata paket (`__version__ = "0.1.0"`) | Runtime |
| `src/skinfit_ai/config.py` | `Settings` (pydantic-settings), validasi token & environment | Runtime |
| `src/skinfit_ai/api/app.py` | App factory FastAPI, registrasi router/middleware | Runtime |
| `src/skinfit_ai/api/middleware.py` | `RequestSizeLimitMiddleware` (1 MiB) | Runtime |
| `src/skinfit_ai/api/routes/health.py` | `/health`, `/ready` | Runtime |
| `src/skinfit_ai/api/routes/rank.py` | `/api/v1/rank` | Runtime |
| `src/skinfit_ai/api/routes/profile.py` | `/api/v1/profile/infer` | Runtime |
| `src/skinfit_ai/dependencies/security.py` | Auth `X-Service-Token`, dependency ranking service | Runtime |
| `src/skinfit_ai/schemas/rank.py` | Kontrak wire ranking | Runtime |
| `src/skinfit_ai/schemas/errors.py` | `ErrorResponse` seragam | Runtime |
| `src/skinfit_ai/exceptions/errors.py` | Hirarki error + exception handler | Runtime |
| `src/skinfit_ai/ranking/rule_based.py` | Engine ranking V2 | Runtime |
| `src/skinfit_ai/ranking/preference_inference.py` | Inferensi preferensi dari agregat | Runtime (via profile) |
| `src/skinfit_ai/ranking/service.py` | Protocol `RankingService`, helper versi taksonomi | Runtime |
| `src/skinfit_ai/features/material_features.py` | Ekstraksi fitur material kandidat/preferensi | Runtime |
| `src/skinfit_ai/features/contextual_aggregation.py` | Agregasi bukti kontekstual | Runtime (via profile) |
| `src/skinfit_ai/experiments/inference_contract.py` | Kontrak `inference-1` + orkestrasi inferensi | Runtime (via profile) |
| `src/skinfit_ai/taxonomy/*` | Registry, normalizer, decomposer, matching, export, error | Runtime |
| `src/skinfit_ai/taxonomy/data/material_taxonomy.json` | Data taksonomi v1.0.0 | Runtime |
| `src/skinfit_ai/taxonomy/data/material_taxonomy.manifest.json` | Manifest integritas/ownership | Runtime |
| `src/skinfit_ai/evaluation/human_annotations.py` | Metrik evaluasi anotasi manusia | Offline |
| `src/skinfit_ai/experiments/*` (lain) | Eksperimen, baseline publik, manifest, rekonsiliasi | Offline |
| `src/skinfit_ai/etl/*` | Pipeline ETL offline | Offline |
| `src/skinfit_ai/etl/sources/asos/*` | Ekstraksi/klasifikasi/dedup ASOS | Offline |

Jumlah file Python sumber: **62 file** (diverifikasi `mypy src`), terbagi dalam paket `api`, `dependencies`, `etl`, `evaluation`, `exceptions`, `experiments`, `features`, `ranking`, `schemas`, `taxonomy`.

---

## 4. `tests/` — Test Suite

Struktur:

- `tests/test_*.py` — test tingkat aplikasi/domain (API contract, health, config, ranking, inference, profile endpoint, cross-repo harness, eksperimen, public benchmark, dsb).
- `tests/taxonomy/*` — test normalizer, matcher, decomposer, registry, drift, dataset parity, golden quirks.
- `tests/etl/*` — normalizer ETL, integrasi, schema V2.
- `tests/fixtures/golden/*` — korpus golden/differential (mis. `differential_fuzz_corpus.json` ~401 KB).
- `tests/fixtures/contract/golden_contract_cases.json` — kasus kontrak.
- `tests/fixtures/experiments/synthetic_interactions.json` — data sintetis.

Cakupan test tinggi secara jumlah (481 lulus), tetapi ada 18 skip yang terkait integrasi eksternal. Detail di `06_TESTING_AND_QUALITY_REPORT.md`.

---

## 5. `tools/` — Harness Offline

| File | Fungsi |
|---|---|
| `tools/prepare_public_benchmark.py` | Menyiapkan dataset publik Amazon Fashion |
| `tools/run_lenskit_experiment.py` | Menjalankan eksperimen LensKit |
| `tools/run_robustness_experiments.py` | Eksperimen robustness/bias |
| `tools/golden/generate_golden.py` | Generator golden fixture |
| `tools/golden/extract_dataset_tuples.py` | Ekstraksi tuple dataset |
| `tools/golden/common.py` | Utilitas harness |
| `tools/golden/php_runner.php` | Runner PHP untuk parity lintas repo |

Catatan: `php_runner.php` membutuhkan PHP dan repositori Laravel; tanpa itu, test parity di-skip.

---

## 6. `notebooks/` — Analisis & Eksperimen

Sembilan notebook:

- `eda/material_composition_audit.ipynb`
- `eda/unified_catalog_eda.ipynb`
- `eda/v2_recommendation_evaluation.ipynb`
- `eda/womens-fashion-catalog.ipynb`
- `experiments/01_fashion_data_analysis.ipynb`
- `experiments/02_recommendation_experiments.ipynb`
- `experiments/03_recommendation_validation.ipynb`
- `experiments/stage-4.4-recommendation-evaluation.ipynb`
- `experiments/stage-4.4-bias-robustness-followup.ipynb`

Karakteristik:

- Sebagian besar memakai kernel Python 3.14; dua memakai 3.12.16.
- Notebook merujuk dataset eksternal; bukan bagian dari runtime API.
- Notebook menjadi sumber utama error `ruff` (lint tidak dirancang untuk sel notebook).

---

## 7. `data/` — Data (Gitignored)

| Path | Isi | Status |
|---|---|---|
| `data/public/amazon2018/raw/` | Ratings Amazon Fashion 2018 | Tidak di-commit |
| `data/public/amazon2018/staging/` | Subset benchmark, ringkasan | Tidak di-commit |
| `data/public/amazon2018/runs/` | Hasil eksperimen LensKit (popularity, bias, itemknn, userknn) | Tidak di-commit |
| `data/local/` | Data lokal/kerja | Tidak di-commit |

Konsekuensi: clone bersih tidak memiliki data benchmark; hasil eksperimen tidak reproducible tanpa prosedur pengadaan ulang. Detail di `03_DATA_PIPELINE_AND_TAXONOMY.md` dan `07_DEPLOYMENT_AND_OPERATIONS.md`.

---

## 8. `docs/` — Dokumentasi

Dokumentasi yang sudah ada (tidak diubah audit ini):

- `docs/architecture.md`
- `docs/AI/**` (ARCHITECTURE, PRD_AI, EVALUATION, kontrak HTTP, laporan per stage, lightweight ecosystem, cross-repository audit)
- `docs/stage-2/`, `docs/stage-3/`, `docs/stage-4/`
- `docs/audit/**` (dibuat oleh audit ini)

Dokumentasi lama berguna sebagai konteks desain, tetapi beberapa klaimnya sudah usang dibanding kode (lihat `08_TECHNICAL_DEBT_AND_RISK_REGISTER.md`).

---

## 9. `postman/`

- `postman/SkinFit_AI_API.postman_collection.json`
- environment terkait

Koleksi mencakup `/health`, `/ready`, dan `/api/v1/rank`. **`/api/v1/profile/infer` belum ada di koleksi**, sehingga endpoint inferensi tidak memiliki artefak uji manual yang setara.

---

## 10. Titik Masuk (Entry Points)

| Kebutuhan | Titik masuk |
|---|---|
| Membuat aplikasi | `create_app()` di `src/skinfit_ai/api/app.py:16-43` |
| Menjalankan server | `uvicorn skinfit_ai.api.app:create_app --factory` (belum ada skrip Makefile/Docker) |
| Konfigurasi | `Settings` di `src/skinfit_ai/config.py`, prefix `SKINFIT_AI_` |
| Pipeline ETL | Modul `src/skinfit_ai/etl/*` (dijalankan sebagai skrip/CLI) |
| Eksperimen publik | `tools/*.py` |
| Evaluasi anotasi | `src/skinfit_ai/evaluation/human_annotations.py` |
| Harness golden | `tools/golden/*` |

---

## 11. Konvensi Penamaan & Gaya

- Modul domain dipisah per paket: `api`, `ranking`, `taxonomy`, `etl`, `experiments`, `evaluation`.
- Tipe domain memakai `dataclass(frozen=True, slots=True)` atau Pydantic `BaseModel` dengan `extra="forbid"` pada kontrak wire.
- Error API memakai satu `ErrorResponse` (`code`, `message`, `details`, `request_id`) — `src/skinfit_ai/schemas/errors.py:6-14`.
- Status/tipe memakai `Literal`/`StrEnum` untuk nilai tertutup (mis. `ContactLikelihood`, `AppEnvironment`).
- Versi taksonomi dan algoritma dikirim eksplisit di response agar klien dapat mendeteksi drift.

---

## 12. Ringkasan Temuan Struktural

1. Struktur paket sehat dan modular; batas domain cukup jelas.
2. Tidak ada pemisahan `adapters`/`ports` formal, tetapi `RankingService` Protocol memberi titik injeksi yang baik (`src/skinfit_ai/ranking/service.py:19-31`).
3. Artefak operasional (CI, container, Makefile) tidak ada.
4. Data besar dan hasil eksperimen berada di luar version control.
5. Dokumentasi tersebar di banyak stage dan sebagian sudah tidak selaras dengan kode.

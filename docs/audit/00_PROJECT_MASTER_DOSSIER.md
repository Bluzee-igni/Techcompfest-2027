# 00 — Project Master Dossier (SkinFit AI)

**Tanggal audit:** 13 Desember 2026  
**Auditor:** opencode (audit read-only)  
**Repositori:** `/home/lalita/Projects/skinfit-ai`  
**Remote:** `https://github.com/nathavielathalitaaa/skinfit-ai.git`  
**Branch:** `main`  
**Status git:** belum ada commit (`fatal: your current branch 'main' does not have any commits yet`); seluruh isi repositori berstatus untracked.

Dokumen ini adalah pintu masuk utama. Dokumen 01–09 merupakan pendalaman per area dan menggunakan format bukti `path/file.py:LINE-LINE`.

---

## 1. Ringkasan Eksekutif

SkinFit AI adalah **layanan Python stateless** yang menjadi *engine* AI/rekomendasi untuk ekosistem SkinFit. Fokusnya bukan menyimpan data, melainkan:

1. Menormalisasi dan mencocokkan istilah material pakaian ke taksonomi kanonik.
2. Memberi peringkat kandidat produk yang dikirim Laravel berdasarkan preferensi material eksplisit (dan secara eksperimental, bucket preferensi hasil inferensi).
3. Menjalankan inferensi preferensi dari agregat bukti interaksi pengguna (kontrak `inference-1`).

Pembagian tanggung jawab yang tegas: **Laravel adalah pemilik data, eligibilitas, verifikasi, penyimpanan, dan orkestrasi**; Python adalah **komputasi murni tanpa persistensi**. Batas ini terlihat pada docstring endpoint (`src/skinfit_ai/api/routes/rank.py:28-45`, `src/skinfit_ai/api/routes/profile.py:1-11`) dan pada kontrak inferensi (`src/skinfit_ai/experiments/inference_contract.py:1-8`).

Secara keseluruhan, repositori ini **bukan prototipe kosong**: 62 file sumber lolos `mypy --strict`, 481 test lulus, dan terdapat implementasi nyata untuk API, ranking, taksonomi, inferensi, serta ETL offline. Namun, ada gap operasional penting: **belum ada commit git, belum ada CI/CD, belum ada containerisasi, dan ETL tidak dapat dijalankan end-to-end dari repositori ini** karena dataset berada di luar repositori.

---

## 2. Ruang Lingkup Audit

Audit mencakup:

- Struktur repositori, konfigurasi build, dan dependensi.
- Arsitektur aplikasi FastAPI dan alur eksekusi request.
- Engine ranking rule-based dan inferensi preferensi.
- Pipeline data/ETL dan taksonomi material.
- Kontrak API serta batas integrasi dengan Laravel.
- Test, kualitas kode, dan status implementasi.
- Risiko teknis, utang teknis, dan kesiapan operasional.

Audit **tidak** melakukan:

- Menjalankan pipeline ETL penuh (dataset eksternal tidak tersedia).
- Memverifikasi perilaku repositori Laravel `Techcompfest-2027`.
- Mengubah source, dependensi, konfigurasi, database, atau working tree.
- Menjalankan beban produksi/penetrasi keamanan penuh.

---

## 3. Snapshot Teknologi

| Aspek | Nilai | Bukti |
|---|---|---|
| Bahasa | Python `>=3.12,<3.15` | `pyproject.toml:10` |
| Versi Python lokal | 3.12 (`.python-version`, symlink `.venv`) | `.python-version` |
| Build backend | hatchling | `pyproject.toml:1-8` |
| Nama paket/versi | `skinfit-ai` 0.1.0 | `pyproject.toml:1-8`, `src/skinfit_ai/__init__.py:5` |
| Web framework | FastAPI `>=0.115,<1.0` | `pyproject.toml:12` |
| Validasi | Pydantic v2 `>=2.10,<3.0` | `pyproject.toml:13` |
| Settings | pydantic-settings `>=2.7,<3.0` | `pyproject.toml:14` |
| Server | uvicorn[standard] `>=0.34,<1.0` | `pyproject.toml:15` |
| Test | pytest `>=8.3,<10.0` | `pyproject.toml:22`, `pyproject.toml:38-40` |
| Lint | ruff `>=0.9,<1.0`, line-length 100 | `pyproject.toml:23`, `pyproject.toml:42-50` |
| Type check | mypy `>=1.14,<2.0`, `strict = true` | `pyproject.toml:21`, `pyproject.toml:50-54` |
| Dependency lock | `uv.lock` | root |
| Kelompok dependensi | `dev`, `etl` (`jsonschema`), `evaluation` (`matplotlib`, `numpy`, `pandas`, `scikit-learn`) | `pyproject.toml:17-33` |

**Tidak ditemukan:** Dockerfile, docker-compose, Makefile, workflow CI (`.github/workflows`), konfigurasi coverage, atau konfigurasi deployment lain di dalam repositori.

---

## 4. Arsitektur Singkat

```mermaid
flowchart LR
    L[Laravel] -->|POST /api/v1/rank| R[FastAPI rank route]
    L -->|POST /api/v1/profile/infer| P[FastAPI profile route]
    O[Orkestrator] -->|GET /health, /ready| H[Health routes]
    R --> S[RankingService]
    S --> RB[RuleBasedV2RankingService]
    RB --> F[Feature extraction]
    F --> T[Taxonomy registry v1.0.0]
    P --> IC[Inference contract]
    IC --> PI[Preference inference]
    IC --> T
    T --> J[material_taxonomy.json + manifest]
```

Lapisan utama:

1. **API layer** — `src/skinfit_ai/api/` (app factory, middleware ukuran body, route health/rank/profile).
2. **Security & config** — `src/skinfit_ai/config.py`, `src/skinfit_ai/dependencies/security.py`.
3. **Domain ranking** — `src/skinfit_ai/ranking/`, `src/skinfit_ai/features/`.
4. **Inferensi & eksperimen** — `src/skinfit_ai/experiments/`.
5. **Taksonomi** — `src/skinfit_ai/taxonomy/` + data JSON terversi.
6. **ETL offline** — `src/skinfit_ai/etl/` (tidak dipanggil saat runtime API).
7. **Evaluasi** — `src/skinfit_ai/evaluation/`, `tools/`, `notebooks/`.

Detail alur: lihat `02_ARCHITECTURE_AND_EXECUTION_FLOW.md`.

---

## 5. Endpoint yang Tersedia

| Method | Path | Auth | Fungsi | Bukti |
|---|---|---|---|---|
| GET | `/health` | Tidak | Liveness + metadata service | `src/skinfit_ai/api/routes/health.py:38-47` |
| GET | `/ready` | Tidak | Readiness + versi taksonomi | `src/skinfit_ai/api/routes/health.py:50-53` |
| POST | `/api/v1/rank` | `X-Service-Token` | Peringkat kandidat | `src/skinfit_ai/api/routes/rank.py:28-66` |
| POST | `/api/v1/profile/infer` | `X-Service-Token` | Inferensi preferensi | `src/skinfit_ai/api/routes/profile.py:26-59` |

Autentikasi memakai perbandingan waktu-konstan (`secrets.compare_digest`) dan token wajib ada bila `app_env=production` (`src/skinfit_ai/dependencies/security.py:32-42`, `src/skinfit_ai/config.py:39-56`). Dokumentasi OpenAPI dimatikan di produksi (`src/skinfit_ai/api/app.py:32-34`).

---

## 6. Engine AI/Rekomendasi

### 6.1 Ranking rule-based V2

- Skor dasar `0.5`, boost preferensi `0.30`, penalti material tidak dikenal `0.20`, penyesuaian inferensi `±0.10` (`src/skinfit_ai/ranking/rule_based.py:47-50`).
- Formula: `base + preferred_contribution + inferred_contribution − unknown_penalty`, dijepit `[0,1]`, dibulatkan 10 desimal (`src/skinfit_ai/ranking/rule_based.py:63-77`).
- Material yang cocok dengan *avoided term* dikeluarkan sepenuhnya (hard exclusion) (`src/skinfit_ai/ranking/rule_based.py:100-103`).
- Tie-break deterministik: skor turun, lalu `product_id` naik (`src/skinfit_ai/ranking/rule_based.py:116`).
- Versi algoritma yang dikembalikan: `rule-based-v2` / `1.0.0` (`src/skinfit_ai/ranking/rule_based.py:116-120`).

### 6.2 Inferensi preferensi

- Ambang awal: minimum 5 bukti, konflik 3/3, dominasi 0.8, recency 90 hari (`src/skinfit_ai/ranking/preference_inference.py:18-21`).
- Urutan tier: `conflicting → stale/future → insufficient → dominance` (`src/skinfit_ai/ranking/preference_inference.py:55-73`).
- Preferensi eksplisit selalu mengalahkan inferensi (`src/skinfit_ai/experiments/inference_contract.py:244-255`).
- Kontrak `inference-1`, algoritma `preference-inference-1`, maksimum 1000 baris bukti (`src/skinfit_ai/experiments/inference_contract.py:34-36`).

Detail: lihat `04_AI_AND_RECOMMENDATION_ENGINE.md`.

---

## 7. Status Implementasi Ringkas

| Komponen | Status | Catatan |
|---|---|---|
| API FastAPI + auth + error contract | IMPLEMENTED | 4 endpoint, error terstruktur |
| Ranking rule-based V2 | IMPLEMENTED | Deterministik, tanpa metrik efektivitas tervalidasi |
| Inferensi preferensi HTTP | IMPLEMENTED | Stateless, kontrak tervalidasi |
| Taksonomi v1.0.0 + manifest | IMPLEMENTED | Kepemilikan data: Laravel |
| ETL offline | IMPLEMENTED (tidak runnable in-repo) | Butuh dataset eksternal |
| Evaluasi human annotation | PARTIALLY IMPLEMENTED | CSV anotasi tampak masih template |
| Public benchmark | IMPLEMENTED (eksperimen) | Amazon Fashion, tanpa lisensi terbuka |
| CI/CD, container, deployment | NOT IMPLEMENTED | Tidak ditemukan artefak |
| Git history | NOT IMPLEMENTED | Nol commit |

Detail matriks: lihat `09_IMPLEMENTATION_STATUS_MATRIX.md`.

---

## 8. Temuan Kritis (Top 10)

| # | Temuan | Dampak | Bukti |
|---|---|---|---|
| 1 | Repositori belum memiliki commit git | Tidak ada baseline reproducible, riwayat perubahan, atau rollback | `git log` gagal; seluruh file `??` |
| 2 | Tidak ada CI/CD | Regresi tidak terdeteksi otomatis; kualitas bergantung eksekusi manual | tidak ada `.github/workflows`, Makefile |
| 3 | ETL bergantung dataset di luar repo | Pipeline tidak dapat direproduksi dari clone bersih | `src/skinfit_ai/etl/paths.py`, `extractor` dataset |
| 4 | 18 test di-skip | Parity taksonomi/Laravel dan schema V2 tidak terverifikasi | `pytest -q` (481 passed, 18 skipped) |
| 5 | `ruff check .` 474 error | Gate lint praktis tidak hijau; mayoritas dari notebook | eksekusi ruff |
| 6 | `mypy src tests` 24 error | Type safety test suite tidak bersih meski `src` bersih | eksekusi mypy |
| 7 | Anotasi evaluasi tampak template | Klaim kualitas rekomendasi belum punya label manusia valid | `notebooks/results/human_relevance_annotation_*.csv` |
| 8 | Tidak ada CORS/rate limiting | Permukaan penyalahgunaan bila diekspos publik | `src/skinfit_ai/api/app.py:28-42` |
| 9 | Batas ukuran body hanya via `Content-Length` | Body chunked tanpa header tidak terukur | `src/skinfit_ai/api/middleware.py:3-6` |
| 10 | Dokumentasi kode usang | Menyesatkan pembaca (mis. “engine belum ada”, “inferensi belum terhubung”) | `src/skinfit_ai/api/routes/rank.py:1-6`, `src/skinfit_ai/schemas/rank.py:1-5`, `src/skinfit_ai/ranking/preference_inference.py:1-7` |

Daftar lengkap: lihat `08_TECHNICAL_DEBT_AND_RISK_REGISTER.md`.

---

## 9. Verifikasi yang Sudah Dijalankan

| Perintah | Hasil |
|---|---|
| `.venv/bin/python -m pytest -q` | **481 passed, 18 skipped, 0 failed** |
| `.venv/bin/python -m mypy src` | **Success: no issues found in 62 source files** |
| `.venv/bin/python -m mypy src tests` | **24 error**, semuanya di test |
| `.venv/bin/python -m ruff check .` | **474 error** (mayoritas notebook), 29 fixable |
| `git status --short` | Seluruh entri `??` (untracked) |
| `git rev-parse HEAD` | Gagal: branch `main` belum punya commit |

Detail: lihat `06_TESTING_AND_QUALITY_REPORT.md`.

---

## 10. Batasan Audit dan Area Belum Terverifikasi

1. **Laravel tidak diaudit.** Perilaku `Techcompfest-2027` tidak diasumsikan; hanya sisi Python dari batas integrasi yang didokumentasikan.
2. **Dataset ETL tidak tersedia.** Klaim kualitas data (mis. 29.097 produk V2) berasal dari kode/const dan dokumentasi, bukan eksekusi ulang.
3. **Test yang di-skip tidak dijalankan.** Karena `jsonschema` tidak terpasang di `.venv`, `php` tidak tersedia, dan `SKINFIT_LARAVEL_REPO` tidak diset.
4. **Tidak ada pengujian beban/keamanan dinamis.** Temuan keamanan bersifat statis.
5. **Tidak ada commit git.** Tidak ada diff historis yang dapat dijadikan bukti evolusi.

---

## 11. Urutan Membaca yang Disarankan

1. `00_PROJECT_MASTER_DOSSIER.md` (dokumen ini)
2. `01_REPOSITORY_STRUCTURE.md`
3. `02_ARCHITECTURE_AND_EXECUTION_FLOW.md`
4. `03_DATA_PIPELINE_AND_TAXONOMY.md`
5. `04_AI_AND_RECOMMENDATION_ENGINE.md`
6. `05_API_AND_INTEGRATION_CONTRACT.md`
7. `06_TESTING_AND_QUALITY_REPORT.md`
8. `07_DEPLOYMENT_AND_OPERATIONS.md`
9. `08_TECHNICAL_DEBT_AND_RISK_REGISTER.md`
10. `09_IMPLEMENTATION_STATUS_MATRIX.md`

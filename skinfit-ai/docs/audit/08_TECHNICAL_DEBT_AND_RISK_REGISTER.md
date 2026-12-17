# 08 — Technical Debt and Risk Register

**Tujuan:** Mendaftarkan utang teknis dan risiko secara terukur, dengan bukti, dampak, dan rekomendasi.  
**Skala severity:** Critical / High / Medium / Low.  
**Skala status:** Open / Partially mitigated / Accepted.

---

## 1. Ringkasan

| Severity | Jumlah | Area dominan |
|---|---:|---|
| Critical | 1 | Repositori/historis |
| High | 7 | Operasional, data, evaluasi, observability |
| Medium | 12 | Kualitas, keamanan, kontrak, data |
| Low | 5 | Dokumentasi, ergonomi, artefak pendukung |

Tidak ada risiko “Critical” pada logika ranking itu sendiri. Risiko Critical terbesar adalah **tidak adanya baseline git**, yang membuat seluruh pekerjaan sulit diaudit, di-rollback, dan direproduksi.

---

## 2. Register Risiko

### R-01 — Repositori belum memiliki commit git

| Atribut | Nilai |
|---|---|
| Severity | **Critical** |
| Kategori | Repository / governance |
| Status | Open |

**Bukti:** `git log` → `your current branch 'main' does not have any commits yet`; `git status --short` menampilkan seluruh entri `??`.

**Dampak:**

- Tidak ada baseline yang dapat direproduksi atau di-rollback.
- Tidak ada riwayat perubahan untuk audit.
- Review PR, tag rilis, dan changelog tidak mungkin dilakukan.
- Risiko kehilangan pekerjaan tinggi.

**Rekomendasi:** Buat commit awal segera setelah audit selesai, lalu terapkan branch protection dan kebijakan commit.

---

### R-02 — Tidak ada CI/CD

| Atribut | Nilai |
|---|---|
| Severity | **High** |
| Kategori | Quality / delivery |
| Status | Open |

**Bukti:** Tidak ditemukan `.github/workflows/`, `.gitlab-ci.yml`, `Jenkinsfile`, atau Makefile.

**Dampak:** Test/mypy/ruff tidak berjalan otomatis; regresi lolos ke branch utama.

**Rekomendasi:** Pipeline minimal: `pytest`, `mypy src`, `ruff check src tests`; lanjutkan dengan build artefak.

---

### R-03 — Tidak ada artefak deployment (Docker/compose/helm)

| Atribut | Nilai |
|---|---|
| Severity | **High** |
| Kategori | Deployment |
| Status | Open |

**Bukti:** Tidak ada Dockerfile, docker-compose, atau manifest deployment.

**Dampak:** Deployment bergantung pada setup manual; environment tidak reproducible.

**Rekomendasi:** Tambahkan Dockerfile multi-stage berbasis Python 3.12 + `uv`, plus compose untuk lokal.

---

### R-04 — ETL tidak reproducible dari repositori

| Atribut | Nilai |
|---|---|
| Severity | **High** |
| Kategori | Data |
| Status | Accepted (by design) |

**Bukti:** `resolve_datasets_root()` mencari dataset di luar repo (`src/skinfit_ai/etl/paths.py:14-42`); `data/` di-gitignore.

**Dampak:** Clone bersih tidak dapat menjalankan pipeline; hasil katalog tidak dapat diregenerasi tanpa prosedur eksternal.

**Rekomendasi:** Dokumentasikan prosedur pengadaan dataset + checksum, atau sediakan fixture kecil untuk smoke test.

---

### R-05 — 18 test di-skip pada environment audit

| Atribut | Nilai |
|---|---|
| Severity | **High** |
| Kategori | Testing |
| Status | Open |

**Bukti:** `pytest -q` → 481 passed, 18 skipped. Penyebab: `jsonschema` tidak terpasang, PHP tidak ada, `SKINFIT_LARAVEL_REPO` tidak diset (`tests/etl/test_schema_v2.py:19-22`, `tests/taxonomy/test_golden_harness.py:8,28`, `tests/test_cross_repo_harness.py:29-31`, dll.).

**Dampak:** Parity taksonomi dengan Laravel dan validasi schema V2 tidak terverifikasi.

**Rekomendasi:** Sediakan environment CI lengkap (PHP + checkout Laravel + grup `etl`).

---

### R-06 — Label anotasi manusia kosong

| Atribut | Nilai |
|---|---|
| Severity | **High** |
| Kategori | Evaluasi AI |
| Status | Open |

**Bukti:** `notebooks/results/human_relevance_annotation_annotator_A.csv` dan `_B.csv`: 169 baris, seluruh `relevance_score`/`hard_constraint_pass` kosong. `human_relevance_annotation_template.csv`: 299 baris, `relevance_score` kosong.

**Dampak:** Precision@3/NDCG@3/Kappa tidak dapat dihitung; klaim kualitas rekomendasi tidak berbasis bukti.

**Rekomendasi:** Selesaikan anotasi dan adjudikasi; jalankan `src/skinfit_ai/evaluation/human_annotations.py`.

---

### R-07 — `ruff check .` gagal (474 error)

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Kualitas kode |
| Status | Open |

**Bukti:** eksekusi ruff; mayoritas dari notebook, sebagian E501 di `tests/taxonomy/*`.

**Dampak:** Tidak dapat dijadikan gate CI tanpa pengecualian; sinyal kualitas kacau.

**Rekomendasi:** Kecualikan `notebooks/` atau bersihkan; jadikan `ruff check src tests` gate.

---

### R-08 — `mypy src tests` gagal (24 error)

| Atribut | Nilai |
|---|---|
| Severity | Low |
| Kategori | Kualitas kode |
| Status | Open |

**Bukti:** eksekusi mypy; error hanya di test.

**Dampak:** Test suite tidak strict-type-safe; refactor test berisiko.

**Rekomendasi:** Tambahkan anotasi bertahap; targetkan `mypy src tests` bersih.

---

### R-09 — Tidak ada pengukuran coverage

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Testing |
| Status | Open |

**Bukti:** Tidak ada `pytest-cov`/`[tool.coverage]`/laporan coverage.

**Dampak:** Kelengkapan test tidak terukur; jalur error/edge case mungkin tidak teruji.

**Rekomendasi:** Tambahkan `pytest-cov` + target minimum per paket.

---

### R-10 — Dokumentasi kode usang dan kode mati

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Dokumentasi |
| Status | Open |

**Bukti:**

- `src/skinfit_ai/schemas/rank.py:1-5`: “No ranking engine exists yet”.
- `src/skinfit_ai/api/routes/rank.py:1-6`: default 503, padahal engine aktif.
- `src/skinfit_ai/ranking/service.py:1-30`: docstring + `UnavailableRankingService` usang.
- `src/skinfit_ai/ranking/preference_inference.py:1-7`: “nothing wired into HTTP contract yet”.
- `README.md`: tabel status menyebut Rule-Based V2 “Target Parity Migration”.

**Dampak:** Membingungkan kontributor; risiko salah asumsi arsitektur.

**Rekomendasi:** Perbarui docstring/README; hapus atau tandai `UnavailableRankingService`.

---

### R-11 — Tidak ada CORS dan rate limiting

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Keamanan |
| Status | Accepted (service-to-service) |

**Bukti:** `src/skinfit_ai/api/app.py:28-42` hanya menambahkan middleware ukuran body.

**Dampak:** Jika diekspos, rentan flooding dan penyalahgunaan. CORS tidak relevan untuk Laravel-to-Python, tetapi perlu keputusan eksplisit.

**Rekomendasi:** Dokumentasikan asumsi jaringan internal; tambahkan rate limit di reverse proxy.

---

### R-12 — Batas body bisa dilewati dengan chunked transfer

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Keamanan / reliability |
| Status | Open |

**Bukti:** `src/skinfit_ai/api/middleware.py:3-6` mengakui body tanpa `Content-Length` tidak diukur.

**Dampak:** Payload besar dapat memakan memori/CPU.

**Rekomendasi:** Tambahkan streaming counter atau batas di reverse proxy.

---

### R-13 — Token statis, tanpa rotasi, opsional di non-produksi

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Keamanan |
| Status | Accepted |

**Bukti:** `src/skinfit_ai/dependencies/security.py:35-36`; `src/skinfit_ai/config.py:39-56`.

**Dampak:** Salah konfigurasi di staging dapat membuka endpoint; rotasi manual rawan lupa.

**Rekomendasi:** Dukungan dual-token window, audit penggunaan token, larangan token kosong di staging.

---

### R-14 — Observability minim; `log_level` tidak berfungsi

| Atribut | Nilai |
|---|---|
| Severity | **High** |
| Kategori | Operasional |
| Status | Open |

**Bukti:** `SKINFIT_AI_LOG_LEVEL` divalidasi (`src/skinfit_ai/config.py:18, 32-37`), tetapi tidak ditemukan konfigurasi logging yang memakainya; tidak ada metrics/tracing.

**Dampak:** Sulit mendiagnosis insiden produksi; tidak ada SLO.

**Rekomendasi:** Logging JSON terstruktur + request id, metrik latency/error, tracing opsional.

---

### R-15 — Konfigurasi host/port ganda

| Atribut | Nilai |
|---|---|
| Severity | Low |
| Kategori | Ergonomi operasional |
| Status | Open |

**Bukti:** `Settings.host/port` ada (`config.py:24-25`), tetapi README menjalankan uvicorn dengan flag eksplisit; tidak ada kode yang memakai setting tersebut.

**Dampak:** Operator dapat mengira env sudah cukup, padahal tidak.

**Rekomendasi:** Satukan sumber konfigurasi atau dokumentasikan dengan jelas.

---

### R-16 — Taksonomi di-cache tanpa reload; risiko drift lintas repo

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Data / integritas |
| Status | Partially mitigated |

**Bukti:** `@functools.cache` di `src/skinfit_ai/taxonomy/registry.py:141-143`; manifest `ownership: laravel` + checksum.

**Dampak:** Perubahan taksonomi tidak aktif sampai restart; jika Laravel berubah tanpa sinkronisasi, Python menolak (baik) atau versi tidak cocok (409).

**Rekomendasi:** Prosedur rilis taksonomi + health check versi; pertimbangkan reload terkontrol.

---

### R-17 — Semantik avoided term tak dikenal tidak eksplisit

| Atribut | Nilai |
|---|---|
| Severity | Low |
| Kategori | Perilaku AI |
| Status | Accepted |

**Bukti:** Hanya term ter-resolve yang menjadi `avoided_terms` (`src/skinfit_ai/features/material_features.py:44-70`); hard exclusion hanya jika ada irisan (`src/skinfit_ai/ranking/rule_based.py:100-103`).

**Dampak:** Pengguna dapat mengira preferensi “hindari X” dipatuhi padahal X tidak dikenali.

**Rekomendasi:** Tambahkan reason code/diagnostik untuk avoided term yang tidak ter-resolve.

---

### R-18 — Inferred ranking belum aktif di HTTP

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Capability gap |
| Status | Accepted |

**Bukti:** `rank()` mendukung `inferred`, tetapi `RankRequest` tidak memilikinya (`src/skinfit_ai/schemas/rank.py:91-115`); route tidak meneruskan (`src/skinfit_ai/api/routes/rank.py:47-70`).

**Dampak:** Hasil `/profile/infer` tidak otomatis memengaruhi ranking; integrasi end-to-end belum ada.

**Rekomendasi:** Putuskan desain (Laravel menggabungkan atau Python menerima bucket), lalu perbarui kontrak + test.

---

### R-19 — Dataset benchmark tanpa lisensi terbuka dan tidak setara domain

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Data / legal |
| Status | Accepted |

**Bukti:** `data/public/amazon2018/raw/provenance.json`: “no open license; ... ratings are not skin-comfort labels”.

**Dampak:** Tidak boleh dipakai untuk klaim kualitas; risiko distribusi.

**Rekomendasi:** Gunakan hanya untuk eksperimen internal; dokumentasikan batasan.

---

### R-20 — Postman tidak mencakup `/profile/infer`

| Atribut | Nilai |
|---|---|
| Severity | Low |
| Kategori | Dokumentasi/QA |
| Status | Open |

**Bukti:** koleksi hanya memuat health/ready/rank.

**Dampak:** QA manual endpoint inferensi tidak standar.

**Rekomendasi:** Tambahkan request valid/invalid/oversized untuk profile.

---

### R-21 — Pemisahan dependency group memicu skip

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Testing |
| Status | Open |

**Bukti:** `jsonschema` hanya di grup `etl` (`pyproject.toml:24-27`), sehingga test schema skip di environment `dev`.

**Dampak:** Validasi schema V2 tidak berjalan pada default test.

**Rekomendasi:** Pindahkan `jsonschema` ke `dev` atau jalankan CI dengan semua grup.

---

### R-22 — Tidak ada pengujian performa/beban

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Operasional |
| Status | Open |

**Bukti:** Tidak ada benchmark/load test di repo.

**Dampak:** Batas payload 500×50 belum diuji; risiko latency di produksi.

**Rekomendasi:** Tambahkan benchmark payload maksimum dan uji konkurensi.

---

### R-23 — Tidak ada pengujian keamanan dinamis

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Keamanan |
| Status | Open |

**Bukti:** Tidak ada fuzz HTTP, scan dependensi, atau uji header.

**Dampak:** Celah input/DoS tidak terdeteksi.

**Rekomendasi:** Fuzz endpoint dengan Hypothesis/Schemathesis; audit dependensi otomatis.

---

### R-24 — Status field kontrak masih “PROPOSED”

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Kontrak |
| Status | Open |

**Bukti:** `src/skinfit_ai/schemas/rank.py:1-5`, `:78-80`; beberapa field material disebut menunggu konfirmasi.

**Dampak:** Ketidakpastian kontrak final antara Laravel dan Python.

**Rekomendasi:** Finalkan kontrak dan hapus label PROPOSED atau pindahkan ke versi baru.

---

### R-25 — Tidak ada dokumentasi deployment produksi

| Atribut | Nilai |
|---|---|
| Severity | Medium |
| Kategori | Operasional |
| Status | Open |

**Bukti:** README hanya memuat perintah run dev; tidak ada runbook.

**Dampak:** On-call tidak punya prosedur baku.

**Rekomendasi:** Tulis runbook: startup, probe, rotasi token, update taksonomi, rollback.

---

### R-26 — Artefak non-esensial di workspace

| Atribut | Nilai |
|---|---|
| Severity | Low |
| Kategori | Housekeeping |
| Status | Open |

**Bukti:** `docs.zip`, `.venvs/`, `__pycache__/` di workspace.

**Dampak:** Kebingungan dan ukuran workspace membengkak.

**Rekomendasi:** Pastikan di-gitignore (sebagian sudah) dan bersihkan sebelum commit pertama.

---

## 3. Matriks Prioritas

```mermaid
quadrantChart
    title Risiko vs Dampak
    x-axis Rendah --> Tinggi
    y-axis Dampak Rendah --> Dampak Tinggi
    quadrant-1 Segera
    quadrant-2 Rencanakan
    quadrant-3 Pantau
    quadrant-4 Delegasikan
    R-01: [0.95, 0.98]
    R-02: [0.80, 0.85]
    R-03: [0.78, 0.82]
    R-04: [0.70, 0.80]
    R-05: [0.72, 0.78]
    R-06: [0.68, 0.86]
    R-14: [0.60, 0.80]
    R-07: [0.75, 0.45]
    R-11: [0.45, 0.60]
```

---

## 4. Backlog Perbaikan (Urutan Disarankan)

1. **Commit pertama + branch protection** (R-01).
2. **CI minimal** (R-02) dan **Dockerfile** (R-03).
3. **Lengkapi environment test** (R-05, R-21) lalu jalankan parity.
4. **Isi anotasi manusia** dan jalankan evaluasi (R-06).
5. **Observability** (R-14) dan runbook (R-25).
6. **Perbaiki dokumentasi usang** (R-10) dan kontrak PROPOSED (R-24).
7. **Perbaiki lint/type/coverage** (R-07, R-08, R-09).
8. **Hardening** (R-11, R-12, R-13, R-23).
9. **Keputusan integrasi inferred ranking** (R-18).
10. **Housekeeping** (R-20, R-26).

---

## 5. Risiko yang Diterima (Accepted)

- R-04: dataset di luar repo (sesuai desain pemisahan).
- R-11: tanpa CORS karena service-to-service.
- R-13: token statis untuk internal service.
- R-17: avoided term tak dikenal tidak mengeksklusi (fail-safe).
- R-18: inferred ranking belum di HTTP.
- R-19: benchmark tanpa lisensi untuk eksperimen internal.

Risiko yang diterima harus ditinjau ulang sebelum go-live.

# 09 — Implementation Status Matrix

**Tujuan:** Memberikan status implementasi per komponen secara konsisten, dengan bukti dan gap.  
**Legenda status:**

| Status | Definisi |
|---|---|
| **IMPLEMENTED** | Kode ada, terhubung ke jalur runtime/offline yang relevan, dan teruji (langsung atau tidak langsung). |
| **PARTIALLY IMPLEMENTED** | Kode ada dan berfungsi sebagian, tetapi ada bagian penting yang belum lengkap/terverifikasi. |
| **EXPERIMENTAL** | Kode ada untuk riset/eksperimen, tidak menjadi jalur produksi. |
| **TEST ONLY** | Hanya berupa test/fixture, bukan fitur. |
| **DOCUMENTED ONLY** | Hanya disebut di dokumentasi, tidak ada implementasi. |
| **PLANNED** | Dinyatakan sebagai rencana, belum ada kode. |
| **UNKNOWN** | Tidak dapat diverifikasi dalam audit ini. |

---

## 1. Ringkasan Status

| Kategori | IMPLEMENTED | PARTIAL | EXPERIMENTAL | PLANNED/NONE/UNKNOWN |
|---|---:|---:|---:|---:|
| Runtime API | 8 | 1 | 0 | 2 |
| AI/Ranking | 6 | 1 | 2 | 2 |
| Taksonomi | 7 | 0 | 0 | 1 |
| ETL/Data | 5 | 2 | 1 | 0 |
| Testing/Quality | 3 | 2 | 0 | 5 |
| Operations | 4 | 1 | 0 | 5 |

*(Dihitung dari tabel komponen di bawah; termasuk status UNKNOWN pada baris parity.)*

---

## 2. Runtime API

| Komponen | Status | Bukti | Catatan/Gap |
|---|---|---|---|
| Application factory | IMPLEMENTED | `src/skinfit_ai/api/app.py:16-43` | Default `RuleBasedV2RankingService`; router terdaftar |
| Settings/env | IMPLEMENTED | `src/skinfit_ai/config.py:11-56` | `log_level` & host/port belum terpakai penuh |
| `GET /health` | IMPLEMENTED | `src/skinfit_ai/api/routes/health.py:38-47` | Tidak memeriksa dependensi |
| `GET /ready` | IMPLEMENTED | `src/skinfit_ai/api/routes/health.py:50-53` | Bergantung checksum taksonomi |
| `POST /api/v1/rank` | IMPLEMENTED | `src/skinfit_ai/api/routes/rank.py:28-66` | Docstring usang; tidak menerima inferred |
| `POST /api/v1/profile/infer` | IMPLEMENTED | `src/skinfit_ai/api/routes/profile.py:26-59` | Postman belum mencakup |
| Auth `X-Service-Token` | IMPLEMENTED | `src/skinfit_ai/dependencies/security.py:32-42` | Token statis; opsional di non-produksi |
| Error contract | IMPLEMENTED | `src/skinfit_ai/exceptions/errors.py:32-147` | Konsisten; mapping contract version 409 |
| Body size middleware | PARTIALLY IMPLEMENTED | `src/skinfit_ai/api/middleware.py:20-55` | Hanya `Content-Length`; chunked bypass |
| CORS | NOT IMPLEMENTED | tidak ditemukan | Keputusan eksplisit diperlukan |
| Rate limiting | NOT IMPLEMENTED | tidak ditemukan | Sebaiknya di reverse proxy |

---

## 3. AI / Ranking

| Komponen | Status | Bukti | Catatan/Gap |
|---|---|---|---|
| Rule-Based V2 scoring | IMPLEMENTED | `src/skinfit_ai/ranking/rule_based.py:47-128` | Deterministik; bobot heuristik |
| Hard exclusion avoided | IMPLEMENTED | `src/skinfit_ai/ranking/rule_based.py:100-103` | Produk hilang dari output |
| Contact/composition weighting | IMPLEMENTED | `src/skinfit_ai/ranking/rule_based.py:146-240` | Bergantung field dari Laravel |
| Material feature extraction | IMPLEMENTED | `src/skinfit_ai/features/material_features.py:1-120` | Hanya resolved term yang match |
| Preference inference | IMPLEMENTED | `src/skinfit_ai/ranking/preference_inference.py:18-119` | Ambang masih PROPOSED |
| Inference contract HTTP | IMPLEMENTED | `src/skinfit_ai/experiments/inference_contract.py:82-330` | Validasi ketat; stateless |
| Inferred buckets → rank HTTP | NOT IMPLEMENTED | `src/skinfit_ai/schemas/rank.py:91-115` | Library mendukung, wire belum |
| Offline evaluation harness | EXPERIMENTAL | `src/skinfit_ai/experiments/offline_evaluation.py:24-177` | Shadow comparison |
| Public benchmark | EXPERIMENTAL | `src/skinfit_ai/experiments/public_baseline*.py`, `data/public/amazon2018/` | Tanpa lisensi; domain berbeda |
| Human relevance evaluation | PARTIALLY IMPLEMENTED | `src/skinfit_ai/evaluation/human_annotations.py:1-339` | Label anotasi kosong |
| Efektivitas ranking tervalidasi | NOT IMPLEMENTED | — | Tidak ada label manusia/data interaksi |

---

## 4. Taksonomi

| Komponen | Status | Bukti | Catatan |
|---|---|---|---|
| Data taksonomi v1.0.0 | IMPLEMENTED | `src/skinfit_ai/taxonomy/data/material_taxonomy.json:227-228` | 50 kanonik, alias EN/ID, kelas, dekomposisi |
| Manifest checksum/ownership | IMPLEMENTED | `material_taxonomy.manifest.json` | `ownership: laravel`, SHA-256 |
| Registry integritas | IMPLEMENTED | `src/skinfit_ai/taxonomy/registry.py:120-143` | Fail-closed; cache per proses |
| Normalizer | IMPLEMENTED | `src/skinfit_ai/taxonomy/normalizer.py` | Resolved/ambiguous/unknown |
| Decomposer | IMPLEMENTED | `src/skinfit_ai/taxonomy/decomposer.py` | Basis fiber |
| Matching | IMPLEMENTED | `src/skinfit_ai/taxonomy/matching.py` | — |
| Export + ownership gate | IMPLEMENTED | `src/skinfit_ai/taxonomy/export.py` | Gate `transfer_ownership` |
| Parity Laravel live | UNKNOWN | test skip | Butuh PHP + `SKINFIT_LARAVEL_REPO` |

---

## 5. ETL / Data

| Komponen | Status | Bukti | Catatan |
|---|---|---|---|
| Extract/normalize ASOS/WFC | IMPLEMENTED | `src/skinfit_ai/etl/extractors.py`, `normalize.py`, `filter.py` | ±655/358 baris |
| Integrasi & dedup | IMPLEMENTED | `src/skinfit_ai/etl/integrate.py` | Analisis duplikat |
| Mapping serat | IMPLEMENTED | `src/skinfit_ai/etl/mappings.py` | ±1029 baris |
| Parser V2 | IMPLEMENTED | `src/skinfit_ai/etl/material_v2_parser.py:609-825` | Output 29.097 produk (dokumentasi) |
| Schema V2 | IMPLEMENTED | `src/skinfit_ai/etl/schemas/material_schema_v2.schema.json` | 26 properti required |
| Validator schema V2 | PARTIALLY VERIFIED | `src/skinfit_ai/etl/validate_schema_v2.py` | `jsonschema` tidak terpasang → skip |
| Tooling sumber ASOS | EXPERIMENTAL | `src/skinfit_ai/etl/sources/asos/*` | Butuh dataset mentah |
| Pipeline end-to-end | PARTIALLY IMPLEMENTED | `src/skinfit_ai/etl/paths.py:14-42` | Dataset eksternal tidak tersedia |

---

## 6. Testing / Quality

| Komponen | Status | Bukti | Catatan |
|---|---|---|---|
| Test suite | IMPLEMENTED | 481 passed, 18 skipped | Cakupan domain kuat |
| Parity/schema tests | PARTIALLY VERIFIED | skip karena env | Belum terbukti di audit |
| Golden/differential fixtures | IMPLEMENTED | `tests/fixtures/golden/*` | ±401 KB corpus |
| Type check `src` | IMPLEMENTED | 62 file sukses | Strict mode |
| Type check `tests` | PARTIALLY IMPLEMENTED | 24 error | Perlu perbaikan |
| Lint | NOT IMPLEMENTED (gate) | 474 error | Mayoritas notebook |
| Coverage | NOT IMPLEMENTED | tidak ada config | Tidak diketahui |
| CI | NOT IMPLEMENTED | tidak ada workflow | Risiko regresi |
| Performance test | NOT IMPLEMENTED | tidak ada | Payload maksimum belum diuji |
| Security test | NOT IMPLEMENTED | tidak ada | Fuzz/scan belum ada |

---

## 7. Operations / Delivery

| Komponen | Status | Bukti | Catatan |
|---|---|---|---|
| Packaging | IMPLEMENTED | `pyproject.toml:1-8` | hatchling |
| Lockfile | IMPLEMENTED | `uv.lock` | — |
| Run command | IMPLEMENTED (dokumentasi) | `README.md` | Manual, dev-oriented |
| Health probes | IMPLEMENTED | `/health`, `/ready` | Sesuai orkestrasi |
| Docker/container | NOT IMPLEMENTED | tidak ada | — |
| CI/CD | NOT IMPLEMENTED | tidak ada | — |
| Deployment runbook | NOT IMPLEMENTED | tidak ada | README hanya dev |
| Observability | PARTIALLY IMPLEMENTED | `config.py:18` | `log_level` tidak dipakai; tanpa metrics |
| Token rotation | NOT IMPLEMENTED | `security.py:32-42` | Token statis |
| Git history | NOT IMPLEMENTED | nol commit | Baseline hilang |

---

## 8. Integrasi Laravel

| Aspek | Status | Bukti/Keterangan |
|---|---|---|
| Batas tanggung jawab | IMPLEMENTED (di sisi Python) | Docstring route/kontrak |
| Kontrak wire rank | IMPLEMENTED | `src/skinfit_ai/schemas/rank.py` |
| Kontrak wire inferensi | IMPLEMENTED | `src/skinfit_ai/experiments/inference_contract.py` |
| Parity taksonomi live | UNKNOWN | Butuh repositori Laravel |
| End-to-end ranking + profil | NOT IMPLEMENTED | Belum ada wiring inferred → rank |
| Perilaku internal Laravel | UNKNOWN | Tidak diaudit |

---

## 9. Matriks Bukti Cepat

| Pertanyaan | Jawaban | Bukti |
|---|---|---|
| Apakah API berjalan? | Ya (test lulus) | `tests/test_health.py`, `tests/test_api_contract.py` |
| Apakah ranking deterministik? | Ya | `src/skinfit_ai/ranking/rule_based.py:116` |
| Apakah inferensi terhubung ke HTTP? | Ya, via `/profile/infer` | `src/skinfit_ai/api/routes/profile.py` |
| Apakah inferred memengaruhi rank via HTTP? | Tidak | `RankRequest` tanpa field inferred |
| Apakah taksonomi tervalidasi checksum? | Ya | `registry.py:120-143` |
| Apakah ETL bisa dijalankan dari clone? | Tidak | dataset eksternal |
| Apakah ada CI? | Tidak | tidak ditemukan |
| Apakah ada Docker? | Tidak | tidak ditemukan |
| Apakah ada commit git? | Tidak | `git log` gagal |
| Apakah kualitas rekomendasi terbukti? | Tidak | anotasi kosong |
| Apakah lint hijau? | Tidak | 474 error |
| Apakah type check `src` hijau? | Ya | 62 file |
| Apakah semua test berjalan? | Tidak semua | 18 skip |

---

## 10. Kesimpulan Status Keseluruhan

**Status keseluruhan: PARTIALLY COMPLETE — inti fungsional kuat, kesiapan operasional dan bukti kualitas belum memadai.**

Kekuatan:

- API, auth, error contract, ranking, inferensi, dan taksonomi terimplementasi nyata.
- Validasi kontrak sangat ketat.
- `mypy src` strict bersih.
- 481 test lulus; golden corpus tersedia.

Gap utama:

- Tidak ada commit/CI/container/runbook.
- 18 test integrasi selalu skip tanpa environment pendukung.
- Label anotasi manusia kosong; klaim kualitas tidak bisa dibuat.
- Lint gagal, coverage tidak diketahui.
- Inferred ranking belum terhubung ke HTTP.
- Observability dan hardening produksi minim.

Rekomendasi utama: jadikan repositori ini **reproducible dan terverifikasi otomatis** sebelum menambah fitur AI baru.

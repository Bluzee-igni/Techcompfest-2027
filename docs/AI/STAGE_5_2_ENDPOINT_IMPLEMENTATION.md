# Stage 5.2 — Profile Inference Endpoint Implementation Report

## 1. Executive Summary

`POST /api/v1/profile/infer` terimplementasi dan terverifikasi penuh melalui HTTP tests (20 kasus) plus smoke test HTTP nyata: request valid ber-auth mengembalikan inferensi nyata (`200`), kegagalan auth/kontrak/taxonomy/validasi/ukuran terpetakan persis sesuai kontrak B-1 yang disetujui, dan `/api/v1/rank` tidak mengalami regresi (full suite hijau).

Status: **IMPLEMENTED AND VERIFIED** (untuk endpoint Python; integrasi Laravel belum dimulai dan tidak diklaim).

## 2. Repository Baseline

| | Kondisi |
|---|---|
| Python | `main`, tanpa commit; FastAPI 0.167.0, Pydantic 2.14.4 |
| Laravel | `feat/data-normalization@3ef5047…` — hanya dibaca sebagai referensi; tidak diubah |
| Acuan | `HTTP_CONTRACT_APPROVAL_B1.md` (APPROVED FOR PYTHON ENDPOINT IMPLEMENTATION) |

## 3. Endpoint Architecture

- Route baru `api/routes/profile.py` (`POST /api/v1/profile/infer`), pola identik dengan rank: router bertag, `dependencies=[Depends(require_service_auth)]`, handler tipis tanpa logika inferensi.
- Handler: periksa pin taxonomy terhadap taxonomy termuat (`409` bila tak cocok), lalu delegasikan ke `infer_from_contract`. Taxonomy tak valid/gagal muat → `503 taxonomy_unavailable` lewat `current_taxonomy_version()` yang fail-closed (pola existing).
- Factory mendaftarkan router ketiga; docs/OpenAPI production-off tetap berlaku global.
- Pemetaan khusus: error validasi pada field `contract_version` **khusus path infer** dipetakan validator handler ke `409 contract_version_mismatch`; endpoint lain tak terpengaruh.

## 4. Request Validation

Menjalankan persis model B-1: `contract_version` wajib literal tanpa default; `batch_id`, `base_revision` (strict), `evidence_cutoff` (aware), `user_ref` pseudonim wajib; scope kombinasi ditegakkan (partial wajib scoped keys, full melarangnya, evidence di luar scope ditolak); evidence ≤1000, key unik, counts strict non-negatif (bool/float ditolak), streak ≤ negative_count, timestamp aware dan ≤ cutoff. Semua kegagalan semantik → `422 validation_error` (terkecuali contract version → `409`).

## 5. Response Contract

`InferenceResponse` persis model yang dibekukan: echo batch/revisi/scope/cutoff/user_ref/versi, `inferred[]` hanya Strong (tier kategoris, rasio terhitung Python), `evaluations[]` tepat satu per evidence key dengan outcome terklasifikasi terpusat (`classify_evidence`). Batch kosong menghasilkan `200` heartbeat (`inferred=[]`, `evaluations=[]`) tanpa perubahan interpretasi apa pun di sisi Python (stateless).

## 6. Error Mapping

| HTTP | `code` | Pemicu teruji |
|---|---|---|
| 401 | `authentication_failed` | Token hilang/salah (termasuk string kosong) |
| 409 | `contract_version_mismatch` | Versi kontrak salah atau hilang |
| 409 | `taxonomy_version_mismatch` | Pin ≠ taxonomy termuat (`details{expected,actual}`) |
| 413 | `payload_too_large` | Body > 1 MiB (middleware existing) |
| 422 | `validation_error` | Semua pelanggaran skema/semantik lain |
| 503 | `taxonomy_unavailable` | Taxonomy gagal integritas (handler existing) |

Bentuk error tetap `ErrorResponse{code, message, details, request_id}`; `retryable` **tidak** ditambahkan; tak ada traceback/secret/payload mentah dalam respons (teruji: token tak muncul di body error).

## 7. Security

- Auth identik rank: `X-Service-Token` + `secrets.compare_digest`; tanpa token terkonfigurasi hanya non-production yang lolos (validator settings existing).
- Tidak ada logging baru: route tidak mencatat body/evidence/explicit/token; satu-satunya identitas yang beredar adalah `user_ref` pseudonim dari pemanggil.
- Python tetap tanpa DB/persistence; endpoint tidak dapat melewati eligibility gate mana pun.

## 8. HTTP Test Results

`tests/test_profile_endpoint.py` — **20 passed**, mencakup: valid `200`, token hilang/salah `401`, contract salah & hilang `409`, taxonomy mismatch `409`, timestamp naive & after-cutoff `422`, counter negatif/bool/float `422`, streak>negative `422`, duplikat key `422`, partial tanpa keys `422`, evidence luar scope `422`, heartbeat kosong `200`, keenam outcome dalam satu respons, `evaluations[]` tepat satu per key, tak ada token/PII (`@`) dalam respons, oversize `413`, dan rank tetap berfungsi.

Smoke HTTP nyata (uvicorn loopback, token dummy sesi): `/health 200`, infer valid `200` (bucket cotton `strong` ter-emit), tanpa token `401`, contract salah `409`, OpenAPI memuat path — **semua sesuai**, server dimatikan setelahnya.

## 9. Regression Test Results

| Uji | Hasil aktual |
|---|---|
| Full Python suite | **394 passed, 16 skipped** (baseline pra-tahap 374 passed + 20 endpoint tests) |
| `mypy src tests` strict | **Success, 86 files** |
| Ruff file tersentuh | **lulus** |
| `/api/v1/rank` contract tests | hijau di dalam suite penuh (tak ada perubahan perilaku) |

## 10. Known Limitations

- Belum ada klien Laravel: kontrak terbukti Python-side (TestClient + smoke loopback), bukan panggilan antar-repo production.
- Timeout numerik klien dan `retryable` tetap OPEN sesuai register B-1; tidak ada yang diimplementasikan diam-diam.
- Ambang inferensi tetap konstanta PROPOSED; endpoint mewarisinya apa adanya (tidak ada kalibrasi pada tahap ini).
- Persistensi snapshot & rekonsiliasi transaksional Laravel belum dibangun — endpoint hanya mengembalikan hasil.

## 11. Files Changed

| File | Perubahan |
|---|---|
| `src/skinfit_ai/api/routes/profile.py` | Baru: route infer + pin taxonomy |
| `src/skinfit_ai/api/app.py` | Registrasi router profil |
| `src/skinfit_ai/exceptions/errors.py` | Pemetaan `contract_version` → `409` khusus path infer |
| `tests/test_profile_endpoint.py` | Baru: 20 HTTP tests |
| `docs/AI/INFERENCE_HTTP_CONTRACT_B1.md` | §13 implementasi aktual |
| `docs/AI/STAGE_5_2_ENDPOINT_IMPLEMENTATION.md` | Laporan ini |

## 12. Implementation Status

**IMPLEMENTED AND VERIFIED** — seluruh kriteria penerimaan §11 mandat terpenuhi dengan eksekusi aktual: route terdaftar & dapat dipanggil, validasi dan pemetaan error terbukti via HTTP tests, respons sesuai kontrak B-1 (termasuk heartbeat dan keenam outcome), auth + batas payload berfungsi, rank tanpa regresi, suite penuh/mypy/ruff hijau. Tidak ada commit/push.

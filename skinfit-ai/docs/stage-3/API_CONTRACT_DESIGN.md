# Stage 3 — FastAPI API Contract Design (Frozen)

- **Status:** kontrak **dibekukan** untuk implementasi berikutnya — **bukan** engine ranking dan **bukan** klaim siap integrasi. Endpoint ranking mengembalikan `503 ranking_unavailable` sampai engine Rule-Based V2 parity diterapkan.
- **Baseline verifikasi:** FastAPI 0.167.0, Pydantic 2.14.4, pydantic-settings 2.16.4, Starlette 1.10.0, Uvicorn 0.56.0 (`pyproject.toml`); Python ≥3.12,<3.15; `ruff` line-length 100; `mypy strict`.
- **Ruang lingkup tahap ini:** skema, validasi, auth contract, error contract, wiring minimal untuk contract tests. Tanpa engine, tanpa DB, tanpa deployment config, tanpa akses Laravel.

## 1. Executive Summary

Stage 3 membekukan satu-satunya kontrak online antara Laravel dan Python AI service: **`POST /api/v1/rank`** dengan Hybrid Candidate Envelope (`allowed_product_ids` + `inline_candidates`), respons ranking terstruktur, error contract seragam `{code, message, details, request_id}`, dan autentikasi service-to-service via header `X-Service-Token` (constant-time). Kontrak dibuktikan oleh 22 contract tests dengan stub terkontrol. Engine ranking **belum** tersedia: service default menjawab `503`.

## 2. Architecture Overview

Struktur modular proporsional (tanpa paket kosong baru):

```text
src/skinfit_ai/
├── config.py                  Settings (SKINFIT_AI_*), validasi token/env/port
├── api/
│   ├── app.py                 Factory create_app(settings, ranking_service)
│   ├── middleware.py          RequestSizeLimitMiddleware (413 by Content-Length)
│   └── routes/
│       ├── health.py          GET /health (liveness), GET /ready (taxonomy)
│       └── rank.py            POST /api/v1/rank (v1)
├── schemas/
│   ├── rank.py                RankRequest/CandidateInput/RankResponse/…
│   └── errors.py              ErrorResponse
├── dependencies/
│   └── security.py            get_app_settings, get_ranking_service, require_service_auth
├── exceptions/
│   └── errors.py              ApiError hierarchy + handler registration
├── ranking/
│   └── service.py             RankingService protocol + UnavailableRankingService
│                              (+ current_taxonomy_version helper)
└── taxonomy/                  Stage 2 (utuh, dipakai /ready & versi taxonomy)
```

Keputusan struktur:

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Versioning | Prefix URL `/api/v1` pada router ranking; `/health` & `/ready` di root (operasional) | Evolusi kontrak tanpa memecah probe; v1 dibekukan di dokumen ini. |
| Router composition | Factory me-mount `health_router` + `rank_router`; satu prefix versi | Kecil & eksplisit; tidak ada router kosong (features/etl/evaluation tetap kerangka Stage 4+, tidak disentuh). |
| Application factory | `create_app(settings=None, ranking_service=None)`; simpan di `app.state` | Kompatibel dengan pemakai lama; service dapat diinjeksi test tanpa monkeypatch global. |
| Dependency lifecycle | Settings & service adalah singletons per-app di `app.state`; dibaca via `Depends` (`dependencies/security.py`) | Idiomatis FastAPI; tidak ada state global. `get_settings()` lama tetap untuk konstruksi awal. |
| `core/` & `services/` | **Tidak dibuat** | `config.py` sudah memadai sebagai concern aplikasi; orkestrasi ranking adalah satu protokol di `ranking/` — paket baru hanya membebani navigasi (YAGNI). |
| Error handling | `ApiError` hierarchy + 3 handler (ApiError, RequestValidationError, StarletteHTTPException) diregistrasi factory | Satu bentuk error di semua jalur; detail tervalidasi disanitasi (loc/msg/type saja). |
| OpenAPI | `response_model` + deklarasi `responses` error pada route; docs dimatikan di production | Skema ter-generate konsisten; permukaan eksposur minimal di prod. |

## 3. Responsibility Boundaries

| Python (`skinfit-ai`) | Laravel |
|---|---|
| Menerima kandidat dari Laravel; memvalidasi envelope | Source of truth DB; eligibility final & verification status |
| Menjalankan ranking **ketika engine tersedia** (kini `503`) | Mengelola profil pengguna & preferensi; mengirim konteks seperlunya |
| Mengembalikan urutan + skor + reason codes + metadata versi | Memvalidasi ulang hasil ranking; outfit persistence & idempotency |
| Error response konsisten (`code/message/details/request_id`) | Final safety boundary; fallback bila Python tak tersedia |
| — | BMKG/weather, auth pengguna akhir, session, data pribadi |

Python **tidak** menerima user ID/email/nama/session token (tidak ada field semacam itu di skema; `extra="forbid"` menolaknya).

## 4. Endpoint Specification

| Method & path | Auth | Sukses | Catatan |
|---|---|---|---|
| `GET /health` | Tidak | `200 {status,service,version,environment}` | Liveness saja; tidak memuat taxonomy. |
| `GET /ready` | Tidak | `200 {status:"ready",taxonomy_version}` / `503 taxonomy_unavailable` | Membuktikan taxonomy lolos checksum. |
| `POST /api/v1/rank` | `X-Service-Token` | `200 RankResponse` / error contract (§7) | Kontrak utama; engine belum ada → default `503`. |

## 5. Request Schema

`RankRequest` (`schemas/rank.py`, `extra="forbid"`):

| Field | Tipe | Wajib | Constraint |
|---|---|---|---|
| `request_id` | `string \| null` | Tidak | 1–128 char; bila kosong dipakai header `X-Request-ID` lalu UUID. |
| `allowed_product_ids` | `string[]` | **Ya** | 1–5000 item, masing-masing ≤128, **duplikat ditolak**, blank ditolak (di-strip). Inilah daftar yang lolos eligibility Laravel. |
| `inline_candidates` | `CandidateInput[]` | **Ya** | 1–500 item, `product_id` unik; **setiap item wajib ada di `allowed_product_ids`** (pelanggaran → `422 candidate_not_allowed`). |
| `preferences` | `PreferenceInput \| null` | Tidak | **PROPOSED** (lihat §13): `preferred_materials[]`, `avoided_materials[]` ≤100 item @ ≤128 char — istilah mentah akan dinormalisasi taxonomy saat engine ada. |
| `expected_taxonomy_version` | `string \| null` | Tidak | ≤32 char; tak cocok dengan taxonomy termuat → `409`. |

`CandidateInput`: `product_id` (wajib, 1–128, di-strip, blank ditolak), `category?`, `subcategory?`, `materials[]` (≤50; tiap item `MaterialInput{raw_label wajib, canonical_material?, material_class?, base_fiber?, taxonomy_status?}` — field taxonomy **PROPOSED**, cermin komponen Laravel), `color_families[]` (≤50 @ ≤64), `attributes{}` (≤50 kunci, nilai skalar saja).

Contoh request valid:

```json
{
  "request_id": "req-2026-0001",
  "allowed_product_ids": ["prod-b", "prod-a", "prod-c"],
  "inline_candidates": [
    {"product_id": "prod-b", "category": "top", "materials": [{"raw_label": "Cotton"}]},
    {"product_id": "prod-a", "category": "top", "materials": [{"raw_label": "Katun"}]}
  ],
  "preferences": {"preferred_materials": ["cotton"], "avoided_materials": ["wool"]}
}
```

Batas payload: middleware menolak `Content-Length > 1_048_576` byte dengan `413` sebelum parsing (keterbatasan body chunked tanpa header — lihat §13).

## 6. Response Schema

`RankResponse`: `{request_id, algorithm, algorithm_version, taxonomy_version, ranked[]}`; tiap `RankedCandidate{product_id, score (finite), rank ≥1, reason_codes[]}`.

Contoh sukses (dengan stub test — engine produksi belum ada):

```json
{
  "request_id": "req-2026-0001",
  "algorithm": "stub",
  "algorithm_version": "test-1",
  "taxonomy_version": "1.0.0",
  "ranked": [
    {"product_id": "prod-a", "score": 0.5, "rank": 1, "reason_codes": ["stub_equal_score"]},
    {"product_id": "prod-b", "score": 0.5, "rank": 2, "reason_codes": ["stub_equal_score"]}
  ]
}
```

Aturan beku:

- **`returned_product_ids ⊆ submitted_candidate_ids`** (dan ⊆ `allowed_product_ids`); ID di luar inline tidak pernah muncul.
- Deterministik: input & konfigurasi sama → output sama persis.
- Tie-break eksplisit: skor menurun, lalu `product_id` menaik (lexicographic); `rank` 1-based mengikuti urutan itu.
- Tidak ada field eligibility/verification/material-authoritative; skor hanya bermakna relatif antar-request (rentang engine **belum disepakati**, lihat §13).

## 7. Error Contract

Semua error (termasuk 404/405 route tak dikenal) berbentuk `ErrorResponse{code, message, details|null, request_id}`. Tidak ada traceback, secret, input ter-echo dari error validasi (hanya `loc/msg/type`), atau path internal.

| HTTP | `code` | Kondisi |
|---|---|---|
| 401 | `authentication_failed` | Header `X-Service-Token` hilang/salah **saat token terkonfigurasi**. |
| 404 | `not_found` | Route tidak ada (termasuk `/docs` saat production). |
| 405 | `method_not_allowed` | Method salah untuk path yang ada. |
| 409 | `taxonomy_version_mismatch` | `expected_taxonomy_version` ≠ taxonomy termuat (`details{expected,actual}`). |
| 413 | `payload_too_large` | `Content-Length` > 1 MiB (`details{max_body_bytes}`). |
| 422 | `validation_error` | Skema/constraint gagal: field hilang, tipe salah, kosong, duplikat, >500 kandidat (`details{errors[{loc,msg,type}]}`). |
| 422 | `candidate_not_allowed` | Ada `inline_candidates[].product_id` ∉ `allowed_product_ids` (`details{product_ids}`). |
| 503 | `ranking_unavailable` | Engine belum diterapkan (default saat ini). |
| 503 | `taxonomy_unavailable` | Taxonomy gagal integritas (`/ready` dan `/rank`). |
| 500* | `internal_error` | *Kelas `ApiError` dasar tersedia; handler tak terduga lain tetap default framework — hardening di tahap implementasi. |

Contoh error:

```json
{"code": "candidate_not_allowed", "message": "Inline candidate ids must be present in allowed_product_ids.", "details": {"product_ids": ["prod-b"]}, "request_id": "req-2026-0001"}
```

```json
{"code": "ranking_unavailable", "message": "Ranking engine is not available yet.", "details": null, "request_id": "req-2026-0001"}
```

## 8. Authentication Contract

- Header layanan khusus: **`X-Service-Token: <token>`** pada route data (`POST /api/v1/rank`); `/health` & `/ready` tidak ber-auth (probe operasional, deployment internal).
- Token dari `SKINFIT_AI_SERVICE_TOKEN` (`SecretStr`): ≥32 char, tanpa whitespace, **wajib** saat `app_env=production` (divalidasi `Settings` sejak Stage 1).
- Perbandingan **constant-time** via `secrets.compare_digest` pada hasil encode UTF-8 (`dependencies/security.py:require_service_auth`); kegagalan → `401 authentication_failed` tanpa membocorkan token yang diharapkan/mendapat.
- Kebijakan tanpa token: hanya non-production yang lolos `Settings`; bila token terkonfigurasi, selalu wajib (dev/testing/prod).
- Docs: `/docs`, `/redoc`, `/openapi.json` **dimatikan saat production** (`docs_url/redoc_url/openapi_url=None` di factory); aktif di dev/testing.
- Secret tidak pernah masuk response/log (tidak ada logging badan request; test menegaskan token tak muncul di body error).

**Batas implementasi berikutnya:** rotasi token, mTLS/network policy, dan rate limiting berada di luar kontrak ini (keputusan deployment, §14).

## 9. Validation Rules

| Aturan | Penegakan | Hasil |
|---|---|---|
| Field asing dilarang | `extra="forbid"` semua model | `422 validation_error` |
| `allowed_product_ids` 1–5000 unik non-blank | `Field` + model validator | `422 validation_error` |
| `inline_candidates` 1–500 unik | `Field` + model validator | `422 validation_error` |
| Inline ⊆ allowed | Cek route → `CandidateNotAllowed` | `422 candidate_not_allowed` |
| `expected_taxonomy_version` cocok | Route → `TaxonomyVersionMismatch` | `409` |
| Skor finite | Validator `RankedCandidate` | `422` (response tidak valid) |
| Body ≤ 1 MiB (Content-Length) | Middleware | `413 payload_too_large` |
| Token valid (bila terkonfigurasi) | Dependency auth | `401 authentication_failed` |

Laravel tetap memvalidasi ulang hasil (subset invarian dapat dicek dua sisi).

## 10. Deterministic Ranking Requirements

1. Fungsi murni atas request + konfigurasi termuat: tanpa clock/random/state lintas-request.
2. Urutan akhir: `score` menurun → tie-break `product_id` menaik; `rank` berurutan 1..n tanpa celah.
3. Setiap `product_id` hasil berasal dari `inline_candidates` yang juga ada di `allowed_product_ids`.
4. Engine masa depan wajib membuktikan 1–3 lewat golden/parity tests tersendiri — Stage 3 hanya membuktikan kontraknya dengan stub (skor sama → urutan ID).

## 11. OpenAPI Strategy

- Satu aplikasi FastAPI + router per concern (`system`, `ranking`); operasi rank mendeklarasikan `response_model=RankResponse` dan `responses` untuk 401/409/413/422/503 → `ErrorResponse`, sehingga `components.schemas` memuat `RankRequest`, `RankResponse`, `RankedCandidate`, `ErrorResponse`.
- Skema request/response memakai judul model Pydantic apa adanya (stabil untuk kodegen Laravel bila diinginkan).
- Production: seluruh permukaan docs dimatikan (lihat §8); kontrak tetap dapat dibaca dari dokumen ini + skema di mode non-prod.

## 12. Contract Test Matrix

`tests/test_api_contract.py` — **22 passed** (stub `StubRankingService` diinjeksi via factory; engine asli tidak diklaim):

| # | Kasus | Bukti test |
|---|---|---|
| 1 | Valid request | `test_valid_request_returns_contract_response` |
| 2 | Missing required fields | `test_missing_required_fields_return_structured_422` (×2) |
| 3 | Invalid field types | `test_invalid_field_types_return_structured_422` |
| 4 | Empty candidates | `test_empty_inline_candidates_rejected` |
| 5 | Duplicate IDs | `test_duplicate_allowed_ids_rejected`, `test_duplicate_inline_candidate_ids_rejected` |
| 6 | Count limit (501) | `test_inline_candidate_count_limit_enforced` |
| 7 | Invalid auth (hilang/salah/kosong) | `test_missing_or_wrong_token_returns_401` (×3) |
| 8 | Valid auth (+ tanpa-token non-prod) | valid-request test; `test_no_token_configured_allows_non_production` |
| 9 | Response schema | `RankResponse.model_validate` di valid-request test |
| 10 | Subset invariant | valid-request test (`prod-c` tak kembali) + `test_candidate_not_in_allowed_ids_rejected` |
| 11 | Deterministic tie-break | tie-break di valid test + `test_ranking_is_deterministic_across_calls` |
| 12 | Error structure | `_assert_error_shape` di semua test error; `test_unknown_route_uses_error_contract` |

Tambahan: `409` taxonomy mismatch, `503` default unavailable, `/ready`, docs-off production, OpenAPI berisi `/api/v1/rank` + `RankRequest`, `413` body besar, echo `X-Request-ID`.

## 13. Decisions and Assumptions

**Diputuskan pada Stage 3 (dibekukan):** versioning `/api/v1`; envelope hybrid dengan kedua list wajib; duplikat ditolak (bukan di-dedupe); kandidat di luar allowed ditolak `422` khusus; pin taxonomy opsional → `409`; batas 500 inline / 5000 allowed / 1 MiB; auth header `X-Service-Token` + `compare_digest`; health/ready tanpa auth, rank ber-auth; docs mati di production; error seragam terstruktur; tie-break skor↓ lalu ID↑.

**Asumsi PROPOSED (menunggu konfirmasi Laravel/produk — jangan dianggap disepakati):**
- Field `CandidateInput.materials[]` (khususnya `taxonomy_status`) dan `attributes` bebas: bentuk komponen inline yang benar-benar dikirim Laravel belum dikonfirmasi.
- `preferences` hanya preferred/avoided materials: apakah skin concerns, kategori favorit, atau konteks cuaca (tersurvei Laravel) dibutuhkan ranking Rule-Based V2 belum diputuskan.
- Rentang & semantik numerik `score` (0..1 vs tak terbatas) dan kosakata `reason_codes` milik engine.
- Penolakan duplikat vs deduplikasi senyap: dipilih tolak agar eksplisit; Laravel dapat meminta relaksasi.

## 14. Unresolved Questions

1. Bentuk final kandidat inline dari Laravel (field material/attributes mana yang otoritatif) — **membutuhkan kontrak Laravel**.
2. Apakah `allowed_product_ids` tanpa detail inline harus tetap diranking (model dua-tahap) atau dikecualikan — desain kini: hanya inline yang diranking.
3. Semantik skor & reason codes engine; kalibrasi lintas versi algoritme.
4. Rotasi token, mTLS, rate limiting, dan allowlist jaringan — keputusan deployment.
5. Body chunked tanpa `Content-Length`: pengukur streaming perlu ditambahkan sebelum payload besar dipercaya.
6. Handler 500/framework di luar `ApiError`: selaraskan penuh ke `ErrorResponse` saat engine diimplementasikan.

## 15. Implementation Roadmap

1. **Konfirmasi §13/§14 dengan Laravel** (bentuk inline candidates & preferences) — bekukan revisi bila ada.
2. Implementasikan `RuleBasedV2RankingService` di `ranking/` (parity PHP deterministik) memenuhi §10; ganti default `UnavailableRankingService`.
3. Golden parity tests engine (skor/urutan vs oracle PHP) + contract tests tanpa stub untuk jalur sukses.
4. Hardening: streaming body limit, logging aman, handler 500 penuh, deployment (host/port, docs off sudah siap).
5. Integrasi Laravel (klien HTTP + validasi ulang subset) atas persetujuan terpisah — **di luar Stage 3**.

### Hasil validasi tahap ini

- `pytest tests/test_api_contract.py`: **22 passed**.
- `pytest tests -q` (tanpa env Laravel): **202 passed, 8 skipped**; dengan `SKINFIT_LARAVEL_REPO`: **210 passed**.
- `mypy src tests` (strict): **Success, 49 files** (setelah perbaikan signature handler & `SecretStr` eksplisit — tanpa melemahkan config).
- `ruff check` + `ruff format --check` pada 10 file Stage 3: **lulus**. (Dua file taxonomy lama yang belum terformat tidak disentuh.)
- OpenAPI ter-generate: paths `/health`, `/ready`, `/api/v1/rank`; komponen memuat skema kontrak + `ErrorResponse`; respons rank `200/401/409/413/422/503`.

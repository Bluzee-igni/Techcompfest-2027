# 02 — Architecture and Execution Flow

**Tujuan:** Menjelaskan arsitektur runtime, alur eksekusi request, mekanisme keamanan/error, serta perilaku stateless layanan.  
**Sumber utama:** `src/skinfit_ai/api/`, `src/skinfit_ai/config.py`, `src/skinfit_ai/dependencies/`, `src/skinfit_ai/ranking/`, `src/skinfit_ai/taxonomy/`.

---

## 1. Prinsip Arsitektur

1. **Stateless**: layanan tidak menulis ke database atau disk; tidak ada session, cache pengguna, atau state persisten di runtime.
2. **Kontrak eksplisit**: request/response Pydantic dengan `extra="forbid"` pada model wire (mis. `src/skinfit_ai/schemas/rank.py:26-50`, `src/skinfit_ai/experiments/inference_contract.py:82-139`).
3. **Fail-closed taxonomy**: versi taksonomi dimuat dari file JSON ber-checksum; ketidakcocokan manifest → `503 taxonomy_unavailable` (`src/skinfit_ai/ranking/service.py:34-39`).
4. **Laravel sebagai pemilik keputusan bisnis**: eligibilitas, verifikasi, persistensi, dan rekonsiliasi berada di Laravel (`src/skinfit_ai/api/routes/rank.py:28-45`).
5. **Determinisme**: urutan ranking stabil dan dapat direproduksi (`src/skinfit_ai/ranking/rule_based.py:116`).

---

## 2. Lapisan Aplikasi

```mermaid
flowchart TB
    subgraph Transport
        MW[RequestSizeLimitMiddleware]
        RT[FastAPI Router]
    end
    subgraph Security
        AUTH[require_service_auth]
        CFG[Settings]
    end
    subgraph Domain
        RS[RuleBasedV2RankingService]
        IC[inference_contract]
        PI[preference_inference]
    end
    subgraph Knowledge
        FEAT[material_features]
        TAX[taxonomy registry]
        JSON[(material_taxonomy.json)]
    end
    MW --> RT
    RT --> AUTH
    AUTH --> CFG
    RT --> RS
    RT --> IC
    IC --> PI
    RS --> FEAT
    FEAT --> TAX
    IC --> FEAT
    TAX --> JSON
```

### 2.1 App factory

`create_app()` (`src/skinfit_ai/api/app.py:16-43`) melakukan:

1. Membaca `Settings` (atau menerima injeksi untuk test).
2. Menentukan mode produksi (`app_env == "production"`).
3. Membuat `FastAPI`, mematikan `/docs`, `/redoc`, `/openapi.json` di produksi (`src/skinfit_ai/api/app.py:32-34`).
4. Menyimpan `settings` dan `ranking_service` di `app.state` (`src/skinfit_ai/api/app.py:36-37`).
5. Menambahkan `RequestSizeLimitMiddleware` (`src/skinfit_ai/api/app.py:38`).
6. Mendaftarkan exception handler terstruktur (`src/skinfit_ai/api/app.py:39`).
7. Mendaftarkan router health, rank, profile (`src/skinfit_ai/api/app.py:40-42`).

Default ranking service adalah `RuleBasedV2RankingService`, bukan lagi `UnavailableRankingService`. Namun `src/skinfit_ai/ranking/service.py:1-30` masih memuat docstring/kelas “engine belum ada” yang sudah usang.

### 2.2 Middleware ukuran body

`RequestSizeLimitMiddleware` (`src/skinfit_ai/api/middleware.py:20-55`):

- Batas `MAX_BODY_BYTES = 1_048_576` (1 MiB).
- Hanya memeriksa header `Content-Length`; body chunked tanpa header tidak diukur (diakui eksplisit di docstring `src/skinfit_ai/api/middleware.py:3-6`).
- Mengembalikan `ErrorResponse` dengan kode `payload_too_large` dan status 413.
- Menggunakan `x-request-id` bila ada, jika tidak membuat UUID.

### 2.3 Autentikasi

`require_service_auth` (`src/skinfit_ai/dependencies/security.py:32-42`):

- Header `X-Service-Token`.
- Jika `settings.service_token is None`, request diloloskan. Ini hanya aman untuk development/testing; produksi mewajibkan token (`src/skinfit_ai/config.py:53-56`).
- Perbandingan memakai `secrets.compare_digest` (constant-time).
- Kegagalan → `AuthenticationFailed` (401, `authentication_failed`).

### 2.4 Penanganan error

`register_exception_handlers` (`src/skinfit_ai/exceptions/errors.py:143-147`) memasang:

| Exception | Status | Kode | Bukti |
|---|---:|---|---|
| `ApiError` | sesuai kelas | sesuai kelas | `src/skinfit_ai/exceptions/errors.py:32-59` |
| `RequestValidationError` | 422 | `validation_error` | `src/skinfit_ai/exceptions/errors.py:102-131` |
| `RequestValidationError` pada `/api/v1/profile/infer` dengan `contract_version` | 409 | `contract_version_mismatch` | `src/skinfit_ai/exceptions/errors.py:112-124` |
| `StarletteHTTPException` | sesuai status | mapping (`not_found`, `method_not_allowed`, dll.) | `src/skinfit_ai/exceptions/errors.py:62-68, 134-140` |

Kode domain:

| Kode | Status |
|---|---:|
| `authentication_failed` | 401 |
| `candidate_not_allowed` | 422 |
| `taxonomy_version_mismatch` | 409 |
| `taxonomy_unavailable` | 503 |
| `ranking_unavailable` | 503 |
| `payload_too_large` | 413 |

Bukti: `src/skinfit_ai/exceptions/errors.py:32-59`.

---

## 3. Alur Eksekusi: `POST /api/v1/rank`

```mermaid
sequenceDiagram
    participant L as Laravel
    participant MW as Size middleware
    participant A as Auth
    participant R as rank route
    participant S as RuleBasedV2
    participant T as Taxonomy
    L->>MW: POST /api/v1/rank + X-Service-Token
    MW->>MW: cek Content-Length <= 1 MiB
    MW->>A: teruskan request
    A->>A: compare_digest token
    A->>R: lolos
    R->>R: validasi Pydantic (RankRequest)
    R->>T: current_taxonomy_version()
    R->>R: pin versi + candidate subset allowed
    R->>S: rank(payload, request_id, taxonomy_version)
    S->>T: resolve material/preferences
    S->>S: skor + reason codes + sort
    S-->>R: RankResponse
    R-->>L: 200 RankResponse
```

Langkah rinci:

1. **Middleware** menolak body >1 MiB bila `Content-Length` menyatakan demikian.
2. **Auth** memvalidasi token.
3. **Validasi model**: `RankRequest` menegakkan `allowed_product_ids` unik dan tidak kosong, `inline_candidates` unik, batas 5000/500/50 (`src/skinfit_ai/schemas/rank.py:17-21, 91-115`).
4. **Pin taksonomi**: bila `expected_taxonomy_version` diisi dan tidak sama → 409 (`src/skinfit_ai/api/routes/rank.py:57-63`).
5. **Subset check**: setiap `inline_candidates.product_id` harus ada di `allowed_product_ids`, jika tidak → 422 `candidate_not_allowed` (`src/skinfit_ai/api/routes/rank.py:64-70`).
6. **Ranking**: `RuleBasedV2RankingService.rank` menghitung fitur, hard-exclude avoided, skor, sort, dan membentuk response (`src/skinfit_ai/ranking/rule_based.py:83-128`).

**Catatan penting:** route rank **tidak** menerima input bucket inferensi. Parameter `inferred`/`context_weather` hanya ada di level library (`src/skinfit_ai/ranking/rule_based.py:83-91`). Artinya, produksi saat ini hanya memakai preferensi eksplisit.

---

## 4. Alur Eksekusi: `POST /api/v1/profile/infer`

```mermaid
sequenceDiagram
    participant L as Laravel
    participant R as profile route
    participant IC as inference_contract
    participant PI as preference_inference
    participant T as Taxonomy
    L->>R: InferenceRequest (aggregate counts)
    R->>T: current_taxonomy_version()
    R->>R: pin versi (409 bila mismatch)
    R->>IC: infer_from_contract(...)
    IC->>PI: infer_preferences(...)
    PI-->>IC: bucket strong
    IC->>IC: explicit precedence + evaluasi per key
    IC-->>R: InferenceResponse
    R-->>L: 200 (inferred + evaluations)
```

Langkah rinci:

1. Auth dan size limit sama seperti rank.
2. Validasi `InferenceRequest`: `contract_version` wajib `inference-1`, `user_ref` wajib, timestamp harus timezone-aware, count tidak boleh bool/float, `last_evidence_at` tidak boleh melewati cutoff, key duplikat ditolak, scope parsial harus konsisten (`src/skinfit_ai/experiments/inference_contract.py:82-139`).
3. Pin taksonomi → 409 bila mismatch (`src/skinfit_ai/api/routes/profile.py:47-59`).
4. `infer_from_contract` menjalankan `infer_preferences`, menerapkan precedence eksplisit, lalu menyusun `evaluations` per key (`src/skinfit_ai/experiments/inference_contract.py:190-330`).
5. Response tidak memuat token/PII; `user_ref` hanya diteruskan kembali (diverifikasi test `tests/test_profile_endpoint.py`).

---

## 5. Alur `GET /health` dan `GET /ready`

- `/health`: mengembalikan `status=ok`, nama service, versi paket, environment (`src/skinfit_ai/api/routes/health.py:38-47`).
- `/ready`: memanggil `current_taxonomy_version()`; bila taksonomi gagal integritas → `TaxonomyUnavailable` (503), sehingga readiness benar-benar membuktikan taksonomi dapat dimuat (`src/skinfit_ai/api/routes/health.py:50-53`, `src/skinfit_ai/ranking/service.py:34-39`).

Catatan: `/health` tidak memeriksa taksonomi atau dependensi lain; hanya liveness proses.

---

## 6. Pemuatan Taksonomi

- `default_registry()` mengembalikan registry yang dimuat dari `material_taxonomy.json` + manifest (`src/skinfit_ai/taxonomy/registry.py:120-143`).
- Registry divalidasi terhadap manifest: versi harus sama, checksum harus cocok (`src/skinfit_ai/taxonomy/registry.py:120-140`).
- `default_registry()` diberi `@functools.cache`, sehingga file dimuat sekali per proses (`src/skinfit_ai/taxonomy/registry.py:141-143`).
- Konsekuensi: checksum hanya diverifikasi saat pemuatan pertama; perubahan file taksonomi saat proses berjalan tidak terdeteksi sampai proses di-restart. Tidak ada TTL/hot reload.
- Kegagalan → `TaxonomyIntegrityError` → dipetakan ke `TaxonomyUnavailable` (503) oleh `current_taxonomy_version`.

---

## 7. Sifat Stateless dan Konsekuensi Operasional

Konsekuensi positif:

- Mudah diskalakan horizontal tanpa session affinity.
- Tidak ada migrasi/retensi data di Python.
- Kegagalan proses tidak merusak data pengguna.

Konsekuensi yang perlu diperhatikan:

- Tidak ada cache hasil inferensi/ranking; setiap request dihitung ulang.
- Tidak ada queue/retry internal; kegagalan harus ditangani Laravel.
- Tidak ada audit trail di sisi Python; korelasi bergantung `request_id`.

---

## 8. Konfigurasi Runtime

| Variabel | Default | Validasi |
|---|---|---|
| `SKINFIT_AI_APP_NAME` | `skinfit-ai` | string |
| `SKINFIT_AI_APP_ENV` | `development` | `development|testing|production` |
| `SKINFIT_AI_HOST` | `127.0.0.1` | string |
| `SKINFIT_AI_PORT` | `8001` | 1–65535 |
| `SKINFIT_AI_LOG_LEVEL` | `INFO` | DEBUG/INFO/WARNING/ERROR/CRITICAL |
| `SKINFIT_AI_SERVICE_TOKEN` | `None` | minimal 32 karakter, tanpa whitespace; wajib di produksi |

Bukti: `src/skinfit_ai/config.py:11-56`.

**Temuan:** `log_level` didefinisikan dan divalidasi, tetapi tidak ditemukan konfigurasi logging yang memakainya (tidak ada `logging.basicConfig`/konfigurasi logger di `src/skinfit_ai`). Artinya nilai ini saat ini tidak berefek.

---

## 9. Mode Produksi

Saat `app_env=production`:

- Token wajib (`src/skinfit_ai/config.py:53-56`).
- `/docs`, `/redoc`, `/openapi.json` dimatikan (`src/skinfit_ai/api/app.py:32-34`).
- Tidak ada mekanisme CORS/rate limiting; jika layanan diekspos ke publik, ini menjadi risiko (lihat `08`).

---

## 10. Utang Arsitektural

1. **Docstring usang** di `src/skinfit_ai/ranking/service.py:1-30`, `src/skinfit_ai/api/routes/rank.py:1-6`, `src/skinfit_ai/schemas/rank.py:1-5`, dan `src/skinfit_ai/ranking/preference_inference.py:1-7`.
2. **`UnavailableRankingService`** masih ada meski tidak dipakai app factory; berpotensi membingungkan.
3. **`log_level` tidak terhubung** ke logging.
4. **Tidak ada CORS/rate limiting** dan **tidak ada observability terstruktur** (metrics/tracing).
5. **Batas body** tidak menangani chunked transfer.
6. **Taksonomi hanya dimuat sekali per proses** (`functools.cache`); tidak ada mekanisme reload/validasi berkala.

# 05 — API and Integration Contract

**Tujuan:** Mendokumentasikan kontrak HTTP, autentikasi, error, batas input, dan batas integrasi dengan Laravel.  
**Sumber:** `src/skinfit_ai/api/`, `src/skinfit_ai/schemas/`, `src/skinfit_ai/experiments/inference_contract.py`, `src/skinfit_ai/exceptions/errors.py`, `postman/`.

---

## 1. Ringkasan Endpoint

| Method | Path | Auth | Request model | Response model |
|---|---|---|---|---|
| GET | `/health` | Tidak | — | `HealthResponse` |
| GET | `/ready` | Tidak | — | `ReadyResponse` |
| POST | `/api/v1/rank` | `X-Service-Token` | `RankRequest` | `RankResponse` |
| POST | `/api/v1/profile/infer` | `X-Service-Token` | `InferenceRequest` | `InferenceResponse` |

Bukti route: `src/skinfit_ai/api/routes/health.py:38-53`, `src/skinfit_ai/api/routes/rank.py:28-66`, `src/skinfit_ai/api/routes/profile.py:26-59`.

Tidak ada endpoint lain yang terdaftar. Dokumentasi interaktif (`/docs`, `/redoc`, `/openapi.json`) hanya tersedia di non-produksi (`src/skinfit_ai/api/app.py:32-34`).

---

## 2. Autentikasi

- Header: `X-Service-Token`.
- Perbandingan constant-time (`secrets.compare_digest`) (`src/skinfit_ai/dependencies/security.py:32-42`).
- Bila `service_token` tidak diset, request **diloloskan**. Ini hanya aman untuk development/testing.
- Produksi mewajibkan token minimal 32 karakter tanpa whitespace (`src/skinfit_ai/config.py:39-56`).
- Kegagalan → `401 authentication_failed`.

Catatan: `/health` dan `/ready` sengaja tanpa auth untuk probe orkestrator (`src/skinfit_ai/api/routes/health.py:1-7`).

---

## 3. `GET /health`

Response:

```json
{
  "status": "ok",
  "service": "skinfit-ai",
  "version": "0.1.0",
  "environment": "development"
}
```

- `status` selalu `"ok"`.
- Tidak memeriksa taksonomi/dependensi eksternal.
- Bukti: `src/skinfit_ai/api/routes/health.py:19-47`.

---

## 4. `GET /ready`

Response:

```json
{
  "status": "ready",
  "taxonomy_version": "1.0.0"
}
```

- 200 hanya jika taksonomi lolos checksum/manifest.
- Gagal → `503 taxonomy_unavailable`.
- Bukti: `src/skinfit_ai/api/routes/health.py:28-53`, `src/skinfit_ai/ranking/service.py:34-39`.

---

## 5. `POST /api/v1/rank`

### 5.1 Request

```json
{
  "request_id": "optional-string",
  "allowed_product_ids": ["p1", "p2"],
  "inline_candidates": [
    {
      "product_id": "p1",
      "category": "top",
      "subcategory": "blouse",
      "materials": [
        {
          "raw_label": "100% cotton",
          "canonical_material": "cotton",
          "material_class": "natural",
          "base_fiber": "cotton",
          "taxonomy_status": "canonical",
          "percentage": 100,
          "contact_likelihood": "likely_direct",
          "sourcing_modifier": null,
          "treatment_modifier": null,
          "fiber_variant_modifier": null,
          "decomposition_status": "exact_base"
        }
      ],
      "color_families": ["neutral"],
      "attributes": {"fit": "regular"}
    }
  ],
  "preferences": {
    "preferred_materials": ["cotton"],
    "avoided_materials": ["polyester"]
  },
  "expected_taxonomy_version": "1.0.0"
}
```

### 5.2 Batas kontrak

| Konstanta | Nilai | Bukti |
|---|---:|---|
| `MAX_ALLOWED_PRODUCT_IDS` | 5000 | `src/skinfit_ai/schemas/rank.py:17` |
| `MAX_INLINE_CANDIDATES` | 500 | `:18` |
| `MAX_MATERIALS_PER_CANDIDATE` | 50 | `:19` |
| `MAX_PRODUCT_ID_LENGTH` | 255 | `:20` |
| `MAX_PREFERENCE_TERMS` | 100 | `:21` |

Aturan tambahan:

- `allowed_product_ids` minimal 1, tidak boleh kosong/duplikat.
- `inline_candidates` minimal 1, `product_id` tidak boleh duplikat.
- `MaterialInput` dan `CandidateInput` memakai `extra="forbid"` (`:26-75`).
- `RankedCandidate.score` harus finite (`:128-133`).

### 5.3 Validasi route

1. Pin taksonomi: `expected_taxonomy_version` ≠ versi aktif → `409 taxonomy_version_mismatch` (`src/skinfit_ai/api/routes/rank.py:57-63`).
2. Setiap `inline_candidates.product_id` harus ada di `allowed_product_ids` → jika tidak, `422 candidate_not_allowed` (`:64-70`).
3. Delegate ke `RankingService`.

### 5.4 Response

```json
{
  "request_id": "optional-string",
  "algorithm": "rule-based-v2",
  "algorithm_version": "1.0.0",
  "taxonomy_version": "1.0.0",
  "ranked": [
    {
      "product_id": "p1",
      "score": 0.8,
      "rank": 1,
      "reason_codes": ["preferred_material_match"]
    }
  ]
}
```

- `ranked` selalu subset dari `inline_candidates` yang dikirim.
- Kandidat yang terkena hard exclusion tidak muncul.
- Urutan deterministik: skor turun, lalu `product_id` naik.
- Bukti: `src/skinfit_ai/schemas/rank.py:118-145`, `src/skinfit_ai/ranking/rule_based.py:116-128`.

### 5.5 Field yang belum dikonfirmasi

Docstring schema menyebut beberapa field sebagai **PROPOSED** menunggu konfirmasi Laravel/product (`src/skinfit_ai/schemas/rank.py:1-5`, `:78-80`). Meskipun demikian, field tersebut sudah divalidasi ketat. Perlu kejelasan kontrak final agar tidak terjadi misinterpretasi.

---

## 6. `POST /api/v1/profile/infer`

### 6.1 Request

```json
{
  "contract_version": "inference-1",
  "request_id": "optional",
  "batch_id": "batch-1",
  "base_revision": 0,
  "evidence_cutoff": "2026-12-12T12:00:00Z",
  "user_ref": "u_pseudonym",
  "expected_taxonomy_version": "1.0.0",
  "explicit": {
    "preferred_materials": ["cotton"],
    "avoided_materials": ["polyester"]
  },
  "evaluation_scope": "full_profile",
  "scoped_keys": [],
  "evidence": [
    {
      "attribute_type": "material",
      "attribute_value": "cotton",
      "weather_bucket": "hot",
      "activity_bucket": "any",
      "positive_count": 8,
      "negative_count": 1,
      "consecutive_negative_count": 0,
      "last_evidence_at": "2026-12-11T12:00:00Z"
    }
  ]
}
```

### 6.2 Aturan validasi

| Aturan | Bukti |
|---|---|
| `contract_version` wajib `inference-1` | `inference_contract.py:95` |
| `batch_id`, `user_ref` wajib | `:97, :100` |
| `base_revision` integer ≥0 (strict) | `:98` |
| `evidence_cutoff` timezone-aware | `:107-112` |
| `last_evidence_at` timezone-aware | `:55-60` |
| Count integer ≥0 (strict, bukan bool/float) | `:50-52` |
| `consecutive_negative_count <= negative_count` | `:62-68` |
| Key bukti unik | `:114-121` |
| `last_evidence_at <= evidence_cutoff` | `:122-123` |
| `partial` wajib `scoped_keys`, bukti harus di dalam scope | `:124-136` |
| `full_profile` tidak boleh membawa `scoped_keys` | `:135-136` |
| Maksimum 1000 evidence/scoped_keys | `:36, :104-105` |
| `attribute_value` maksimum 128 karakter | `:47` |

Pelanggaran validasi → `422 validation_error`, kecuali `contract_version` tidak didukung → `409 contract_version_mismatch` (`src/skinfit_ai/exceptions/errors.py:112-124`).

### 6.3 Response

```json
{
  "contract_version": "inference-1",
  "request_id": "optional",
  "batch_id": "batch-1",
  "base_revision": 0,
  "evaluation_scope": "full_profile",
  "evidence_cutoff": "2026-12-12T12:00:00Z",
  "user_ref": "u_pseudonym",
  "algorithm_version": "preference-inference-1",
  "taxonomy_version": "1.0.0",
  "inferred": [
    {
      "attribute_type": "material",
      "attribute_value": "cotton",
      "weather_bucket": "hot",
      "activity_bucket": "any",
      "direction": "positive",
      "confidence_tier": "strong",
      "positive_count": 8,
      "negative_count": 1,
      "consecutive_negative_count": 0,
      "positive_ratio": 0.8888888888888888,
      "negative_ratio": 0.1111111111111111,
      "total_evidence": 9
    }
  ],
  "evaluations": [
    {
      "attribute_type": "material",
      "attribute_value": "cotton",
      "weather_bucket": "hot",
      "activity_bucket": "any",
      "outcome": "emitted"
    }
  ]
}
```

- `confidence_tier` selalu `"strong"`.
- `evaluations` memberi satu outcome per evidence key.
- Tidak menyimpan apa pun; `user_ref` hanya di-echo.
- Bukti: `src/skinfit_ai/experiments/inference_contract.py:140-188`.

---

## 7. Error Contract

Semua error memakai bentuk yang sama:

```json
{
  "code": "validation_error",
  "message": "Request validation failed.",
  "details": {"errors": []},
  "request_id": "abc123"
}
```

| Kode | Status | Pemicu |
|---|---:|---|
| `authentication_failed` | 401 | Token salah/tidak ada |
| `candidate_not_allowed` | 422 | Inline candidate di luar allowed ids |
| `taxonomy_version_mismatch` | 409 | Pin versi taksonomi berbeda |
| `taxonomy_unavailable` | 503 | Taksonomi gagal dimuat |
| `ranking_unavailable` | 503 | Service ranking tidak tersedia |
| `payload_too_large` | 413 | Body melebihi 1 MiB |
| `validation_error` | 422 | Validasi Pydantic |
| `contract_version_mismatch` | 409 | `contract_version` profile tidak didukung |
| `not_found` / `method_not_allowed` / `http_error` | 404/405/lain | HTTP exception |

Bukti: `src/skinfit_ai/exceptions/errors.py:32-68, 102-140`.

`request_id` diambil dari header `X-Request-ID` bila ada, jika tidak dibuat UUID (`:71-76`).

---

## 8. Batas Ukuran Body

- `MAX_BODY_BYTES = 1_048_576` (1 MiB) (`src/skinfit_ai/api/middleware.py:20`).
- Hanya berdasarkan `Content-Length`; body chunked tanpa header tidak diukur (`:3-6`).
- Respons 413 langsung dari middleware, tanpa melewati routing.

Implikasi: klien yang mengirim chunked dapat melewati pembatas ini. Perlu streaming counter di lapisan deployment/aplikasi jika ancaman ini relevan.

---

## 9. Batas Integrasi Laravel ↔ Python

| Tanggung jawab | Pihak |
|---|---|
| Menyimpan produk, pengguna, interaksi | Laravel |
| Menentukan eligibilitas & verifikasi | Laravel |
| Menyusun `allowed_product_ids` | Laravel |
| Mengirim kandidat inline + material | Laravel |
| Normalisasi taksonomi kanonik | Python (salinan milik Laravel) |
| Ranking deterministik | Python |
| Inferensi preferensi dari agregat | Python |
| Rekonsiliasi & persistensi hasil inferensi | Laravel |
| Menentukan versi taksonomi | Laravel/konfigurasi bersama |

Bukti: docstring route (`rank.py:28-45`, `profile.py:1-11`) dan kontrak inferensi (`inference_contract.py:1-8`).

Tidak ada asumsi tentang perilaku internal Laravel dalam audit ini.

---

## 10. Postman

Koleksi: `postman/SkinFit_AI_API.postman_collection.json`.

- Mencakup `/health`, `/ready`, dan beberapa skenario `/api/v1/rank` (valid, missing auth, invalid auth, invalid payload, engine available, functional ranking).
- Deskripsi koleksi menyatakan engine ranking sudah tersedia.
- **Tidak ada request `/api/v1/profile/infer`.**

Implikasi: endpoint inferensi belum memiliki artefak uji manual yang setara; onboarding/QA tidak lengkap.

---

## 11. Observasi Keamanan dan Operasional

| Observasi | Dampak | Bukti |
|---|---|---|
| Tidak ada CORS | Tidak dapat dipanggil browser lintas origin; mungkin disengaja untuk service-to-service | `src/skinfit_ai/api/app.py:28-42` |
| Tidak ada rate limiting | Rentan flooding bila terekspos | tidak ditemukan middleware terkait |
| Token opsional di non-produksi | Salah konfigurasi dapat membuka endpoint | `security.py:35-36` |
| Docs dimatikan di produksi | Mengurangi permukaan informasi | `app.py:32-34` |
| Body limit hanya `Content-Length` | Bypass via chunked | `middleware.py:3-6` |
| `user_ref` di-echo | Aman bila pseudonim; jangan kirim PII | test `tests/test_profile_endpoint.py` |
| Tidak ada audit log | Sulit investigasi insiden | tidak ditemukan logging |

---

## 12. Ketidakselarasan Kontrak/Dokumentasi

1. `src/skinfit_ai/schemas/rank.py:1-5` menyatakan “No ranking engine exists yet”, padahal engine sudah aktif.
2. `src/skinfit_ai/api/routes/rank.py:1-6` menyatakan default service 503, padahal app memakai `RuleBasedV2RankingService`.
3. `src/skinfit_ai/ranking/service.py:1-30` masih mempertahankan `UnavailableRankingService`.
4. `src/skinfit_ai/ranking/preference_inference.py:1-7` menyatakan “nothing here is wired into the HTTP contract yet”, padahal `/profile/infer` memakainya.
5. Postman belum memuat endpoint profile.
6. Beberapa field schema masih berlabel PROPOSED meski sudah dipakai.

Rekomendasi: perbarui docstring dan Postman agar kontrak tunggal (source of truth) tidak ambigu.

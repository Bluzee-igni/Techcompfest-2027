# SkinFit AI — API Contract Examples

Contoh berdasarkan skema aktual Stage 3 (`src/skinfit_ai/schemas/`) dan perilaku terverifikasi contract tests + smoke test lokal. ID produk bersifat **sintetis** (bukan data produksi).

> Contoh ranking sukses di §3 adalah **bentuk kontrak**; angka skornya heuristik v1 engine (bukan metrik efektivitas). Runtime saat ini mengembalikan bentuk yang sama dengan skor terhitung engine.

## 1. Health success — `GET /health` → `200`

```json
{
  "status": "ok",
  "service": "skinfit-ai",
  "version": "0.1.0",
  "environment": "development"
}
```

## 2. Readiness success — `GET /ready` → `200`

```json
{
  "status": "ready",
  "taxonomy_version": "1.0.0"
}
```

## 3. Ranking request & success — `POST /api/v1/rank`

Request (valid terhadap skema; `preferences` masih PROPOSED):

```json
{
  "request_id": "req-postman-001",
  "allowed_product_ids": ["synthetic-prod-b", "synthetic-prod-a", "synthetic-prod-c"],
  "inline_candidates": [
    {"product_id": "synthetic-prod-b", "category": "top", "materials": [{"raw_label": "Cotton", "canonical_material": "cotton", "material_class": "fiber"}]},
    {"product_id": "synthetic-prod-a", "category": "top", "materials": [{"raw_label": "Katun", "canonical_material": "cotton", "material_class": "fiber"}]}
  ],
  "preferences": {"preferred_materials": ["cotton"], "avoided_materials": ["wool"]},
  "expected_taxonomy_version": "1.0.0"
}
```

Success response (kedua kandidat cocok dengan preferensi cotton → skor sama, tie-break `product_id` menaik):

```json
{
  "request_id": "req-postman-001",
  "algorithm": "rule-based-v2",
  "algorithm_version": "1.0.0",
  "taxonomy_version": "1.0.0",
  "ranked": [
    {"product_id": "synthetic-prod-a", "score": 0.8, "rank": 1, "reason_codes": ["preferred_material_match"]},
    {"product_id": "synthetic-prod-b", "score": 0.8, "rank": 2, "reason_codes": ["preferred_material_match"]}
  ]
}
```

Invarian yang harus selalu berlaku: setiap `product_id` pada `ranked` berasal dari `inline_candidates` (subset), urutan deterministik, tie-break `product_id` menaik bila skor seri.

## 4. Authentication error — `401`

Header `X-Service-Token` hilang atau salah (saat server ber-token):

```json
{
  "code": "authentication_failed",
  "message": "Invalid or missing service token.",
  "details": null,
  "request_id": "req-postman-001"
}
```

## 5. Validation error — `422 validation_error`

Contoh: `inline_candidates` hilang dari body.

```json
{
  "code": "validation_error",
  "message": "Request validation failed.",
  "details": {
    "errors": [
      {"loc": "body.inline_candidates", "msg": "Field required", "type": "missing"}
    ]
  },
  "request_id": "req-postman-001"
}
```

Varian sejenis: `candidate_not_allowed` bila ada inline ID di luar `allowed_product_ids`, dengan `details.product_ids` berisi daftar pelanggar.

## 6. Taxonomy mismatch — `409`

`expected_taxonomy_version` tidak sama dengan taxonomy termuat:

```json
{
  "code": "taxonomy_version_mismatch",
  "message": "Requested taxonomy version does not match the loaded taxonomy.",
  "details": {"expected": "9.9.9", "actual": "1.0.0"},
  "request_id": "req-postman-001"
}
```

## 7. Payload too large — `413`

`Content-Length` melebihi 1 MiB (1_048_576 byte):

```json
{
  "code": "payload_too_large",
  "message": "Request body exceeds the maximum allowed size.",
  "details": {"max_body_bytes": 1048576},
  "request_id": "req-postman-001"
}
```

## 8. Ranking unavailable — `503` (bila engine tidak tersedia)

Request valid + auth benar, tetapi service ranking unavailable (diinjeksi eksplisit; bukan default):

```json
{
  "code": "ranking_unavailable",
  "message": "Ranking engine is not available yet.",
  "details": null,
  "request_id": "req-postman-001"
}
```

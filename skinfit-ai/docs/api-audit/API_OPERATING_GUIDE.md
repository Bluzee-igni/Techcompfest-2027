# SkinFit AI — API Operating Guide

Panduan menjalankan dan memanggil FastAPI service `skinfit-ai` secara lokal. Kontrak lengkap: `docs/stage-3/API_CONTRACT_DESIGN.md`. Contoh JSON: `API_CONTRACT_EXAMPLES.md` (folder ini).

> **Penting:** ranking engine Rule-Based V2 (v1) **sudah tersedia**. `POST /api/v1/rank` yang valid mengembalikan `200` dengan `ranked[]` nyata. Skor adalah heuristik v1 yang terdokumentasi (bukan metrik efektivitas).

## 1. Overview

- Satu aplikasi FastAPI (`create_app` factory di `src/skinfit_ai/api/app.py`), dua router: sistem (`/health`, `/ready`) dan ranking (`/api/v1/rank`).
- Stateless, tanpa akses database. Laravel nantinya mengirim kandidat inline dan memvalidasi ulang hasil; Python tidak menentukan eligibility/verification.
- `GET /health` = **liveness** (proses hidup?). `GET /ready` = **readiness** (taxonomy lolos checksum?). `POST /api/v1/rank` = permintaan ranking (auth wajib bila token terkonfigurasi).

## 2. Prerequisites

- Python 3.12 (`pyproject.toml`: `>=3.12,<3.15`) dan [`uv`](https://docs.astral.sh/uv/).
- Tidak ada layanan lain yang dibutuhkan (tanpa DB). Port lokal bebas; panduan ini memakai **8000** agar cocok dengan Postman environment default (`http://127.0.0.1:8000`).

## 3. Local setup

```bash
cd /home/lalita/Projects/skinfit-ai
uv sync
```

## 4. Environment configuration

Variabel berprefix `SKINFIT_AI_` (lihat `.env.example`); dapat juga ditulis ke file `.env` lokal (jangan commit token sungguhan).

| Variabel | Default | Keterangan |
|---|---|---|
| `SKINFIT_AI_APP_NAME` | `skinfit-ai` | Nama layanan di `/health`. |
| `SKINFIT_AI_APP_ENV` | `development` | `development` \| `testing` \| `production`. Production menonaktifkan `/docs` + mewajibkan token. |
| `SKINFIT_AI_HOST` / `SKINFIT_AI_PORT` | `127.0.0.1` / `8001` | Metadata konfigurasi; perintah uvicorn di bawah menentukan bind aktual. |
| `SKINFIT_AI_LOG_LEVEL` | `INFO` | Level log. |
| `SKINFIT_AI_SERVICE_TOKEN` | *(kosong)* | Token service-to-service. ≥32 karakter, tanpa whitespace; **wajib** bila `production`. Untuk smoke test lokal pakai dummy, mis. `smoke-test-token-0123456789abcdef`. |

Perilaku auth: bila token **terkonfigurasi**, header `X-Service-Token` wajib cocok (constant-time). Bila token kosong (hanya non-production), auth dilewati — berguna untuk pengembangan, tetapi request Postman "Missing Authentication" hanya bermakna bila server dijalankan **dengan** token dummy.

## 5. Starting FastAPI

```bash
SKINFIT_AI_APP_ENV=development \
SKINFIT_AI_SERVICE_TOKEN=smoke-test-token-0123456789abcdef \
uv run uvicorn skinfit_ai.api.app:create_app --factory --host 127.0.0.1 --port 8000
```

Tanpa token (mode pengembangan longgar, auth dilewati):

```bash
uv run uvicorn skinfit_ai.api.app:create_app --factory --host 127.0.0.1 --port 8000
```

Catatan: `--reload` hanya untuk pengembangan aktif (dipakai contoh README) — jangan gunakan untuk smoke test representatif maupun production. Jangan jalankan mode production lokal untuk pengujian biasa.

## 6. Available endpoints

| Endpoint | Auth | Hasil saat ini |
|---|---|---|
| `GET /health` | Tidak | `200 {"status":"ok",...}` |
| `GET /ready` | Tidak | `200 {"status":"ready","taxonomy_version":"1.0.0"}` bila taxonomy valid; `503` bila tidak |
| `POST /api/v1/rank` | `X-Service-Token` | `200` dengan `ranked[]` nyata (engine rule-based v1) untuk request valid |
| `GET /openapi.json`, `GET /docs` | Tidak | `200` di non-production; `404` di production |

## 7. Authentication

```http
X-Service-Token: <token yang sama dengan SKINFIT_AI_SERVICE_TOKEN server>
```

- Hilang/salah → `401 {"code":"authentication_failed",...}`.
- `/health` dan `/ready` sengaja tanpa auth (probe orkestrasi).

## 8. Request examples

```bash
# Liveness & readiness
curl -s http://127.0.0.1:8000/health
curl -s http://127.0.0.1:8000/ready

# Ranking valid (auth benar) -> 200 dengan ranked nyata
curl -s -X POST http://127.0.0.1:8000/api/v1/rank \
  -H 'Content-Type: application/json' \
  -H 'X-Service-Token: smoke-test-token-0123456789abcdef' \
  -d '{"request_id":"req-1","allowed_product_ids":["synthetic-prod-a","synthetic-prod-b"],"inline_candidates":[{"product_id":"synthetic-prod-a","category":"top"},{"product_id":"synthetic-prod-b","category":"top"}]}'

# Tanpa token -> 401 (hanya bila server ber-token)
curl -s -X POST http://127.0.0.1:8000/api/v1/rank -H 'Content-Type: application/json' -d '{"allowed_product_ids":["synthetic-prod-a"],"inline_candidates":[{"product_id":"synthetic-prod-a"}]}'

# Payload invalid (tanpa inline_candidates) -> 422
curl -s -X POST http://127.0.0.1:8000/api/v1/rank \
  -H 'Content-Type: application/json' -H 'X-Service-Token: smoke-test-token-0123456789abcdef' \
  -d '{"allowed_product_ids":["synthetic-prod-a"]}'
```

Payload terlalu besar (`Content-Length` > 1 MiB) → `413 payload_too_large`, mis. dengan `curl --data-binary @file-besar.json`.

## 9. Response examples

Lihat `API_CONTRACT_EXAMPLES.md`. Ringkasnya: sukses ranking (belum tersedia runtime) berbentuk `RankResponse{request_id, algorithm, algorithm_version, taxonomy_version, ranked[]}`; semua error berbentuk `{code, message, details, request_id}`.

## 10. Error handling

| HTTP | `code` | Arti |
|---|---|---|
| 401 | `authentication_failed` | Token hilang/salah. |
| 404 | `not_found` | Route tidak ada (termasuk docs saat production). |
| 405 | `method_not_allowed` | Method salah. |
| 409 | `taxonomy_version_mismatch` | `expected_taxonomy_version` ≠ taxonomy termuat. |
| 413 | `payload_too_large` | Body > 1 MiB (deklarasi Content-Length). |
| 422 | `validation_error` | Skema/constraint gagal (detail loc/msg/type, tanpa echo input). |
| 422 | `candidate_not_allowed` | Inline ID di luar `allowed_product_ids`. |
| 503 | `ranking_unavailable` | Engine tidak tersedia (hanya bila service unavailable diinjeksi; default kini melayani ranking). |
| 503 | `taxonomy_unavailable` | Taxonomy gagal integritas. |

## 11. Postman import instructions

1. Postman → **Import** → pilih `postman/SkinFit_AI_API.postman_collection.json`, lalu `postman/SkinFit_AI_Local.postman_environment.json`.
2. Pilih environment **SkinFit AI Local** (pojok kanan atas).
3. Isi `service_token` di environment dengan dummy ≥32 karakter yang **sama** dengan `SKINFIT_AI_SERVICE_TOKEN` server (default kosong — jangan commit token sungguhan).
4. Jalankan server (§5), lalu **Run collection** / per-request Send. Ekspektasi hari ini: Health/Ready `200`; Missing/Invalid Auth `401`; Invalid Payload `422`; Valid & Engine Available `200` dengan `ranked[]` subset input. Functional Ranking memeriksa preferensi cotton di urutan pertama.
5. Newman/Postman CLI tidak tersedia di lingkungan audit ini; validasi dilakukan struktural (JSON parse) + smoke test langsung (§12 laporan final). Bila Newman tersedia di mesin Anda, jalankan collections yang sama tanpa perubahan.

## 12. Troubleshooting

- **`401` pada semua request ber-token Postman:** nilai `service_token` environment tidak sama persis dengan token server, atau server dimulai tanpa token dengan environment yang salah — samakan keduanya (dummy lokal).
- **Missing-Authentication test mendapat `503`/`200` bukan `401`:** server berjalan **tanpa** `SKINFIT_AI_SERVICE_TOKEN` sehingga auth sengaja dilewati (non-production). Nyalakan ulang server dengan token dummy (§5).
- **`503 ranking_unavailable`:** hanya terjadi bila service unavailable diinjeksi eksplisit; konfigurasi default kini melayani ranking `200`.
- **`503 taxonomy_unavailable` pada `/ready`:** file taxonomy di `src/skinfit_ai/taxonomy/data/` rusak/tak sinkron dengan manifest checksum-nya.
- **`404` pada `/docs`:** `SKINFIT_AI_APP_ENV=production` — disengaja. Gunakan mode development untuk dokumentasi interaktif lokal.
- **`413` tak terduga:** body melebihi 1 MiB; perkecil kandidat (maks 500 inline / 5000 allowed).
- **Port bentrok:** ganti `--port` uvicorn dan `base_url` environment Postman secara bersamaan.

## 13. Known limitations

- Ranking engine v1 berfungsi, tetapi bobotnya heuristik yang belum dituning terhadap data efektivitas (belum ada human labels). Outfit composition belum diimplementasikan (butuh keputusan kontrak kategori/outfit).
- Batas ukuran hanya memeriksa header `Content-Length`; body chunked tanpa header belum diukur streaming.
- Field `preferences` dan field taxonomy pada kandidat inline masih **PROPOSED** menunggu konfirmasi Laravel (§13–§14 `docs/stage-3/API_CONTRACT_DESIGN.md`).
- Tidak ada konfigurasi deployment production di repo (bind jaringan, rotasi token, mTLS di luar scope).
- `/health` mengekspos `environment`; pertahankan deployment hanya di jaringan internal.

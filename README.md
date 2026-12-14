---
title: SkinFit AI
emoji: 👗
colorFrom: pink
colorTo: purple
sdk: docker
app_port: 7860
pinned: false
---
# skinfit-ai

Stateless Python AI service for the **Skin-Aware Fashion Assistant (SkinFit)** project.

## Architectural & Safety Boundaries

`skinfit-ai` operates strictly as a sidecar ranking and offline experimentation service alongside the main Laravel application:

1. **Laravel is the Source of Truth & Final Safety Boundary:**
   - Laravel owns authentication, user skin profiles, catalog storage, eligibility filtering, avoided materials enforcement, verification status checks, and outfit persistence.
2. **Zero Database Access:**
   - `skinfit-ai` **must never** connect to or query the Laravel database. No database drivers or ORMs are permitted in this repository.
3. **Candidate-Only Ranking:**
   - During inference, `skinfit-ai` only scores and orders candidate items explicitly supplied in the request payload from Laravel.

## Service API (called by Laravel)

Stateless sidecar. Laravel owns auth, catalog, eligibility/verification gates,
and persistence; this service only reorders/scores candidates Laravel sends.
If Python is unreachable, times out, or returns an invalid/mismatched response,
Laravel falls back to its V2 rule engine and the user request still succeeds.

| Method | Path | Auth | Purpose |
| --- | --- | --- | --- |
| GET | `/health` | none | Liveness (`status/service/version/environment`) |
| GET | `/ready` | none | Readiness + `taxonomy_version` (Docker healthcheck path) |
| POST | `/api/v1/rank` | `X-Service-Token` | Rank submitted candidates (`allowed_product_ids` + `inline_candidates`) |
| POST | `/api/v1/profile/infer` | `X-Service-Token` | Infer profile preferences from aggregate evidence (stateless) |

`/rank` is behind Laravel feature flag `SKINFIT_AI_RANK_ENABLED` (default
`false`). When enabled, Laravel sends only survivors that already passed its
hard filters; Python can reorder them but never add/remove items. Returned
ids are always a subset of submitted ids.

## Running locally (no Docker)

With a service token (required once set; mandatory in `production`, min.
32 chars, no whitespace):

```bash
export SKINFIT_AI_SERVICE_TOKEN="$(openssl rand -hex 24)"
uv run uvicorn skinfit_ai.api.app:create_app --factory --host 127.0.0.1 --port 8001
curl http://127.0.0.1:8001/ready
```

Dev/test tooling:

```bash
uv sync
uv run ruff check .
uv run ruff format --check .
uv run mypy src tests
uv run pytest -q
```

## Deploy mandiri (host terpisah dari Laravel)

Python bisa dijalankan di host sendiri; Laravel hanya memanggilnya via HTTP internal.

### Railway (disarankan untuk penyisihan)
- Buat project dari repo GitHub `skinfit-ai`, pakai builder `Dockerfile`.
- Set variabel wajib di Railway: `SKINFIT_AI_APP_ENV=production`,
  `SKINFIT_AI_SERVICE_TOKEN` (sama dengan Laravel, ≥32 karakter, tidak dikomit),
  `SKINFIT_AI_HOST=0.0.0.0`, `SKINFIT_AI_PORT=8001`.
- Health check path: `/ready`. Ambil URL publik dari Railway.
- Catatan: plan Railway yang tidur saat idle bisa membuat panggilan Laravel
  melewati timeout rank (default 2 detik) dan fallback ke `v2_fallback`;
  untuk demo butuh always-on.

### VPS / docker generic
```bash
# Buat file env di host, chmod 600, jangan komit:
# SKINFIT_AI_APP_ENV=production
# SKINFIT_AI_SERVICE_TOKEN=<>=32 chars>
# SKINFIT_AI_HOST=0.0.0.0
# SKINFIT_AI_PORT=8001
docker build -t skinfit-ai:deploy .
docker run -d --name skinfit-ai --restart unless-stopped \
  --env-file ai.env -p 127.0.0.1:8001:8001 skinfit-ai:deploy
```
Untuk HTTPS, tambah reverse proxy (Nginx/Caddy) di depan container dan jangan
meng-expose port Python langsung ke publik. Token tidak boleh muncul di log/
image; hanya lewat environment saat run.

| Env var | Sisi | Wajib? | Fungsi | Default |
| --- | --- | --- | --- | --- |
| `SKINFIT_AI_APP_NAME` | Python | tidak | Nama layanan di `/health` | `skinfit-ai` |
| `SKINFIT_AI_APP_ENV` | Python | ya (prod) | `development`/`testing`/`production` | `development` |
| `SKINFIT_AI_HOST` | Python | tidak | Bind host | `127.0.0.1` |
| `SKINFIT_AI_PORT` | Python | tidak | Port yang didengarkan (dihormati Docker) | `8001` |
| `SKINFIT_AI_LOG_LEVEL` | Python | tidak | Log level | `INFO` |
| `SKINFIT_AI_SERVICE_TOKEN` | kedua | ya (prod) | Token internal `X-Service-Token`, ≥32 karakter | kosong |
| `SKINFIT_AI_BASE_URL` | Laravel | ya | URL Python (https, tanpa slash akhir) | `http://127.0.0.1:8000` |
| `SKINFIT_TAXONOMY_VERSION` | Laravel | ya (prod) | Pin taksonomi; mismatch → fallback | `1.0.0` |
| `SKINFIT_AI_TIMEOUT_SECONDS` | Laravel | tidak | Timeout pemanggilan profil | `5` |
| `SKINFIT_AI_RANK_ENABLED` | Laravel | tidak | Aktifkan ranking Python (demo: `true`) | `false` |
| `SKINFIT_AI_RANK_TIMEOUT_SECONDS` | Laravel | tidak | Timeout pemanggilan rank | `2` |

## Untuk backend Laravel

Setel 4 variabel (sama persis di keduanya):

1. `SKINFIT_AI_BASE_URL` — URL Python publik/internal, HTTPS, tanpa slash akhir.
2. `SKINFIT_AI_SERVICE_TOKEN` — sama dengan token Python, ≥32 karakter.
3. `SKINFIT_TAXONOMY_VERSION` — nilai taksonomi Python saat ini (`1.0.0`).
4. `SKINFIT_AI_RANK_ENABLED=true` — aktifkan alur Python. Opsional:
   `SKINFIT_AI_RANK_TIMEOUT_SECONDS=2`.

Setelah di-set: `php artisan config:clear` (dan `config:cache` bila digunakan
di produksi). Verifikasi: respons `POST /planner/v2/recommendations` berisi
meta `"ranking_source": "python"` saat Python sehat. Tidak perlu CORS karena
pemanggil adalah server Laravel, bukan browser.

## Kontrak UI: ranking meta

Lokasi: **top level** JSON respons `POST /planner/v2/recommendations` (ditambah
oleh `V2RecommendationService`; field lama tidak berubah).

- `ranking_source`: `"python"` | `"v2"` | `"v2_fallback"`
  (`v2` = flag off, `python` = Python berhasil ranking, `v2_fallback` = Python
  gagal/timeout dan urutan V2 digunakan).
- `ranking_latency_ms`: integer, hanya ada saat Python dipanggil.

```json
{
  "status": "success",
  "mode": "browse",
  "evaluation_mode": "complete",
  "ranking_source": "python",
  "ranking_latency_ms": 18,
  "recommendations": [
    { "outfit_type": "one_piece", "products": [ { "product_id": "rank_b" } ] }
  ]
}
```

Saran UI (satu baris): tampilkan lencana **“Dipersonalisasi AI”** hanya bila
`ranking_source=python`; jangan tampilkan error bila `v2_fallback`.

## Checklist demo (maks 10 langkah)

1. Set `SKINFIT_AI_SERVICE_TOKEN` (≥32 karakter) sama di Python dan Laravel.
2. Set `SKINFIT_AI_RANK_ENABLED=true` dan `SKINFIT_AI_RANK_TIMEOUT_SECONDS=2`.
3. Set `SKINFIT_AI_BASE_URL` (lokal `http://127.0.0.1:8001`; produksi URL Python)
   dan `SKINFIT_TAXONOMY_VERSION=1.0.0`.
4. Jalankan Python (uvicorn atau container); pastikan `GET /ready` = 200.
5. Jalankan Laravel dan login.
6. Buka planner V2 dan buat rekomendasi.
7. Bukti AI ranking: respons Network berisi `"ranking_source": "python"`.
8. Matikan Python (atau arahkan base_url ke port mati) dan buat ulang.
9. Tunjukkan fallback: respons masih sukses dengan
   `"ranking_source": "v2_fallback"`.
10. Hidupkan ulang Python dan buat ulang untuk kembali ke `"ranking_source": "python"`.

## Limitations

- Bukan production-ready; scope penyisihan/demo (`READY WITH LIMITATIONS`).
- Belum ada human evaluation (F-01 dilepas); jangan klaim metrik kualitas ranking.
- RecBole tidak dijalankan; LensKit hanya eksperimen offline di `tools/`.
- Ranking Python tidak menerima status verifikasi material, sehingga urutan bisa
  berbeda dari V2; eligibility/verifikasi tetap dijamin Laravel.
- `ProfileInferenceClient` (`/api/v1/profile/infer`) belum punya caller produksi.
- Latensi lokal (20 panggilan): min 1 ms, median 1 ms, p95 3 ms, max 3 ms;
  panggilan pertama 18 ms. Pertahankan timeout rank 2 detik.

## Deploy ke Vercel (Python Function, FastAPI/ASGI)

`skinfit-ai` bisa di-deploy ke Vercel sebagai Python Function tanpa Docker:
`api/index.py` mengekspos ASGI variabel `app` dari `skinfit_ai.api.app:create_app`,
`vercel.json` mengarahkan semua path ke `/api/index`, dan `requirements.txt`
berisi hanya dependensi runtime (`fastapi`, `pydantic`, `pydantic-settings`).

### Langkah
1. Import repo GitHub ke Vercel, pilih preset **Other** (Framework Preset: Other).
2. Set Environment Variables wajib (Produksi):
   - `SKINFIT_AI_APP_ENV=production`
   - `SKINFIT_AI_SERVICE_TOKEN` (≥32 karakter, sama dengan yang di Laravel)
3. Deploy. URL hasil (contoh `https://skinfit-ai.vercel.app`) dipakai Laravel sebagai
   `SKINFIT_AI_BASE_URL` (tanpa slash akhir).
4. Verifikasi: `SKINFIT_AI_SERVICE_TOKEN=<token> ./scripts/smoke_remote.sh
   <VERCEL_URL>` harus PASS 4/4 (termasuk `GET /ready` dengan `taxonomy_version`).
5. Catatan: cold start pada Function; sarankan Laravel
   `SKINFIT_AI_RANK_TIMEOUT_SECONDS=5` dan pinger periodik ke `/health` agar tetap
   hangat. Fallback V2 otomatis tetap aktif bila Python timeout/error.

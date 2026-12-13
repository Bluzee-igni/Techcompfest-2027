# skinfit-ai

Stateless Python AI service for the **Skin-Aware Fashion Assistant (SkinFit)** project.

## Architectural & Safety Boundaries

See [docs/architecture.md](docs/architecture.md) for the full Laravel–Python boundary specification.

`skinfit-ai` operates strictly as a sidecar ranking and offline experimentation service alongside the main Laravel application:

1. **Laravel is the Source of Truth & Final Safety Boundary:**
   - Laravel owns authentication, user skin profiles, catalog storage, eligibility filtering, avoided materials enforcement, verification status checks, and outfit persistence.
2. **Zero Database Access:**
   - `skinfit-ai` **must never** connect to or query the Laravel database. No database drivers or ORMs are permitted in this repository.
3. **Candidate-Only Ranking:**
   - During inference, `skinfit-ai` only scores and orders candidate items explicitly supplied in the request payload from Laravel.

## Recommendation Models & Migration Status

| Approach | Status | Notes |
| --- | --- | --- |
| **Rule-Based V2** | Target Parity Migration | Must achieve deterministic behavioral parity with the existing PHP implementation first. |
| **Content-Based** | Experimental | Research & offline exploration only. |
| **TF-IDF / LSA** | Experimental | Research & offline exploration only. |
| **Hybrid** | Experimental | Research & offline exploration only. |

## Evaluation Integrity Policy

- Do **not** claim, publish, or gate decisions on ranking effectiveness metrics such as **Precision@K** or **NDCG** until verified **human relevance labels** exist.
- Until human relevance labels are collected, tests and diagnostics are restricted to deterministic parity checks, schema/contract validation, safety invariant verification, and score distribution sanity checks.

## Repository Structure (`src/` Layout)

```text
src/skinfit_ai/
├── api/          # FastAPI application factory and HTTP routes
├── schemas/      # Request/response contracts exchanged with Laravel (Stage 2+)
├── taxonomy/     # Category and material normalization rules (Stage 2+)
├── features/     # Feature engineering pipelines (Stage 2+)
├── ranking/      # Rule-Based V2 parity ranker and experimental rankers (Stage 2+)
├── etl/          # Offline dataset ingestion and cleaning utilities (Stage 2+)
└── evaluation/   # Parity checks and offline evaluation harnesses (Stage 2+)
```

## Local Development

Requires **Python 3.12** and **[uv](https://docs.astral.sh/uv/)**.

```bash
# Install runtime and dev dependencies into .venv
uv sync

# Lint and format check
uv run ruff check .
uv run ruff format --check .

# Static type checking
uv run mypy src tests

# Run test suite
uv run pytest -v

# Start local FastAPI server
uv run uvicorn skinfit_ai.api.app:create_app --factory --reload --port 8001
```

## Service API (called by Laravel)

Stateless sidecar. Laravel owns auth, catalog, eligibility/verification gates,
and persistence; this service only reorders/scores candidates Laravel sends.
If Python is unreachable, times out, or returns an invalid/mismatched response,
Laravel falls back to its V2 rule engine and the user request still succeeds.

| Method | Path | Auth | Purpose |
| --- | --- | --- | --- |
| GET | `/health` | none | Liveness (status/service/version/environment) |
| GET | `/ready` | none | Readiness + `taxonomy_version` (used as Docker healthcheck) |
| POST | `/api/v1/rank` | `X-Service-Token` | Rank submitted candidates (`allowed_product_ids` + `inline_candidates`) |
| POST | `/api/v1/profile/infer` | `X-Service-Token` | Infer profile preferences from aggregate evidence (stateless) |

`/rank` is behind Laravel feature flag `SKINFIT_AI_RANK_ENABLED` (default
`false`). When enabled, Laravel sends only survivors that already passed its
hard filters; Python can reorder them but never add/remove items. Returned
ids are always a subset of submitted ids.

## Running

Local (no Docker), with a service token (required once set; mandatory in
`production`, min. 32 chars, no whitespace):

```bash
export SKINFIT_AI_SERVICE_TOKEN="<random >=32 chars>"
uv run uvicorn skinfit_ai.api.app:create_app --factory --host 127.0.0.1 --port 8001
curl http://127.0.0.1:8001/ready
```

Via compose: in the Laravel repo, `infra/compose.yml` service `ai` builds this
folder (`AI_BUILD_CONTEXT`, default `../ai-service` after the submission copy),
exposes `8001` only inside the Docker network (no host port), and healthchecks
`/ready`. The `app` service does not depend on `ai`, so V2 keeps working if AI
is down.

| Env var | Side | Meaning | Default |
| --- | --- | --- | --- |
| `SKINFIT_AI_APP_NAME` | Python | Service name in `/health` | `skinfit-ai` |
| `SKINFIT_AI_APP_ENV` | Python | `development`/`testing`/`production` | `development` |
| `SKINFIT_AI_HOST` | Python | Bind host (compose: `0.0.0.0`) | `127.0.0.1` |
| `SKINFIT_AI_PORT` | Python | Listen port | `8001` |
| `SKINFIT_AI_LOG_LEVEL` | Python | Log level | `INFO` |
| `SKINFIT_AI_SERVICE_TOKEN` | both | Shared internal token (`X-Service-Token`), ≥32 chars | none (required in prod) |
| `SKINFIT_AI_BASE_URL` | Laravel | Python base URL (compose: `http://ai:8001`) | `http://127.0.0.1:8000` |
| `SKINFIT_TAXONOMY_VERSION` | Laravel | Expected taxonomy pin; mismatch → fallback | unset (prod: `1.0.0`) |
| `SKINFIT_AI_TIMEOUT_SECONDS` | Laravel | Profile-inference timeout | `5` |
| `SKINFIT_AI_RANK_ENABLED` | Laravel | Enable Python ranking (demo: `true`) | `false` |
| `SKINFIT_AI_RANK_TIMEOUT_SECONDS` | Laravel | Rank call timeout | `2` |
| `AI_BUILD_CONTEXT` | Compose | Build context for service `ai` | `../ai-service` |

## UI Contract: ranking meta

Location: **top level** of the JSON response of
`POST /planner/v2/recommendations` (fields added by `V2RecommendationService`;
existing fields unchanged).

- `ranking_source`: `"python"` | `"v2"` | `"v2_fallback"`
  (`v2` = flag off, `python` = Python ranked, `v2_fallback` = Python failed and
  V2 order was used).
- `ranking_latency_ms`: integer, present only when Python was called.

```json
{
  "status": "success",
  "mode": "browse",
  "evaluation_mode": "complete",
  "ranking_source": "python",
  "ranking_latency_ms": 3,
  "recommendations": [
    { "outfit_type": "one_piece", "products": [ { "product_id": "rank_b" } ] }
  ]
}
```

UI suggestion (one line): show a “Dipersonalisasi AI” badge only when
`ranking_source=python`; never show an error when `ranking_source=v2_fallback`.

## Demo Checklist

1. Set the same `SKINFIT_AI_SERVICE_TOKEN` (≥32 chars) on Python and Laravel.
2. Set `SKINFIT_AI_RANK_ENABLED=true`, `SKINFIT_AI_RANK_TIMEOUT_SECONDS=2`.
3. Set `SKINFIT_AI_BASE_URL` (local `http://127.0.0.1:8001`; compose `http://ai:8001`) and `SKINFIT_TAXONOMY_VERSION=1.0.0`.
4. Start Python (`uvicorn ... --port 8001` or compose service `ai`); confirm `GET /ready` = 200.
5. Start Laravel and log in.
6. Open planner V2 (`/planner/v2`) and generate recommendations.
7. Prove AI ranking: response contains `"ranking_source": "python"` (check Network tab).
8. Stop Python (or point base URL to a dead port) and regenerate.
9. Show fallback: request still succeeds with `"ranking_source": "v2_fallback"`.
10. Restart Python and regenerate to return to `"ranking_source": "python"`.

## Limitations

- Not production-ready; competition/demo scope only (`READY WITH LIMITATIONS`).
- No human evaluation yet (F-01 released); do not claim ranking-quality metrics.
- RecBole is not run; LensKit exists only as offline experiments under `tools/`.
- Python ranking receives no material verification status, so its order can
  differ from V2 (e.g. verified items). Laravel eligibility/verification gates
  still run first and always win.
- `ProfileInferenceClient` (`/api/v1/profile/infer`) has no production caller yet.
- Live latency measured locally (20 calls): min 1 ms, median 1 ms, p95 3 ms,
  max 3 ms; first call 18 ms. Keep the 2 s rank timeout.

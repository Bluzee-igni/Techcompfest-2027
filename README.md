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

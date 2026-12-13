"""Ranking service contract.

Stage 3 freezes only this interface. No ranking engine is implemented yet:
the default service reports ``ranking_unavailable`` (503) until the
Rule-Based V2 parity engine lands. Tests inject a controlled stub through
the application factory / dependency override.
"""

from __future__ import annotations

from typing import Protocol

from skinfit_ai.exceptions.errors import RankingUnavailable, TaxonomyUnavailable
from skinfit_ai.schemas.rank import RankRequest, RankResponse
from skinfit_ai.taxonomy.errors import TaxonomyIntegrityError
from skinfit_ai.taxonomy.registry import default_registry


class RankingService(Protocol):
    """Orders submitted candidates deterministically; output ids subset of input ids."""

    def rank(self, request: RankRequest, *, request_id: str, taxonomy_version: str) -> RankResponse:
        """Return the deterministic ranking for a validated request."""
        ...


class UnavailableRankingService:
    """Default service until the ranking engine exists. Always reports 503."""

    def rank(self, request: RankRequest, *, request_id: str, taxonomy_version: str) -> RankResponse:
        raise RankingUnavailable("Ranking engine is not available yet.")


def current_taxonomy_version() -> str:
    """Load the checksummed taxonomy and return its version, fail-closed."""
    try:
        return default_registry().version
    except TaxonomyIntegrityError as exc:
        raise TaxonomyUnavailable("Taxonomy is unavailable or failed integrity checks.") from exc

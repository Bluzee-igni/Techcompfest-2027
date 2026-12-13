"""Material taxonomy and normalization (Stage 2)."""

from skinfit_ai.taxonomy.errors import TaxonomyIntegrityError
from skinfit_ai.taxonomy.registry import (
    TaxonomyRegistry,
    compute_sha256,
    default_registry,
    load_taxonomy,
)

__all__ = [
    "TaxonomyIntegrityError",
    "TaxonomyRegistry",
    "compute_sha256",
    "default_registry",
    "load_taxonomy",
]

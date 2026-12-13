"""Errors raised by the taxonomy package."""


class TaxonomyIntegrityError(Exception):
    """The taxonomy artifact is missing, corrupt, tampered with, or violates an invariant.

    Raised instead of ever falling back to an empty or built-in taxonomy (fail-closed).
    """

<?php

namespace App\Services\Python;

use RuntimeException;

/**
 * Raised when the Python taxonomy version differs from the pinned expectation.
 * Callers must apply the safe fallback (never consume the ranking blindly).
 */
class TaxonomyVersionMismatchException extends RuntimeException
{
    public function __construct(
        public readonly string $expectedVersion,
        public readonly string $actualVersion,
    ) {
        parent::__construct("Taxonomy version mismatch: expected {$expectedVersion}, got {$actualVersion}.");
    }
}

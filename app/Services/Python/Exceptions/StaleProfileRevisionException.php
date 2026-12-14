<?php

namespace App\Services\Python\Exceptions;

use RuntimeException;

/**
 * Thrown when a batch's base_revision no longer matches the locked profile
 * revision (a newer batch already applied). The snapshot is left unchanged.
 */
class StaleProfileRevisionException extends RuntimeException {}

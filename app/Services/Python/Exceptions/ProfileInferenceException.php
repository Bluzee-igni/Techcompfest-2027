<?php

namespace App\Services\Python\Exceptions;

use RuntimeException;

/**
 * Base failure for profile inference calls. The Python error code is kept
 * when known; no exception message ever contains the service token or raw
 * request/response payloads.
 */
class ProfileInferenceException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly ?string $pythonCode = null,
    ) {
        parent::__construct($message);
    }
}

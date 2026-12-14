<?php

namespace App\Services\Recommendation;

use RuntimeException;

/**
 * Raised when a client reuses an event_id with a different payload.
 * The logical action already recorded must not be applied twice or mutated.
 */
class InteractionEventConflictException extends RuntimeException
{
    public function __construct(public readonly string $eventId)
    {
        parent::__construct("event_id {$eventId} was already used with a different interaction payload.");
    }
}

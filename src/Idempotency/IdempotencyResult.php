<?php
declare(strict_types=1);

namespace App\Idempotency;

/**
 * Outcome of IdempotencyStore::begin().
 * state ∈ {new, in_flight, replay, conflict}. taskId is set only for `replay`.
 */
final class IdempotencyResult
{
    public function __construct(
        public readonly string $state,
        public readonly ?string $taskId = null,
    ) {
    }
}

<?php
declare(strict_types=1);

namespace App\Persistence;

/**
 * Port for task persistence. All state transitions that matter for correctness
 * (claim, complete) are expressed as guarded conditional updates so they are
 * atomic and safe under at-least-once delivery — no read-then-write races.
 */
interface TaskRepository
{
    /**
     * Insert a new pending task.
     * @param array<string,mixed> $payload original request payload
     */
    public function insertPending(string $id, string $idempotencyKey, int $customerId, array $payload): void;

    /**
     * Fetch a task as an associative row, or null when absent.
     * @return array<string,mixed>|null
     */
    public function find(string $id): ?array;

    /**
     * Atomically claim a task for processing (status -> processing, attempts++).
     * @return int|null the new attempts count if claimed, null if not claimable (already terminal/missing)
     */
    public function claim(string $id): ?int;

    /**
     * Atomically mark a task completed with its result (only from non-terminal states).
     * @param array<string,mixed> $result validated AI result
     * @return bool true if this call performed the transition, false if already terminal
     */
    public function markCompleted(string $id, array $result): bool;

    /** Mark a task failed, recording the error and any raw model output. */
    public function markFailed(string $id, string $error, ?string $rawOutput): void;

    /**
     * Ids stuck in `processing` longer than $olderThanSeconds (reaper input).
     * @return list<string>
     */
    public function findStale(int $olderThanSeconds): array;
}

<?php
declare(strict_types=1);

namespace App\Idempotency;

/**
 * Redis-backed idempotency key as a state machine: a key is first `reserved`
 * (atomic SET NX) before the task row exists, then `committed` with the task id
 * once the row is durable. Concurrent requests hitting the reserved window get
 * `in_flight` rather than a broken replay on a not-yet-existing task.
 *
 * The $redis dependency only needs `set(key,val,...flags)` and `get(key)`, so
 * both a Predis\Client and the test ArrayRedis satisfy it.
 */
final class IdempotencyStore
{
    /** @param object $redis anything exposing set()/get() (Predis\Client compatible) */
    public function __construct(
        private readonly object $redis,
        private readonly int $ttlSeconds,
    ) {
    }

    /** Redis key namespace for an idempotency key. */
    private function key(string $key): string
    {
        return 'idem:' . $key;
    }

    /**
     * Attempt to reserve the key, or report its existing state.
     * @param string $payloadHash hash of the request payload for conflict detection
     */
    public function begin(string $key, string $payloadHash): IdempotencyResult
    {
        $reserved = json_encode(['state' => 'reserved', 'hash' => $payloadHash]);
        $set = $this->redis->set($this->key($key), $reserved, 'NX', 'EX', $this->ttlSeconds);
        if ($set !== null) {
            return new IdempotencyResult('new');
        }

        $raw = $this->redis->get($this->key($key));
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return new IdempotencyResult('in_flight');
        }
        if (($data['state'] ?? '') === 'reserved') {
            return new IdempotencyResult('in_flight');
        }
        // committed
        if (($data['hash'] ?? null) !== $payloadHash) {
            return new IdempotencyResult('conflict');
        }
        return new IdempotencyResult('replay', (string) ($data['task_id'] ?? ''));
    }

    /** Promote a reserved key to committed, binding it to the created task id. */
    public function commit(string $key, string $payloadHash, string $taskId): void
    {
        $committed = json_encode(['state' => 'committed', 'hash' => $payloadHash, 'task_id' => $taskId]);
        $this->redis->set($this->key($key), $committed, 'EX', $this->ttlSeconds);
    }
}

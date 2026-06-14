<?php
declare(strict_types=1);

namespace App\Queue;

use Predis\Client;

/**
 * Redis-backed reliable queue. `reserve` uses BLMOVE (the modern replacement for
 * the deprecated BRPOPLPUSH) to atomically move a job into the processing list so
 * a crash mid-handling never loses the message — the reaper requeues it later.
 */
final class RedisQueue implements QueueInterface
{
    public function __construct(
        private readonly Client $redis,
        private readonly string $queueKey,
        private readonly string $processingKey,
    ) {
    }

    /** @inheritDoc */
    public function push(string $taskId): void
    {
        $this->redis->lpush($this->queueKey, [$taskId]);
    }

    /** @inheritDoc */
    public function reserve(int $timeout): ?string
    {
        /** @var string|null $id */
        $id = $this->redis->blmove($this->queueKey, $this->processingKey, 'LEFT', 'RIGHT', $timeout);
        return $id === null || $id === '' ? null : (string) $id;
    }

    /** @inheritDoc */
    public function ack(string $taskId): void
    {
        $this->redis->lrem($this->processingKey, 0, $taskId);
    }

    /** @inheritDoc */
    public function requeue(string $taskId): void
    {
        $this->redis->lrem($this->processingKey, 0, $taskId);
        $this->redis->lpush($this->queueKey, [$taskId]);
    }
}

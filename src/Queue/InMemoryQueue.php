<?php
declare(strict_types=1);

namespace App\Queue;

/** In-memory QueueInterface implementation for tests (no Redis required). */
final class InMemoryQueue implements QueueInterface
{
    /** @var list<string> ready jobs */
    private array $queue = [];
    /** @var list<string> in-flight jobs */
    private array $processing = [];

    /** @inheritDoc */
    public function push(string $taskId): void
    {
        $this->queue[] = $taskId;
    }

    /** @inheritDoc */
    public function reserve(int $timeout): ?string
    {
        $id = array_shift($this->queue);
        if ($id === null) {
            return null;
        }
        $this->processing[] = $id;
        return $id;
    }

    /** @inheritDoc */
    public function ack(string $taskId): void
    {
        $this->processing = array_values(array_filter($this->processing, fn ($t) => $t !== $taskId));
    }

    /** @inheritDoc */
    public function requeue(string $taskId): void
    {
        $this->ack($taskId);
        array_unshift($this->queue, $taskId);
    }

    /** @return list<string> current in-flight jobs (test helper) */
    public function processing(): array
    {
        return $this->processing;
    }
}

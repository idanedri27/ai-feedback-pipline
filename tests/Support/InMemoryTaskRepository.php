<?php
declare(strict_types=1);

namespace App\Tests\Support;

use App\Persistence\TaskRepository;

/** In-memory TaskRepository for controller/worker tests. */
final class InMemoryTaskRepository implements TaskRepository
{
    /** @var array<string,array<string,mixed>> */
    public array $rows = [];

    public function insertPending(string $id, string $idempotencyKey, int $customerId, array $payload): void
    {
        $this->rows[$id] = [
            'id' => $id, 'idempotency_key' => $idempotencyKey, 'customer_id' => $customerId,
            'payload' => $payload, 'status' => 'pending', 'result' => null,
            'raw_output' => null, 'error' => null, 'attempts' => 0, 'processing_started_at' => null,
        ];
    }

    public function find(string $id): ?array
    {
        return $this->rows[$id] ?? null;
    }

    public function claim(string $id): ?int
    {
        $row = $this->rows[$id] ?? null;
        if ($row === null || in_array($row['status'], ['completed', 'failed'], true)) {
            return null;
        }
        $this->rows[$id]['status'] = 'processing';
        return ++$this->rows[$id]['attempts'];
    }

    public function markCompleted(string $id, array $result): bool
    {
        $row = $this->rows[$id] ?? null;
        if ($row === null || in_array($row['status'], ['completed', 'failed'], true)) {
            return false;
        }
        $this->rows[$id]['status'] = 'completed';
        $this->rows[$id]['result'] = $result;
        return true;
    }

    public function markFailed(string $id, string $error, ?string $rawOutput): void
    {
        if (isset($this->rows[$id])) {
            $this->rows[$id]['status'] = 'failed';
            $this->rows[$id]['error'] = $error;
            $this->rows[$id]['raw_output'] = $rawOutput;
        }
    }

    public function findStale(int $olderThanSeconds): array
    {
        return [];
    }
}

<?php
declare(strict_types=1);

namespace App\Persistence;

use App\Persistence\Pdo\PdoConnection;

/**
 * PostgreSQL adapter for TaskRepository. Uses guarded conditional UPDATEs for
 * claim/complete so concurrent workers cannot double-process or double-write.
 */
final class PostgresTaskRepository implements TaskRepository
{
    public function __construct(private readonly PdoConnection $connection)
    {
    }

    /** @inheritDoc */
    public function insertPending(string $id, string $idempotencyKey, int $customerId, array $payload): void
    {
        $sql = 'INSERT INTO tasks (id, idempotency_key, customer_id, payload, status)
                VALUES (:id, :key, :cid, :payload, \'pending\')';
        $stmt = $this->connection->pdo()->prepare($sql);
        $stmt->execute([
            ':id' => $id,
            ':key' => $idempotencyKey,
            ':cid' => $customerId,
            ':payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** @inheritDoc */
    public function find(string $id): ?array
    {
        $stmt = $this->connection->pdo()->prepare('SELECT * FROM tasks WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @inheritDoc */
    public function claim(string $id): ?int
    {
        $sql = 'UPDATE tasks
                   SET status = \'processing\', attempts = attempts + 1,
                       processing_started_at = now(), updated_at = now()
                 WHERE id = :id AND status IN (\'pending\', \'processing\')
             RETURNING attempts';
        $stmt = $this->connection->pdo()->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : (int) $row['attempts'];
    }

    /** @inheritDoc */
    public function markCompleted(string $id, array $result): bool
    {
        $sql = 'UPDATE tasks
                   SET status = \'completed\', result = :result, updated_at = now()
                 WHERE id = :id AND status IN (\'pending\', \'processing\')';
        $stmt = $this->connection->pdo()->prepare($sql);
        $stmt->execute([':id' => $id, ':result' => json_encode($result, JSON_UNESCAPED_UNICODE)]);
        return $stmt->rowCount() === 1;
    }

    /** @inheritDoc */
    public function markFailed(string $id, string $error, ?string $rawOutput): void
    {
        $sql = 'UPDATE tasks
                   SET status = \'failed\', error = :error, raw_output = :raw, updated_at = now()
                 WHERE id = :id';
        $stmt = $this->connection->pdo()->prepare($sql);
        $stmt->execute([':id' => $id, ':error' => $error, ':raw' => $rawOutput]);
    }

    /** @inheritDoc */
    public function findStale(int $olderThanSeconds): array
    {
        $sql = 'SELECT id FROM tasks
                 WHERE status = \'processing\'
                   AND processing_started_at < now() - (:secs * interval \'1 second\')';
        $stmt = $this->connection->pdo()->prepare($sql);
        $stmt->execute([':secs' => $olderThanSeconds]);
        return array_map(static fn (array $r): string => (string) $r['id'], $stmt->fetchAll());
    }
}

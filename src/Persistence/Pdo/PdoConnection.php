<?php
declare(strict_types=1);

namespace App\Persistence\Pdo;

/**
 * Lazily-created PDO wrapper that survives a long-running daemon: it pings the
 * connection and transparently reconnects if Postgres dropped an idle session
 * (the classic "server has gone away" in long-lived workers).
 */
final class PdoConnection
{
    private ?\PDO $pdo = null;

    public function __construct(private readonly string $dsn, private readonly string $user, private readonly string $password)
    {
    }

    /** Return a live PDO, reconnecting if the previous handle is dead. */
    public function pdo(): \PDO
    {
        if ($this->pdo === null || !$this->ping()) {
            $this->pdo = new \PDO($this->dsn, $this->user, $this->password, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
        }
        return $this->pdo;
    }

    /** True if the current handle answers a trivial query. */
    private function ping(): bool
    {
        try {
            $this->pdo?->query('SELECT 1');
            return $this->pdo !== null;
        } catch (\PDOException) {
            return false;
        }
    }
}

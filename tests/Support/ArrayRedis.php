<?php
declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Minimal in-memory stand-in implementing only the Redis commands the
 * IdempotencyStore uses: `set` (with NX/EX options) and `get`.
 */
final class ArrayRedis
{
    /** @var array<string,string> */
    private array $store = [];

    /**
     * Mimic predis set() with optional NX and EX flags.
     * @param array<int,mixed> $args e.g. 'NX', 'EX', 60
     * @return string|null 'OK' when set, null when NX failed
     */
    public function set(string $key, string $value, ...$args): ?string
    {
        $nx = in_array('NX', $args, true);
        if ($nx && isset($this->store[$key])) {
            return null;
        }
        $this->store[$key] = $value;
        return 'OK';
    }

    /** Mimic predis get(). */
    public function get(string $key): ?string
    {
        return $this->store[$key] ?? null;
    }
}

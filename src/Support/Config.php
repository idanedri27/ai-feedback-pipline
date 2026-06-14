<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Typed access to configuration values sourced from environment variables.
 * Wraps an associative array (defaults to $_ENV) so it is trivially testable.
 */
final class Config
{
    /** @param array<string,string> $source key/value config pairs */
    public function __construct(private readonly array $source)
    {
    }

    /** Build a Config from the live process environment ($_ENV + getenv fallback). */
    public static function fromEnv(): self
    {
        return new self($_ENV + getenv());
    }

    /** Return a string config value, or $default when the key is absent. */
    public function string(string $key, string $default = ''): string
    {
        return isset($this->source[$key]) ? (string) $this->source[$key] : $default;
    }

    /** Return an integer config value, or $default when the key is absent. */
    public function int(string $key, int $default = 0): int
    {
        return isset($this->source[$key]) ? (int) $this->source[$key] : $default;
    }
}

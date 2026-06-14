<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Minimal hand-rolled dependency-injection container.
 * Each id maps to a factory closure; resolved instances are memoised (singletons).
 */
final class Container
{
    /** @var array<string,callable(self):mixed> registered factories */
    private array $factories = [];

    /** @var array<string,mixed> memoised instances */
    private array $instances = [];

    /**
     * Register a factory for an id.
     * @param callable(self):mixed $factory builds the service, receiving the container
     */
    public function set(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
    }

    /**
     * Resolve an id to its (memoised) instance.
     * @throws \RuntimeException when the id was never registered
     */
    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }
        if (!isset($this->factories[$id])) {
            throw new \RuntimeException("No factory registered for '{$id}'");
        }
        return $this->instances[$id] = ($this->factories[$id])($this);
    }
}

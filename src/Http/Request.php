<?php
declare(strict_types=1);

namespace App\Http;

/**
 * Immutable HTTP request value object. Header lookups are case-insensitive.
 */
final class Request
{
    /** @var array<string,string> lower-cased header name => value */
    private array $headers;

    /**
     * @param array<string,string> $headers raw headers (any case)
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        array $headers,
        public readonly string $rawBody,
    ) {
        $lower = [];
        foreach ($headers as $name => $value) {
            $lower[strtolower($name)] = $value;
        }
        $this->headers = $lower;
    }

    /** Build a Request from PHP superglobals (used by the front controller). */
    public static function fromGlobals(): self
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $path,
            is_array($headers) ? $headers : [],
            file_get_contents('php://input') ?: ''
        );
    }

    /** Case-insensitive header accessor; returns null when absent. */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Decode the JSON body to an associative array, or null when invalid/empty.
     * @return array<string,mixed>|null
     */
    public function json(): ?array
    {
        if ($this->rawBody === '') {
            return null;
        }
        $decoded = json_decode($this->rawBody, true);
        return is_array($decoded) ? $decoded : null;
    }

    /** Byte length of the raw body (used for size-limit checks). */
    public function bodySize(): int
    {
        return strlen($this->rawBody);
    }
}

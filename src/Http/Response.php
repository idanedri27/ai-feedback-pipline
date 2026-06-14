<?php
declare(strict_types=1);

namespace App\Http;

/**
 * Immutable HTTP response value object plus a `send()` that emits to the SAPI.
 */
final class Response
{
    /**
     * @param array<string,string> $headers response headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly array $headers = [],
    ) {
    }

    /**
     * Build a JSON response.
     * @param mixed $data payload to encode
     * @param array<string,string> $headers extra headers
     */
    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            // Unencodable data (e.g. invalid UTF-8): never crash on send — return a clean 500.
            return new self(500, '{"error":"encoding_failed"}', ['Content-Type' => 'application/json']);
        }
        return new self($status, $body, ['Content-Type' => 'application/json'] + $headers);
    }

    /** Emit status line, headers and body to the active SAPI. */
    public function send(): void
    {
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        // Assert status AFTER headers: emitting a `Location:` header makes PHP
        // reset the status to 302, so a 202 + Location would otherwise leak as 302.
        http_response_code($this->status);
        echo $this->body;
    }
}

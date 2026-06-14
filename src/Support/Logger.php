<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Minimal structured logger that writes one JSON object per line to stderr.
 * Keeps logs container-friendly (captured by `docker logs`) without extra deps.
 */
final class Logger
{
    /**
     * Write a log line.
     * @param array<string,mixed> $context extra structured fields
     */
    public function log(string $level, string $message, array $context = []): void
    {
        $line = json_encode(
            ['level' => $level, 'msg' => $message] + $context,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        fwrite(STDERR, $line . PHP_EOL);
    }

    /** Convenience: info-level log. */
    public function info(string $message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    /** Convenience: error-level log. */
    public function error(string $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }
}

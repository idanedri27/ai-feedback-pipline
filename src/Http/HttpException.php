<?php
declare(strict_types=1);

namespace App\Http;

/**
 * Exception carrying an HTTP status code. The Kernel converts it into a clean
 * JSON error response, so controllers can `throw` to short-circuit a request.
 */
final class HttpException extends \RuntimeException
{
    /** @param int $status HTTP status code to return to the client */
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}

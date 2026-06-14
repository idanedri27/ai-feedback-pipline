<?php
declare(strict_types=1);

namespace App\Ai;

/** Raised when the LLM output is missing, malformed, or fails schema validation. */
final class AiException extends \RuntimeException
{
    /**
     * @param string $message human-readable failure reason
     * @param string|null $rawOutput the raw model output that failed, when available —
     *                                persisted to the task's raw_output column for debugging
     */
    public function __construct(string $message, public readonly ?string $rawOutput = null)
    {
        parent::__construct($message);
    }
}

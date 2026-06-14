<?php
declare(strict_types=1);

namespace App\Ai;

/** Raised when the LLM output is missing, malformed, or fails schema validation. */
final class AiException extends \RuntimeException
{
}

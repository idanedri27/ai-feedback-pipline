<?php
declare(strict_types=1);

namespace App\Ai;

/**
 * Port for an AI backend that turns raw feedback into a validated result array
 * matching Schema. Implementations own transport + retries.
 */
interface AiClient
{
    /**
     * Analyse feedback and return a schema-valid result.
     * @return array{sentiment:string,category:string,urgency_score:int,summary:string}
     * @throws AiException when no valid result can be produced
     */
    public function analyze(string $feedbackText): array;
}

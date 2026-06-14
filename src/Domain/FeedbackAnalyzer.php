<?php
declare(strict_types=1);

namespace App\Domain;

use App\Ai\AiClient;
use App\Ai\Schema;

/**
 * Domain service: turns raw feedback text into a validated insight array.
 * Delegates the model call to an AiClient and re-validates the result against
 * the Schema as a final guard before it is persisted.
 */
final class FeedbackAnalyzer
{
    public function __construct(
        private readonly AiClient $ai,
        private readonly Schema $schema,
    ) {
    }

    /**
     * @return array{sentiment:string,category:string,urgency_score:int,summary:string}
     * @throws \App\Ai\AiException when no valid result can be produced
     */
    public function analyze(string $feedbackText): array
    {
        $result = $this->ai->analyze($feedbackText);
        $this->schema->validate($result);
        return $result;
    }
}

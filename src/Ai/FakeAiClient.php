<?php
declare(strict_types=1);

namespace App\Ai;

/**
 * Test double for AiClient. Returns a canned valid result, or throws a
 * preconfigured exception to simulate persistent LLM failure.
 */
final class FakeAiClient implements AiClient
{
    /**
     * @param array<string,mixed>|null $result canned result (null to throw)
     */
    public function __construct(
        private readonly ?array $result = [
            'sentiment' => 'neutral',
            'category' => 'feature_request',
            'urgency_score' => 2,
            'summary' => 'Canned summary.',
        ],
    ) {
    }

    /** @inheritDoc */
    public function analyze(string $feedbackText): array
    {
        if ($this->result === null) {
            throw new AiException('fake failure');
        }
        /** @var array{sentiment:string,category:string,urgency_score:int,summary:string} */
        return $this->result;
    }
}

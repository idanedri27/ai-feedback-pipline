<?php
declare(strict_types=1);

namespace App\Ai;

use App\Support\Logger;

/**
 * AiClient adapter for a self-hosted Ollama server. Uses the /api/generate
 * endpoint with structured output (`format` = JSON Schema), temperature 0, and
 * keep_alive to keep the model warm. Retries on transport or validation errors.
 */
final class OllamaClient implements AiClient
{
    public function __construct(
        private readonly string $host,
        private readonly string $model,
        private readonly int $timeout,
        private readonly int $maxRetries,
        private readonly Schema $schema,
        private readonly PromptBuilder $prompts,
        private readonly Logger $logger,
    ) {
    }

    /** @inheritDoc */
    public function analyze(string $feedbackText): array
    {
        $prompt = $this->prompts->build($feedbackText);
        $lastError = 'unknown';
        $lastRaw = null;

        for ($attempt = 0; $attempt <= $this->maxRetries; $attempt++) {
            try {
                $raw = $this->call($prompt);
                $lastRaw = $raw;
                $decoded = json_decode($raw, true);
                if (!is_array($decoded)) {
                    throw new AiException('Model did not return JSON: ' . substr($raw, 0, 200));
                }
                $this->schema->validate($decoded);
                /** @var array{sentiment:string,category:string,urgency_score:int,summary:string} */
                return $decoded;
            } catch (AiException $e) {
                $lastError = $e->getMessage();
                $this->logger->error('ollama_attempt_failed', ['attempt' => $attempt, 'error' => $lastError]);
            }
        }
        throw new AiException("LLM failed after retries: {$lastError}", $lastRaw);
    }

    /**
     * Perform one HTTP call to Ollama and return the raw `response` string.
     * @throws AiException on transport failure or non-200 status
     */
    private function call(string $prompt): string
    {
        $payload = json_encode([
            'model' => $this->model,
            'prompt' => $prompt,
            'stream' => false,
            'format' => $this->schema->jsonSchema(),
            'keep_alive' => '10m',
            'options' => ['temperature' => 0],
        ], JSON_UNESCAPED_SLASHES);

        $ch = curl_init($this->host . '/api/generate');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
        ]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new AiException("Ollama transport error: {$err}");
        }
        if ($status !== 200) {
            throw new AiException("Ollama HTTP {$status}: " . substr((string) $body, 0, 200));
        }
        $envelope = json_decode((string) $body, true);
        if (!is_array($envelope) || !isset($envelope['response'])) {
            throw new AiException('Unexpected Ollama envelope');
        }
        return (string) $envelope['response'];
    }
}

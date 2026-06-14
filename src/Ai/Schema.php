<?php
declare(strict_types=1);

namespace App\Ai;

/**
 * Canonical AI result schema. Provides the JSON Schema document sent to Ollama's
 * `format` parameter AND server-side validation (defense in depth — never trust
 * the model's output even when constrained).
 */
final class Schema
{
    private const SENTIMENTS = ['positive', 'negative', 'neutral'];
    private const CATEGORIES = ['bug', 'billing', 'feature_request', 'ui_ux'];

    /**
     * JSON Schema document for Ollama structured output.
     * @return array<string,mixed>
     */
    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'sentiment' => ['type' => 'string', 'enum' => self::SENTIMENTS],
                'category' => ['type' => 'string', 'enum' => self::CATEGORIES],
                'urgency_score' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                'summary' => ['type' => 'string'],
            ],
            'required' => ['sentiment', 'category', 'urgency_score', 'summary'],
        ];
    }

    /**
     * Validate a decoded result against the schema.
     * @param array<string,mixed> $data
     * @throws AiException on any violation
     */
    public function validate(array $data): void
    {
        foreach (['sentiment', 'category', 'urgency_score', 'summary'] as $field) {
            if (!array_key_exists($field, $data)) {
                throw new AiException("Missing field: {$field}");
            }
        }
        if (!in_array($data['sentiment'], self::SENTIMENTS, true)) {
            throw new AiException('Invalid sentiment');
        }
        if (!in_array($data['category'], self::CATEGORIES, true)) {
            throw new AiException('Invalid category');
        }
        if (!is_int($data['urgency_score']) || $data['urgency_score'] < 1 || $data['urgency_score'] > 5) {
            throw new AiException('urgency_score out of range');
        }
        if (!is_string($data['summary']) || $data['summary'] === '') {
            throw new AiException('summary must be a non-empty string');
        }
    }
}

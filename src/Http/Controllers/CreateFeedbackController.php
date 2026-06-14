<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Idempotency\IdempotencyStore;
use App\Queue\QueueInterface;
use App\Persistence\TaskRepository;
use App\Support\Config;

/**
 * Accepts feedback: validates input, enforces idempotency, persists a pending
 * task, enqueues it (after the row is durable), and returns 202. Never waits on
 * the LLM — that happens asynchronously in the worker.
 */
final class CreateFeedbackController
{
    public function __construct(
        private readonly TaskRepository $tasks,
        private readonly QueueInterface $queue,
        private readonly IdempotencyStore $idempotency,
        private readonly Config $config,
    ) {
    }

    /**
     * Handle POST /api/v1/feedback.
     * @param array<string,string> $params unused route params
     */
    public function handle(Request $request, array $params): Response
    {
        $key = $request->header('Idempotency-Key');
        if ($key === null || $key === '') {
            return Response::json(['error' => 'Missing Idempotency-Key header'], 400);
        }
        if ($request->bodySize() > $this->config->int('MAX_FEEDBACK_BYTES', 10000)) {
            return Response::json(['error' => 'Payload too large'], 413);
        }
        $body = $request->json();
        if ($body === null) {
            return Response::json(['error' => 'Invalid JSON body'], 400);
        }
        $customerId = $body['customer_id'] ?? null;
        $feedback = $body['feedback_text'] ?? null;
        if (!is_int($customerId) || !is_string($feedback) || trim($feedback) === '') {
            return Response::json(['error' => 'customer_id (int) and feedback_text (non-empty string) are required'], 400);
        }

        $payload = ['customer_id' => $customerId, 'feedback_text' => $feedback];
        $hash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '');

        $begin = $this->idempotency->begin($key, $hash);
        switch ($begin->state) {
            case 'replay':
                return $this->accepted((string) $begin->taskId);
            case 'in_flight':
                return Response::json(['error' => 'request in-flight, retry'], 409, ['Retry-After' => '1']);
            case 'conflict':
                return Response::json(['error' => 'Idempotency-Key reused with a different payload'], 409);
        }

        // state === 'new': create the row, THEN enqueue (durable before queued).
        $taskId = $this->uuid();
        $this->tasks->insertPending($taskId, $key, $customerId, $payload);
        $this->idempotency->commit($key, $hash, $taskId);
        $this->queue->push($taskId);

        return $this->accepted($taskId);
    }

    /** Build the standard 202 response for a task id. */
    private function accepted(string $taskId): Response
    {
        return Response::json(
            ['task_id' => $taskId, 'status' => 'pending'],
            202,
            ['Location' => '/api/v1/feedback/' . $taskId]
        );
    }

    /** Generate an RFC-4122 v4 UUID without external dependencies. */
    private function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}

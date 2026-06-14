<?php
declare(strict_types=1);

namespace App\Worker;

use App\Ai\AiException;
use App\Domain\FeedbackAnalyzer;
use App\Queue\QueueInterface;
use App\Persistence\TaskRepository;
use App\Support\Logger;

/**
 * Background processor. `processOne` runs the full handling of a single task id
 * (claim → analyze → complete → ack), enforcing idempotent completion and poison
 * limits. The runtime loop + signals live in bin/worker.php; this class is pure
 * logic so it is unit-testable without Redis/Postgres/Ollama.
 */
final class Worker
{
    public function __construct(
        private readonly QueueInterface $queue,
        private readonly TaskRepository $tasks,
        private readonly FeedbackAnalyzer $analyzer,
        private readonly Logger $logger,
        private readonly int $maxAttempts,
    ) {
    }

    /**
     * Process exactly one task id end-to-end. Always ACKs on terminal outcomes
     * (completed/failed/already-done); requeues only when the failure is transient
     * and attempts remain.
     */
    public function processOne(string $taskId): void
    {
        $attempts = $this->tasks->claim($taskId);
        if ($attempts === null) {
            // Already terminal (e.g. completed by another worker) — just ack.
            $this->queue->ack($taskId);
            return;
        }

        if ($attempts > $this->maxAttempts) {
            $this->tasks->markFailed($taskId, 'max attempts exceeded (poison)', null);
            $this->queue->ack($taskId);
            $this->logger->error('task_poisoned', ['task_id' => $taskId, 'attempts' => $attempts]);
            return;
        }

        $task = $this->tasks->find($taskId);
        $payload = $this->payloadOf($task);
        $feedback = (string) ($payload['feedback_text'] ?? '');

        try {
            $result = $this->analyzer->analyze($feedback);
            $this->tasks->markCompleted($taskId, $result);
            $this->queue->ack($taskId);
            $this->logger->info('task_completed', ['task_id' => $taskId]);
        } catch (AiException $e) {
            if ($attempts >= $this->maxAttempts) {
                $this->tasks->markFailed($taskId, $e->getMessage(), $e->rawOutput);
                $this->queue->ack($taskId);
                $this->logger->error('task_failed_terminal', ['task_id' => $taskId, 'error' => $e->getMessage()]);
            } else {
                $this->queue->requeue($taskId);
                $this->logger->error('task_retry', ['task_id' => $taskId, 'attempts' => $attempts]);
            }
        }
    }

    /**
     * Reaper tick: return jobs stuck in `processing` past the visibility timeout
     * to the ready queue so a crashed worker's job is retried.
     */
    public function reap(int $visibilityTimeout): void
    {
        foreach ($this->tasks->findStale($visibilityTimeout) as $id) {
            $this->queue->requeue($id);
            $this->logger->info('task_reaped', ['task_id' => $id]);
        }
    }

    /**
     * Normalise a task row's payload to an array (it may be a JSON string from PG).
     * @param array<string,mixed>|null $task
     * @return array<string,mixed>
     */
    private function payloadOf(?array $task): array
    {
        if ($task === null) {
            return [];
        }
        $payload = $task['payload'] ?? [];
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }
        return is_array($payload) ? $payload : [];
    }
}

<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Ai\FakeAiClient;
use App\Ai\Schema;
use App\Domain\FeedbackAnalyzer;
use App\Queue\InMemoryQueue;
use App\Support\Logger;
use App\Tests\Support\InMemoryTaskRepository;
use App\Worker\Worker;
use PHPUnit\Framework\TestCase;

/**
 * Queue reliability: a job picked up but never acked (simulating a crash) remains
 * recoverable, and a subsequent processing run drives it to completion.
 */
final class QueueReliabilityTest extends TestCase
{
    public function test_unacked_job_can_be_requeued_and_completed(): void
    {
        $repo = new InMemoryTaskRepository();
        $queue = new InMemoryQueue();
        $repo->insertPending('t1', 'k', 7, ['customer_id' => 7, 'feedback_text' => 'crash on cart']);
        $queue->push('t1');

        // Simulate a crash: reserve (moves to processing) but never ack/process.
        self::assertSame('t1', $queue->reserve(0));
        self::assertSame(['t1'], $queue->processing());

        // Reaper requeues it (in real code, gated by visibility timeout via findStale).
        $queue->requeue('t1');
        self::assertSame([], $queue->processing());

        // A healthy worker now reserves and processes it to completion.
        $taskId = $queue->reserve(0);
        self::assertNotNull($taskId);
        $worker = new Worker($queue, $repo, new FeedbackAnalyzer(new FakeAiClient(), new Schema()), new Logger(), 3);
        $worker->processOne($taskId);

        self::assertSame('completed', $repo->rows['t1']['status']);
        self::assertSame([], $queue->processing());
    }
}

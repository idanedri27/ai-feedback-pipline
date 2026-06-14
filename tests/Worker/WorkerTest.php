<?php
declare(strict_types=1);

namespace App\Tests\Worker;

use App\Ai\FakeAiClient;
use App\Ai\Schema;
use App\Domain\FeedbackAnalyzer;
use App\Queue\InMemoryQueue;
use App\Support\Logger;
use App\Tests\Support\InMemoryTaskRepository;
use App\Worker\Worker;
use PHPUnit\Framework\TestCase;

final class WorkerTest extends TestCase
{
    private function worker(InMemoryTaskRepository $repo, InMemoryQueue $queue, FeedbackAnalyzer $analyzer): Worker
    {
        return new Worker($queue, $repo, $analyzer, new Logger(), maxAttempts: 3);
    }

    public function test_processes_one_job_to_completed_and_acks(): void
    {
        $repo = new InMemoryTaskRepository();
        $queue = new InMemoryQueue();
        $repo->insertPending('t1', 'k', 7, ['customer_id' => 7, 'feedback_text' => 'crash']);
        $queue->push('t1');

        $this->worker($repo, $queue, new FeedbackAnalyzer(new FakeAiClient(), new Schema()))
            ->processOne('t1');

        self::assertSame('completed', $repo->rows['t1']['status']);
        self::assertSame([], $queue->processing(), 'acked');
    }

    public function test_persistent_ai_failure_marks_failed_after_max_attempts(): void
    {
        $repo = new InMemoryTaskRepository();
        $queue = new InMemoryQueue();
        $repo->insertPending('t1', 'k', 7, ['customer_id' => 7, 'feedback_text' => 'x']);
        $repo->rows['t1']['attempts'] = 3; // already at the limit
        $queue->push('t1');

        $this->worker($repo, $queue, new FeedbackAnalyzer(new FakeAiClient(null), new Schema()))
            ->processOne('t1');

        self::assertSame('failed', $repo->rows['t1']['status']);
        self::assertSame([], $queue->processing(), 'poison acked, not requeued');
    }

    public function test_already_completed_job_is_acked_and_skipped(): void
    {
        $repo = new InMemoryTaskRepository();
        $queue = new InMemoryQueue();
        $repo->insertPending('t1', 'k', 7, ['customer_id' => 7, 'feedback_text' => 'x']);
        $repo->rows['t1']['status'] = 'completed';
        $queue->push('t1');

        $this->worker($repo, $queue, new FeedbackAnalyzer(new FakeAiClient(), new Schema()))
            ->processOne('t1');

        self::assertSame([], $queue->processing(), 'acked without reprocessing');
    }
}

<?php
declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\Controllers\CreateFeedbackController;
use App\Http\Request;
use App\Idempotency\IdempotencyStore;
use App\Queue\InMemoryQueue;
use App\Support\Config;
use App\Tests\Support\ArrayRedis;
use App\Tests\Support\InMemoryTaskRepository;
use PHPUnit\Framework\TestCase;

final class CreateFeedbackControllerTest extends TestCase
{
    private function controller(InMemoryTaskRepository $repo, InMemoryQueue $queue): CreateFeedbackController
    {
        $config = new Config(['MAX_FEEDBACK_BYTES' => '10000', 'IDEMPOTENCY_TTL' => '60']);
        $idem = new IdempotencyStore(new ArrayRedis(), 60);
        return new CreateFeedbackController($repo, $queue, $idem, $config);
    }

    private function req(string $key, string $body): Request
    {
        return new Request('POST', '/api/v1/feedback',
            ['Idempotency-Key' => $key, 'Content-Type' => 'application/json'], $body);
    }

    public function test_valid_request_returns_202_and_enqueues(): void
    {
        $repo = new InMemoryTaskRepository();
        $queue = new InMemoryQueue();
        $res = $this->controller($repo, $queue)
            ->handle($this->req('k1', '{"customer_id":7,"feedback_text":"crash"}'), []);
        self::assertSame(202, $res->status);
        self::assertCount(1, $repo->rows);
        self::assertSame('k1', array_values($repo->rows)[0]['idempotency_key']);
    }

    public function test_missing_idempotency_key_is_400(): void
    {
        $res = $this->controller(new InMemoryTaskRepository(), new InMemoryQueue())
            ->handle(new Request('POST', '/x', ['Content-Type' => 'application/json'], '{"customer_id":7,"feedback_text":"x"}'), []);
        self::assertSame(400, $res->status);
    }

    public function test_duplicate_same_payload_replays_same_task(): void
    {
        $repo = new InMemoryTaskRepository();
        $queue = new InMemoryQueue();
        $c = $this->controller($repo, $queue);
        $body = '{"customer_id":7,"feedback_text":"crash"}';
        $first = $c->handle($this->req('k9', $body), []);
        $second = $c->handle($this->req('k9', $body), []);
        self::assertSame($first->body, $second->body);
        self::assertCount(1, $repo->rows, 'no duplicate task created');
    }

    public function test_oversized_payload_is_413(): void
    {
        $big = '{"customer_id":7,"feedback_text":"' . str_repeat('a', 11000) . '"}';
        $res = $this->controller(new InMemoryTaskRepository(), new InMemoryQueue())
            ->handle($this->req('k2', $big), []);
        self::assertSame(413, $res->status);
    }
}

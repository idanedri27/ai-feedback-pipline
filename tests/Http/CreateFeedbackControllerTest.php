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

    public function test_new_request_sets_location_header_and_body(): void
    {
        $repo = new InMemoryTaskRepository();
        $queue = new InMemoryQueue();
        $res = $this->controller($repo, $queue)
            ->handle($this->req('kL', '{"customer_id":42,"feedback_text":"hello"}'), []);

        self::assertSame(202, $res->status);

        $body = json_decode($res->body, true);
        self::assertIsArray($body);
        self::assertNotEmpty($body['task_id']);
        self::assertSame('pending', $body['status']);

        $expectedLocation = '/api/v1/feedback/' . $body['task_id'];
        self::assertSame($expectedLocation, $res->headers['Location']);
    }

    public function test_conflict_same_key_different_payload_returns_409(): void
    {
        $repo = new InMemoryTaskRepository();
        $queue = new InMemoryQueue();
        $c = $this->controller($repo, $queue);

        $c->handle($this->req('kX', '{"customer_id":1,"feedback_text":"first"}'), []);
        $second = $c->handle($this->req('kX', '{"customer_id":1,"feedback_text":"DIFFERENT"}'), []);

        self::assertSame(409, $second->status);
    }

    public function test_in_flight_returns_409_with_retry_after(): void
    {
        $redis = new ArrayRedis();
        $idem = new IdempotencyStore($redis, 60);

        // Simulate the reserved-but-not-committed window by calling begin() directly.
        $customerId = 99;
        $feedbackText = 'in-flight test';
        $payload = ['customer_id' => $customerId, 'feedback_text' => $feedbackText];
        $hash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '');
        $idem->begin('kF', $hash);

        // Build a controller that shares the same IdempotencyStore (already has 'kF' reserved).
        $config = new Config(['MAX_FEEDBACK_BYTES' => '10000', 'IDEMPOTENCY_TTL' => '60']);
        $controller = new CreateFeedbackController(
            new InMemoryTaskRepository(),
            new InMemoryQueue(),
            $idem,
            $config,
        );

        $body = json_encode(['customer_id' => $customerId, 'feedback_text' => $feedbackText]);
        $res = $controller->handle($this->req('kF', $body), []);

        self::assertSame(409, $res->status);
        self::assertArrayHasKey('Retry-After', $res->headers);
    }
}

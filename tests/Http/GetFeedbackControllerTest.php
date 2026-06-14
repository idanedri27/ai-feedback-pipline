<?php
declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\Controllers\GetFeedbackController;
use App\Http\Request;
use App\Tests\Support\InMemoryTaskRepository;
use PHPUnit\Framework\TestCase;

final class GetFeedbackControllerTest extends TestCase
{
    private function controller(InMemoryTaskRepository $repo): GetFeedbackController
    {
        return new GetFeedbackController($repo);
    }

    private function getReq(string $taskId): Request
    {
        return new Request('GET', '/api/v1/feedback/' . $taskId, [], '');
    }

    public function test_unknown_task_returns_404(): void
    {
        $repo = new InMemoryTaskRepository();
        $res = $this->controller($repo)->handle($this->getReq('nope'), ['task_id' => 'nope']);

        self::assertSame(404, $res->status);
    }

    public function test_pending_task_returns_status_without_result(): void
    {
        $repo = new InMemoryTaskRepository();
        $customerId = 5;
        $payload = ['customer_id' => $customerId, 'feedback_text' => 'some feedback'];
        $repo->insertPending('task-abc', 'idem-key-1', $customerId, $payload);

        $res = $this->controller($repo)->handle($this->getReq('task-abc'), ['task_id' => 'task-abc']);

        self::assertSame(200, $res->status);

        $body = json_decode($res->body, true);
        self::assertIsArray($body);
        self::assertSame('pending', $body['status']);
        self::assertNull($body['result']);
        self::assertSame($customerId, $body['payload']['customer_id']);
    }

    public function test_completed_task_returns_result(): void
    {
        $repo = new InMemoryTaskRepository();
        $customerId = 12;
        $payload = ['customer_id' => $customerId, 'feedback_text' => 'great service'];
        $repo->insertPending('task-xyz', 'idem-key-2', $customerId, $payload);

        $result = ['sentiment' => 'positive', 'score' => 0.95];
        $repo->claim('task-xyz');
        $repo->markCompleted('task-xyz', $result);

        $res = $this->controller($repo)->handle($this->getReq('task-xyz'), ['task_id' => 'task-xyz']);

        self::assertSame(200, $res->status);

        $body = json_decode($res->body, true);
        self::assertIsArray($body);
        self::assertSame('completed', $body['status']);
        self::assertSame($result, $body['result']);
    }
}

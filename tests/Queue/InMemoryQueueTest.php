<?php
declare(strict_types=1);

namespace App\Tests\Queue;

use App\Queue\InMemoryQueue;
use PHPUnit\Framework\TestCase;

final class InMemoryQueueTest extends TestCase
{
    public function test_reserve_moves_to_processing_and_ack_clears(): void
    {
        $q = new InMemoryQueue();
        $q->push('t1');
        self::assertSame('t1', $q->reserve(0));
        self::assertSame(['t1'], $q->processing());
        $q->ack('t1');
        self::assertSame([], $q->processing());
    }

    public function test_reserve_empty_returns_null(): void
    {
        self::assertNull((new InMemoryQueue())->reserve(0));
    }

    public function test_requeue_moves_back_to_queue(): void
    {
        $q = new InMemoryQueue();
        $q->push('t1');
        $q->reserve(0);
        $q->requeue('t1');
        self::assertSame([], $q->processing());
        self::assertSame('t1', $q->reserve(0));
    }
}

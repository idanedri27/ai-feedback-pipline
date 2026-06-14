<?php
declare(strict_types=1);

namespace App\Tests\Idempotency;

use App\Idempotency\IdempotencyStore;
use App\Tests\Support\ArrayRedis;
use PHPUnit\Framework\TestCase;

final class IdempotencyStoreTest extends TestCase
{
    public function test_first_call_reserves_new(): void
    {
        $store = new IdempotencyStore(new ArrayRedis(), 60);
        $r = $store->begin('k1', 'hashA');
        self::assertSame('new', $r->state);
    }

    public function test_reserved_then_inflight_for_concurrent(): void
    {
        $redis = new ArrayRedis();
        $store = new IdempotencyStore($redis, 60);
        $store->begin('k1', 'hashA');                 // reserved, not committed
        $r = $store->begin('k1', 'hashA');            // second hit in the window
        self::assertSame('in_flight', $r->state);
    }

    public function test_committed_same_hash_is_replay(): void
    {
        $redis = new ArrayRedis();
        $store = new IdempotencyStore($redis, 60);
        $store->begin('k1', 'hashA');
        $store->commit('k1', 'hashA', 'task-1');
        $r = $store->begin('k1', 'hashA');
        self::assertSame('replay', $r->state);
        self::assertSame('task-1', $r->taskId);
    }

    public function test_committed_different_hash_is_conflict(): void
    {
        $redis = new ArrayRedis();
        $store = new IdempotencyStore($redis, 60);
        $store->begin('k1', 'hashA');
        $store->commit('k1', 'hashA', 'task-1');
        $r = $store->begin('k1', 'hashB');
        self::assertSame('conflict', $r->state);
    }
}

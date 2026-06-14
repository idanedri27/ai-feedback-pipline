<?php
declare(strict_types=1);

namespace App\Queue;

/**
 * Reliable-queue port. `reserve` atomically moves a job from the ready queue to
 * an in-flight ("processing") list; `ack` removes it once durably handled;
 * `requeue` returns a stuck job to the ready queue (used by the reaper).
 */
interface QueueInterface
{
    /** Enqueue a task id onto the ready queue. */
    public function push(string $taskId): void;

    /**
     * Block up to $timeout seconds for a job, atomically moving it to processing.
     * @return string|null the task id, or null on timeout
     */
    public function reserve(int $timeout): ?string;

    /** Acknowledge a task: remove it from the processing list. */
    public function ack(string $taskId): void;

    /** Return a task from processing back to the ready queue. */
    public function requeue(string $taskId): void;
}

<?php
declare(strict_types=1);

namespace App\Domain;

/** Lifecycle states of a feedback task. */
enum TaskStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    /** True when no further processing should occur. */
    public function isTerminal(): bool
    {
        return $this === self::Completed || $this === self::Failed;
    }
}

<?php
declare(strict_types=1);

namespace App\Tests\Domain;

use App\Domain\TaskStatus;
use PHPUnit\Framework\TestCase;

final class TaskStatusTest extends TestCase
{
    public function test_values(): void
    {
        self::assertSame('pending', TaskStatus::Pending->value);
        self::assertSame('completed', TaskStatus::Completed->value);
    }

    public function test_is_terminal(): void
    {
        self::assertTrue(TaskStatus::Completed->isTerminal());
        self::assertTrue(TaskStatus::Failed->isTerminal());
        self::assertFalse(TaskStatus::Pending->isTerminal());
    }
}

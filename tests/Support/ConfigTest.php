<?php
declare(strict_types=1);

namespace App\Tests\Support;

use App\Support\Config;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function test_returns_value_from_array_source(): void
    {
        $config = new Config(['DB_HOST' => 'pg']);
        self::assertSame('pg', $config->string('DB_HOST'));
    }

    public function test_returns_default_when_missing(): void
    {
        $config = new Config([]);
        self::assertSame('def', $config->string('NOPE', 'def'));
        self::assertSame(7, $config->int('NOPE_INT', 7));
    }

    public function test_casts_int(): void
    {
        $config = new Config(['PORT' => '5432']);
        self::assertSame(5432, $config->int('PORT'));
    }
}

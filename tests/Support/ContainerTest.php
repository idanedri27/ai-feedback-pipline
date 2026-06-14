<?php
declare(strict_types=1);

namespace App\Tests\Support;

use App\Support\Container;
use PHPUnit\Framework\TestCase;

final class ContainerTest extends TestCase
{
    public function test_resolves_singleton_once(): void
    {
        $c = new Container();
        $c->set('svc', fn () => new \stdClass());
        $a = $c->get('svc');
        $b = $c->get('svc');
        self::assertSame($a, $b, 'same instance returned');
    }

    public function test_factory_receives_container(): void
    {
        $c = new Container();
        $c->set('dep', fn () => 'X');
        $c->set('svc', fn (Container $c) => $c->get('dep') . 'Y');
        self::assertSame('XY', $c->get('svc'));
    }

    public function test_unknown_id_throws(): void
    {
        $this->expectException(\RuntimeException::class);
        (new Container())->get('missing');
    }
}

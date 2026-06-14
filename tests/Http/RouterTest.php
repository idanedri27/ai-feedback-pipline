<?php
declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function test_matches_static_route(): void
    {
        $router = new Router();
        $router->add('POST', '/api/v1/feedback', fn () => Response::json(['hit' => 1], 202));
        $res = $router->dispatch(new Request('POST', '/api/v1/feedback', [], ''));
        self::assertSame(202, $res->status);
    }

    public function test_extracts_path_param(): void
    {
        $router = new Router();
        $router->add('GET', '/api/v1/feedback/{id}', fn (Request $r, array $p) => Response::json(['id' => $p['id']]));
        $res = $router->dispatch(new Request('GET', '/api/v1/feedback/abc-123', [], ''));
        self::assertSame('{"id":"abc-123"}', $res->body);
    }

    public function test_unknown_route_is_404(): void
    {
        $router = new Router();
        $res = $router->dispatch(new Request('GET', '/nope', [], ''));
        self::assertSame(404, $res->status);
    }
}

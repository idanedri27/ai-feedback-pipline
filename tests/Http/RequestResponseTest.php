<?php
declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\Request;
use App\Http\Response;
use PHPUnit\Framework\TestCase;

final class RequestResponseTest extends TestCase
{
    public function test_parses_json_body_and_header(): void
    {
        $req = new Request(
            method: 'POST',
            path: '/api/v1/feedback',
            headers: ['idempotency-key' => 'abc', 'content-type' => 'application/json'],
            rawBody: '{"customer_id":1,"feedback_text":"hi"}'
        );
        self::assertSame('POST', $req->method);
        self::assertSame('abc', $req->header('Idempotency-Key'));
        self::assertSame(1, $req->json()['customer_id']);
    }

    public function test_invalid_json_returns_null(): void
    {
        $req = new Request('POST', '/x', ['content-type' => 'application/json'], '{bad');
        self::assertNull($req->json());
    }

    public function test_response_serialises_json(): void
    {
        $res = Response::json(['ok' => true], 202, ['Location' => '/x']);
        self::assertSame(202, $res->status);
        self::assertSame('/x', $res->headers['Location']);
        self::assertSame('{"ok":true}', $res->body);
    }
}

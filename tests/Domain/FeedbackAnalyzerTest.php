<?php
declare(strict_types=1);

namespace App\Tests\Domain;

use App\Ai\AiException;
use App\Ai\FakeAiClient;
use App\Ai\Schema;
use App\Domain\FeedbackAnalyzer;
use PHPUnit\Framework\TestCase;

final class FeedbackAnalyzerTest extends TestCase
{
    public function test_returns_validated_result(): void
    {
        $analyzer = new FeedbackAnalyzer(new FakeAiClient(), new Schema());
        $result = $analyzer->analyze('app keeps crashing');
        self::assertSame('feature_request', $result['category']);
    }

    public function test_propagates_failure(): void
    {
        $this->expectException(AiException::class);
        $analyzer = new FeedbackAnalyzer(new FakeAiClient(null), new Schema());
        $analyzer->analyze('x');
    }

    public function test_rejects_invalid_client_output(): void
    {
        $this->expectException(AiException::class);
        $bad = new FakeAiClient(['sentiment' => 'nope', 'category' => 'bug', 'urgency_score' => 1, 'summary' => 's']);
        (new FeedbackAnalyzer($bad, new Schema()))->analyze('x');
    }
}

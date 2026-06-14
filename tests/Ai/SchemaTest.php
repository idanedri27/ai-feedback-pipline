<?php
declare(strict_types=1);

namespace App\Tests\Ai;

use App\Ai\AiException;
use App\Ai\Schema;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase
{
    private function valid(): array
    {
        return [
            'sentiment' => 'negative',
            'category' => 'bug',
            'urgency_score' => 4,
            'summary' => 'App crashes on cart screen.',
        ];
    }

    public function test_accepts_valid_payload(): void
    {
        (new Schema())->validate($this->valid());
        $this->expectNotToPerformAssertions();
    }

    public function test_rejects_bad_enum(): void
    {
        $this->expectException(AiException::class);
        $bad = $this->valid();
        $bad['sentiment'] = 'angry';
        (new Schema())->validate($bad);
    }

    public function test_rejects_out_of_range_urgency(): void
    {
        $this->expectException(AiException::class);
        $bad = $this->valid();
        $bad['urgency_score'] = 9;
        (new Schema())->validate($bad);
    }

    public function test_rejects_missing_field(): void
    {
        $this->expectException(AiException::class);
        $bad = $this->valid();
        unset($bad['summary']);
        (new Schema())->validate($bad);
    }
}

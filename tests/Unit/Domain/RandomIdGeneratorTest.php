<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\RandomIdGenerator;
use PHPUnit\Framework\TestCase;

final class RandomIdGeneratorTest extends TestCase
{
    public function testGeneratedIdShape(): void
    {
        $id = (new RandomIdGenerator())->newFileId();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $id);
    }

    public function testOneThousandIdsAreUnique(): void
    {
        $generator = new RandomIdGenerator();
        $ids = [];
        for ($i = 0; $i < 1000; $i++) {
            $id = $generator->newFileId();
            $ids[$id] = true;
        }
        $this->assertCount(1000, $ids);
    }
}

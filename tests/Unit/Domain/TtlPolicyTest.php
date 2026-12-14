<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Exception\InvalidInputException;
use App\Domain\TtlPolicy;
use PHPUnit\Framework\TestCase;

final class TtlPolicyTest extends TestCase
{
    public function testResolve(): void
    {
        $policy = new TtlPolicy(300);
        $this->assertSame(300, $policy->resolve(null));
        $this->assertSame(60, $policy->resolve(60));
        $this->assertSame(604800, $policy->resolve(10_000_000));
    }

    public function testRejectsNonPositiveValues(): void
    {
        $policy = new TtlPolicy(300);
        foreach ([0, -5] as $value) {
            try {
                $policy->resolve($value);
                $this->fail('Expected InvalidInputException');
            } catch (InvalidInputException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDefaultIsCappedAtMax(): void
    {
        $policy = new TtlPolicy(900, 600);
        $this->assertSame(600, $policy->resolve(null));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\Input\BoolParser;
use App\Domain\Exception\InvalidInputException;
use PHPUnit\Framework\TestCase;

final class BoolParserTest extends TestCase
{
    public function testAcceptsExactTrueAndFalse(): void
    {
        self::assertTrue(BoolParser::parse('true', false));
        self::assertFalse(BoolParser::parse('false', true));
    }

    public function testRejectsOtherValuesAndUsesDefaultForNull(): void
    {
        self::assertTrue(BoolParser::parse(null, true));
        foreach (['1', '0', 'TRUE', ''] as $value) {
            try { BoolParser::parse($value, false); self::fail('Expected invalid input'); }
            catch (InvalidInputException) { self::assertTrue(true); }
        }
    }
}

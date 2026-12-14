<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Domain\Disposition;
use App\Domain\Exception\InvalidInputException;
use App\Http\Input\ResolveUrlQueryParser;
use PHPUnit\Framework\TestCase;

final class ResolveUrlQueryParserTest extends TestCase
{
    public function testParsesAndRejectsBadValues(): void
    {
        $parser = new ResolveUrlQueryParser();
        $query = $parser->parse(str_repeat('a', 32), ['width' => '200', 'height' => '200', 'expires_in' => '60'], Disposition::Inline);
        self::assertSame(200, $query->width);
        self::assertSame(60, $query->expiresIn);

        try { $parser->parse(str_repeat('a', 32), ['width' => 'abc'], Disposition::Inline); self::fail(); }
        catch (InvalidInputException $e) { self::assertArrayHasKey('width', $e->errors); }
    }
}

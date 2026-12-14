<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Domain\Exception\InvalidInputException;
use App\Http\Input\ReferenceBodyParser;
use PHPUnit\Framework\TestCase;

final class ReferenceBodyParserTest extends TestCase
{
    public function testParsesObjectAndCollectsFieldErrors(): void
    {
        $parser = new ReferenceBodyParser();
        $values = $parser->parse('{"tenantId":"tenant","sourceSystem":"crm","entityType":"invoice","entityId":"42"}');
        self::assertSame('42', $values['entityId']);

        try { $parser->parse('{"tenantId":""}'); self::fail(); }
        catch (InvalidInputException $e) { self::assertNotEmpty($e->errors); }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\RequestId;
use PHPUnit\Framework\TestCase;

final class RequestIdTest extends TestCase
{
    public function testKeepsValidAndReplacesInvalid(): void
    {
        self::assertSame('valid.request-123', RequestId::resolve('valid.request-123'));
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{32}$/', RequestId::resolve('bad id'));
    }
}

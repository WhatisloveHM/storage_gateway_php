<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Domain\Exception\UnauthorizedException;
use App\Http\InternalTokenMiddleware;
use PHPUnit\Framework\TestCase;

final class InternalTokenMiddlewareTest extends TestCase
{
    public function testTokenBehavior(): void
    {
        (new InternalTokenMiddleware(''))->authorize('/api/v1/files', null);
        (new InternalTokenMiddleware('secret'))->authorize('/health', null);

        try { (new InternalTokenMiddleware('secret'))->authorize('/api/v1/files', null); self::fail(); }
        catch (UnauthorizedException) { self::assertTrue(true); }

        try { (new InternalTokenMiddleware('secret'))->authorize('/api/v1/files', 'wrong'); self::fail(); }
        catch (UnauthorizedException) { self::assertTrue(true); }

        (new InternalTokenMiddleware('secret'))->authorize('/api/v1/files', 'secret');
    }
}

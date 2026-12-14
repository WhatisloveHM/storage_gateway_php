<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Exception\UnauthorizedException;

final class InternalTokenMiddleware
{
    public function __construct(private readonly string $configuredToken = '') {}

    public function isExempt(string $path): bool
    {
        return in_array($path, ['/health', '/swagger', '/openapi.yaml'], true);
    }

    public function authorize(string $path, ?string $provided): void
    {
        if ($this->configuredToken === '' || $this->isExempt($path)) return;
        if ($provided === null || $provided === '' || !hash_equals($this->configuredToken, $provided)) {
            throw new UnauthorizedException('Unauthorized');
        }
    }
}

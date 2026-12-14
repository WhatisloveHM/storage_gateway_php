<?php

declare(strict_types=1);

namespace App\Services;

final readonly class UrlResult
{
    public function __construct(public string $url, public string $kind, public ?string $expiresAtUtc) {}
}

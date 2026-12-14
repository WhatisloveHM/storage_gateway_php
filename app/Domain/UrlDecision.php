<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class UrlDecision
{
    public function __construct(
        public UrlKind $kind,
        public ?string $cdnDomain,
    ) {
    }
}

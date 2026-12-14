<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class StorageDefaults
{
    public function __construct(
        public string $sharedBucket,
        public ?string $sharedCdnDomain,
        public bool $imagesCdnEnabledDefault,
        public string $region,
    ) {
    }
}

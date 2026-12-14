<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class TenantProfile
{
    public function __construct(
        public string $tenantId,
        public string $plan,
        public StorageMode $storageMode,
        public string $region,
        public ?string $sharedBucket,
        public ?string $dedicatedBucket,
        public ?string $sharedCdnDomain,
        public ?string $dedicatedCdnDomain,
        public bool $imagesCdnEnabled,
    ) {
    }
}

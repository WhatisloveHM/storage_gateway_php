<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\MisconfiguredTenantException;

final readonly class StorageTargetResolver
{
    public function resolve(?TenantProfile $profile, StorageDefaults $defaults): StorageTarget
    {
        if ($profile === null) {
            return new StorageTarget(
                $this->valueOrNull($defaults->sharedBucket) ?? '',
                $defaults->region,
                $this->valueOrNull($defaults->sharedCdnDomain),
                $defaults->imagesCdnEnabledDefault,
            );
        }

        if ($profile->storageMode === StorageMode::Shared) {
            $bucket = $this->valueOrNull($profile->sharedBucket) ?? $this->valueOrNull($defaults->sharedBucket);
            return new StorageTarget(
                $bucket ?? '',
                $profile->region,
                $this->valueOrNull($profile->sharedCdnDomain) ?? $this->valueOrNull($defaults->sharedCdnDomain),
                $profile->imagesCdnEnabled,
            );
        }

        $bucket = $this->valueOrNull($profile->dedicatedBucket);
        if ($bucket === null) {
            throw new MisconfiguredTenantException('Dedicated tenant storage requires a dedicated bucket');
        }

        return new StorageTarget(
            $bucket,
            $profile->region,
            $this->valueOrNull($profile->dedicatedCdnDomain),
            $profile->imagesCdnEnabled,
        );
    }

    private function valueOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        return $value === '' ? null : $value;
    }
}

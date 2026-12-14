<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\TenantProfile;
use App\Services\Port\TenantProfileRepository;

final class InMemoryTenantProfileRepository implements TenantProfileRepository
{
    /** @var array<string,TenantProfile> */
    public array $profiles = [];

    public function __construct(array $profiles = [])
    {
        foreach ($profiles as $profile) {
            $this->profiles[$profile->tenantId] = $profile;
        }
    }

    public function find(string $tenantId): ?TenantProfile
    {
        return $this->profiles[$tenantId] ?? null;
    }

    public function put(TenantProfile $profile): void
    {
        $this->profiles[$profile->tenantId] = $profile;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Port;

use App\Domain\TenantProfile;

interface TenantProfileRepository
{
    public function find(string $tenantId): ?TenantProfile;
}

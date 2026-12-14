<?php

declare(strict_types=1);

namespace App\Services\Port;

interface ReferenceRepository
{
    public function attach(string $fileId, string $tenantId, string $sourceSystem, string $entityType, string $entityId): bool;
    public function detach(string $fileId, string $tenantId, string $sourceSystem, string $entityType, string $entityId): bool;
    public function countFor(string $fileId): int;
}

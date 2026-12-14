<?php

declare(strict_types=1);

namespace App\Services\Port;

use App\Domain\Model\IdempotencyRecord;

interface IdempotencyRepository
{
    public function find(string $tenantId, string $idemKey): ?IdempotencyRecord;

    public function insert(IdempotencyRecord $record): void;
}

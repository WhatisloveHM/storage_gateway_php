<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Model\IdempotencyRecord;
use App\Services\Port\IdempotencyRepository;
use Closure;
use PDOException;

final class InMemoryIdempotencyRepository implements IdempotencyRepository
{
    /** @var array<string, IdempotencyRecord> */
    public array $records = [];

    /** @var Closure(IdempotencyRecord, self): void|null */
    public ?Closure $insertHook = null;

    public function find(string $tenantId, string $idemKey): ?IdempotencyRecord
    {
        return $this->records[$this->index($tenantId, $idemKey)] ?? null;
    }

    public function insert(IdempotencyRecord $record): void
    {
        if ($this->insertHook !== null) {
            ($this->insertHook)($record, $this);
        }

        $index = $this->index($record->tenantId, $record->idemKey);
        if (isset($this->records[$index])) {
            throw new PDOException('Duplicate idempotency key', 1062);
        }
        $this->records[$index] = $record;
    }

    private function index(string $tenantId, string $idemKey): string
    {
        return $tenantId . "\0" . $idemKey;
    }
}

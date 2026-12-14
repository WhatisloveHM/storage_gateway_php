<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Port\ReferenceRepository;

final class InMemoryReferenceRepository implements ReferenceRepository
{
    /** @var array<string,array<string,true>> */ public array $rows = [];
    public bool $simulateRace = false;
    public ?\PDOException $fkRaceException = null;

    public function attach(string $fileId, string $tenantId, string $sourceSystem, string $entityType, string $entityId): bool
    {
        $key = implode('|', [$tenantId, $sourceSystem, $entityType, $entityId]);
        if (isset($this->rows[$fileId][$key])) return false;
        $this->rows[$fileId][$key] = true;
        return true;
    }

    public function detach(string $fileId, string $tenantId, string $sourceSystem, string $entityType, string $entityId): bool
    {
        $key = implode('|', [$tenantId, $sourceSystem, $entityType, $entityId]);
        if (!isset($this->rows[$fileId][$key])) return false;
        unset($this->rows[$fileId][$key]);
        if ($this->rows[$fileId] === []) unset($this->rows[$fileId]);
        return true;
    }

    public function countFor(string $fileId): int
    {
        $count = count($this->rows[$fileId] ?? []);
        if ($this->simulateRace) {
            $this->simulateRace = false;
            $this->rows[$fileId]['race|race|race|race'] = true;
        }
        return $count;
    }

    public function addReference(string $fileId): void
    {
        $this->rows[$fileId]['race|race|race|race'] = true;
    }

    public function simulateFkRaceOnDelete(): void
    {
        $exception = new \PDOException('Duplicate race: foreign key constraint fails');
        $exception->errorInfo = [null, 1451, 'Cannot delete or update a parent row'];
        $this->fkRaceException = $exception;
    }

    public function takeFkRaceException(): ?\PDOException
    {
        $exception = $this->fkRaceException;
        $this->fkRaceException = null;
        return $exception;
    }
}

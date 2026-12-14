<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Model\FileRecord;
use App\Domain\Model\ObjectRecord;
use App\Domain\Model\VariantRecord;
use App\Services\Port\FileRepository;

final class InMemoryFileRepository implements FileRepository
{
    /** @var array<string,FileRecord> */ public array $files = [];
    /** @var array<string,list<ObjectRecord>> */ public array $objects = [];
    /** @var array<string,array<string,array{variant:VariantRecord,object:ObjectRecord}>> */ public array $variants = [];
    public ?\Throwable $insertFailure = null;
    public ?\Throwable $deleteFailure = null;
    public bool $deleteReturnsFalse = false;

    public function __construct(private readonly ?InMemoryReferenceRepository $references = null)
    {
    }

    public function insert(FileRecord $record): void
    {
        if ($this->insertFailure !== null) throw $this->insertFailure;
        $this->files[$record->id] = $record;
    }

    public function find(string $id): ?FileRecord { return $this->files[$id] ?? null; }

    public function insertObject(ObjectRecord $record): int
    {
        $id = count($this->objects[$record->fileId] ?? []) + 1;
        $stored = new ObjectRecord($id, $record->fileId, $record->role, $record->bucket, $record->key, $record->contentType, $record->sizeBytes, $record->checksumSha256, $record->createdAt);
        $this->objects[$record->fileId][] = $stored;
        return $id;
    }

    public function insertVariant(VariantRecord $record): void
    {
        $object = null;
        foreach ($this->objects[$record->fileId] ?? [] as $candidate) {
            if ($candidate->id === $record->objectId) { $object = $candidate; break; }
        }
        if ($object !== null) $this->variants[$record->fileId][$record->variant] = ['variant' => $record, 'object' => $object];
    }

    public function objectsOf(string $fileId): array { return $this->objects[$fileId] ?? []; }

    public function originalOf(string $fileId): ?ObjectRecord
    {
        foreach ($this->objects[$fileId] ?? [] as $object) if ($object->role === 'original') return $object;
        return null;
    }

    public function findVariant(string $fileId, string $variant): ?array { return $this->variants[$fileId][$variant] ?? null; }

    public function variantsOf(string $fileId): array { return array_values($this->variants[$fileId] ?? []); }

    public function delete(string $fileId): bool
    {
        if ($this->references !== null) {
            $race = $this->references->takeFkRaceException();
            if ($race !== null) {
                throw $race;
            }
        }
        if ($this->deleteFailure !== null) {
            throw $this->deleteFailure;
        }
        if ($this->deleteReturnsFalse) return false;
        if (!isset($this->files[$fileId])) return false;
        unset($this->files[$fileId], $this->objects[$fileId], $this->variants[$fileId]);
        return true;
    }
}

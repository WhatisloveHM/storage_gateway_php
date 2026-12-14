<?php

declare(strict_types=1);

namespace App\Services\Port;

use App\Domain\Model\FileRecord;
use App\Domain\Model\ObjectRecord;
use App\Domain\Model\VariantRecord;

interface FileRepository
{
    public function insert(FileRecord $record): void;
    public function find(string $id): ?FileRecord;
    public function insertObject(ObjectRecord $record): int;
    public function insertVariant(VariantRecord $record): void;
    /** @return list<ObjectRecord> */
    public function objectsOf(string $fileId): array;
    public function originalOf(string $fileId): ?ObjectRecord;
    /** @return array{variant: VariantRecord, object: ObjectRecord}|null */
    public function findVariant(string $fileId, string $variant): ?array;
    /** @return list<array{variant: VariantRecord, object: ObjectRecord}> */
    public function variantsOf(string $fileId): array;
    public function delete(string $fileId): bool;
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Exception\InvalidInputException;
use App\Domain\Exception\NotFoundException;
use App\Services\Port\FileRepository;
use App\Services\Port\ReferenceRepository;

final class ReferenceService
{
    public function __construct(
        private readonly FileRepository $files,
        private readonly ReferenceRepository $references,
    ) {}

    public function attach(string $fileId, string $tenantId, string $sourceSystem, string $entityType, string $entityId): AttachResult
    {
        $file = $this->files->find($fileId);
        if ($file === null) throw new NotFoundException('File not found');
        if ($tenantId !== $file->tenantId) throw new InvalidInputException('Cross-tenant references are not allowed');

        $sourceSystem = $this->validateField('sourceSystem', $sourceSystem, 64);
        $entityType = $this->validateField('entityType', $entityType, 64);
        $entityId = $this->validateField('entityId', $entityId, 128);
        $created = $this->references->attach($fileId, $tenantId, $sourceSystem, $entityType, $entityId);
        $reference = [
            'tenantId' => $tenantId,
            'sourceSystem' => $sourceSystem,
            'entityType' => $entityType,
            'entityId' => $entityId,
            'fileId' => $fileId,
        ];
        return new AttachResult($created, $reference);
    }

    public function detach(string $fileId, string $tenantId, string $sourceSystem, string $entityType, string $entityId): bool
    {
        $file = $this->files->find($fileId);
        if ($file === null) throw new NotFoundException('File not found');
        if ($tenantId !== $file->tenantId) throw new InvalidInputException('Cross-tenant references are not allowed');

        $sourceSystem = $this->validateField('sourceSystem', $sourceSystem, 64);
        $entityType = $this->validateField('entityType', $entityType, 64);
        $entityId = $this->validateField('entityId', $entityId, 128);
        return $this->references->detach($fileId, $tenantId, $sourceSystem, $entityType, $entityId);
    }

    private function validateField(string $name, string $value, int $max): string
    {
        $value = trim($value);
        if ($value === '') throw new InvalidInputException("{$name} must not be empty");
        if (mb_strlen($value) > $max) throw new InvalidInputException("{$name} exceeds {$max} characters");
        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) throw new InvalidInputException("{$name} contains control characters");
        return $value;
    }
}

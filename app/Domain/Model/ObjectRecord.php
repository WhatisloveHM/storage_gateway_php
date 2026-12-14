<?php

declare(strict_types=1);

namespace App\Domain\Model;

use DateTimeImmutable;

final readonly class ObjectRecord
{
    public function __construct(
        public int $id,
        public string $fileId,
        public string $role,
        public string $bucket,
        public string $key,
        public string $contentType,
        public int $sizeBytes,
        public ?string $checksumSha256,
        public DateTimeImmutable $createdAt,
    ) {
    }
}

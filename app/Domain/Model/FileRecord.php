<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Category;
use App\Domain\Visibility;
use DateTimeImmutable;

final readonly class FileRecord
{
    public function __construct(
        public string $id,
        public string $tenantId,
        public ?string $tenantIdentifier,
        public Category $category,
        public Visibility $visibility,
        public ?string $title,
        public ?string $createdByUserId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }
}

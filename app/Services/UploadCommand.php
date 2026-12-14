<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Category;
use App\Domain\Visibility;

final readonly class UploadCommand
{
    public function __construct(
        public string $tenantId,
        public ?string $tenantIdentifier,
        public Category $category,
        public Visibility $visibility,
        public ?string $title,
        public ?string $createdByUserId,
        public bool $generateThumbnails,
        public string $tmpPath,
        public string $clientFilename,
        public int $sizeBytes,
    ) {
    }
}

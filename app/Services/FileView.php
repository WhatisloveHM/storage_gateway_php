<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Model\FileRecord;
use App\Domain\Model\ObjectRecord;

final readonly class FileView
{
    /** @param list<VariantView> $variants */
    public function __construct(
        public FileRecord $file,
        public ObjectRecord $original,
        public array $variants,
        public int $statusCode = 201,
    ) {
    }
}

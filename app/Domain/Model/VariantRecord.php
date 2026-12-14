<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Fit;
use App\Domain\ImageFormat;
use DateTimeImmutable;

final readonly class VariantRecord
{
    public function __construct(
        public int $id,
        public string $fileId,
        public int $objectId,
        public string $variant,
        public int $width,
        public int $height,
        public Fit $fit,
        public ImageFormat $format,
        public DateTimeImmutable $createdAt,
    ) {
    }
}

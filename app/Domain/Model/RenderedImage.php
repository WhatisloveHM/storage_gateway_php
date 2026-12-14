<?php

declare(strict_types=1);

namespace App\Domain\Model;

final readonly class RenderedImage
{
    public function __construct(
        public string $tmpPath,
        public int $width,
        public int $height,
        public string $contentType,
        public int $sizeBytes,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class ThumbnailSpec
{
    public function __construct(
        public int $width,
        public int $height,
        public Fit $fit,
        public ImageFormat $format,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Model;

final readonly class ImageInfo
{
    public function __construct(
        public int $width,
        public int $height,
        public string $mime,
    ) {
    }
}

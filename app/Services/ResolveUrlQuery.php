<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Disposition;

final readonly class ResolveUrlQuery
{
    public function __construct(
        public string $fileId,
        public ?string $variant,
        public ?int $width,
        public ?int $height,
        public ?string $fit,
        public ?string $format,
        public Disposition $disposition,
        public ?int $expiresIn,
        public bool $forcePresign,
    ) {
    }
}

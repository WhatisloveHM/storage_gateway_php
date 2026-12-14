<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class StorageTarget
{
    public function __construct(
        public string $bucket,
        public string $region,
        public ?string $cdnDomain,
        public bool $cdnEnabled,
    ) {
    }
}

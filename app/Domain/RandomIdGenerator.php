<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class RandomIdGenerator implements IdGenerator
{
    public function newFileId(): string
    {
        return bin2hex(random_bytes(16));
    }
}

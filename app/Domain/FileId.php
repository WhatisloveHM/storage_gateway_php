<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidInputException;

final class FileId
{
    public static function assertValid(string $fileId): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $fileId)) {
            throw new InvalidInputException('File ID must be exactly 32 lowercase hexadecimal characters');
        }
    }
}

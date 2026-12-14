<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidInputException;

enum StorageMode: string
{
    case Shared = 'shared';
    case Dedicated = 'dedicated';

    public static function fromInput(string $v): self
    {
        return match ($v) {
            'shared' => self::Shared,
            'dedicated' => self::Dedicated,
            default => throw new InvalidInputException('StorageMode must be one of: shared, dedicated'),
        };
    }
}

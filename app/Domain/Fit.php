<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidInputException;

enum Fit: string
{
    case Cover = 'cover';
    case Inside = 'inside';
    case Contain = 'contain';

    public static function fromInput(string $v): self
    {
        return match ($v) {
            'cover' => self::Cover,
            'inside' => self::Inside,
            'contain' => self::Contain,
            default => throw new InvalidInputException('Fit must be one of: cover, inside, contain'),
        };
    }
}

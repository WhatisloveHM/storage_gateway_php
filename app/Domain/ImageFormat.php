<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidInputException;

enum ImageFormat: string
{
    case Webp = 'webp';
    case Jpeg = 'jpeg';
    case Png = 'png';

    public static function fromInput(string $v): self
    {
        return match ($v) {
            'webp' => self::Webp,
            'jpeg' => self::Jpeg,
            'png' => self::Png,
            default => throw new InvalidInputException('ImageFormat must be one of: webp, jpeg, png'),
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidInputException;

enum Disposition: string
{
    case Inline = 'inline';
    case Attachment = 'attachment';

    public static function fromInput(string $v): self
    {
        return match ($v) {
            'inline' => self::Inline,
            'attachment' => self::Attachment,
            default => throw new InvalidInputException('Disposition must be one of: inline, attachment'),
        };
    }
}

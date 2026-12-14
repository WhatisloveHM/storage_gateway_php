<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidInputException;

enum Category: string
{
    case Image = 'image';
    case Document = 'document';
    case Invoice = 'invoice';
    case Other = 'other';

    public static function fromInput(string $v): self
    {
        return match ($v) {
            'image' => self::Image,
            'document' => self::Document,
            'invoice' => self::Invoice,
            'other' => self::Other,
            default => throw new InvalidInputException('Category must be one of: image, document, invoice, other'),
        };
    }

    public function folder(): string
    {
        return match ($this) {
            self::Image => 'images',
            self::Document => 'docs',
            self::Invoice => 'invoices',
            self::Other => 'other',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Input;

use App\Domain\Exception\InvalidInputException;

final class BoolParser
{
    public static function parse(?string $value, bool $default): bool
    {
        if ($value === null) {
            return $default;
        }
        return match ($value) {
            'true' => true,
            'false' => false,
            default => throw new InvalidInputException('Must be either "true" or "false"', 400, null, ['value' => 'Must be either "true" or "false"']),
        };
    }
}

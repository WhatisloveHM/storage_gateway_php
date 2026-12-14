<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidInputException;

final readonly class TtlPolicy
{
    public int $default;
    public int $max;

    public function __construct(int $default, int $max = 604800)
    {
        $this->max = $max;
        $this->default = $default > $max ? $max : $default;
    }

    public function resolve(?int $requested): int
    {
        if ($requested === null) {
            return $this->default;
        }
        if ($requested <= 0) {
            throw new InvalidInputException('TTL must be greater than 0');
        }
        return min($requested, $this->max);
    }
}

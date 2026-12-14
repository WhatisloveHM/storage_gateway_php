<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Clock;
use DateTimeImmutable;

final class FixedClock implements Clock
{
    public function __construct(private DateTimeImmutable $now)
    {
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function set(DateTimeImmutable $now): void
    {
        $this->now = $now;
    }

    public function setTo(string $now): void
    {
        $this->now = new DateTimeImmutable($now, new \DateTimeZone('UTC'));
    }
}

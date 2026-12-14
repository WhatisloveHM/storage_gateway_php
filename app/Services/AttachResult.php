<?php

declare(strict_types=1);

namespace App\Services;

final readonly class AttachResult
{
    public function __construct(public bool $created, public array $reference) {}
}

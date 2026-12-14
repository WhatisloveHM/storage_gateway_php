<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class IdempotencyConflictException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Idempotency key was already used with a different request', 'idempotency_conflict', 409);
    }
}

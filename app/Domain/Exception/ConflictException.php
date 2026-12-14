<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class ConflictException extends DomainException
{
    public function __construct(string $message = 'Conflict', ?\Throwable $previous = null)
    {
        parent::__construct($message, 'conflict', 409, $previous);
    }
}

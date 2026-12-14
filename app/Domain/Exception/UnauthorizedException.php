<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class UnauthorizedException extends DomainException
{
    public function __construct(string $message = 'Unauthorized', ?\Throwable $previous = null)
    {
        parent::__construct($message, 'unauthorized', 401, $previous);
    }
}

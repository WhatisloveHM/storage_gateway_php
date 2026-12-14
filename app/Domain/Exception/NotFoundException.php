<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class NotFoundException extends DomainException
{
    public function __construct(string $message = 'Resource not found', ?\Throwable $previous = null)
    {
        parent::__construct($message, 'not_found', 404, $previous);
    }
}

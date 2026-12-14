<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class PayloadTooLargeException extends DomainException
{
    public function __construct(string $message = 'Payload too large', ?\Throwable $previous = null)
    {
        parent::__construct($message, 'payload_too_large', 413, $previous);
    }
}

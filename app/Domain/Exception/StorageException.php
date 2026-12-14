<?php

declare(strict_types=1);

namespace App\Domain\Exception;

class StorageException extends DomainException
{
    public function __construct(string $message = 'Storage operation failed', ?\Throwable $previous = null)
    {
        parent::__construct($message, 'storage_error', 500, $previous);
    }
}

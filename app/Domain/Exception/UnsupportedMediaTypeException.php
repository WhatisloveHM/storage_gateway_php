<?php

declare(strict_types=1);

namespace App\Domain\Exception;

class UnsupportedMediaTypeException extends DomainException
{
    public function __construct(string $message = 'Unsupported media type', ?\Throwable $previous = null)
    {
        parent::__construct($message, 'unsupported_media_type', 415, $previous);
    }
}

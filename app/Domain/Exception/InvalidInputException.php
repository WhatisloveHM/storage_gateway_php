<?php

declare(strict_types=1);

namespace App\Domain\Exception;

class InvalidInputException extends DomainException
{
    /** @var array<string, string> */
    public readonly array $errors;

    /** @param array<string, string> $errors */
    public function __construct(string $message = 'Invalid input', int $status = 400, ?\Throwable $previous = null, array $errors = [])
    {
        $this->errors = $errors;
        parent::__construct($message, 'invalid_input', $status, $previous);
    }
}

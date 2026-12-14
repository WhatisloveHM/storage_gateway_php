<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use RuntimeException;
use Throwable;

abstract class DomainException extends RuntimeException
{
    public readonly string $machineCode;

    public function __construct(string $message = '', string $machineCode = 'domain_error', int $status = 0, ?Throwable $previous = null)
    {
        $this->machineCode = $machineCode;
        parent::__construct($message, $status, $previous);
    }

    public function getMachineCode(): string
    {
        return $this->machineCode;
    }

    public function codeString(): string
    {
        return $this->machineCode;
    }
}

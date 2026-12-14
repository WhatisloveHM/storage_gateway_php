<?php

declare(strict_types=1);

namespace App\Domain\Exception;

class MisconfiguredTenantException extends DomainException
{
    public function __construct(string $message = 'Tenant storage is misconfigured', ?\Throwable $previous = null)
    {
        parent::__construct($message, 'misconfigured_tenant', 500, $previous);
    }
}

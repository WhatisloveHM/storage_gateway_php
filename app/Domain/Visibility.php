<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidInputException;

enum Visibility: string
{
    case Public = 'public';
    case TenantPrivate = 'tenant_private';
    case UserPrivate = 'user_private';

    public static function fromInput(string $v): self
    {
        return match ($v) {
            'public' => self::Public,
            'tenant_private' => self::TenantPrivate,
            'user_private' => self::UserPrivate,
            default => throw new InvalidInputException('Visibility must be one of: public, tenant_private, user_private'),
        };
    }
}

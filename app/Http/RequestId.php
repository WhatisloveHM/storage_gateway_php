<?php

declare(strict_types=1);

namespace App\Http;

final class RequestId
{
    public static function resolve(?string $candidate): string
    {
        if ($candidate !== null && preg_match('/^[A-Za-z0-9._-]{8,64}$/D', $candidate) === 1) return $candidate;
        return substr(bin2hex(random_bytes(16)), 0, 32);
    }
}

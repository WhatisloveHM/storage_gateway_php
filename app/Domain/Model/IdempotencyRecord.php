<?php

declare(strict_types=1);

namespace App\Domain\Model;

use DateTimeImmutable;

final readonly class IdempotencyRecord
{
    public function __construct(
        public string $tenantId,
        public string $idemKey,
        public string $requestSha256,
        public string $fileId,
        public DateTimeImmutable $createdAt,
    ) {
    }
}

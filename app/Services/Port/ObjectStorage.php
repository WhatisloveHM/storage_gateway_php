<?php

declare(strict_types=1);

namespace App\Services\Port;

use App\Domain\Disposition;

interface ObjectStorage
{
    public function ensureBucket(string $bucket): void;

    public function put(string $bucket, string $key, $streamResource, string $contentType, ?int $size = null): void;

    public function delete(string $bucket, string $key): void;

    public function deleteMany(string $bucket, array $keys): void;

    public function presignGet(string $bucket, string $key, int $ttlSeconds, Disposition $d, ?string $contentType, ?string $filename = null): string;
}

<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Disposition;
use App\Services\Port\ObjectStorage;

final class InMemoryObjectStorage implements ObjectStorage
{
    /** @var array<string, true> */
    public array $buckets = [];
    /** @var array<string, string> */
    public array $objects = [];
    /** @var array<int, array{bucket: string, key: string, contentType: string, size: ?int}> */
    public array $puts = [];
    /** @var list<array{bucket: string, key: string}> */
    public array $deletes = [];
    /** @var list<array{bucket: string, key: string, ttl: int, disposition: Disposition, contentType: ?string, filename: ?string}> */
    public array $presigns = [];

    public int $putCount = 0;
    private ?int $failOnPutNumber = null;
    private bool $failOnDelete = false;

    public function failOnPutNumber(int $number): void
    {
        $this->failOnPutNumber = $number;
    }

    public function failOnDelete(): void
    {
        $this->failOnDelete = true;
    }

    public function ensureBucket(string $bucket): void
    {
        $this->buckets[$bucket] = true;
    }

    public function put(string $bucket, string $key, $streamResource, string $contentType, ?int $size = null): void
    {
        $this->ensureBucket($bucket);
        $this->putCount++;
        if ($this->failOnPutNumber === $this->putCount) {
            throw new \RuntimeException('Injected object put failure');
        }
        $this->puts[] = ['bucket' => $bucket, 'key' => $key, 'contentType' => $contentType, 'size' => $size];
        $this->objects[$bucket . '/' . $key] = is_resource($streamResource) ? stream_get_contents($streamResource) : '';
    }

    public function delete(string $bucket, string $key): void
    {
        if ($this->failOnDelete) {
            throw new \RuntimeException('Injected object delete failure');
        }
        unset($this->objects[$bucket . '/' . $key]);
        $this->deletes[] = ['bucket' => $bucket, 'key' => $key];
    }

    public function deleteMany(string $bucket, array $keys): void
    {
        foreach ($keys as $key) {
            $this->delete($bucket, (string) $key);
        }
    }

    public function presignGet(string $bucket, string $key, int $ttlSeconds, Disposition $d, ?string $contentType, ?string $filename = null): string
    {
        $this->presigns[] = [
            'bucket' => $bucket,
            'key' => $key,
            'ttl' => $ttlSeconds,
            'disposition' => $d,
            'contentType' => $contentType,
            'filename' => $filename,
        ];
        return 'https://fake.local/' . rawurlencode($bucket) . '/' . rawurlencode($key) . '?ttl=' . $ttlSeconds;
    }
}

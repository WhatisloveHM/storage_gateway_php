<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Infrastructure\Storage\S3ObjectStorage;
use PHPUnit\Framework\TestCase;

final class S3ObjectStorageTest extends TestCase
{
    public function testEnsurePutDeleteAndDeleteMany(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $storage = new S3ObjectStorage($config['StorageGateway']['S3']);
        $bucket = 'storage-gateway-test-' . bin2hex(random_bytes(4));
        $key = 'tenants/test/other/2026/01/' . bin2hex(random_bytes(16)) . '.txt';
        try {
            $storage->ensureBucket($bucket);
            $storage->ensureBucket($bucket);
            $stream = fopen('php://temp', 'w+');
            self::assertNotFalse($stream);
            fwrite($stream, 'test');
            rewind($stream);
            $storage->put($bucket, $key, $stream, 'text/plain', 4);
            $storage->delete($bucket, $key);
            $storage->delete($bucket, $key);
            $storage->deleteMany($bucket, [$key, 'missing-' . bin2hex(random_bytes(4))]);
        } finally {
            $storage->delete($bucket, $key);
        }
    }
}

<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$config = require dirname(__DIR__) . '/config/config.php';
$dockerConfig = dirname(__DIR__) . '/config/config.docker.php';
if (getenv('APP_ENV') === 'docker' && is_file($dockerConfig)) {
    $config = array_replace_recursive($config, require $dockerConfig);
}

use App\Domain\Disposition;
use App\Infrastructure\Storage\S3ObjectStorage;

$section = $config['StorageGateway']['S3'];
$bucket = (string) ($config['StorageGateway']['SharedBucket'] ?? 'storage-gateway');
$storage = new S3ObjectStorage($section);
$id = bin2hex(random_bytes(16));
$key = "tenants/smoke/other/2026/01/{$id}.txt";

$storage->ensureBucket($bucket);
$stream = fopen('php://temp', 'w+');
if ($stream === false) {
    throw new RuntimeException('Could not open temporary stream');
}
$payload = "storage gateway smoke test\n";
fwrite($stream, $payload);
rewind($stream);
$storage->put($bucket, $key, $stream, 'text/plain', strlen($payload));

$inline = $storage->presignGet($bucket, $key, 300, Disposition::Inline, 'text/plain');
$attachment = $storage->presignGet($bucket, $key, 300, Disposition::Attachment, 'text/plain', 'report.txt');
echo $inline, PHP_EOL;
echo $attachment, PHP_EOL;

if (in_array('--cleanup', $argv, true)) {
    $storage->delete($bucket, $key);
}

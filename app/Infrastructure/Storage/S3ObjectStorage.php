<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Domain\Disposition;
use App\Domain\Exception\StorageException;
use App\Services\Port\ObjectStorage;
use Aws\Exception\AwsException;
use Aws\S3\S3Client;

final class S3ObjectStorage implements ObjectStorage
{
    private readonly S3Client $io;
    private readonly S3Client $signer;
    private readonly string $publicUrl;
    /** @var array<string, true> */
    private array $verifiedBuckets = [];

    public function __construct(array $config)
    {
        $section = isset($config['S3']) && is_array($config['S3']) ? $config['S3'] : $config;
        $region = (string) ($section['Region'] ?? 'us-east-1');
        $accessKey = (string) ($section['AccessKeyId'] ?? 'storage');
        $secretKey = (string) ($section['SecretAccessKey'] ?? 'storage');
        $serviceUrl = (string) ($section['ServiceUrl'] ?? 'http://s3:8333');
        $this->publicUrl = rtrim((string) ($section['PublicUrl'] ?? 'http://localhost:8333'), '/');

        $base = [
            'version' => 'latest',
            'region' => $region,
            'use_path_style_endpoint' => (bool) ($section['UsePathStyle'] ?? true),
            'credentials' => ['key' => $accessKey, 'secret' => $secretKey],
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
        ];
        $this->io = new S3Client($base + ['endpoint' => $serviceUrl]);
        $this->signer = new S3Client($base + ['endpoint' => $this->publicUrl]);
    }

    public function ensureBucket(string $bucket): void
    {
        if (isset($this->verifiedBuckets[$bucket])) {
            return;
        }
        try {
            $this->io->headBucket(['Bucket' => $bucket]);
        } catch (AwsException $e) {
            $code = (string) $e->getAwsErrorCode();
            $status = $e->getStatusCode();
            if ($status !== 404 && $code !== 'NoSuchBucket') {
                throw new StorageException("Could not verify bucket '{$bucket}'", 0, $e);
            }
            try {
                $this->io->createBucket(['Bucket' => $bucket]);
            } catch (AwsException $createError) {
                $createCode = (string) $createError->getAwsErrorCode();
                if (!in_array($createCode, ['BucketAlreadyOwnedByYou', 'BucketAlreadyExists'], true)) {
                    throw new StorageException("Could not create bucket '{$bucket}'", 0, $createError);
                }
            }
        }
        $this->verifiedBuckets[$bucket] = true;
    }

    public function put(string $bucket, string $key, $streamResource, string $contentType, ?int $size = null): void
    {
        if (!is_resource($streamResource)) {
            throw new \InvalidArgumentException('Object body must be a stream resource');
        }
        $args = ['Bucket' => $bucket, 'Key' => $key, 'Body' => $streamResource, 'ContentType' => $contentType];
        if ($size !== null) {
            $args['ContentLength'] = $size;
        }
        try {
            $this->ensureBucket($bucket);
            $this->io->putObject($args);
        } catch (StorageException $e) {
            throw $e;
        } catch (AwsException $e) {
            throw new StorageException("Could not store object '{$bucket}/{$key}'", 0, $e);
        }
    }

    public function delete(string $bucket, string $key): void
    {
        try {
            $this->io->deleteObject(['Bucket' => $bucket, 'Key' => $key]);
        } catch (AwsException $e) {
            $code = (string) $e->getAwsErrorCode();
            if (in_array($code, ['NoSuchKey', 'NoSuchBucket', 'NotFound'], true)) {
                return;
            }
            throw new StorageException("Could not delete object '{$bucket}/{$key}'", 0, $e);
        }
    }

    public function deleteMany(string $bucket, array $keys): void
    {
        $keys = array_values(array_filter($keys, static fn ($key): bool => is_string($key) && $key !== ''));
        foreach (array_chunk($keys, 1000) as $chunk) {
            $objects = array_map(static fn (string $key): array => ['Key' => $key], $chunk);
            try {
                $this->io->deleteObjects(['Bucket' => $bucket, 'Delete' => ['Objects' => $objects, 'Quiet' => true]]);
            } catch (AwsException $e) {
                throw new StorageException("Could not delete objects in '{$bucket}'", 0, $e);
            }
        }
    }

    public function presignGet(string $bucket, string $key, int $ttlSeconds, Disposition $d, ?string $contentType, ?string $filename = null): string
    {
        $params = ['Bucket' => $bucket, 'Key' => $key];
        if ($contentType !== null) {
            $params['ResponseContentType'] = $contentType;
        }

        $disposition = $d->value;
        if ($d === Disposition::Attachment) {
            if ($filename !== null) {
                $raw = str_replace(["\r", "\n", '"'], '', $filename);
                $filename = $this->sanitizeFilename($raw);
                $asciiName = $filename !== '' ? $filename : 'download';
                $disposition .= '; filename="' . $asciiName . '"';

                if (preg_match('/[^\x20-\x7E]/', $raw) === 1) {
                    $disposition .= "; filename*=UTF-8''" . rawurlencode($raw);
                }
            }
        }
        $params['ResponseContentDisposition'] = $disposition;

        $command = $this->signer->getCommand('GetObject', $params);
        $request = $this->signer->createPresignedRequest($command, "+{$ttlSeconds} seconds");
        return (string) $request->getUri();
    }

    private function sanitizeFilename(string $filename): string
    {
        $filename = str_replace(["\r", "\n", '"'], '', $filename);
        $filename = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?? '';
        $filename = trim($filename, " ");
        return ltrim($filename, "\\/");
    }
}

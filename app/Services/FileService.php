<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Category;
use App\Domain\Clock;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\IdempotencyConflictException;
use App\Domain\Exception\InvalidInputException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\PayloadTooLargeException;
use App\Domain\Exception\UnsupportedMediaTypeException;
use App\Domain\Exception\MisconfiguredTenantException;
use App\Domain\FileId;
use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\Model\FileRecord;
use App\Domain\Model\IdempotencyRecord;
use App\Domain\Model\ObjectRecord;
use App\Domain\Model\VariantRecord;
use App\Domain\StorageDefaults;
use App\Domain\StorageKeyBuilder;
use App\Domain\StorageTarget;
use App\Domain\StorageTargetResolver;
use App\Domain\ThumbnailSpec;
use App\Domain\TtlPolicy;
use App\Domain\UrlResolver;
use App\Domain\Disposition;
use App\Domain\IdGenerator;
use App\Services\Port\FileRepository;
use App\Services\Port\ImageProcessorInterface;
use App\Services\Port\IdempotencyRepository;
use App\Services\Port\ObjectStorage;
use App\Services\Port\ReferenceRepository;
use App\Services\Port\TenantProfileRepository;
use App\Services\Port\TransactionRunner;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;
use Throwable;

final class FileService
{
    private const BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'phar', 'pht', 'exe', 'dll', 'bat', 'cmd', 'com', 'msi', 'scr', 'sh', 'jar',
    ];

    /** @param list<ThumbnailSpec> $thumbnailSpecs */
    public function __construct(
        private readonly FileRepository $files,
        private readonly IdempotencyRepository $idempotency,
        private readonly ReferenceRepository $references,
        private readonly TenantProfileRepository $profiles,
        private readonly TransactionRunner $transactions,
        private readonly ObjectStorage $storage,
        private readonly ImageProcessorInterface $images,
        private readonly Clock $clock,
        private readonly IdGenerator $ids,
        private readonly StorageKeyBuilder $keys,
        private readonly StorageTargetResolver $targets,
        private readonly StorageDefaults $defaults,
        private readonly UrlResolver $urls,
        private readonly TtlPolicy $ttl,
        private readonly LoggerInterface $logger,
        private readonly array $thumbnailSpecs,
        private readonly int $maxUploadBytes,
    ) {}

    public function upload(UploadCommand $command, ?string $idempotencyKey = null): FileView
    {
        if ($idempotencyKey !== null) {
            $this->validateIdempotencyKey($idempotencyKey);
        }

        ['mime' => $mime, 'extension' => $extension] = $this->validateAndDetectType($command);
        $requestSha256 = $idempotencyKey === null ? null : $this->requestSha256($command);

        if ($idempotencyKey !== null && $requestSha256 !== null) {
            $existing = $this->idempotency->find($command->tenantId, $idempotencyKey);
            if ($existing !== null) {
                return $this->replay($existing, $requestSha256);
            }
        }

        $fileId = $this->ids->newFileId();
        $createdAt = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $profile = $this->profiles->find($command->tenantId);
        $target = $this->targets->resolve($profile, $this->defaults);
        if ($target->bucket === '') {
            throw new MisconfiguredTenantException('No storage bucket is configured');
        }

        $originalKey = $this->keys->original($command->tenantId, $command->category, $fileId, $extension, $createdAt);
        $uploaded = [];
        $uploaded[$target->bucket][] = $originalKey;
        $idempotencyRecord = $idempotencyKey === null || $requestSha256 === null
            ? null
            : new IdempotencyRecord($command->tenantId, $idempotencyKey, $requestSha256, $fileId, $createdAt);

        try {
            $variants = $this->storeObjects($command, $fileId, $createdAt, $target, $originalKey, $mime, $uploaded);
            return $this->persistMetadata($command, $fileId, $createdAt, $target, $originalKey, $mime, $variants, $idempotencyRecord);
        } catch (Throwable $error) {
            $this->cleanupUploaded($uploaded);
            if ($idempotencyRecord !== null && $this->isDuplicateKeyViolation($error)) {
                $winner = $this->idempotency->find($command->tenantId, $idempotencyRecord->idemKey);
                if ($winner !== null) {
                    return $this->replay($winner, $idempotencyRecord->requestSha256);
                }
            }
            throw $error;
        }
    }

    private function validateIdempotencyKey(string $key): void
    {
        if (preg_match('/\A[\x20-\x7E]{1,128}\z/', $key) !== 1) {
            throw new InvalidInputException('Idempotency-Key must be 1 to 128 printable ASCII characters');
        }
    }

    private function requestSha256(UploadCommand $command): string
    {
        $context = hash_init('sha256');
        $stream = fopen($command->tmpPath, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('Could not open upload file for hashing');
        }
        try {
            $stat = fstat($stream);
            if ($stat === false || !isset($stat['size'])) {
                throw new \RuntimeException('Could not determine upload file size for hashing');
            }
            $size = (string) $stat['size'];
            hash_update($context, pack('N', strlen($size)) . $size);
            $bytesHashed = hash_update_stream($context, $stream);
            if ($bytesHashed === false || $bytesHashed !== (int) $stat['size']) {
                throw new \RuntimeException('Could not hash upload file');
            }
        } finally {
            fclose($stream);
        }

        foreach ([
            $command->tenantId,
            $command->category->value,
            $command->visibility->value,
            $command->title ?? '',
        ] as $value) {
            hash_update($context, pack('N', strlen($value)) . $value);
        }

        return hash_final($context);
    }

    private function replay(IdempotencyRecord $record, string $requestSha256): FileView
    {
        if (!hash_equals($record->requestSha256, $requestSha256)) {
            throw new IdempotencyConflictException();
        }

        $file = $this->files->find($record->fileId);
        $original = $this->files->originalOf($record->fileId);
        if ($file === null || $original === null) {
            throw new NotFoundException('File not found');
        }

        $variants = [];
        foreach ($this->files->variantsOf($record->fileId) as $variant) {
            $variants[] = new VariantView($variant['variant'], $variant['object']);
        }

        return new FileView($file, $original, $variants, 200);
    }

    private function isDuplicateKeyViolation(Throwable $error): bool
    {
        return $error instanceof PDOException
            && ((isset($error->errorInfo[1]) && (int) $error->errorInfo[1] === 1062) || (string) $error->getCode() === '1062');
    }

    /** @return array{mime: string, extension: string} */
    private function validateAndDetectType(UploadCommand $command): array
    {
        if ($command->sizeBytes > $this->maxUploadBytes) {
            throw new PayloadTooLargeException('Upload exceeds the maximum allowed size');
        }
        if (!is_file($command->tmpPath)) {
            throw new InvalidInputException('Temporary upload file is missing');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($command->tmpPath);
        $mime = is_string($detected) && $detected !== '' ? $detected : 'application/octet-stream';

        $clientExtension = $this->clientExtension($command->clientFilename);
        if (in_array($clientExtension, self::BLOCKED_EXTENSIONS, true)) {
            throw new UnsupportedMediaTypeException('This file extension is not allowed');
        }

        if ($command->category === Category::Image) {
            try {
                $info = $this->images->inspect($command->tmpPath);
            } catch (\Throwable $e) {
                throw new UnsupportedMediaTypeException('Unsupported image media type', $e);
            }
            if (!in_array($info->mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) || $mime !== $info->mime) {
                throw new UnsupportedMediaTypeException('Unsupported image media type');
            }
            $extension = match ($mime) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', };
        } else {
            $extension = $this->clientExtension($command->clientFilename);
            if (!preg_match('/^[a-z0-9]{1,10}$/D', $extension)) {
                $extension = 'bin';
            }
        }

        return ['mime' => $mime, 'extension' => $extension];
    }

    /** @param array<string,list<string>> $uploaded */
    private function storeObjects(
        UploadCommand $command,
        string $fileId,
        DateTimeImmutable $createdAt,
        StorageTarget $target,
        string $originalKey,
        string $mime,
        array &$uploaded,
    ): array {
        $this->storage->ensureBucket($target->bucket);
        $stream = fopen($command->tmpPath, 'rb');
        if ($stream === false) throw new \RuntimeException('Could not open upload file');
        try { $this->storage->put($target->bucket, $originalKey, $stream, $mime, $command->sizeBytes); }
        finally { fclose($stream); }

        $variants = [];
        if ($command->category === Category::Image && $command->generateThumbnails) {
            foreach ($this->thumbnailSpecs as $spec) {
                $rendered = $this->images->render($command->tmpPath, $spec->width, $spec->height, $spec->fit, $spec->format);
                try {
                    $variantKey = $this->keys->variant($command->tenantId, $fileId, $createdAt, $spec->width, $spec->height, $spec->fit, $spec->format);
                    $this->storage->ensureBucket($target->bucket);
                    $stream = fopen($rendered->tmpPath, 'rb');
                    if ($stream === false) throw new \RuntimeException('Could not open rendered image');
                    try { $this->storage->put($target->bucket, $variantKey, $stream, $rendered->contentType, $rendered->sizeBytes); }
                    finally { fclose($stream); }
                    $uploaded[$target->bucket][] = $variantKey;
                    $variants[] = ['spec' => $spec, 'key' => $variantKey, 'rendered' => $rendered];
                } finally { @unlink($rendered->tmpPath); }
            }
        }

        return $variants;
    }

    private function persistMetadata(
        UploadCommand $command,
        string $fileId,
        DateTimeImmutable $createdAt,
        StorageTarget $target,
        string $originalKey,
        string $mime,
        array $variants,
        ?IdempotencyRecord $idempotencyRecord,
    ): FileView {
        $checksum = hash_file('sha256', $command->tmpPath);
        if (!is_string($checksum)) throw new \RuntimeException('Could not checksum upload');

        $fileRecord = new FileRecord($fileId, $command->tenantId, $command->tenantIdentifier, $command->category, $command->visibility, $command->title, $command->createdByUserId, $createdAt, $createdAt);
        $originalRecord = null;
        $variantViews = [];

        $this->transactions->run(function () use ($fileRecord, $target, $originalKey, $mime, $command, $checksum, $variants, $idempotencyRecord, &$originalRecord, &$variantViews): void {
            $this->files->insert($fileRecord);
            $originalObjectId = $this->files->insertObject(new ObjectRecord(0, $fileRecord->id, 'original', $target->bucket, $originalKey, $mime, $command->sizeBytes, $checksum, $fileRecord->createdAt));
            $originalRecord = new ObjectRecord(
                $originalObjectId,
                $fileRecord->id,
                'original',
                $target->bucket,
                $originalKey,
                $mime,
                $command->sizeBytes,
                $checksum,
                $fileRecord->createdAt,
            );
            foreach ($variants as $item) {
                /** @var ThumbnailSpec $spec */
                $spec = $item['spec'];
                $rendered = $item['rendered'];
                $objectId = $this->files->insertObject(new ObjectRecord(0, $fileRecord->id, 'variant', $target->bucket, $item['key'], $rendered->contentType, $rendered->sizeBytes, null, $fileRecord->createdAt));
                $variantRecord = new VariantRecord(0, $fileRecord->id, $objectId, $this->keys->variantName($spec->width, $spec->height, $spec->fit, $spec->format), $spec->width, $spec->height, $spec->fit, $spec->format, $fileRecord->createdAt);
                $this->files->insertVariant($variantRecord);
                $variantViews[] = new VariantView($variantRecord, new ObjectRecord($objectId, $fileRecord->id, 'variant', $target->bucket, $item['key'], $rendered->contentType, $rendered->sizeBytes, null, $fileRecord->createdAt));
            }
            if ($idempotencyRecord !== null) {
                $this->idempotency->insert($idempotencyRecord);
            }
        });

        return new FileView($fileRecord, $originalRecord, $variantViews);
    }

    public function resolveUrl(ResolveUrlQuery $query): UrlResult
    {
        return $this->resolveSelected($query, false);
    }

    public function downloadUrl(ResolveUrlQuery $query): UrlResult
    {
        return $this->resolveSelected($query, true);
    }

    public function delete(string $fileId): void
    {
        try { FileId::assertValid($fileId); } catch (InvalidInputException $e) { throw new InvalidInputException('File ID is invalid', 400, $e); }
        $file = $this->files->find($fileId);
        if ($file === null) throw new NotFoundException('File not found');

        // Recheck immediately before the database delete to reduce the FK race window.
        $count = $this->references->countFor($fileId);
        if ($count > 0) throw new ConflictException("file is still referenced ({$count})");

        $objects = $this->files->objectsOf($fileId);
        try {
            $this->transactions->run(function () use ($fileId): void {
                if (!$this->files->delete($fileId)) {
                    throw new NotFoundException('File not found');
                }
            });
        } catch (PDOException $e) {
            $driverCode = isset($e->errorInfo[1]) ? (string) $e->errorInfo[1] : '';
            if ($driverCode === '1451' || str_contains($e->getMessage(), '1451')) {
                $count = $this->references->countFor($fileId);
                throw new ConflictException("file is still referenced ({$count})", $e);
            }
            throw $e;
        }

        $grouped = [];
        foreach ($objects as $object) $grouped[$object->bucket][] = $object->key;
        foreach ($grouped as $bucket => $keys) {
            try { $this->storage->deleteMany($bucket, $keys); }
            catch (Throwable $e) { $this->logger->error('Object cleanup failed after database delete', ['bucket' => $bucket, 'keys' => $keys, 'exception' => $e]); }
        }
    }

    private function resolveSelected(ResolveUrlQuery $query, bool $download): UrlResult
    {
        try { FileId::assertValid($query->fileId); } catch (InvalidInputException $e) { throw new InvalidInputException('File ID is invalid', 400, $e); }
        $file = $this->files->find($query->fileId);
        if ($file === null) throw new NotFoundException('File not found');

        $variantProvided = $query->variant !== null;
        $sizeProvided = $query->width !== null || $query->height !== null || $query->fit !== null || $query->format !== null;
        if ($variantProvided && $sizeProvided) throw new InvalidInputException('Variant name cannot be combined with width, height, fit, or format');

        $object = null;
        if ($variantProvided) {
            if ($file->category !== Category::Image) throw new InvalidInputException('Variants are only available for images');
            $found = $this->files->findVariant($file->id, $query->variant);
            if ($found === null) throw new NotFoundException('Variant not found');
            $object = $found['object'];
        } elseif ($sizeProvided) {
            if ($query->width === null || $query->height === null || $query->fit === null || $query->format === null) throw new InvalidInputException('width, height, fit, and format are all required');
            if ($file->category !== Category::Image) throw new InvalidInputException('Variants are only available for images');
            $fit = Fit::fromInput($query->fit);
            $format = ImageFormat::fromInput($query->format);
            $name = $this->keys->variantName($query->width, $query->height, $fit, $format);
            $found = $this->files->findVariant($file->id, $name);
            if ($found === null) throw new NotFoundException('Variant not found');
            $object = $found['object'];
        } else {
            $object = $this->files->originalOf($file->id);
            if ($object === null) throw new NotFoundException('Original object not found');
        }

        $profile = $this->profiles->find($file->tenantId);
        $target = $this->targets->resolve($profile, $this->defaults);
        $decision = $download ? $this->urls->forDownload() : $this->urls->decide($file->category, $file->visibility, $target, $query->forcePresign);

        if ($decision->kind->value === 'cdn') {
            return new UrlResult($this->urls->cdnUrl((string) $decision->cdnDomain, $object->key), 'cdn', null);
        }

        $ttl = $this->ttl->resolve($query->expiresIn);
        $expiresAt = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->modify("+{$ttl} seconds")->format('Y-m-d\TH:i:s\Z');
        $contentType = $file->category === Category::Image ? $object->contentType : null;
        $filename = null;
        if ($query->disposition === Disposition::Attachment) {
            $filename = $file->title !== null && trim($file->title) !== ''
                ? $this->sanitizeTitle($file->title) . '.' . $this->keyExtension($object->key)
                : basename($object->key);
        }
        $url = $this->storage->presignGet($object->bucket, $object->key, $ttl, $query->disposition, $contentType, $filename);
        return new UrlResult($url, 'presigned', $expiresAt);
    }

    /** @param array<string,list<string>> $uploaded */
    private function cleanupUploaded(array $uploaded): void
    {
        foreach ($uploaded as $bucket => $keys) {
            try { $this->storage->deleteMany($bucket, array_values(array_unique($keys))); }
            catch (Throwable $e) { $this->logger->error('Upload rollback cleanup failed', ['bucket' => $bucket, 'keys' => $keys, 'exception' => $e]); }
        }
    }

    private function sanitizeTitle(string $title): string
    {
        $title = preg_replace('/[\\r\\n"\\/\\\\]/', '-', $title) ?? 'download';
        $title = trim($title);
        return $title !== '' ? substr($title, 0, 200) : 'download';
    }

    private function keyExtension(string $key): string
    {
        $base = basename($key);
        $dot = strrpos($base, '.');
        return $dot === false ? 'bin' : strtolower(substr($base, $dot + 1));
    }

    private function clientExtension(string $clientFilename): string
    {
        $base = basename($clientFilename);
        $dot = strrpos($base, '.');
        return $dot === false ? '' : strtolower(substr($base, $dot + 1));
    }
}

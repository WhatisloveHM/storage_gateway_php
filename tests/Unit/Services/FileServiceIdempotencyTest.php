<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Domain\Category;
use App\Domain\Exception\IdempotencyConflictException;
use App\Domain\Exception\InvalidInputException;
use App\Domain\Model\FileRecord;
use App\Domain\Model\IdempotencyRecord;
use App\Domain\Model\ObjectRecord;
use App\Domain\StorageDefaults;
use App\Domain\StorageKeyBuilder;
use App\Domain\StorageTargetResolver;
use App\Domain\TtlPolicy;
use App\Domain\UrlResolver;
use App\Domain\Visibility;
use App\Infrastructure\Storage\ImageProcessor;
use App\Services\FileService;
use App\Services\UploadCommand;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use PDOException;
use Tests\Support\CollectingLogger;
use Tests\Support\FixedClock;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryFileRepository;
use Tests\Support\InMemoryIdempotencyRepository;
use Tests\Support\InMemoryObjectStorage;
use Tests\Support\InMemoryReferenceRepository;
use Tests\Support\InMemoryTenantProfileRepository;
use Tests\Support\SequenceIdGenerator;

final class FileServiceIdempotencyTest extends TestCase
{
    public function testReplayReturnsExistingViewWithoutAdditionalPuts(): void
    {
        [$service, $storage] = $this->service();
        $path = $this->temporaryFile('original');
        $command = $this->command($path);

        try {
            $created = $service->upload($command, 'upload-1');
            $putCount = $storage->putCount;

            $replayed = $service->upload($command, 'upload-1');

            self::assertSame(201, $created->statusCode);
            self::assertSame(200, $replayed->statusCode);
            self::assertSame($created->file->id, $replayed->file->id);
            self::assertSame($putCount, $storage->putCount);
        } finally {
            @unlink($path);
        }
    }

    public function testDifferentPayloadWithSameKeyConflictsBeforeUploading(): void
    {
        [$service, $storage] = $this->service();
        $firstPath = $this->temporaryFile('original');
        $differentPath = $this->temporaryFile('changed');

        try {
            $service->upload($this->command($firstPath), 'upload-1');
            $putCount = $storage->putCount;

            try {
                $service->upload($this->command($differentPath), 'upload-1');
                self::fail('Expected an idempotency conflict');
            } catch (IdempotencyConflictException) {
                self::assertSame($putCount, $storage->putCount);
            }
        } finally {
            @unlink($firstPath);
            @unlink($differentPath);
        }
    }

    public function testInvalidKeyIsRejectedBeforeUploading(): void
    {
        [$service, $storage] = $this->service();
        $path = $this->temporaryFile('original');

        try {
            try {
                $service->upload($this->command($path), "invalid\nkey");
                self::fail('Expected an invalid idempotency key');
            } catch (InvalidInputException) {
                self::assertSame(0, $storage->putCount);
            }
        } finally {
            @unlink($path);
        }
    }

    public function testUniqueKeyRaceCleansUploadedObjectsAndReturnsWinner(): void
    {
        [$service, $storage, $files, $idempotency] = $this->service();
        $path = $this->temporaryFile('original');
        $command = $this->command($path);
        $winnerId = str_repeat('f', 32);
        $now = new DateTimeImmutable('2026-03-01T00:00:00Z');
        $files->insert(new FileRecord($winnerId, 'tenant', null, Category::Document, Visibility::Public, 'doc', null, $now, $now));
        $files->insertObject(new ObjectRecord(0, $winnerId, 'original', 'shared', 'winner.txt', 'text/plain', 8, null, $now));
        $idempotency->insertHook = static function (IdempotencyRecord $attempt, InMemoryIdempotencyRepository $repository) use ($winnerId): void {
            $repository->records['tenant' . "\0" . $attempt->idemKey] = new IdempotencyRecord(
                $attempt->tenantId,
                $attempt->idemKey,
                $attempt->requestSha256,
                $winnerId,
                $attempt->createdAt,
            );
            throw new PDOException('Duplicate idempotency key', 1062);
        };

        try {
            $result = $service->upload($command, 'upload-race');

            self::assertSame($winnerId, $result->file->id);
            self::assertSame(200, $result->statusCode);
            self::assertSame(1, $storage->putCount);
            self::assertCount(1, $storage->deletes);
        } finally {
            @unlink($path);
        }
    }

    private function service(): array
    {
        $files = new InMemoryFileRepository();
        $idempotency = new InMemoryIdempotencyRepository();
        $storage = new InMemoryObjectStorage();
        $references = new InMemoryReferenceRepository();
        $service = new FileService(
            $files,
            $idempotency,
            $references,
            new InMemoryTenantProfileRepository(),
            new ImmediateTransactionRunner(),
            $storage,
            new ImageProcessor(),
            new FixedClock(new DateTimeImmutable('2026-03-01T00:00:00Z')),
            new SequenceIdGenerator(),
            new StorageKeyBuilder('tenants'),
            new StorageTargetResolver(),
            new StorageDefaults('shared', null, false, 'us-east-1'),
            new UrlResolver(),
            new TtlPolicy(3600, 86400),
            new CollectingLogger(),
            [],
            10_000_000,
        );

        return [$service, $storage, $files, $idempotency];
    }

    private function command(string $path): UploadCommand
    {
        return new UploadCommand(
            'tenant',
            null,
            Category::Document,
            Visibility::Public,
            'doc',
            null,
            false,
            $path,
            'doc.txt',
            (int) filesize($path),
        );
    }

    private function temporaryFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sgidem') ?: self::fail('Could not create fixture');
        file_put_contents($path, $contents);
        return $path;
    }
}

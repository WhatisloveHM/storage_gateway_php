<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Domain\Exception\ConflictException;
use App\Domain\Exception\InvalidInputException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Category;
use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\StorageDefaults;
use App\Domain\StorageKeyBuilder;
use App\Domain\StorageTargetResolver;
use App\Domain\ThumbnailSpec;
use App\Domain\TtlPolicy;
use App\Domain\UrlResolver;
use App\Domain\Visibility;
use App\Domain\Model\FileRecord;
use App\Domain\Model\ObjectRecord;
use App\Domain\Model\VariantRecord;
use App\Infrastructure\Storage\ImageProcessor;
use App\Services\FileService;
use PHPUnit\Framework\TestCase;
use Tests\Support\CollectingLogger;
use Tests\Support\FixedClock;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryFileRepository;
use Tests\Support\InMemoryIdempotencyRepository;
use Tests\Support\InMemoryObjectStorage;
use Tests\Support\InMemoryReferenceRepository;
use Tests\Support\InMemoryTenantProfileRepository;
use Tests\Support\SequenceIdGenerator;

final class FileServiceDeleteTest extends TestCase
{
    private function setupService(?string $bucket = null): array
    {
        $storage = new InMemoryObjectStorage();
        $refs = new InMemoryReferenceRepository();
        $files = new InMemoryFileRepository($refs);
        $profiles = new InMemoryTenantProfileRepository();
        $logger = new CollectingLogger();
        $clock = new FixedClock(new \DateTimeImmutable('2026-02-01T00:00:00Z'));
        $service = new FileService($files, new InMemoryIdempotencyRepository(), $refs, new InMemoryTenantProfileRepository(), new ImmediateTransactionRunner(), $storage, new ImageProcessor(), $clock, new SequenceIdGenerator(), new StorageKeyBuilder('tenants'), new StorageTargetResolver(), new StorageDefaults($bucket ?? 'shared', null, false, 'us-east-1'), new UrlResolver(), new TtlPolicy(3600, 86400), $logger, [], 10_000_000);
        return [$service, $storage, $files, $refs, $logger];
    }

    private function insertFile(InMemoryFileRepository $files, string $id, string $bucket = 'shared'): void
    {
        $now = new \DateTimeImmutable('2026-02-01T00:00:00Z');
        $files->insert(new FileRecord($id, 'tenant', null, Category::Image, Visibility::Public, 'photo', null, $now, $now));
        $originalId = $files->insertObject(new ObjectRecord(0, $id, 'original', $bucket, 'tenants/tenant/images/o/2026/02/' . $id . '.png', 'image/png', 10, 'hash', $now));
        $variantId = $files->insertObject(new ObjectRecord(0, $id, 'variant', $bucket, 'tenants/tenant/images/v/2026/02/' . $id . '/200x200_cover_webp.webp', 'image/webp', 10, null, $now));
        $files->insertVariant(new VariantRecord(0, $id, $variantId, '200x200_cover_webp', 200, 200, Fit::Cover, ImageFormat::Webp, $now));
    }

    public function testUnknownAndMalformedIds(): void
    {
        [$service] = $this->setupService();
        $this->expectException(NotFoundException::class);
        $service->delete(str_repeat('a', 32));
    }

    public function testMalformedIdIsInvalid(): void
    {
        [$service] = $this->setupService();
        $this->expectException(InvalidInputException::class);
        $service->delete('bad');
    }

    public function testReferenceConflictLeavesDatabaseAndStorageUntouched(): void
    {
        [$service, $storage, $files, $refs] = $this->setupService();
        $id = str_repeat('a', 32);
        $this->insertFile($files, $id);
        $storage->objects['shared/original'] = 'data';
        $refs->addReference($id);
        try {
            $service->delete($id);
            self::fail('Expected conflict');
        } catch (ConflictException $e) {
            self::assertStringContainsString('(1)', $e->getMessage());
        }
        self::assertArrayHasKey($id, $files->files);
        self::assertSame([], $storage->deletes);
    }

    public function testDeleteRemovesOriginalAndVariantsFromDedicatedBucket(): void
    {
        [$service, $storage, $files, $refs] = $this->setupService('shared');
        $id = str_repeat('b', 32);
        $this->insertFile($files, $id, 'dedicated-bucket');
        $original = $files->objects[$id][0];
        $variant = $files->objects[$id][1];
        $storage->objects['dedicated-bucket/' . $original->key] = 'o';
        $storage->objects['dedicated-bucket/' . $variant->key] = 'v';

        $service->delete($id);

        self::assertArrayNotHasKey($id, $files->files);
        self::assertSame('dedicated-bucket', $storage->deletes[0]['bucket']);
        self::assertCount(2, $storage->deletes);

        $serviceSecond = $service;
        try {
            $serviceSecond->delete($id);
            self::fail('Expected not found');
        } catch (NotFoundException) {
            self::assertTrue(true);
        }
    }

    public function testFkRaceConflictLeavesStorageUntouched(): void
    {
        [$service, $storage, $files, $refs] = $this->setupService();
        $id = str_repeat('c', 32);
        $this->insertFile($files, $id);
        $refs->simulateFkRaceOnDelete();
        try {
            $service->delete($id);
            self::fail('Expected conflict');
        } catch (ConflictException $e) {
            self::assertStringContainsString('(0)', $e->getMessage());
        }
        self::assertArrayHasKey($id, $files->files);
        self::assertSame([], $storage->deletes);
    }

    public function testDeleteReturningFalseThrowsNotFoundBeforeStorageCleanup(): void
    {
        [$service, $storage, $files] = $this->setupService();
        $id = str_repeat('e', 32);
        $this->insertFile($files, $id);
        $storage->objects['shared/original'] = 'data';
        $files->deleteReturnsFalse = true;

        try {
            $service->delete($id);
            self::fail('Expected not found');
        } catch (NotFoundException) {
            self::assertArrayHasKey($id, $files->files);
            self::assertSame([], $storage->deletes);
        }
    }

    public function testStorageFailureAfterCommitSucceedsAndLogsBucketKeys(): void
    {
        [$service, $storage, $files, $refs, $logger] = $this->setupService();
        $id = str_repeat('d', 32);
        $this->insertFile($files, $id);
        $storage->failOnDelete();

        $service->delete($id);

        self::assertArrayNotHasKey($id, $files->files);
        $matching = array_values(array_filter($logger->records, static fn (array $r): bool => $r['message'] === 'Object cleanup failed after database delete'));
        self::assertCount(1, $matching);
        self::assertSame('shared', $matching[0]['context']['bucket']);
        self::assertNotEmpty($matching[0]['context']['keys']);
    }
}

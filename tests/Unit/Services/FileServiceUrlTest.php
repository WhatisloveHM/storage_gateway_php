<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Domain\Category;
use App\Domain\Disposition;
use App\Domain\Exception\InvalidInputException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\StorageDefaults;
use App\Domain\StorageKeyBuilder;
use App\Domain\StorageMode;
use App\Domain\StorageTargetResolver;
use App\Domain\TenantProfile;
use App\Domain\TtlPolicy;
use App\Domain\UrlResolver;
use App\Domain\Visibility;
use App\Domain\Model\FileRecord;
use App\Domain\Model\ObjectRecord;
use App\Domain\Model\VariantRecord;
use App\Infrastructure\Storage\ImageProcessor;
use App\Services\FileService;
use App\Services\ResolveUrlQuery;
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

final class FileServiceUrlTest extends TestCase
{
    private function createService(array $profiles = [], StorageDefaults $defaults = null): array
    {
        $storage = new InMemoryObjectStorage();
        $files = new InMemoryFileRepository();
        $refs = new InMemoryReferenceRepository();
        $profileRepo = new InMemoryTenantProfileRepository($profiles);
        $logger = new CollectingLogger();
        $clock = new FixedClock(new \DateTimeImmutable('2026-02-01T00:00:00Z'));
        $defaults ??= new StorageDefaults('shared', 'cdn.example', true, 'us-east-1');
        $service = new FileService($files, new InMemoryIdempotencyRepository(), $refs, $profileRepo, new ImmediateTransactionRunner(), $storage, new ImageProcessor(), $clock, new SequenceIdGenerator(), new StorageKeyBuilder('tenants'), new StorageTargetResolver(), $defaults, new UrlResolver(), new TtlPolicy(3600, 86400), $logger, [], 10_000_000);
        return [$service, $storage, $files, $profileRepo];
    }

    private function insertFile(InMemoryFileRepository $files, string $id, Category $category = Category::Image, Visibility $visibility = Visibility::Public, string $bucket = 'object-bucket', string $tenant = 'tenant', string $title = 'photo'): void
    {
        $now = new \DateTimeImmutable('2026-02-01T00:00:00Z');
        $files->insert(new FileRecord($id, $tenant, null, $category, $visibility, $title, null, $now, $now));
        $originalKey = $category === Category::Image ? 'tenants/tenant/images/o/2026/02/' . $id . '.png' : 'tenants/tenant/docs/o/2026/02/' . $id . '.pdf';
        $originalId = $files->insertObject(new ObjectRecord(0, $id, 'original', $bucket, $originalKey, $category === Category::Image ? 'image/png' : 'application/pdf', 10, 'hash', $now));
        if ($category === Category::Image) {
            $variantKey = 'tenants/tenant/images/v/2026/02/' . $id . '/w200_h200_fit-cover.webp';
            $variantId = $files->insertObject(new ObjectRecord(0, $id, 'variant', $bucket, $variantKey, 'image/webp', 10, null, $now));
            $files->insertVariant(new VariantRecord(0, $id, $variantId, 'w200_h200_fit-cover.webp', 200, 200, Fit::Cover, ImageFormat::Webp, $now));
        }
    }

    private function query(string $id, ?string $variant = null, ?int $width = null, ?int $height = null, ?string $fit = null, ?string $format = null, ?int $expires = null, bool $force = false, Disposition $disposition = Disposition::Inline): ResolveUrlQuery
    {
        return new ResolveUrlQuery($id, $variant, $width, $height, $fit, $format, $disposition, $expires, $force);
    }

    public function testCdnPresignAndVisibilityMatrix(): void
    {
        [$service, $storage, $files] = $this->createService();
        $id = str_repeat('a', 32);
        $this->insertFile($files, $id);
        $cdn = $service->resolveUrl($this->query($id));
        self::assertSame('cdn', $cdn->kind);
        self::assertSame('https://cdn.example/tenants/tenant/images/o/2026/02/' . $id . '.png', $cdn->url);

        $presigned = $service->resolveUrl($this->query($id, force: true));
        self::assertSame('presigned', $presigned->kind);

        $id2 = str_repeat('b', 32);
        $this->insertFile($files, $id2, Category::Image, Visibility::TenantPrivate);
        self::assertSame('presigned', $service->resolveUrl($this->query($id2))->kind);

        $id3 = str_repeat('c', 32);
        $this->insertFile($files, $id3, Category::Document);
        self::assertSame('presigned', $service->resolveUrl($this->query($id3))->kind);
    }

    public function testCdnEnabledWithoutDomainAndProfileOverrides(): void
    {
        [$service, $storage, $files] = $this->createService([], new StorageDefaults('shared', null, true, 'us-east-1'));
        $id = str_repeat('9', 32);
        $this->insertFile($files, $id);
        self::assertSame('presigned', $service->resolveUrl($this->query($id))->kind);
    }

    public function testProfileCdnOverridesGlobalFlagBothWays(): void
    {
        $profileOn = new TenantProfile('tenant-on', 'standard', StorageMode::Shared, 'us-east-1', 'shared', null, 'cdn-on.example', null, true);
        [$service, $storage, $files] = $this->createService([$profileOn], new StorageDefaults('shared', null, false, 'us-east-1'));
        $id = str_repeat('d', 32);
        $this->insertFile($files, $id, tenant: 'tenant-on');
        self::assertSame('cdn', $service->resolveUrl($this->query($id))->kind);

        $profileOff = new TenantProfile('tenant-off', 'standard', StorageMode::Shared, 'us-east-1', 'shared', null, 'cdn-off.example', null, false);
        [$service2, $storage2, $files2] = $this->createService([$profileOff], new StorageDefaults('shared', 'global.example', true, 'us-east-1'));
        $id2 = str_repeat('e', 32);
        $this->insertFile($files2, $id2, tenant: 'tenant-off');
        self::assertSame('presigned', $service2->resolveUrl($this->query($id2))->kind);
    }

    public function testVariantByNameAndByDimensionsMatch(): void
    {
        [$service, $storage, $files] = $this->createService();
        $id = str_repeat('f', 32);
        $this->insertFile($files, $id);
        $byName = $service->resolveUrl($this->query($id, variant: 'w200_h200_fit-cover.webp'));
        $bySize = $service->resolveUrl($this->query($id, width: 200, height: 200, fit: 'cover', format: 'webp'));
        self::assertSame($byName->url, $bySize->url);
        self::assertSame($byName->kind, $bySize->kind);
    }

    public function testVariantValidationAndMissingVariant(): void
    {
        [$service, $storage, $files] = $this->createService();
        $id = str_repeat('1', 32);
        $this->insertFile($files, $id);
        try { $service->resolveUrl($this->query($id, variant: 'w200_h200_fit-cover.webp', width: 200)); self::fail(); } catch (InvalidInputException) { self::assertTrue(true); }
        try { $service->resolveUrl($this->query($id, width: 200, height: 200)); self::fail(); } catch (InvalidInputException) { self::assertTrue(true); }

        $idDoc = str_repeat('2', 32);
        $this->insertFile($files, $idDoc, Category::Document);
        try { $service->resolveUrl($this->query($idDoc, variant: 'x')); self::fail(); } catch (InvalidInputException) { self::assertTrue(true); }

        try { $service->resolveUrl($this->query($id, variant: 'unknown')); self::fail(); } catch (NotFoundException) { self::assertTrue(true); }
    }

    public function testDownloadAlwaysPresignedAndPresignUsesStoredBucketAndAttachmentFilename(): void
    {
        [$service, $storage, $files] = $this->createService();
        $id = str_repeat('3', 32);
        $this->insertFile($files, $id, Category::Image, Visibility::Public, 'stored-bucket', 'tenant', "bad\r\nname/../photo");
        $result = $service->downloadUrl($this->query($id, disposition: Disposition::Attachment));
        self::assertSame('presigned', $result->kind);
        self::assertSame('stored-bucket', $storage->presigns[0]['bucket']);
        self::assertSame('image/png', $storage->presigns[0]['contentType']);
        self::assertSame('bad--name-..-photo.png', $storage->presigns[0]['filename']);
    }

    public function testPresignProfileChangedAndTtlCases(): void
    {
        [$service, $storage, $files, $profiles] = $this->createService();
        $id = str_repeat('4', 32);
        $this->insertFile($files, $id);
        $profiles->put(new TenantProfile('tenant', 'standard', StorageMode::Shared, 'us-east-1', 'changed-bucket', null, null, null, false));

        $default = $service->resolveUrl($this->query($id));
        self::assertSame('presigned', $default->kind);
        self::assertSame('object-bucket', $storage->presigns[0]['bucket']);
        self::assertSame(3600, $storage->presigns[0]['ttl']);

        $explicit = $service->resolveUrl($this->query($id, expires: 100));
        self::assertSame(100, $storage->presigns[1]['ttl']);
        $capped = $service->resolveUrl($this->query($id, expires: 999999));
        self::assertSame(86400, $storage->presigns[2]['ttl']);
        try { $service->resolveUrl($this->query($id, expires: 0)); self::fail(); } catch (InvalidInputException) { self::assertTrue(true); }
    }
}

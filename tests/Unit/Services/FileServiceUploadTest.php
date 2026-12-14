<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Domain\Category;
use App\Domain\Exception\MisconfiguredTenantException;
use App\Domain\Exception\PayloadTooLargeException;
use App\Domain\Exception\UnsupportedMediaTypeException;
use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\StorageDefaults;
use App\Domain\StorageKeyBuilder;
use App\Domain\StorageMode;
use App\Domain\TenantProfile;
use App\Domain\StorageTargetResolver;
use App\Domain\ThumbnailSpec;
use App\Domain\TtlPolicy;
use App\Domain\UrlResolver;
use App\Domain\Visibility;
use App\Infrastructure\Storage\ImageProcessor;
use App\Services\FileService;
use App\Services\UploadCommand;
use PHPUnit\Framework\TestCase;
use Tests\Support\CollectingLogger;
use Tests\Support\FixedClock;
use Tests\Support\ImageFixtures;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryFileRepository;
use Tests\Support\InMemoryIdempotencyRepository;
use Tests\Support\InMemoryObjectStorage;
use Tests\Support\InMemoryReferenceRepository;
use Tests\Support\InMemoryTenantProfileRepository;
use Tests\Support\SequenceIdGenerator;

final class FileServiceUploadTest extends TestCase
{
    private function service(array $thumbnailSpecs = [], string $now = '2026-01-31T23:59:59Z'): array
    {
        $clock = new FixedClock(new \DateTimeImmutable($now));
        $storage = new InMemoryObjectStorage();
        $files = new InMemoryFileRepository();
        $refs = new InMemoryReferenceRepository();
        $profiles = new InMemoryTenantProfileRepository();
        $logger = new CollectingLogger();
        $service = new FileService($files, new InMemoryIdempotencyRepository(), $refs, $profiles, new ImmediateTransactionRunner(), $storage, new ImageProcessor(), $clock, new SequenceIdGenerator(), new StorageKeyBuilder('tenants'), new StorageTargetResolver(), new StorageDefaults('shared', null, false, 'us-east-1'), new UrlResolver(), new TtlPolicy(3600, 86400), $logger, $thumbnailSpecs, 10_000_000);
        return [$service, $storage, $files, $clock, $refs, $profiles, $logger];
    }

    public function testImageUploadStoresOriginalAndVariantsAtUtcMonth(): void
    {
        if (!function_exists('imagepng')) self::markTestSkipped('GD is required');
        [$service, $storage] = $this->service([new ThumbnailSpec(200, 200, Fit::Cover, ImageFormat::Webp)]);
        $path = ImageFixtures::png();
        try {
            $view = $service->upload(new UploadCommand('tenant', null, Category::Image, Visibility::Public, 'photo', null, true, $path, 'photo.png', filesize($path)));
            self::assertSame('tenants/tenant/images/o/2026/01/00000000000000000000000000000001.png', $view->original->key);
            self::assertCount(1, $view->variants);
            self::assertStringContainsString('/2026/01/00000000000000000000000000000001/', $view->variants[0]->object->key);
        } finally { @unlink($path); }
    }

    public function testDocumentUploadUsesDocumentKeyAndNoVariants(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'sgdoc') ?: self::fail();
        file_put_contents($path, 'hello');
        [$service, $storage] = $this->service([new ThumbnailSpec(200, 200, Fit::Cover, ImageFormat::Webp)]);
        try {
            $view = $service->upload(new UploadCommand('tenant', null, Category::Document, Visibility::TenantPrivate, 'doc', null, true, $path, 'doc.pdf', filesize($path)));
            self::assertSame(201, $view->statusCode);
            self::assertStringContainsString('tenants/tenant/docs/', $view->original->key);
            self::assertCount(0, $view->variants);
        } finally { @unlink($path); }
    }

    public function testDbFailureAfterPutDeletesEveryUploadedKey(): void
    {
        [$service, $storage, $files] = $this->service();
        $files->insertFailure = new \RuntimeException('Injected DB failure');
        $path = tempnam(sys_get_temp_dir(), 'sgdb') ?: self::fail();
        file_put_contents($path, 'hello');
        try {
            $service->upload(new UploadCommand('tenant', null, Category::Document, Visibility::Public, 'doc', null, false, $path, 'doc.txt', filesize($path)));
            self::fail('Expected DB failure');
        } catch (\RuntimeException $e) {
            self::assertSame('Injected DB failure', $e->getMessage());
            self::assertCount(1, $storage->deletes);
        } finally { @unlink($path); }
    }

    public function testSecondThumbnailFailureDeletesOriginalAndFirstVariant(): void
    {
        if (!function_exists('imagepng')) self::markTestSkipped('GD is required');
        [$service, $storage] = $this->service([
            new ThumbnailSpec(200, 200, Fit::Cover, ImageFormat::Webp),
            new ThumbnailSpec(800, 0, Fit::Inside, ImageFormat::Png),
        ]);
        $storage->failOnPutNumber(3);
        $path = ImageFixtures::png();
        try {
            $service->upload(new UploadCommand('tenant', null, Category::Image, Visibility::Public, 'photo', null, true, $path, 'photo.png', filesize($path)));
            self::fail('Expected put failure');
        } catch (\RuntimeException $e) {
            self::assertSame('Injected object put failure', $e->getMessage());
            self::assertGreaterThanOrEqual(2, count($storage->deletes));
        } finally { @unlink($path); }
    }

    public function testCompensationFailureIsLoggedAndOriginalErrorIsRethrown(): void
    {
        [$service, $storage, $files, $clock, $refs, $profiles, $logger] = $this->service();
        $storage->failOnPutNumber(1);
        $storage->failOnDelete();
        $path = tempnam(sys_get_temp_dir(), 'sgcomp') ?: self::fail();
        file_put_contents($path, 'hello');
        try {
            $service->upload(new UploadCommand('tenant', null, Category::Document, Visibility::Public, 'doc', null, false, $path, 'doc.txt', filesize($path)));
            self::fail('Expected put failure');
        } catch (\RuntimeException $e) {
            self::assertSame('Injected object put failure', $e->getMessage());
        }
        $matching = array_values(array_filter($logger->records, static fn (array $r): bool => $r['message'] === 'Upload rollback cleanup failed'));
        self::assertNotEmpty($matching);
        @unlink($path);
    }

    public function testDedicatedProfileWithoutBucketUploadsNothing(): void
    {
        [$service, $storage, $files, $clock, $refs, $profiles] = $this->service();
        $profiles->put(new TenantProfile('tenant', 'premium', StorageMode::Dedicated, 'us-east-1', null, null, null, null, true));
        $path = tempnam(sys_get_temp_dir(), 'sgded') ?: self::fail();
        file_put_contents($path, 'hello');
        try {
            $service->upload(new UploadCommand('tenant', null, Category::Document, Visibility::Public, 'doc', null, false, $path, 'doc.txt', filesize($path)));
            self::fail('Expected misconfiguration');
        } catch (MisconfiguredTenantException) {
            self::assertSame([], $storage->objects);
            self::assertSame([], $storage->puts);
        } finally { @unlink($path); }
    }

    public function testPngNamedTextAndPhpExtensionAreRejected(): void
    {
        [$service] = $this->service();
        $text = tempnam(sys_get_temp_dir(), 'sgtext') ?: self::fail();
        file_put_contents($text, 'plain text');
        try {
            $service->upload(new UploadCommand('tenant', null, Category::Image, Visibility::Public, 'fake', null, false, $text, 'fake.png', filesize($text)));
            self::fail('Expected unsupported image');
        } catch (UnsupportedMediaTypeException) { self::assertTrue(true); }
        @unlink($text);

        $plain = tempnam(sys_get_temp_dir(), 'sgphp') ?: self::fail();
        file_put_contents($plain, 'hello');
        try {
            $service->upload(new UploadCommand('tenant', null, Category::Other, Visibility::Public, 'bad', null, false, $plain, 'bad.php', filesize($plain)));
            self::fail('Expected blocked extension');
        } catch (UnsupportedMediaTypeException) { self::assertTrue(true); }
        @unlink($plain);
    }

    public function testSizeOverLimitIsRejectedBeforeUpload(): void
    {
        [$service, $storage] = $this->service();
        $path = tempnam(sys_get_temp_dir(), 'sgsize') ?: self::fail();
        file_put_contents($path, 'hello');
        try {
            $service->upload(new UploadCommand('tenant', null, Category::Document, Visibility::Public, 'doc', null, false, $path, 'doc.txt', 10_000_001));
            self::fail('Expected payload too large');
        } catch (PayloadTooLargeException) { self::assertSame([], $storage->puts); }
        @unlink($path);
    }

    public function testUtcMonthBoundaryAndVariantCreatedAt(): void
    {
        if (!function_exists('imagepng')) self::markTestSkipped('GD is required');
        foreach ([['2026-01-31T23:59:59Z', '2026/01'], ['2026-02-01T00:00:00Z', '2026/02']] as [$now, $folder]) {
            [$service, $storage] = $this->service([new ThumbnailSpec(200, 200, Fit::Cover, ImageFormat::Webp)], $now);
            $path = ImageFixtures::png();
            try {
                $view = $service->upload(new UploadCommand('tenant', null, Category::Image, Visibility::Public, 'photo', null, true, $path, 'photo.png', filesize($path)));
                self::assertStringContainsString('/' . $folder . '/', $view->original->key);
                self::assertStringContainsString('/' . $folder . '/', $view->variants[0]->object->key);
                self::assertEquals($view->original->createdAt, $view->variants[0]->variant->createdAt);
            } finally { @unlink($path); }
        }
    }
}

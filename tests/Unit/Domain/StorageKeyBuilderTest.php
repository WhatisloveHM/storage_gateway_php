<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Category;
use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\Exception\InvalidInputException;
use App\Domain\StorageKeyBuilder;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StorageKeyBuilderTest extends TestCase
{
    private const ID = '0123456789abcdef0123456789abcdef';

    public static function patternProvider(): array
    {
        $date = new DateTimeImmutable('2026-03-15T12:00:00Z');
        return [
            'image original' => ['tenants', Category::Image, 'jpg', null, 'tenants/t1/images/o/2026/03/' . self::ID . '.jpg'],
            'document' => ['tenants', Category::Document, 'pdf', null, 'tenants/t1/docs/2026/03/' . self::ID . '.pdf'],
            'invoice' => ['tenants', Category::Invoice, 'pdf', null, 'tenants/t1/invoices/2026/03/' . self::ID . '.pdf'],
            'other' => ['tenants', Category::Other, 'txt', null, 'tenants/t1/other/2026/03/' . self::ID . '.txt'],
            'custom prefix' => ['files', Category::Document, 'pdf', null, 'files/t1/docs/2026/03/' . self::ID . '.pdf'],
            'slash prefix' => ['/tenants/', Category::Document, 'pdf', null, 'tenants/t1/docs/2026/03/' . self::ID . '.pdf'],
        ];
    }

    #[DataProvider('patternProvider')]
    public function testOriginalPatterns(string $prefix, Category $category, string $ext, ?array $unused, string $expected): void
    {
        $key = (new StorageKeyBuilder($prefix))->original('t1', $category, self::ID, $ext, new DateTimeImmutable('2026-03-15T12:00:00Z'));
        $this->assertSame($expected, $key);
    }

    public static function utcProvider(): array
    {
        return [
            ['2026-01-31T23:59:59Z', '2026', '01'],
            ['2026-02-01T00:00:00Z', '2026', '02'],
            ['2026-12-31T23:59:59Z', '2026', '12'],
            ['2027-01-01T00:00:00Z', '2027', '01'],
            ['2026-02-01T00:30:00+02:00', '2026', '01'],
            ['2026-01-31T23:30:00-05:00', '2026', '02'],
            ['2026-03-01T00:00:00Z', '2026', '03'],
        ];
    }

    #[DataProvider('utcProvider')]
    public function testUtcDateFolders(string $input, string $year, string $month): void
    {
        $key = (new StorageKeyBuilder())->original('t1', Category::Document, self::ID, 'pdf', new DateTimeImmutable($input));
        $this->assertStringContainsString('/' . $year . '/' . $month . '/', $key);
    }

    public function testVariantPatternAndVariantName(): void
    {
        $key = (new StorageKeyBuilder())->variant('t1', self::ID, new DateTimeImmutable('2026-03-15T12:00:00Z'), 200, 200, Fit::Cover, ImageFormat::Webp);
        $this->assertSame('tenants/t1/images/v/2026/03/' . self::ID . '/w200_h200_fit-cover.webp', $key);
        $this->assertSame('w200_h200_fit-cover.webp', StorageKeyBuilder::variantName(200, 200, Fit::Cover, ImageFormat::Webp));
        $this->assertSame(StorageKeyBuilder::variantName(200, 200, Fit::Cover, ImageFormat::Webp), substr(strrchr($key, '/') ?: '', 1));
    }

    public function testVariantHeightZero(): void
    {
        $key = (new StorageKeyBuilder())->variant('t1', self::ID, new DateTimeImmutable('2026-03-15T12:00:00Z'), 800, 0, Fit::Inside, ImageFormat::Jpeg);
        $this->assertStringEndsWith('/w800_h0_fit-inside.jpeg', $key);
    }

    public function testOriginalImageAndDocumentSegments(): void
    {
        $builder = new StorageKeyBuilder();
        $date = new DateTimeImmutable('2026-03-15T12:00:00Z');
        $this->assertStringContainsString('/images/o/', $builder->original('t1', Category::Image, self::ID, 'jpg', $date));
        $this->assertStringNotContainsString('/o/', $builder->original('t1', Category::Document, self::ID, 'pdf', $date));
    }

    public function testExtensionsAreNormalized(): void
    {
        $builder = new StorageKeyBuilder();
        $date = new DateTimeImmutable('2026-03-15T12:00:00Z');
        $this->assertStringEndsWith('.jpg', $builder->original('t1', Category::Document, self::ID, 'JPG', $date));
        $this->assertStringEndsWith('.png', $builder->original('t1', Category::Document, self::ID, '.png', $date));
        $this->assertStringEndsWith('.bin', $builder->original('t1', Category::Document, self::ID, '', $date));
    }

    public function testRejections(): void
    {
        $builder = new StorageKeyBuilder();
        $date = new DateTimeImmutable('2026-03-15T12:00:00Z');

        foreach (['ABCDEF0123456789ABCDEF0123456789', '0123456789abcdef0123456789abcde', '0123456789abcdef0123456789abcdef0'] as $badId) {
            $this->assertThrowsInvalid(fn () => $builder->original('t1', Category::Document, $badId, 'pdf', $date));
        }
        foreach (['t/1', '..'] as $badTenant) {
            $this->assertThrowsInvalid(fn () => $builder->original($badTenant, Category::Document, self::ID, 'pdf', $date));
        }
        foreach (['../x', 'toolongextension1'] as $badExt) {
            $this->assertThrowsInvalid(fn () => $builder->original('t1', Category::Document, self::ID, $badExt, $date));
        }
        $this->assertThrowsInvalid(fn () => $builder->variant('t1', self::ID, $date, 0, 0, Fit::Cover, ImageFormat::Webp));
        $this->assertThrowsInvalid(fn () => new StorageKeyBuilder('/'));
    }

    private function assertThrowsInvalid(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected InvalidInputException');
        } catch (InvalidInputException) {
            $this->addToAssertionCount(1);
        }
    }
}

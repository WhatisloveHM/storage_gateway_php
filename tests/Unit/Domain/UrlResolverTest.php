<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Category;
use App\Domain\StorageTarget;
use App\Domain\UrlKind;
use App\Domain\UrlResolver;
use App\Domain\Visibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UrlResolverTest extends TestCase
{
    public static function matrixProvider(): array
    {
        $cases = [];
        foreach ([Category::Image, Category::Document, Category::Invoice, Category::Other] as $category) {
            foreach ([Visibility::Public, Visibility::TenantPrivate, Visibility::UserPrivate] as $visibility) {
                foreach ([true, false] as $cdnEnabled) {
                    foreach ([true, false] as $domainPresent) {
                        foreach ([true, false] as $forcePresign) {
                            $domain = $domainPresent ? 'cdn.example' : null;
                            $expected = $category === Category::Image
                                && $visibility === Visibility::Public
                                && $cdnEnabled
                                && $domainPresent
                                && !$forcePresign
                                ? UrlKind::Cdn
                                : UrlKind::Presigned;
                            $cases[] = [$category, $visibility, $cdnEnabled, $domain, $forcePresign, $expected];
                        }
                    }
                }
            }
        }
        return $cases;
    }

    #[DataProvider('matrixProvider')]
    public function testDecisionMatrix(Category $category, Visibility $visibility, bool $cdnEnabled, ?string $domain, bool $forcePresign, UrlKind $expected): void
    {
        $target = new StorageTarget('bucket', 'us-east-1', $domain, $cdnEnabled);
        $decision = (new UrlResolver())->decide($category, $visibility, $target, $forcePresign);
        $this->assertSame($expected, $decision->kind);
    }

    public function testDownloadAlwaysPresigned(): void
    {
        $decision = (new UrlResolver())->forDownload();
        $this->assertSame(UrlKind::Presigned, $decision->kind);
    }

    public function testCdnUrl(): void
    {
        $key = 'tenants/t1/images/o/2026/01/0123456789abcdef0123456789abcdef.jpg';
        $this->assertSame('https://cdn.example/' . $key, (new UrlResolver())->cdnUrl('https://cdn.example/', $key));
    }
}

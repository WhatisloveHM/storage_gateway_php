<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Category;
use App\Domain\Disposition;
use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\Exception\InvalidInputException;
use App\Domain\Visibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EnumsTest extends TestCase
{
    public static function enumCases(): array
    {
        return [
            [Category::class, 'image', 'document', 'IMAGE', 'Category must be one of'],
            [Visibility::class, 'public', 'tenant_private', 'PUBLIC', 'Visibility must be one of'],
            [Fit::class, 'cover', 'inside', 'COVER', 'Fit must be one of'],
            [ImageFormat::class, 'webp', 'jpeg', 'WEBP', 'ImageFormat must be one of'],
            [Disposition::class, 'inline', 'attachment', 'INLINE', 'Disposition must be one of'],
        ];
    }

    #[DataProvider('enumCases')]
    public function testExactInput(string $class, string $first, string $second, string $bad, string $messagePrefix): void
    {
        $this->assertInstanceOf($class, $class::fromInput($first));
        $this->assertInstanceOf($class, $class::fromInput($second));

        foreach ([$bad, '', 'img'] as $badValue) {
            try {
                $class::fromInput($badValue);
                $this->fail('Expected InvalidInputException');
            } catch (InvalidInputException $e) {
                $this->assertStringContainsString($messagePrefix, $e->getMessage());
            }
        }
    }

    public function testCategoryFolder(): void
    {
        $this->assertSame('images', Category::Image->folder());
        $this->assertSame('docs', Category::Document->folder());
        $this->assertSame('invoices', Category::Invoice->folder());
        $this->assertSame('other', Category::Other->folder());
    }
}

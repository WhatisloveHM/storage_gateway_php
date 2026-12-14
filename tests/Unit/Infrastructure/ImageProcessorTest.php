<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure;

use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\Exception\InvalidInputException;
use App\Domain\Exception\UnsupportedImageException;
use App\Infrastructure\Storage\ImageProcessor;
use PHPUnit\Framework\TestCase;

final class ImageProcessorTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    public function testCoverInsideContainAndOutputFormats(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('GD is not installed');
        }
        $processor = new ImageProcessor();
        $png = $this->pngFixture();

        $cover = $processor->render($png, 200, 200, Fit::Cover, ImageFormat::Png);
        $this->files[] = $cover->tmpPath;
        self::assertSame(200, $cover->width);
        self::assertSame(200, $cover->height);

        $inside = $processor->render($png, 200, 0, Fit::Inside, ImageFormat::Png);
        $this->files[] = $inside->tmpPath;
        self::assertSame(200, $inside->width);
        self::assertSame(100, $inside->height);

        $small = $this->pngFixture(100, 50);
        $noUpscale = $processor->render($small, 200, 0, Fit::Inside, ImageFormat::Png);
        $this->files[] = $noUpscale->tmpPath;
        self::assertSame(100, $noUpscale->width);
        self::assertSame(50, $noUpscale->height);

        $contain = $processor->render($png, 300, 300, Fit::Contain, ImageFormat::Png);
        $this->files[] = $contain->tmpPath;
        self::assertSame(300, $contain->width);
        self::assertSame(300, $contain->height);

        $webp = $processor->render($png, 100, 100, Fit::Contain, ImageFormat::Webp);
        $this->files[] = $webp->tmpPath;
        self::assertSame('image/webp', $webp->contentType);
        self::assertSame('image/webp', (getimagesize($webp->tmpPath)['mime'] ?? null));

        $jpegFixture = $this->jpegFixture();
        $jpeg = $processor->render($jpegFixture, 300, 300, Fit::Contain, ImageFormat::Jpeg);
        $this->files[] = $jpeg->tmpPath;
        $decoded = imagecreatefromjpeg($jpeg->tmpPath);
        self::assertInstanceOf('\GdImage', $decoded);
        imagedestroy($decoded);
    }

    public function testInvalidAndUnsupportedImages(): void
    {
        $processor = new ImageProcessor();
        $png = $this->pngFixture();

        $this->expectException(InvalidInputException::class);
        try {
            $processor->render($png, 200, 0, Fit::Cover, ImageFormat::Png);
        } finally {
            $this->files[] = $png;
        }
    }

    public function testNotAnImageThrows(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'notimg');
        self::assertNotFalse($file);
        file_put_contents($file, 'not an image');
        $this->files[] = $file;
        $this->expectException(UnsupportedImageException::class);
        (new ImageProcessor())->inspect($file);
    }

    private function pngFixture(int $width = 400, int $height = 200): string
    {
        $file = tempnam(sys_get_temp_dir(), 'pngfixture');
        self::assertNotFalse($file);
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        $transparent = imagecolorallocatealpha($image, 255, 0, 0, 127);
        imagefill($image, 0, 0, $transparent);
        imagepng($image, $file);
        imagedestroy($image);
        $this->files[] = $file;
        return $file;
    }

    private function jpegFixture(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'jpgfixture');
        self::assertNotFalse($file);
        $image = imagecreatetruecolor(300, 300);
        $red = imagecolorallocate($image, 255, 0, 0);
        imagefill($image, 0, 0, $red);
        imagejpeg($image, $file, 85);
        imagedestroy($image);
        $this->files[] = $file;
        return $file;
    }
}

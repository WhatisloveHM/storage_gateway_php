<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\Exception\InvalidInputException;
use App\Domain\Exception\UnsupportedImageException;
use App\Domain\Model\ImageInfo;
use App\Domain\Model\RenderedImage;
use App\Services\Port\ImageProcessorInterface;

final class ImageProcessor implements ImageProcessorInterface
{
    public function inspect(string $path): ImageInfo
    {
        $info = @getimagesize($path);
        if ($info === false) {
            throw new UnsupportedImageException('The file is not a supported or decodable image');
        }
        [$width, $height] = $info;
        if ($width <= 0 || $height <= 0 || $width * $height > 50_000_000 || $width > 12000 || $height > 12000) {
            throw new UnsupportedImageException('The image dimensions are outside the supported limits');
        }
        $mime = (string) ($info['mime'] ?? '');
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            throw new UnsupportedImageException('The image type is not supported');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($path);
        if (is_string($detected) && $detected !== '') {
            $mime = $detected;
        }
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            throw new UnsupportedImageException('The image type is not supported');
        }
        return new ImageInfo((int) $width, (int) $height, $mime);
    }

    /**
     * cover requires positive width and height, scales to fill and center-crops.
     * inside fits within the requested dimensions without upscaling; a zero side is auto.
     * contain fits and pads to exactly width x height, using transparency or white as appropriate.
     */
    public function render(string $sourcePath, int $w, int $h, Fit $fit, ImageFormat $fmt): RenderedImage
    {
        $inspection = $this->inspect($sourcePath);
        if (($fit === Fit::Cover || $fit === Fit::Contain) && ($w <= 0 || $h <= 0)) {
            throw new InvalidInputException('Width and height must be greater than 0');
        }
        if ($fit === Fit::Inside && $w <= 0 && $h <= 0) {
            throw new InvalidInputException('Inside fit requires a positive width or height');
        }

        $source = $this->decode($sourcePath, $inspection->mime);
        if ($source === null) {
            throw new UnsupportedImageException('The image could not be decoded');
        }

        $source = $this->applyExifOrientation($sourcePath, $source, $inspection->mime);
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        try {
            [$targetWidth, $targetHeight] = $this->targetSize($sourceWidth, $sourceHeight, $w, $h, $fit);
            $canvas = match ($fit) {
                Fit::Cover => $this->cover($source, $sourceWidth, $sourceHeight, $targetWidth, $targetHeight),
                Fit::Inside => $this->resize($source, $targetWidth, $targetHeight),
                Fit::Contain => $this->contain($source, $sourceWidth, $sourceHeight, $targetWidth, $targetHeight, $fmt),
            };

            $tmp = tempnam(sys_get_temp_dir(), 'sgimg');
            if ($tmp === false) {
                throw new \RuntimeException('Could not create a temporary image file');
            }
            $saved = match ($fmt) {
                ImageFormat::Png => imagepng($canvas, $tmp),
                ImageFormat::Webp => imagewebp($canvas, $tmp, 80),
                ImageFormat::Jpeg => imagejpeg($canvas, $tmp, 85),
            };
            if (!$saved) {
                @unlink($tmp);
                throw new UnsupportedImageException('The image could not be rendered');
            }

            $canvasWidth = imagesx($canvas);
            $canvasHeight = imagesy($canvas);
            $size = filesize($tmp);
            if ($size === false) {
                @unlink($tmp);
                throw new \RuntimeException('Could not determine rendered image size');
            }

            return new RenderedImage(
                $tmp,
                $canvasWidth,
                $canvasHeight,
                match ($fmt) {
                    ImageFormat::Png => 'image/png',
                    ImageFormat::Webp => 'image/webp',
                    ImageFormat::Jpeg => 'image/jpeg',
                },
                (int) $size,
            );
        } finally {
            if (isset($canvas) && $canvas !== $source) {
                imagedestroy($canvas);
            }
            imagedestroy($source);
        }
    }

    private function decode(string $path, string $mime): ?\GdImage
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            'image/gif' => @imagecreatefromgif($path),
            default => null,
        };
    }

    private function applyExifOrientation(string $path, \GdImage $source, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data') || !function_exists('imagerotate')) {
            return $source;
        }
        $exif = @exif_read_data($path, 'IFD0', true);
        $orientation = isset($exif['IFD0']['Orientation']) ? (int) $exif['IFD0']['Orientation'] : 0;
        if (!in_array($orientation, [3, 6, 8], true)) {
            return $source;
        }
        $rotated = match ($orientation) {
            3 => imagerotate($source, 180, 0),
            6 => imagerotate($source, -90, 0),
            8 => imagerotate($source, 90, 0),
            default => $source,
        };
        if ($rotated !== false && $rotated !== $source) {
            imagedestroy($source);
            return $rotated;
        }
        return $source;
    }

    private function targetSize(int $sw, int $sh, int $w, int $h, Fit $fit): array
    {
        if ($fit === Fit::Cover) {
            return [$w, $h];
        }
        if ($fit === Fit::Contain) {
            return [$w, $h];
        }

        if ($w > 0 && $h > 0) {
            $scale = min($w / $sw, $h / $sh);
        } elseif ($w > 0) {
            $scale = $w / $sw;
        } else {
            $scale = $h / $sh;
        }
        $scale = min(1.0, $scale);
        return [max(1, (int) round($sw * $scale)), max(1, (int) round($sh * $scale))];
    }

    private function cover(\GdImage $source, int $sw, int $sh, int $w, int $h): \GdImage
    {
        $scale = max($w / $sw, $h / $sh);
        $resizedWidth = (int) round($sw * $scale);
        $resizedHeight = (int) round($sh * $scale);
        $resized = imagecreatetruecolor($resizedWidth, $resizedHeight);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $resizedWidth, $resizedHeight, $sw, $sh);
        $canvas = imagecreatetruecolor($w, $h);
        $x = (int) round(($resizedWidth - $w) / 2);
        $y = (int) round(($resizedHeight - $h) / 2);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);
        imagecopy($canvas, $resized, 0, 0, max(0, $x), max(0, $y), $w, $h);
        imagedestroy($resized);
        return $canvas;
    }

    private function resize(\GdImage $source, int $w, int $h): \GdImage
    {
        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $w, $h, imagesx($source), imagesy($source));
        return $canvas;
    }

    private function contain(\GdImage $source, int $sw, int $sh, int $w, int $h, ImageFormat $fmt): \GdImage
    {
        $scale = min($w / $sw, $h / $sh);
        $innerWidth = max(1, (int) round($sw * $scale));
        $innerHeight = max(1, (int) round($sh * $scale));
        $canvas = imagecreatetruecolor($w, $h);
        if ($fmt === ImageFormat::Jpeg) {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
        } else {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefill($canvas, 0, 0, $transparent);
        }
        $inner = $this->resizeForContain($source, $innerWidth, $innerHeight);
        $x = (int) floor(($w - $innerWidth) / 2);
        $y = (int) floor(($h - $innerHeight) / 2);
        imagecopy($canvas, $inner, $x, $y, 0, 0, $innerWidth, $innerHeight);
        imagedestroy($inner);
        return $canvas;
    }

    private function resizeForContain(\GdImage $source, int $w, int $h): \GdImage
    {
        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $w, $h, imagesx($source), imagesy($source));
        return $canvas;
    }
}

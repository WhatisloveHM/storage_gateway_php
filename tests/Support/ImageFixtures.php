<?php

declare(strict_types=1);

namespace Tests\Support;

final class ImageFixtures
{
    public static function png(?int $width = 32, ?int $height = 32): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sg-png') ?: throw new \RuntimeException('Could not create PNG fixture');
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) throw new \RuntimeException('GD unavailable');
        $color = imagecolorallocate($image, 20, 100, 180);
        imagefill($image, 0, 0, $color);
        imagepng($image, $path);
        imagedestroy($image);
        return $path;
    }

    public static function jpeg(?int $width = 32, ?int $height = 32): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sg-jpg') ?: throw new \RuntimeException('Could not create JPEG fixture');
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) throw new \RuntimeException('GD unavailable');
        $color = imagecolorallocate($image, 220, 40, 60);
        imagefill($image, 0, 0, $color);
        imagejpeg($image, $path, 90);
        imagedestroy($image);
        return $path;
    }
}

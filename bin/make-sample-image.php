<?php

declare(strict_types=1);

if (!extension_loaded('gd')) {
    fwrite(STDERR, "GD extension is required\n");
    exit(1);
}

$dir = dirname(__DIR__) . '/var';
if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
    fwrite(STDERR, "Could not create var directory\n");
    exit(1);
}

$image = imagecreatetruecolor(600, 400);
imagealphablending($image, true);
imagesavealpha($image, true);
for ($y = 0; $y < 400; $y++) {
    for ($x = 0; $x < 600; $x++) {
        $red = (int) (255 * $x / 599);
        $green = (int) (255 * $y / 399);
        $blue = (int) (255 * (1 - ($x + $y) / 999));
        $alpha = (int) (127 * $x / 599);
        $color = imagecolorallocatealpha($image, $red, $green, $blue, $alpha);
        imagesetpixel($image, $x, $y, $color);
    }
}

if (!imagepng($image, $dir . '/sample.png')) {
    imagedestroy($image);
    fwrite(STDERR, "Could not write var/sample.png\n");
    exit(1);
}
imagedestroy($image);
echo "var/sample.png\n";

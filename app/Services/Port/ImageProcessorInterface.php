<?php

declare(strict_types=1);

namespace App\Services\Port;

use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\Model\ImageInfo;
use App\Domain\Model\RenderedImage;

interface ImageProcessorInterface
{
    public function inspect(string $path): ImageInfo;

    public function render(string $sourcePath, int $w, int $h, Fit $fit, ImageFormat $fmt): RenderedImage;
}

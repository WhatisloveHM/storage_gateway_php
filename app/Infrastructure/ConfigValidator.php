<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\Exception\InvalidInputException;
use App\Domain\ThumbnailSpec;

final class ConfigValidator
{
    /** @return list<ThumbnailSpec> */
    public static function thumbnailSpecs(mixed $value): array
    {
        if (!is_array($value)) {
            throw new InvalidInputException('StorageGateway.ThumbnailSizes must be a list');
        }
        if (count($value) > 10) {
            throw new InvalidInputException('StorageGateway.ThumbnailSizes supports at most 10 entries');
        }
        $specs = [];
        $names = [];
        foreach ($value as $index => $item) {
            if (!is_array($item)) {
                throw new InvalidInputException("ThumbnailSizes[$index] must be an object");
            }
            $width = filter_var($item['width'] ?? null, FILTER_VALIDATE_INT);
            $height = filter_var($item['height'] ?? null, FILTER_VALIDATE_INT);
            if ($width === false || $height === false || $width < 0 || $height < 0) {
                throw new InvalidInputException("ThumbnailSizes[$index].width/height must be integers >= 0");
            }
            if ($width === 0 && $height === 0) {
                throw new InvalidInputException("ThumbnailSizes[$index] cannot have width and height both zero");
            }
            try {
                $fit = Fit::from((string) ($item['fit'] ?? ''));
                $format = ImageFormat::from((string) ($item['format'] ?? ''));
            } catch (\ValueError $e) {
                throw new InvalidInputException("ThumbnailSizes[$index] has an invalid fit or format", 500, $e);
            }
            if (($fit === Fit::Cover || $fit === Fit::Contain) && ($width <= 0 || $height <= 0)) {
                throw new InvalidInputException("ThumbnailSizes[$index] cover/contain requires positive width and height");
            }
            $name = $width . 'x' . $height . '-' . $fit->value . '.' . $format->value;
            if (isset($names[$name])) {
                throw new InvalidInputException("Duplicate thumbnail variant '$name'");
            }
            $names[$name] = true;
            $specs[] = new ThumbnailSpec($width, $height, $fit, $format);
        }
        return $specs;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure;

use App\Domain\Exception\InvalidInputException;
use App\Infrastructure\ConfigValidator;
use PHPUnit\Framework\TestCase;

final class ConfigValidatorTest extends TestCase
{
    public function testRejectsInvalidThumbnailSizes(): void
    {
        $invalid = [
            [['width' => 0, 'height' => 0, 'fit' => 'inside', 'format' => 'png']],
            [['width' => 200, 'height' => 0, 'fit' => 'cover', 'format' => 'png']],
            [['width' => 200, 'height' => 200, 'fit' => 'bad', 'format' => 'png']],
            [['width' => 200, 'height' => 200, 'fit' => 'cover', 'format' => 'png'], ['width' => 200, 'height' => 200, 'fit' => 'cover', 'format' => 'png']],
        ];
        foreach ($invalid as $value) {
            try { ConfigValidator::thumbnailSpecs($value); self::fail('Expected invalid config'); }
            catch (InvalidInputException) { self::assertTrue(true); }
        }

        $many = array_fill(0, 11, ['width' => 1, 'height' => 1, 'fit' => 'contain', 'format' => 'png']);
        try { ConfigValidator::thumbnailSpecs($many); self::fail(); } catch (InvalidInputException) { self::assertTrue(true); }
    }
}

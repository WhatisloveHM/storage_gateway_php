<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Model\VariantRecord;
use App\Domain\Model\ObjectRecord;

final readonly class VariantView
{
    public function __construct(public VariantRecord $variant, public ObjectRecord $object) {}
}

<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\IdGenerator;

final class SequenceIdGenerator implements IdGenerator
{
    private int $sequence = 0;

    public function newFileId(): string
    {
        $this->sequence++;
        return str_pad(dechex($this->sequence), 32, '0', STR_PAD_LEFT);
    }
}

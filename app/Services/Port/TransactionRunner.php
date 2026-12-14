<?php

declare(strict_types=1);

namespace App\Services\Port;

interface TransactionRunner
{
    public function run(callable $fn): mixed;
}

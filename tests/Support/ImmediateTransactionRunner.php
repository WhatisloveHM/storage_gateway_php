<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Port\TransactionRunner;

final class ImmediateTransactionRunner implements TransactionRunner
{
    public ?\Throwable $failure = null;

    public function run(callable $fn): mixed
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        return $fn();
    }
}

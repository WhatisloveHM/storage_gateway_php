<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Services\Port\TransactionRunner;
use Phalcon\Db\Adapter\Pdo\Mysql;
use Throwable;

final class PdoTransactionRunner implements TransactionRunner
{
    public function __construct(private readonly Mysql $db)
    {
    }

    public function run(callable $fn): mixed
    {
        $pdo = $this->db->getInternalHandler();
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

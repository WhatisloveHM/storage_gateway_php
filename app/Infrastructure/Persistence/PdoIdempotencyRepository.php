<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Model\IdempotencyRecord;
use App\Services\Port\IdempotencyRepository;
use DateTimeImmutable;
use DateTimeZone;
use Phalcon\Db\Adapter\Pdo\Mysql;

final class PdoIdempotencyRepository implements IdempotencyRepository
{
    public function __construct(private readonly Mysql $db)
    {
    }

    public function find(string $tenantId, string $idemKey): ?IdempotencyRecord
    {
        $statement = $this->pdo()->prepare('SELECT tenant_id, idem_key, request_sha256, file_id, created_at FROM idempotency_keys WHERE tenant_id = ? AND idem_key = ? LIMIT 1');
        $statement->execute([$tenantId, $idemKey]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }

        return new IdempotencyRecord(
            (string) $row['tenant_id'],
            (string) $row['idem_key'],
            (string) $row['request_sha256'],
            (string) $row['file_id'],
            new DateTimeImmutable((string) $row['created_at'], new DateTimeZone('UTC')),
        );
    }

    public function insert(IdempotencyRecord $record): void
    {
        $statement = $this->pdo()->prepare('INSERT INTO idempotency_keys (tenant_id, idem_key, request_sha256, file_id, created_at) VALUES (?, ?, ?, ?, ?)');
        $statement->execute([
            $record->tenantId,
            $record->idemKey,
            $record->requestSha256,
            $record->fileId,
            $record->createdAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ]);
    }

    private function pdo(): \PDO
    {
        return $this->db->getInternalHandler();
    }
}

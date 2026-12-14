<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Services\Port\ReferenceRepository as ReferenceRepositoryPort;
use Phalcon\Db\Adapter\Pdo\Mysql;

final class PdoReferenceRepository implements ReferenceRepositoryPort
{
    public function __construct(private readonly Mysql $db)
    {
    }

    public function attach(string $fileId, string $tenantId, string $sourceSystem, string $entityType, string $entityId): bool
    {
        $stmt = $this->pdo()->prepare('INSERT IGNORE INTO file_references (file_id, tenant_id, source_system, entity_type, entity_id, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())');
        $stmt->execute([$fileId, $tenantId, $sourceSystem, $entityType, $entityId]);
        return $stmt->rowCount() === 1;
    }

    public function detach(string $fileId, string $tenantId, string $sourceSystem, string $entityType, string $entityId): bool
    {
        $stmt = $this->pdo()->prepare('DELETE FROM file_references WHERE file_id = ? AND tenant_id = ? AND source_system = ? AND entity_type = ? AND entity_id = ?');
        $stmt->execute([$fileId, $tenantId, $sourceSystem, $entityType, $entityId]);
        return $stmt->rowCount() > 0;
    }

    public function countFor(string $fileId): int
    {
        $stmt = $this->pdo()->prepare('SELECT COUNT(*) AS total FROM file_references WHERE file_id = ?');
        $stmt->execute([$fileId]);
        $row = $stmt->fetch();
        return $row === false ? 0 : (int) $row['total'];
    }

    private function pdo(): \PDO
    {
        return $this->db->getInternalHandler();
    }
}

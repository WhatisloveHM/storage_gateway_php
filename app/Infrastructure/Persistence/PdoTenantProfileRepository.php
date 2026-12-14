<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\StorageMode;
use App\Domain\TenantProfile;
use App\Services\Port\TenantProfileRepository as TenantProfileRepositoryPort;
use Phalcon\Db\Adapter\Pdo\Mysql;

final class PdoTenantProfileRepository implements TenantProfileRepositoryPort
{
    public function __construct(private readonly Mysql $db)
    {
    }

    public function find(string $tenantId): ?TenantProfile
    {
        $stmt = $this->pdo()->prepare('SELECT tenant_id, plan, storage_mode, region, shared_bucket, dedicated_bucket, shared_cdn_domain, dedicated_cdn_domain, images_cdn_enabled FROM tenant_storage_profiles WHERE tenant_id = ? LIMIT 1');
        $stmt->execute([$tenantId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        return new TenantProfile(
            (string) $row['tenant_id'],
            (string) $row['plan'],
            StorageMode::from((string) $row['storage_mode']),
            (string) $row['region'],
            $row['shared_bucket'] !== null ? (string) $row['shared_bucket'] : null,
            $row['dedicated_bucket'] !== null ? (string) $row['dedicated_bucket'] : null,
            $row['shared_cdn_domain'] !== null ? (string) $row['shared_cdn_domain'] : null,
            $row['dedicated_cdn_domain'] !== null ? (string) $row['dedicated_cdn_domain'] : null,
            (bool) $row['images_cdn_enabled'],
        );
    }

    private function pdo(): \PDO
    {
        return $this->db->getInternalHandler();
    }
}

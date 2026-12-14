<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

final class TenantProfilesSeeder extends AbstractSeed
{
    public function run(): void
    {
        $updatedAt = gmdate('Y-m-d H:i:s');

        $profiles = [
            [
                'tenant_id' => 'demo-shared',
                'plan' => 'standard',
                'storage_mode' => 'shared',
                'provider' => 's3_compatible',
                'region' => 'us-east-1',
                'shared_bucket' => 'storage-gateway',
                'dedicated_bucket' => null,
                'shared_cdn_domain' => null,
                'dedicated_cdn_domain' => null,
                'images_cdn_enabled' => 1,
                'updated_at' => $updatedAt,
            ],
            [
                'tenant_id' => 'demo-dedicated',
                'plan' => 'premium',
                'storage_mode' => 'dedicated',
                'provider' => 's3_compatible',
                'region' => 'us-east-1',
                'shared_bucket' => null,
                'dedicated_bucket' => 'demo-dedicated-storage',
                'shared_cdn_domain' => null,
                'dedicated_cdn_domain' => 'cdn.demo-dedicated.local',
                'images_cdn_enabled' => 1,
                'updated_at' => $updatedAt,
            ],
        ];

        foreach ($profiles as $profile) {
            $tenantId = str_replace("'", "''", $profile['tenant_id']);
            $existing = $this->fetchRow(
                "SELECT tenant_id FROM tenant_storage_profiles WHERE tenant_id = '{$tenantId}'"
            );

            if ($existing === false) {
                $this->insert('tenant_storage_profiles', $profile);
            }
        }
    }
}

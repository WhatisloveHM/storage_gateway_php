<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateTenantStorageProfiles extends AbstractMigration
{
    public function up(): void
    {
        $this->table('tenant_storage_profiles', [
            'id' => false,
            'primary_key' => 'tenant_id',
            'collation' => 'utf8mb4_unicode_ci',
        ])
            ->addColumn('tenant_id', 'string', ['length' => 64, 'null' => false])
            ->addColumn('plan', 'string', ['length' => 32, 'null' => false])
            ->addColumn('storage_mode', 'enum', ['values' => ['shared', 'dedicated'], 'null' => false])
            ->addColumn('provider', 'string', ['length' => 32, 'null' => false, 'default' => 's3_compatible'])
            ->addColumn('region', 'string', ['length' => 32, 'null' => false])
            ->addColumn('shared_bucket', 'string', ['length' => 128, 'null' => true])
            ->addColumn('dedicated_bucket', 'string', ['length' => 128, 'null' => true])
            ->addColumn('shared_cdn_domain', 'string', ['length' => 255, 'null' => true])
            ->addColumn('dedicated_cdn_domain', 'string', ['length' => 255, 'null' => true])
            ->addColumn('images_cdn_enabled', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('updated_at', 'datetime', ['null' => false])
            ->create();
    }

    public function down(): void
    {
        $this->table('tenant_storage_profiles')->drop()->save();
    }
}

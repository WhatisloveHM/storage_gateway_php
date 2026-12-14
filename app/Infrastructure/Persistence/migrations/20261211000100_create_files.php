<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateFiles extends AbstractMigration
{
    public function up(): void
    {
        $this->table('files', [
            'id' => false,
            'primary_key' => 'id',
            'collation' => 'utf8mb4_unicode_ci',
        ])
            ->addColumn('id', 'char', ['length' => 32, 'null' => false, 'encoding' => 'ascii', 'collation' => 'ascii_bin'])
            ->addColumn('tenant_id', 'string', ['length' => 64, 'null' => false])
            ->addColumn('tenant_identifier', 'string', ['length' => 128, 'null' => true])
            ->addColumn('category', 'enum', ['values' => ['image', 'document', 'invoice', 'other'], 'null' => false])
            ->addColumn('visibility', 'enum', ['values' => ['public', 'tenant_private', 'user_private'], 'null' => false])
            ->addColumn('title', 'string', ['length' => 255, 'null' => true])
            ->addColumn('created_by_user_id', 'string', ['length' => 128, 'null' => true])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addColumn('updated_at', 'datetime', ['null' => false])
            ->addIndex(['tenant_id', 'created_at'], ['name' => 'idx_files_tenant_created'])
            ->create();

        $this->execute("SET time_zone = '+00:00'");
    }

    public function down(): void
    {
        $this->table('files')->drop()->save();
    }
}

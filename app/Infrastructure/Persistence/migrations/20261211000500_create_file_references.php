<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateFileReferences extends AbstractMigration
{
    public function up(): void
    {
        $this->table('file_references', [
            'id' => false,
            'primary_key' => 'id',
            'collation' => 'utf8mb4_unicode_ci',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'null' => false, 'identity' => true])
            ->addColumn('file_id', 'char', ['length' => 32, 'null' => false, 'encoding' => 'ascii', 'collation' => 'ascii_bin'])
            ->addColumn('tenant_id', 'string', ['length' => 64, 'null' => false])
            ->addColumn('source_system', 'string', ['length' => 64, 'null' => false])
            ->addColumn('entity_type', 'string', ['length' => 64, 'null' => false])
            ->addColumn('entity_id', 'string', ['length' => 128, 'null' => false])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addIndex(
                ['file_id', 'tenant_id', 'source_system', 'entity_type', 'entity_id'],
                ['unique' => true, 'name' => 'uq_file_references']
            )
            ->addForeignKey('file_id', 'files', 'id', ['delete' => 'RESTRICT', 'update' => 'CASCADE'])
            ->create();
    }

    public function down(): void
    {
        $this->table('file_references')->drop()->save();
    }
}

<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateFileObjects extends AbstractMigration
{
    public function up(): void
    {
        $this->table('file_objects', [
            'id' => false,
            'primary_key' => 'id',
            'collation' => 'utf8mb4_unicode_ci',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'null' => false, 'identity' => true])
            ->addColumn('file_id', 'char', ['length' => 32, 'null' => false, 'encoding' => 'ascii', 'collation' => 'ascii_bin'])
            ->addColumn('role', 'enum', ['values' => ['original', 'variant'], 'null' => false])
            ->addColumn('bucket', 'string', ['length' => 128, 'null' => false, 'encoding' => 'ascii', 'collation' => 'ascii_bin'])
            ->addColumn('object_key', 'string', ['length' => 512, 'null' => false, 'encoding' => 'ascii', 'collation' => 'ascii_bin'])
            ->addColumn('content_type', 'string', ['length' => 127, 'null' => false])
            ->addColumn('size_bytes', 'biginteger', ['signed' => false, 'null' => false])
            ->addColumn('checksum_sha256', 'char', ['length' => 64, 'null' => true, 'encoding' => 'ascii', 'collation' => 'ascii_bin'])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addIndex(['bucket', 'object_key'], ['unique' => true, 'name' => 'uq_file_objects_bucket_key'])
            ->addIndex(['file_id'], ['name' => 'idx_file_objects_file'])
            ->addForeignKey('file_id', 'files', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();
    }

    public function down(): void
    {
        $this->table('file_objects')->drop()->save();
    }
}

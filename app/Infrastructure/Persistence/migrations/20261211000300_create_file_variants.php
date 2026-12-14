<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateFileVariants extends AbstractMigration
{
    public function up(): void
    {
        $this->table('file_variants', [
            'id' => false,
            'primary_key' => 'id',
            'collation' => 'utf8mb4_unicode_ci',
        ])
            ->addColumn('id', 'biginteger', ['signed' => false, 'null' => false, 'identity' => true])
            ->addColumn('file_id', 'char', ['length' => 32, 'null' => false, 'encoding' => 'ascii', 'collation' => 'ascii_bin'])
            ->addColumn('object_id', 'biginteger', ['signed' => false, 'null' => false])
            ->addColumn('variant', 'string', ['length' => 100, 'null' => false])
            ->addColumn('width', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('height', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('fit', 'enum', ['values' => ['cover', 'inside', 'contain'], 'null' => false])
            ->addColumn('format', 'enum', ['values' => ['webp', 'jpeg', 'png'], 'null' => false])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addIndex(['file_id', 'variant'], ['unique' => true, 'name' => 'uq_file_variants_file_variant'])
            ->addIndex(['object_id'], ['unique' => true, 'name' => 'uq_file_variants_object'])
            ->addForeignKey('file_id', 'files', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('object_id', 'file_objects', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();
    }

    public function down(): void
    {
        $this->table('file_variants')->drop()->save();
    }
}

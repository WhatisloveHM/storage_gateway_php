<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateIdempotencyKeys extends AbstractMigration
{
    public function up(): void
    {
        $this->table('idempotency_keys', [
            'id' => false,
            'primary_key' => ['tenant_id', 'idem_key'],
            'collation' => 'utf8mb4_unicode_ci',
        ])
            ->addColumn('tenant_id', 'string', ['length' => 64, 'null' => false])
            ->addColumn('idem_key', 'string', ['length' => 128, 'null' => false, 'encoding' => 'ascii', 'collation' => 'ascii_bin'])
            ->addColumn('request_sha256', 'char', ['length' => 64, 'null' => false, 'encoding' => 'ascii', 'collation' => 'ascii_bin'])
            ->addColumn('file_id', 'char', ['length' => 32, 'null' => false, 'encoding' => 'ascii', 'collation' => 'ascii_bin'])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addForeignKey('file_id', 'files', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();
    }

    public function down(): void
    {
        $this->table('idempotency_keys')->drop()->save();
    }
}

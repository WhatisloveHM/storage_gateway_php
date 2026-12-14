<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\Category;
use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\Visibility;
use App\Infrastructure\Persistence\PdoFileRepository;
use App\Infrastructure\Persistence\PdoIdempotencyRepository;
use App\Infrastructure\Persistence\PdoReferenceRepository;
use App\Infrastructure\Persistence\PdoTenantProfileRepository;
use App\Domain\Model\FileRecord;
use App\Domain\Model\IdempotencyRecord;
use App\Domain\Model\ObjectRecord;
use App\Domain\Model\VariantRecord;
use App\Domain\StorageMode;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;
use PHPUnit\Framework\TestCase;

final class PersistenceRepositoryTest extends TestCase
{
    private mixed $db;
    private mixed $files;
    private mixed $references;

    protected function setUp(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/config.php';
        $docker = dirname(__DIR__, 2) . '/config/config.docker.php';
        if (getenv('APP_ENV') === 'docker' && is_file($docker)) {
            $config = array_replace_recursive($config, require $docker);
        }
        $dsn = (string) $config['database']['dsn'];
        preg_match('/host=([^;]+)/', $dsn, $host);
        preg_match('/port=(\d+)/', $dsn, $port);
        preg_match('/dbname=([^;]+)/', $dsn, $dbname);
        $this->db = new \Phalcon\Db\Adapter\Pdo\Mysql([
            'host' => $host[1] ?? 'mysql', 'port' => (int) ($port[1] ?? 3306),
            'dbname' => $dbname[1] ?? 'storage_gateway', 'charset' => 'utf8mb4',
            'username' => $config['database']['user'], 'password' => $config['database']['password'],
        ]);
        $this->files = new \App\Infrastructure\Persistence\PdoFileRepository($this->db);
        $this->references = new \App\Infrastructure\Persistence\PdoReferenceRepository($this->db);
    }

    public function testFileObjectVariantAndCascadeDelete(): void
    {
        $id = bin2hex(random_bytes(16));
        $tenant = 'tenant-' . bin2hex(random_bytes(4));
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->files->insert(new FileRecord($id, $tenant, null, Category::Image, Visibility::Public, 'Test', null, $now, $now));
        $objectId = $this->files->insertObject(new ObjectRecord(0, $id, 'original', 'storage-gateway', 'tenants/' . $tenant . '/images/o/' . $id . '.png', 'image/png', 10, null, $now));
        $this->files->insertVariant(new VariantRecord(0, $id, $objectId, 'w200_h200_fit-cover.png', 200, 200, Fit::Cover, ImageFormat::Png, $now));

        self::assertNotNull($this->files->find($id));
        self::assertCount(1, $this->files->objectsOf($id));
        self::assertNotNull($this->files->findVariant($id, 'w200_h200_fit-cover.png'));
        self::assertTrue($this->files->delete($id));
        self::assertSame([], $this->files->objectsOf($id));
    }

    public function testReferencesAndRestrictDelete(): void
    {
        $id = bin2hex(random_bytes(16));
        $tenant = 'tenant-' . bin2hex(random_bytes(4));
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->files->insert(new FileRecord($id, $tenant, null, Category::Document, Visibility::TenantPrivate, null, null, $now, $now));
        self::assertTrue($this->references->attach($id, $tenant, 'orders', 'order', '123'));
        self::assertFalse($this->references->attach($id, $tenant, 'orders', 'order', '123'));
        self::assertSame(1, $this->references->countFor($id));
        self::assertTrue($this->references->detach($id, $tenant, 'orders', 'order', '123'));
        self::assertFalse($this->references->detach($id, $tenant, 'orders', 'order', '123'));

        self::assertTrue($this->references->attach($id, $tenant, 'orders', 'order', '456'));
        $this->expectException(PDOException::class);
        try {
            $this->files->delete($id);
        } finally {
            $this->references->detach($id, $tenant, 'orders', 'order', '456');
            $this->files->delete($id);
        }
    }

    public function testIdempotencyKeysPersistAndCascadeWithFiles(): void
    {
        $id = bin2hex(random_bytes(16));
        $tenant = 'tenant-' . bin2hex(random_bytes(4));
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $files = new PdoFileRepository($this->db);
        $idempotency = new PdoIdempotencyRepository($this->db);
        $files->insert(new FileRecord($id, $tenant, null, Category::Document, Visibility::Public, 'Test', null, $now, $now));
        $record = new IdempotencyRecord($tenant, 'persist-' . bin2hex(random_bytes(8)), hash('sha256', 'request'), $id, $now);

        $idempotency->insert($record);
        self::assertSame($record->requestSha256, $idempotency->find($tenant, $record->idemKey)?->requestSha256);

        self::assertTrue($files->delete($id));
        self::assertNull($idempotency->find($tenant, $record->idemKey));
    }

    public function testTenantProfiles(): void
    {
        $repo = new PdoTenantProfileRepository($this->db);
        self::assertNull($repo->find('missing-' . bin2hex(random_bytes(4))));
        $profile = $repo->find('demo-dedicated');
        self::assertNotNull($profile);
        self::assertSame(StorageMode::Dedicated, $profile->storageMode);
    }
}

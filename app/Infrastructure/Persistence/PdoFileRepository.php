<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Category;
use App\Domain\Fit;
use App\Domain\ImageFormat;
use App\Domain\Visibility;
use App\Domain\Model\FileRecord;
use App\Domain\Model\ObjectRecord;
use App\Domain\Model\VariantRecord;
use App\Services\Port\FileRepository as FileRepositoryPort;
use DateTimeImmutable;
use DateTimeZone;
use Phalcon\Db\Adapter\Pdo\Mysql;

final class PdoFileRepository implements FileRepositoryPort
{
    public function __construct(private readonly Mysql $db)
    {
    }

    public function insert(FileRecord $record): void
    {
        $stmt = $this->pdo()->prepare('INSERT INTO files (id, tenant_id, tenant_identifier, category, visibility, title, created_by_user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $record->id,
            $record->tenantId,
            $record->tenantIdentifier,
            $record->category->value,
            $record->visibility->value,
            $record->title,
            $record->createdByUserId,
            $record->createdAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            $record->updatedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ]);
    }

    public function find(string $id): ?FileRecord
    {
        $stmt = $this->pdo()->prepare('SELECT * FROM files WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $this->hydrateFile($row);
    }

    public function insertObject(ObjectRecord $record): int
    {
        $stmt = $this->pdo()->prepare('INSERT INTO file_objects (file_id, role, bucket, object_key, content_type, size_bytes, checksum_sha256, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $record->fileId,
            $record->role,
            $record->bucket,
            $record->key,
            $record->contentType,
            $record->sizeBytes,
            $record->checksumSha256,
            $record->createdAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ]);
        return (int) $this->pdo()->lastInsertId();
    }

    public function insertVariant(VariantRecord $record): void
    {
        $stmt = $this->pdo()->prepare('INSERT INTO file_variants (file_id, object_id, variant, width, height, fit, format, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $record->fileId,
            $record->objectId,
            $record->variant,
            $record->width,
            $record->height,
            $record->fit->value,
            $record->format->value,
            $record->createdAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<ObjectRecord> */
    public function objectsOf(string $fileId): array
    {
        $stmt = $this->pdo()->prepare('SELECT * FROM file_objects WHERE file_id = ? ORDER BY CASE role WHEN \'original\' THEN 0 ELSE 1 END, id ASC');
        $stmt->execute([$fileId]);
        $result = [];
        while ($row = $stmt->fetch()) {
            $result[] = $this->hydrateObject($row);
        }
        return $result;
    }

    public function originalOf(string $fileId): ?ObjectRecord
    {
        $stmt = $this->pdo()->prepare('SELECT * FROM file_objects WHERE file_id = ? AND role = ? LIMIT 1');
        $stmt->execute([$fileId, 'original']);
        $row = $stmt->fetch();
        return $row === false ? null : $this->hydrateObject($row);
    }

    /** @return array{variant: VariantRecord, object: ObjectRecord}|null */
    public function findVariant(string $fileId, string $variant): ?array
    {
        $stmt = $this->pdo()->prepare('SELECT v.*, o.role, o.bucket, o.object_key, o.content_type, o.size_bytes, o.checksum_sha256, o.created_at AS object_created_at FROM file_variants v INNER JOIN file_objects o ON o.id = v.object_id WHERE v.file_id = ? AND v.variant = ? LIMIT 1');
        $stmt->execute([$fileId, $variant]);
        $row = $stmt->fetch();
        return $row === false ? null : $this->hydrateJoin($row);
    }

    /** @return list<array{variant: VariantRecord, object: ObjectRecord}> */
    public function variantsOf(string $fileId): array
    {
        $stmt = $this->pdo()->prepare('SELECT v.*, o.role, o.bucket, o.object_key, o.content_type, o.size_bytes, o.checksum_sha256, o.created_at AS object_created_at FROM file_variants v INNER JOIN file_objects o ON o.id = v.object_id WHERE v.file_id = ? ORDER BY v.id ASC');
        $stmt->execute([$fileId]);
        $result = [];
        while ($row = $stmt->fetch()) {
            $result[] = $this->hydrateJoin($row);
        }
        return $result;
    }

    public function delete(string $fileId): bool
    {
        $stmt = $this->pdo()->prepare('DELETE FROM files WHERE id = ?');
        $stmt->execute([$fileId]);
        return $stmt->rowCount() > 0;
    }

    private function pdo(): \PDO
    {
        return $this->db->getInternalHandler();
    }

    private function hydrateFile(array $row): FileRecord
    {
        $utc = new DateTimeZone('UTC');
        return new FileRecord(
            (string) $row['id'],
            (string) $row['tenant_id'],
            $row['tenant_identifier'] !== null ? (string) $row['tenant_identifier'] : null,
            Category::from((string) $row['category']),
            Visibility::from((string) $row['visibility']),
            $row['title'] !== null ? (string) $row['title'] : null,
            $row['created_by_user_id'] !== null ? (string) $row['created_by_user_id'] : null,
            new DateTimeImmutable((string) $row['created_at'], $utc),
            new DateTimeImmutable((string) $row['updated_at'], $utc),
        );
    }

    private function hydrateObject(array $row): ObjectRecord
    {
        $utc = new DateTimeZone('UTC');
        return new ObjectRecord(
            (int) $row['id'],
            (string) $row['file_id'],
            (string) $row['role'],
            (string) $row['bucket'],
            (string) $row['object_key'],
            (string) $row['content_type'],
            (int) $row['size_bytes'],
            $row['checksum_sha256'] !== null ? (string) $row['checksum_sha256'] : null,
            new DateTimeImmutable((string) ($row['object_created_at'] ?? $row['created_at']), $utc),
        );
    }

    /** @return array{variant: VariantRecord, object: ObjectRecord} */
    private function hydrateJoin(array $row): array
    {
        $utc = new DateTimeZone('UTC');
        $variant = new VariantRecord(
            (int) $row['id'],
            (string) $row['file_id'],
            (int) $row['object_id'],
            (string) $row['variant'],
            (int) $row['width'],
            (int) $row['height'],
            Fit::from((string) $row['fit']),
            ImageFormat::from((string) $row['format']),
            new DateTimeImmutable((string) $row['created_at'], $utc),
        );
        $object = new ObjectRecord(
            (int) $row['object_id'],
            (string) $row['file_id'],
            (string) $row['role'],
            (string) $row['bucket'],
            (string) $row['object_key'],
            (string) $row['content_type'],
            (int) $row['size_bytes'],
            $row['checksum_sha256'] !== null ? (string) $row['checksum_sha256'] : null,
            new DateTimeImmutable((string) $row['object_created_at'], $utc),
        );
        return ['variant' => $variant, 'object' => $object];
    }
}

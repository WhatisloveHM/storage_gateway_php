<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Domain\Category;
use App\Domain\Exception\InvalidInputException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Visibility;
use App\Domain\Model\FileRecord;
use App\Services\ReferenceService;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemoryFileRepository;
use Tests\Support\InMemoryReferenceRepository;

final class ReferenceServiceTest extends TestCase
{
    public function testAttachDetachAndIdempotentDetach(): void
    {
        $files = new InMemoryFileRepository();
        $refs = new InMemoryReferenceRepository();
        $id = str_repeat('a', 32);
        $files->insert(new FileRecord($id, 'tenant', null, Category::Document, Visibility::Public, null, null, new \DateTimeImmutable('2026-01-01T00:00:00Z'), new \DateTimeImmutable('2026-01-01T00:00:00Z')));
        $service = new ReferenceService($files, $refs);

        $attached = $service->attach($id, 'tenant', 'crm', 'invoice', '42');
        self::assertTrue($attached->created);
        self::assertSame([
            'tenantId' => 'tenant',
            'sourceSystem' => 'crm',
            'entityType' => 'invoice',
            'entityId' => '42',
            'fileId' => $id,
        ], $attached->reference);

        self::assertFalse($service->attach($id, 'tenant', 'crm', 'invoice', '42')->created);
        self::assertTrue($service->detach($id, 'tenant', 'crm', 'invoice', '42'));
        self::assertFalse($service->detach($id, 'tenant', 'crm', 'invoice', '42'));
    }

    public function testUnknownFileAndTenantMismatch(): void
    {
        $files = new InMemoryFileRepository();
        $refs = new InMemoryReferenceRepository();
        $service = new ReferenceService($files, $refs);
        $id = str_repeat('a', 32);

        try { $service->attach($id, 'tenant', 'crm', 'invoice', '42'); self::fail(); } catch (NotFoundException) { self::assertTrue(true); }

        $files->insert(new FileRecord($id, 'tenant', null, Category::Document, Visibility::Public, null, null, new \DateTimeImmutable('2026-01-01T00:00:00Z'), new \DateTimeImmutable('2026-01-01T00:00:00Z')));
        try { $service->attach($id, 'other', 'crm', 'invoice', '42'); self::fail(); } catch (InvalidInputException) { self::assertTrue(true); }
    }

    public function testEmptyAndTooLongFieldsAreInvalid(): void
    {
        $files = new InMemoryFileRepository();
        $refs = new InMemoryReferenceRepository();
        $id = str_repeat('b', 32);
        $files->insert(new FileRecord($id, 'tenant', null, Category::Document, Visibility::Public, null, null, new \DateTimeImmutable('2026-01-01T00:00:00Z'), new \DateTimeImmutable('2026-01-01T00:00:00Z')));
        $service = new ReferenceService($files, $refs);

        try { $service->attach($id, 'tenant', '', 'invoice', '42'); self::fail(); } catch (InvalidInputException) { self::assertTrue(true); }
        try { $service->attach($id, 'tenant', str_repeat('x', 129), 'invoice', '42'); self::fail(); } catch (InvalidInputException) { self::assertTrue(true); }
    }

    public function testDetachUnknownFileIsNotFound(): void
    {
        $service = new ReferenceService(new InMemoryFileRepository(), new InMemoryReferenceRepository());
        try { $service->detach(str_repeat('c', 32), 'tenant', 'crm', 'invoice', '42'); self::fail(); } catch (NotFoundException) { self::assertTrue(true); }
    }
}

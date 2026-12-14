<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\InvalidInputException;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final readonly class StorageKeyBuilder
{
    private string $prefix;

    public function __construct(string $prefix = 'tenants')
    {
        $trimmed = trim($prefix, '/');
        if ($trimmed === '') {
            throw new InvalidInputException('Storage key prefix must not be empty');
        }
        $this->prefix = $trimmed;
    }

    public function original(string $tenantId, Category $c, string $fileId, string $ext, DateTimeInterface $createdAt): string
    {
        $this->assertTenantId($tenantId);
        FileId::assertValid($fileId);
        $ext = $this->normalizeExt($ext);
        [$year, $month] = $this->dateParts($createdAt);

        $folder = $c->folder();
        $middle = $c === Category::Image ? $folder . '/o' : $folder;

        return sprintf('%s/%s/%s/%s/%s/%s.%s', $this->prefix, $tenantId, $middle, $year, $month, $fileId, $ext);
    }

    public function variant(string $tenantId, string $fileId, DateTimeInterface $createdAt, int $w, int $h, Fit $fit, ImageFormat $fmt): string
    {
        $this->assertTenantId($tenantId);
        FileId::assertValid($fileId);
        if ($w < 0 || $h < 0 || ($w === 0 && $h === 0)) {
            throw new InvalidInputException('Width and height must be at least 0 and not both 0');
        }
        [$year, $month] = $this->dateParts($createdAt);

        $name = self::variantName($w, $h, $fit, $fmt);
        return sprintf('%s/%s/images/v/%s/%s/%s/%s', $this->prefix, $tenantId, $year, $month, $fileId, $name);
    }

    public static function variantName(int $w, int $h, Fit $fit, ImageFormat $fmt): string
    {
        if ($w < 0 || $h < 0 || ($w === 0 && $h === 0)) {
            throw new InvalidInputException('Width and height must be at least 0 and not both 0');
        }
        return sprintf('w%d_h%d_fit-%s.%s', $w, $h, $fit->value, $fmt->value);
    }

    private function assertTenantId(string $tenantId): void
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $tenantId)
            || str_contains($tenantId, '..')) {
            throw new InvalidInputException('Tenant ID is invalid');
        }
    }

    private function normalizeExt(string $ext): string
    {
        $ext = strtolower(ltrim(trim($ext), '.'));
        if ($ext === '') {
            return 'bin';
        }
        if (!preg_match('/^[a-z0-9]{1,10}$/D', $ext)) {
            throw new InvalidInputException('File extension must match ^[a-z0-9]{1,10}$');
        }
        return $ext;
    }

    private function dateParts(DateTimeInterface $date): array
    {
        $utc = DateTimeImmutable::createFromInterface($date)->setTimezone(new DateTimeZone('UTC'));
        return [$utc->format('Y'), $utc->format('m')];
    }
}

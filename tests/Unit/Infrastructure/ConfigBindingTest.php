<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure;

use App\Infrastructure\ConfigLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigBindingTest extends TestCase
{
    public function testBindsNestedStorageGatewayKey(): void
    {
        $config = ConfigLoader::load([
            'StorageGateway__S3__PublicUrl' => 'http://cdn.example.test',
        ]);

        self::assertSame('http://cdn.example.test', $config['StorageGateway']['S3']['PublicUrl']);
    }

    #[DataProvider('booleanValues')]
    public function testParsesBooleanValues(string $value, bool $expected): void
    {
        $config = ConfigLoader::load([
            'StorageGateway__ImagesCdnEnabledDefault' => $value,
            'StorageGateway__S3__UsePathStyle' => $value,
        ]);

        self::assertSame($expected, $config['StorageGateway']['ImagesCdnEnabledDefault']);
        self::assertSame($expected, $config['StorageGateway']['S3']['UsePathStyle']);
    }

    public static function booleanValues(): array
    {
        return [
            'false' => ['false', false],
            'true' => ['true', true],
            'zero' => ['0', false],
            'one' => ['1', true],
        ];
    }

    public function testStorageDatabaseConnectionOverride(): void
    {
        $config = ConfigLoader::load([
            'STORAGE_DB_CONNECTION' => 'mysql:host=db.example;port=3307;dbname=test;charset=utf8mb4',
        ]);

        self::assertSame(
            'mysql:host=db.example;port=3307;dbname=test;charset=utf8mb4',
            $config['database']['dsn'],
        );
        self::assertSame(
            'mysql:host=db.example;port=3307;dbname=test;charset=utf8mb4',
            $config['ConnectionStrings']['StorageDatabase'],
        );
    }

    public function testDockerConfigMerge(): void
    {
        $config = ConfigLoader::load(['APP_ENV' => 'docker']);

        self::assertSame('http://s3:8333', $config['StorageGateway']['S3']['ServiceUrl']);
        self::assertSame('mysql:host=mysql;port=3306;dbname=storage_gateway;charset=utf8mb4', $config['database']['dsn']);
    }

    public function testEmptyOptionalStringsMeanNotSet(): void
    {
        $config = ConfigLoader::load([
            'StorageGateway__SharedCdnDomain' => '',
            'StorageGateway__InternalToken' => '',
        ]);

        self::assertNull($config['StorageGateway']['SharedCdnDomain']);
        self::assertNull($config['StorageGateway']['InternalToken']);
    }

    public function testInvalidBooleanOverrideKeepsConfigDefault(): void
    {
        $default = ConfigLoader::load([])['StorageGateway']['ImagesCdnEnabledDefault'];
        $config = ConfigLoader::load([
            'StorageGateway__ImagesCdnEnabledDefault' => 'garbage',
        ]);

        self::assertSame($default, $config['StorageGateway']['ImagesCdnEnabledDefault']);
    }

    public function testNumericValuesAreCastExplicitly(): void
    {
        $config = ConfigLoader::load([
            'StorageGateway__PresignedUrlTtlSeconds' => '42',
            'StorageGateway__MaxUploadBytes' => '1234',
            'StorageGateway__ThumbnailSizes__0__width' => '320',
            'StorageGateway__ThumbnailSizes__0__height' => '180',
        ]);

        self::assertSame(42, $config['StorageGateway']['PresignedUrlTtlSeconds']);
        self::assertSame(1234, $config['StorageGateway']['MaxUploadBytes']);
        self::assertSame(320, $config['StorageGateway']['ThumbnailSizes'][0]['width']);
        self::assertSame(180, $config['StorageGateway']['ThumbnailSizes'][0]['height']);
    }
}

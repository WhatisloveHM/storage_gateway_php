<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure;

use App\Domain\Disposition;
use App\Infrastructure\Storage\S3ObjectStorage;
use PHPUnit\Framework\TestCase;

final class S3ObjectStoragePresignTest extends TestCase
{
    private function storage(): S3ObjectStorage
    {
        return new S3ObjectStorage([
            'Region' => 'us-east-1',
            'AccessKeyId' => 'storage',
            'SecretAccessKey' => 'storage',
            'ServiceUrl' => 'http://s3:8333',
            'PublicUrl' => 'http://localhost:8333',
            'UsePathStyle' => true,
        ]);
    }

    public function testAttachmentUrlUsesPublicPathStyleAndParameters(): void
    {
        $url = $this->storage()->presignGet('shared-bucket', 'tenants/demo/file.txt', 300, Disposition::Attachment, 'text/plain', 'report.txt');
        self::assertStringStartsWith('http://localhost:8333/', $url);
        self::assertStringNotContainsString('s3:8333', $url);
        self::assertStringContainsString('/shared-bucket/tenants/demo/file.txt', $url);
        self::assertStringContainsString('X-Amz-Expires=300', $url);
        self::assertStringContainsString('response-content-disposition=', $url);
        self::assertStringContainsString('attachment', $url);
        self::assertStringContainsString('response-content-type=text%2Fplain', $url);
    }

    public function testInlineAndUnsafeFilenameDoNotIncludeContentTypeOrInjectHeader(): void
    {
        $url = $this->storage()->presignGet('bucket', 'key', 60, Disposition::Inline, null, null);
        self::assertStringNotContainsString('response-content-type=', $url);
        self::assertStringContainsString('inline', $url);

        $unsafe = $this->storage()->presignGet('bucket', 'key', 60, Disposition::Attachment, null, "bad\"name\r\nX-Injected: yes.txt");
        $query = parse_url($unsafe, PHP_URL_QUERY) ?: '';
        self::assertStringNotContainsString("\r", $query);
        self::assertStringNotContainsString("\n", $query);
        self::assertStringNotContainsString('X-Injected%0A', $query);
        self::assertStringNotContainsString('X-Injected%0D', $query);
    }
}

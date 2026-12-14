<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Domain\Exception\InvalidInputException;
use App\Domain\Exception\PayloadTooLargeException;
use App\Http\Input\UploadRequestParser;
use PHPUnit\Framework\TestCase;

final class UploadRequestParserTest extends TestCase
{
    public function testPayloadAndCollectedFieldErrors(): void
    {
        $parser = new UploadRequestParser(static fn (string $path): bool => true);
        try { $parser->parse([], [], 200, 100, 100); self::fail(); }
        catch (PayloadTooLargeException) { self::assertTrue(true); }

        try { $parser->parse([], ['file' => 'bad'], 0, 1000, 100); self::fail(); }
        catch (InvalidInputException $e) {
            self::assertArrayHasKey('tenant_id', $e->errors);
            self::assertArrayHasKey('category', $e->errors);
            self::assertArrayHasKey('file', $e->errors);
        }

        foreach ([UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE] as $error) {
            try { $parser->parse(['tenant_id' => 't', 'category' => 'other', 'visibility' => 'public'], ['file' => ['name' => 'x.txt', 'tmp_name' => '/tmp/x', 'error' => $error, 'size' => 1]], 0, 1000, 100); self::fail(); }
            catch (PayloadTooLargeException) { self::assertTrue(true); }
        }
    }

    public function testContentLengthAndArrayFileAndGenerateThumbnailValidation(): void
    {
        $parser = new UploadRequestParser(static fn (string $path): bool => true);

        try { $parser->parse([], [], 101, 100, 100); self::fail(); } catch (PayloadTooLargeException) { self::assertTrue(true); }

        $post = ['tenant_id' => 'tenant', 'category' => 'document', 'visibility' => 'public', 'generate_thumbnails' => '1'];
        try { $parser->parse($post, ['file' => ['name' => ['a.txt'], 'tmp_name' => ['tmp'], 'error' => [UPLOAD_ERR_OK], 'size' => [1]]], 0, 1000, 100); self::fail(); }
        catch (InvalidInputException $e) {
            self::assertArrayHasKey('generate_thumbnails', $e->errors);
            self::assertArrayHasKey('file', $e->errors);
        }
    }

    public function testEachUploadErrorIsMapped(): void
    {
        $parser = new UploadRequestParser(static fn (string $path): bool => true);
        $post = ['tenant_id' => 'tenant', 'category' => 'document', 'visibility' => 'public'];

        foreach ([UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE] as $error) {
            try { $parser->parse($post, ['file' => ['name' => 'x.txt', 'tmp_name' => 'tmp', 'error' => $error, 'size' => 1]], 0, 1000, 100); self::fail(); } catch (PayloadTooLargeException) { self::assertTrue(true); }
        }
        foreach ([UPLOAD_ERR_NO_FILE, UPLOAD_ERR_PARTIAL] as $error) {
            try { $parser->parse($post, ['file' => ['name' => 'x.txt', 'tmp_name' => 'tmp', 'error' => $error, 'size' => 1]], 0, 1000, 100); self::fail(); } catch (InvalidInputException $e) { self::assertArrayHasKey('file', $e->errors); }
        }
        foreach ([UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE] as $error) {
            try { $parser->parse($post, ['file' => ['name' => 'x.txt', 'tmp_name' => 'tmp', 'error' => $error, 'size' => 1]], 0, 1000, 100); self::fail(); } catch (\App\Domain\Exception\StorageException) { self::assertTrue(true); }
        }
        try { $parser->parse($post, ['file' => ['name' => 'x.txt', 'tmp_name' => 'tmp', 'error' => 99, 'size' => 1]], 0, 1000, 100); self::fail(); } catch (InvalidInputException $e) { self::assertArrayHasKey('file', $e->errors); }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Domain\Exception\ConflictException;
use App\Domain\Exception\IdempotencyConflictException;
use App\Domain\Exception\InvalidInputException;
use App\Domain\Exception\MisconfiguredTenantException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\PayloadTooLargeException;
use App\Domain\Exception\StorageException;
use App\Domain\Exception\UnauthorizedException;
use App\Domain\Exception\UnsupportedImageException;
use App\Domain\Exception\UnsupportedMediaTypeException;
use App\Http\ProblemDetails;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\CollectingLogger;

final class ProblemDetailsTest extends TestCase
{
    public function testMapsAndDoesNotLeakInternalMessages(): void
    {
        $pd = new ProblemDetails(new CollectingLogger());
        $body = $pd->create(new InvalidInputException('bad'), 'req123456', '/test')->getContent();
        self::assertStringContainsString('400', $body);

        $body = $pd->create(new \RuntimeException('secret-super-value'), 'req123456', '/test')->getContent();
        self::assertStringNotContainsString('secret-super-value', $body);
        self::assertStringContainsString('internal_error', $body);

        $pdo = new \PDOException('secret database password');
        $body = $pd->create($pdo, 'req123456', '/test')->getContent();
        self::assertStringNotContainsString('secret database password', $body);
    }

    public function testClientErrorsAreLoggedAsWarningsWithoutTrace(): void
    {
        $logger = new CollectingLogger();

        (new ProblemDetails($logger))->create(new NotFoundException(), 'req123456', '/test');

        self::assertCount(1, $logger->records);
        self::assertSame('warning', $logger->records[0]['level']);
        self::assertSame([
            'request_id',
            'status',
            'code',
            'exception_class',
            'exception_message',
        ], array_keys($logger->records[0]['context']));
        self::assertSame('req123456', $logger->records[0]['context']['request_id']);
        self::assertSame(404, $logger->records[0]['context']['status']);
        self::assertSame('not_found', $logger->records[0]['context']['code']);
    }

    public function testServerErrorsAreLoggedAsErrorsWithTrace(): void
    {
        $logger = new CollectingLogger();

        (new ProblemDetails($logger))->create(new \RuntimeException('server failure'), 'req123456', '/test');

        self::assertCount(1, $logger->records);
        self::assertSame('error', $logger->records[0]['level']);
        self::assertArrayHasKey('exception_trace', $logger->records[0]['context']);
        self::assertSame('req123456', $logger->records[0]['context']['request_id']);
        self::assertSame(500, $logger->records[0]['context']['status']);
        self::assertSame('internal_error', $logger->records[0]['context']['code']);
    }

    public static function exceptionProvider(): array
    {
        return [
            'invalid' => [new InvalidInputException('bad'), 400, 'invalid_input'],
            'unauthorized' => [new UnauthorizedException(), 401, 'unauthorized'],
            'not found' => [new NotFoundException(), 404, 'not_found'],
            'conflict' => [new ConflictException(), 409, 'conflict'],
            'idempotency conflict' => [new IdempotencyConflictException(), 409, 'idempotency_conflict'],
            'payload' => [new PayloadTooLargeException(), 413, 'payload_too_large'],
            'media' => [new UnsupportedMediaTypeException(), 415, 'unsupported_media_type'],
            'image' => [new UnsupportedImageException(), 415, 'unsupported_media_type'],
            'misconfigured' => [new MisconfiguredTenantException(), 500, 'tenant_misconfigured'],
            'storage' => [new StorageException(), 502, 'storage_error'],
            'pdo' => [new \PDOException('secret'), 500, 'internal_error'],
            'runtime' => [new \RuntimeException('secret'), 500, 'internal_error'],
        ];
    }

    #[DataProvider('exceptionProvider')]
    public function testExceptionMappingsAndContentType(\Throwable $error, int $status, string $code): void
    {
        $response = (new ProblemDetails(new CollectingLogger()))->create($error, 'req123456', '/test');
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaders()->get('Content-Type'));
        $body = $response->getContent();
        self::assertStringContainsString('"code":"' . $code . '"', $body);
        if ($error instanceof \PDOException || $error instanceof \RuntimeException) {
            self::assertStringNotContainsString('secret', $body);
        }
    }
}

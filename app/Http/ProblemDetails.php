<?php

declare(strict_types=1);

namespace App\Http;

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
use Phalcon\Http\Response;
use Psr\Log\LoggerInterface;
use Throwable;

final class ProblemDetails
{
    public function __construct(private readonly LoggerInterface $logger) {}

    public function create(Throwable $error, string $requestId, string $instance): Response
    {
        [$status, $title, $detail, $code] = $this->map($error);

        $errors = null;
        if ($error instanceof InvalidInputException && $error->errors !== []) {
            $errors = $error->errors;
        }

        $context = [
            'request_id' => $requestId,
            'status' => $status,
            'code' => $code,
            'exception_class' => $error::class,
            'exception_message' => $error->getMessage(),
        ];
        if ($status >= 500) {
            $context['exception_trace'] = $error->getTraceAsString();
            $this->logger->error('HTTP request failed', $context);
        } else {
            $this->logger->warning('HTTP request failed', $context);
        }

        return $this->buildResponse($status, $title, $detail, $code, $requestId, $instance, $errors);
    }

    /** @return array{int,string,string,string} */
    private function map(Throwable $error): array
    {
        if ($error instanceof InvalidInputException) return [400, 'Bad Request', $error->getMessage() ?: 'Invalid input', $error->getMachineCode()];
        if ($error instanceof UnauthorizedException) return [401, 'Unauthorized', 'Unauthorized', 'unauthorized'];
        if ($error instanceof IdempotencyConflictException) return [409, 'Conflict', $error->getMessage(), $error->getMachineCode()];
        if ($error instanceof NotFoundException) return [404, 'Not Found', $error->getMessage() ?: 'Resource not found', $error->getMachineCode()];
        if ($error instanceof ConflictException) return [409, 'Conflict', $error->getMessage() ?: 'Conflict', $error->getMachineCode()];
        if ($error instanceof PayloadTooLargeException) return [413, 'Payload Too Large', $error->getMessage() ?: 'Payload too large', $error->getMachineCode()];
        if ($error instanceof UnsupportedMediaTypeException || $error instanceof UnsupportedImageException) return [415, 'Unsupported Media Type', $error->getMessage() ?: 'Unsupported media type', $error->getMachineCode()];
        if ($error instanceof MisconfiguredTenantException) return [500, 'Internal Server Error', 'Tenant storage is misconfigured', 'tenant_misconfigured'];
        if ($error instanceof StorageException) return [502, 'Bad Gateway', 'Storage operation failed', 'storage_error'];
        if ($error instanceof \PDOException) return [500, 'Internal Server Error', 'An internal server error occurred', 'internal_error'];
        return [500, 'Internal Server Error', 'An internal server error occurred', 'internal_error'];
    }

    public function statusResponse(int $status, string $title, string $detail, string $code, string $requestId, string $instance): Response
    {
        return $this->buildResponse($status, $title, $detail, $code, $requestId, $instance);
    }

    private function buildResponse(
        int $status,
        string $title,
        string $detail,
        string $code,
        string $requestId,
        string $instance,
        ?array $errors = null,
    ): Response {
        $body = [
            'type' => 'about:blank',
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => $instance,
            'code' => $code,
            'requestId' => $requestId,
        ];
        if ($errors !== null) {
            $body['errors'] = (object) $errors;
        }

        $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $response = new Response();
        $response->setStatusCode($status);
        $response->setHeader('Content-Type', 'application/problem+json');
        $response->setHeader('X-Request-Id', $requestId);
        $response->setContent($json);
        return $response;
    }
}

<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Disposition;
use App\Domain\Exception\InvalidInputException;
use App\Domain\FileId;
use App\Http\Input\ResolveUrlQueryParser;
use App\Http\Input\UploadRequestParser;
use App\Services\FileService;
use App\Services\FileView;
use Phalcon\Http\Response;
use Phalcon\Mvc\Micro;

final class FileController
{
    public function __construct(
        private readonly FileService $files,
        private readonly UploadRequestParser $uploadParser,
        private readonly ResolveUrlQueryParser $urlParser,
    ) {}

    public function upload(Micro $app): Response
    {
        $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
        $postMaxBytes = $this->parsePostMaxSize((string) ini_get('post_max_size'));
        $config = $app->getDI()->getShared('config');
        $command = $this->uploadParser->parse($_POST, $_FILES, $contentLength, $postMaxBytes, (int) $config['StorageGateway']['MaxUploadBytes']);
        $idempotencyKey = null;
        foreach ($app->request->getHeaders() as $headerName => $headerValue) {
            if (strcasecmp((string) $headerName, 'Idempotency-Key') === 0) {
                $idempotencyKey = (string) $headerValue;
                break;
            }
        }
        $view = $this->files->upload($command, $idempotencyKey);

        $response = $this->json($app->response, $view->statusCode, $this->fileView($view));
        $response->setHeader('Location', '/api/v1/files/' . $view->file->id);
        return $response;
    }

    public function url(Micro $app, string $id): Response
    {
        $this->assertId($id);
        $query = $this->urlParser->parse($id, $app->request->getQuery(), Disposition::Inline);
        $result = $this->files->resolveUrl($query);
        $response = $this->json($app->response, 200, ['url' => $result->url, 'kind' => $result->kind, 'expiresAtUtc' => $result->expiresAtUtc]);
        $response->setHeader('Cache-Control', 'no-store');
        return $response;
    }

    public function downloadUrl(Micro $app, string $id): Response
    {
        $this->assertId($id);
        $query = $this->urlParser->parse($id, $app->request->getQuery(), Disposition::Attachment);
        $result = $this->files->downloadUrl($query);
        $response = $this->json($app->response, 200, ['url' => $result->url, 'kind' => $result->kind, 'expiresAtUtc' => $result->expiresAtUtc]);
        $response->setHeader('Cache-Control', 'no-store');
        return $response;
    }

    public function delete(Micro $app, string $id): Response
    {
        $this->assertId($id);
        $this->files->delete($id);
        return $this->json($app->response, 204, null);
    }

    private function assertId(string $id): void
    {
        try { FileId::assertValid($id); }
        catch (InvalidInputException $error) { throw new InvalidInputException('File ID is invalid', 400, $error); }
    }

    private function fileView(FileView $view): array
    {
        $variants = [];
        foreach ($view->variants as $variant) {
            $variants[] = [
                'variant' => $variant->variant->variant,
                'bucket' => $variant->object->bucket,
                'key' => $variant->object->key,
                'contentType' => $variant->object->contentType,
                'sizeBytes' => $variant->object->sizeBytes,
                'width' => $variant->variant->width,
                'height' => $variant->variant->height,
            ];
        }
        return [
            'id' => $view->file->id,
            'tenantId' => $view->file->tenantId,
            'category' => $view->file->category->value,
            'visibility' => $view->file->visibility->value,
            'title' => $view->file->title,
            'createdAtUtc' => $view->file->createdAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'original' => [
                'bucket' => $view->original->bucket,
                'key' => $view->original->key,
                'contentType' => $view->original->contentType,
                'sizeBytes' => $view->original->sizeBytes,
            ],
            'variants' => $variants,
        ];
    }

    private function json(Response $response, int $status, ?array $body): Response
    {
        $response->setStatusCode($status);
        $response->setHeader('Content-Type', 'application/json');
        if ($status !== 204) {
            $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $response->setContent($json);
        }
        return $response;
    }

    private function parsePostMaxSize(string $value): int
    {
        $value = trim(strtolower($value));
        if ($value === '' || $value === '-1') return PHP_INT_MAX;
        if (preg_match('/^(\d+)([kmg])?$/', $value, $matches) !== 1) return PHP_INT_MAX;
        $number = (int) $matches[1];
        $unit = $matches[2] ?? '';
        return $number * match ($unit) { 'g' => 1024 * 1024 * 1024, 'm' => 1024 * 1024, 'k' => 1024, default => 1 };
    }
}

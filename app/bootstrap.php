<?php

declare(strict_types=1);

use Phalcon\Di\FactoryDefault;
use Phalcon\Mvc\Micro;
use App\Infrastructure\Storage\ImageProcessor;
use App\Infrastructure\Storage\S3ObjectStorage;
use App\Services\Port\ImageProcessorInterface;
use App\Services\Port\ObjectStorage;

$config = \App\Infrastructure\ConfigLoader::load(getenv() ?: []);

$dsnParts = [];
foreach (explode(';', $config['database']['dsn']) as $dsnPart) {
    $separator = strpos($dsnPart, '=');
    if ($separator !== false) {
        $dsnParts[substr($dsnPart, 0, $separator)] = substr($dsnPart, $separator + 1);
    }
}

$di = new FactoryDefault(); // like Laravel's service container
$di->setShared('config', fn (): array => $config); // like a Laravel singleton binding
$di->setShared('db', function () use ($dsnParts, $config) {
    return new Phalcon\Db\Adapter\Pdo\Mysql([ // like Laravel's database connection service
        'host' => $dsnParts['host'] ?? 'mysql',
        'port' => (int) ($dsnParts['port'] ?? 3306),
        'dbname' => $dsnParts['dbname'] ?? 'storage_gateway',
        'charset' => $dsnParts['charset'] ?? 'utf8mb4',
        'username' => $config['database']['user'],
        'password' => $config['database']['password'],
    ]);
});

$di->setShared('transaction', fn () => new App\Infrastructure\Persistence\PdoTransactionRunner($di->getShared('db')));
$di->setShared('fileRepository', fn () => new App\Infrastructure\Persistence\PdoFileRepository($di->getShared('db')));
$di->setShared('idempotencyRepository', fn () => new App\Infrastructure\Persistence\PdoIdempotencyRepository($di->getShared('db')));
$di->setShared('referenceRepository', fn () => new App\Infrastructure\Persistence\PdoReferenceRepository($di->getShared('db')));
$di->setShared('tenantProfileRepository', fn () => new App\Infrastructure\Persistence\PdoTenantProfileRepository($di->getShared('db')));
$di->setShared('logger', fn () => new App\Infrastructure\Logging\StderrJsonLogger());
$di->setShared('clock', fn () => new App\Domain\SystemClock());
$di->setShared('idGenerator', fn () => new App\Domain\RandomIdGenerator());
$di->setShared('storageTargetResolver', fn () => new App\Domain\StorageTargetResolver());
$di->setShared('urlResolver', fn () => new App\Domain\UrlResolver());

$di->setShared('storageKeyBuilder', fn () => new App\Domain\StorageKeyBuilder($config['StorageGateway']['TenantPathPrefix'] ?? 'tenants'));
$di->setShared('storageDefaults', fn () => new App\Domain\StorageDefaults(
    (string) ($config['StorageGateway']['SharedBucket'] ?? 'storage-gateway'),
    isset($config['StorageGateway']['SharedCdnDomain']) ? (string) $config['StorageGateway']['SharedCdnDomain'] : null,
    (bool) ($config['StorageGateway']['ImagesCdnEnabledDefault'] ?? false),
    (string) ($config['StorageGateway']['S3']['Region'] ?? 'us-east-1'),
));
$di->setShared('ttlPolicy', fn () => new App\Domain\TtlPolicy((int) ($config['StorageGateway']['PresignedUrlTtlSeconds'] ?? 3600)));

$di->setShared('objectStorage', fn (): ObjectStorage => new S3ObjectStorage($config['StorageGateway']['S3']));
$di->setShared('imageProcessor', fn (): ImageProcessorInterface => new ImageProcessor());

$thumbnailSpecs = \App\Infrastructure\ConfigValidator::thumbnailSpecs($config['StorageGateway']['ThumbnailSizes'] ?? []);
$maxUploadBytes = (int) ($config['StorageGateway']['MaxUploadBytes'] ?? 20971520);
if ($maxUploadBytes <= 0) {
    throw new \App\Domain\Exception\InvalidInputException('StorageGateway.MaxUploadBytes must be greater than 0');
}

$di->setShared('fileService', fn () => new App\Services\FileService(
    $di->getShared('fileRepository'),
    $di->getShared('idempotencyRepository'),
    $di->getShared('referenceRepository'),
    $di->getShared('tenantProfileRepository'),
    $di->getShared('transaction'),
    $di->getShared('objectStorage'),
    $di->getShared('imageProcessor'),
    $di->getShared('clock'),
    $di->getShared('idGenerator'),
    $di->getShared('storageKeyBuilder'),
    $di->getShared('storageTargetResolver'),
    $di->getShared('storageDefaults'),
    $di->getShared('urlResolver'),
    $di->getShared('ttlPolicy'),
    $di->getShared('logger'),
    $thumbnailSpecs,
    $maxUploadBytes,
));
$di->setShared('referenceService', fn () => new App\Services\ReferenceService(
    $di->getShared('fileRepository'),
    $di->getShared('referenceRepository'),
));

$di->setShared('uploadRequestParser', fn () => new App\Http\Input\UploadRequestParser());
$di->setShared('resolveUrlQueryParser', fn () => new App\Http\Input\ResolveUrlQueryParser());
$di->setShared('referenceBodyParser', fn () => new App\Http\Input\ReferenceBodyParser());
$di->setShared('referenceQueryParser', fn () => new App\Http\Input\ReferenceQueryParser());
$di->setShared('problemDetails', fn () => new App\Http\ProblemDetails($di->getShared('logger')));
$di->setShared('fileController', fn () => new App\Http\FileController(
    $di->getShared('fileService'),
    $di->getShared('uploadRequestParser'),
    $di->getShared('resolveUrlQueryParser'),
));
$di->setShared('referenceController', fn () => new App\Http\ReferenceController(
    $di->getShared('referenceService'),
    $di->getShared('referenceBodyParser'),
    $di->getShared('referenceQueryParser'),
));

$app = new Micro($di); // like a minimal Laravel route app, with no MVC models/views

$app->before(function () use ($app, $di, $config): bool {
    $start = hrtime(true);
    $di->setShared('requestStartNs', fn () => $start);

    $candidate = (string) $app->request->getHeader('X-Request-Id');
    $requestId = \App\Http\RequestId::resolve($candidate === '' ? null : $candidate);
    $di->setShared('requestId', fn () => $requestId);
    $app->response->setHeader('X-Request-Id', $requestId);

    $path = parse_url($app->request->getURI(), PHP_URL_PATH) ?: '/';
    $token = isset($config['StorageGateway']['InternalToken']) ? trim((string) $config['StorageGateway']['InternalToken']) : '';
    if ($token !== '' && !in_array($path, ['/health', '/swagger', '/openapi.yaml'], true)) {
        $provided = (string) $app->request->getHeader('X-Internal-Token');
        (new \App\Http\InternalTokenMiddleware($token))->authorize($path, $provided === '' ? null : $provided);
    }

    $method = strtoupper($app->request->getMethod());
    $known = ($path === '/api/v1/files' && $method === 'POST')
        || (preg_match('#^/api/v1/files/[^/]+/url$#D', $path) === 1 && $method === 'GET')
        || (preg_match('#^/api/v1/files/[^/]+/download-url$#D', $path) === 1 && $method === 'GET')
        || (preg_match('#^/api/v1/files/[^/]+/references$#D', $path) === 1 && in_array($method, ['POST', 'DELETE'], true))
        || (preg_match('#^/api/v1/files/[^/]+$#D', $path) === 1 && $method === 'DELETE');

    $pathIsKnownShape = $path === '/api/v1/files'
        || preg_match('#^/api/v1/files/[^/]+(?:/(?:url|download-url|references))?$#D', $path) === 1;
    if ($pathIsKnownShape && !$known) {
        $knownMethods = [];
        if ($path === '/api/v1/files') $knownMethods[] = 'POST';
        if (str_ends_with($path, '/url')) $knownMethods[] = 'GET';
        if (str_ends_with($path, '/download-url')) $knownMethods[] = 'GET';
        if (str_ends_with($path, '/references')) $knownMethods = ['POST', 'DELETE'];
        if (preg_match('#^/api/v1/files/[^/]+$#D', $path) === 1) $knownMethods = ['DELETE'];

        $allowed = implode(', ', array_values(array_unique($knownMethods)));
        $response = $di->getShared('problemDetails')->statusResponse(
            405,
            'Method Not Allowed',
            'Method not allowed',
            'method_not_allowed',
            $requestId,
            $path,
        );
        $response->setHeader('Allow', $allowed);
        $response->send();
        return false;
    }

    return true;
});

$app->finish(function () use ($app, $di): void {
    $requestId = $di->has('requestId') ? (string) $di->getShared('requestId') : 'unknown';
    $started = $di->has('requestStartNs') ? (int) $di->getShared('requestStartNs') : hrtime(true);
    $durationMs = (int) round((hrtime(true) - $started) / 1000000);
    $path = parse_url($app->request->getURI(), PHP_URL_PATH) ?: '/';
    $di->getShared('logger')->info('http.access', [
        'method' => strtoupper($app->request->getMethod()),
        'path' => $path,
        'status' => $app->response->getStatusCode(),
        'duration_ms' => $durationMs,
        'request_id' => $requestId,
    ]);
});

$app->error(function (Throwable $error) use ($app, $di): \Phalcon\Http\Response {
    $requestId = $di->has('requestId') ? (string) $di->getShared('requestId') : 'unknown';
    $path = parse_url($app->request->getURI(), PHP_URL_PATH) ?: '/';
    $response = $di->getShared('problemDetails')->create($error, $requestId, $path);
    $response->send();
    return $response;
});

$app->notFound(function () use ($app, $di): \Phalcon\Http\Response {
    $requestId = $di->has('requestId') ? (string) $di->getShared('requestId') : 'unknown';
    $path = parse_url($app->request->getURI(), PHP_URL_PATH) ?: '/';
    $response = $di->getShared('problemDetails')->statusResponse(404, 'Not Found', 'Route or resource not found', 'not_found', $requestId, $path);
    $response->send();
    return $response;
});

$app->get('/health', function () use ($app, $di): void {
    $dbStatus = 'ok';

    try {
        $db = $di->getShared('db');
        $db->query('SELECT 1')->fetch();
    } catch (Throwable) {
        $dbStatus = 'error';
    }

    $app->response
        ->setStatusCode($dbStatus === 'ok' ? 200 : 503)
        ->setHeader('Content-Type', 'application/json')
        ->setContent(json_encode([
            'status' => $dbStatus === 'ok' ? 'ok' : 'degraded',
            'db' => $dbStatus,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))
        ->send();
});

$app->post('/api/v1/files', function () use ($app, $di): \Phalcon\Http\Response {
    return $di->getShared('fileController')->upload($app); // like Laravel controller method
});
$app->get('/api/v1/files/{id}/url', function (string $id) use ($app, $di): \Phalcon\Http\Response {
    return $di->getShared('fileController')->url($app, $id); // like Laravel route-to-controller binding
});
$app->get('/api/v1/files/{id}/download-url', function (string $id) use ($app, $di): \Phalcon\Http\Response {
    return $di->getShared('fileController')->downloadUrl($app, $id);
});
$app->post('/api/v1/files/{id}/references', function (string $id) use ($app, $di): \Phalcon\Http\Response {
    return $di->getShared('referenceController')->attach($app, $id);
});
$app->delete('/api/v1/files/{id}/references', function (string $id) use ($app, $di): \Phalcon\Http\Response {
    return $di->getShared('referenceController')->detach($app, $id);
});
$app->delete('/api/v1/files/{id}', function (string $id) use ($app, $di): \Phalcon\Http\Response {
    return $di->getShared('fileController')->delete($app, $id);
});

$app->get('/openapi.yaml', function () use ($app): void {
    $path = dirname(__DIR__) . '/openapi.yaml';
    $content = is_file($path) ? (string) file_get_contents($path) : '';
    $app->response
        ->setStatusCode(is_file($path) ? 200 : 404)
        ->setHeader('Content-Type', 'application/yaml')
        ->setContent($content)
        ->send();
});

$app->get('/swagger', function () use ($app): void {
    $html = <<<'HTML'
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Storage Gateway Swagger UI</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5.17.14/swagger-ui.css">
  <style>body { margin: 0; background: #fafafa; }</style>
</head>
<body>
  <div id="swagger-ui"></div>
  <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5.17.14/swagger-ui-bundle.js"></script>
  <script>
    window.ui = SwaggerUIBundle({
      url: '/openapi.yaml',
      dom_id: '#swagger-ui',
      deepLinking: true,
      presets: [SwaggerUIBundle.presets.apis, SwaggerUIBundle.SwaggerUIStandalonePreset],
      layout: 'BaseLayout'
    });
  </script>
</body>
</html>
HTML;

    $app->response
        ->setStatusCode(200)
        ->setHeader('Content-Type', 'text/html; charset=utf-8')
        ->setContent($html)
        ->send();
});

$internalToken = isset($config['StorageGateway']['InternalToken']) ? trim((string) $config['StorageGateway']['InternalToken']) : '';
if ($internalToken === '') {
    $di->getShared('logger')->warning('Internal token authentication is disabled', ['request_id' => 'boot']);
}

return $app;

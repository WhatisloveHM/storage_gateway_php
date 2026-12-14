<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Disposition;
use App\Domain\Exception\InvalidInputException;
use App\Domain\FileId;
use App\Http\Input\ReferenceBodyParser;
use App\Http\Input\ReferenceQueryParser;
use App\Services\ReferenceService;
use Phalcon\Http\Response;
use Phalcon\Mvc\Micro;

final class ReferenceController
{
    public function __construct(
        private readonly ReferenceService $references,
        private readonly ReferenceBodyParser $bodyParser,
        private readonly ReferenceQueryParser $queryParser,
    ) {}

    public function attach(Micro $app, string $id): Response
    {
        $this->assertId($id);
        $values = $this->bodyParser->parse((string) $app->request->getRawBody());
        $result = $this->references->attach(
            $id,
            $values['tenantId'],
            $values['sourceSystem'],
            $values['entityType'],
            $values['entityId'],
        );
        $response = $this->json($app->response, $result->created ? 201 : 200, $result->reference);
        return $response;
    }

    public function detach(Micro $app, string $id): Response
    {
        $this->assertId($id);
        $values = $this->queryParser->parse($app->request->getQuery());
        $this->references->detach(
            $id,
            $values['tenant_id'],
            $values['source_system'],
            $values['entity_type'],
            $values['entity_id'],
        );
        return $this->json($app->response, 204, null);
    }

    private function assertId(string $id): void
    {
        try { FileId::assertValid($id); }
        catch (InvalidInputException $error) { throw new InvalidInputException('File ID is invalid', 400, $error); }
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
}

# Storage Gateway

A multi-tenant file storage microservice built with PHP and Phalcon Micro.
It validates internal uploads, stores originals and generated image variants, and keeps authoritative metadata in MySQL.
It resolves private delivery URLs through a CDN policy or short-lived presigned URLs.

## Architecture

```text
Http (routes, controllers, middleware)
  -> Services (FileService, ReferenceService, ports)
       -> Domain (rules and models)
  Infrastructure (PDO repositories, SeaweedFS S3 API, ImageProcessor)
       -> implements Services/Port interfaces

app/Domain/Model     -> FileRecord, ObjectRecord, VariantRecord, ImageInfo, RenderedImage
app/Services/Port    -> repositories, ObjectStorage, ImageProcessorInterface
app/Infrastructure   -> concrete persistence and storage adapters

Upload: validate input and bytes -> store original/thumbnail objects
       -> insert metadata in one MySQL transaction -> compensate object deletes on DB failure
```

## Quick start

Prerequisites: Docker Compose v2.24+ (uses `env_file` with `required: false`), Git, and PowerShell 5.1+ or bash. Docker Desktop should use Linux containers.

PowerShell:

```powershell
.\scripts\setup.ps1
```

Bash:

```bash
./scripts/setup.sh
```

The setup scripts automatically create `.env` from `.env.example` when `.env` is missing. They start the stack, wait for MySQL health, install Composer dependencies, migrate, and seed profiles.
`APP_ENV=docker` loads `config/config.docker.php`; `STORAGE_DB_CONNECTION` overrides `ConnectionStrings.StorageDatabase`.

| Service | URL or host | Notes |
|---|---|---|
| API | http://localhost:8011 | Phalcon Micro on PHP built-in server |
| Swagger UI | http://localhost:8011/swagger | Swagger UI assets load from jsDelivr CDN |
| OpenAPI | http://localhost:8011/openapi.yaml | OpenAPI 3.0.3 YAML |
| phpMyAdmin | http://localhost:8081 | Optional MySQL UI |
| MySQL host port | 127.0.0.1:3307 | Container port is 3306 |
| S3-compatible store | http://localhost:8333 | SeaweedFS |

Default MySQL credentials: database `storage_gateway`, user `storage`, password `storage`, root password `root`.

### Migrations

Run migrations, seed profiles, or roll back from the API container:

```bash
docker compose exec api php vendor/bin/phinx migrate -c phinx.php -e docker
docker compose exec api php vendor/bin/phinx seed:run -c phinx.php -e docker
docker compose exec api php vendor/bin/phinx rollback -c phinx.php -e docker
```

From the host, with MySQL available on `127.0.0.1:3307`:

```bash
php vendor/bin/phinx migrate -c phinx.php -e development
```

## Try it

Run these in PowerShell.

Create the image fixture inside the API container (this also creates `var/`):

```powershell
docker compose run --rm api php bin/make-sample-image.php
```

Create the document fixture:

```powershell
New-Item -ItemType Directory -Force var | Out-Null; "hello" | Set-Content var/sample.txt
```

Health:

```powershell
curl.exe http://localhost:8011/health
```

Upload an image, generate thumbnails, and capture the returned file ID:

```powershell
$ID = (curl.exe -s -F "tenant_id=demo-shared" -F "category=image" -F "visibility=public" -F "title=Smoke image" -F "generate_thumbnails=true" -F "file=@var/sample.png" http://localhost:8011/api/v1/files | ConvertFrom-Json).id
```

Upload a document:

```powershell
curl.exe -F "tenant_id=demo-shared" -F "category=document" -F "visibility=tenant_private" -F "title=Smoke document" -F "generate_thumbnails=true" -F "file=@var/sample.txt" http://localhost:8011/api/v1/files
```

Test URL resolution with `$ID`:

```powershell
curl.exe "http://localhost:8011/api/v1/files/$ID/url"
```

Resolve a specific generated variant:

```powershell
curl.exe "http://localhost:8011/api/v1/files/$ID/url?variant=w200_h200_fit-cover.webp"
```

Resolve a requested size/fit/format:

```powershell
curl.exe "http://localhost:8011/api/v1/files/$ID/url?width=200&height=200&fit=cover&format=webp"
```

Force a presigned URL:

```powershell
curl.exe "http://localhost:8011/api/v1/files/$ID/url?force_presign=true"
```

Resolve a download URL:

```powershell
curl.exe "http://localhost:8011/api/v1/files/$ID/download-url"
```

Attach a reference:

```powershell
curl.exe -H "Content-Type: application/json" --data-binary '{"tenantId":"demo-shared","sourceSystem":"orders","entityType":"order","entityId":"smoke-1"}' "http://localhost:8011/api/v1/files/$ID/references"
```

Repeat the attach to confirm 200 for an existing reference.

Detach a reference:

```powershell
curl.exe -X DELETE "http://localhost:8011/api/v1/files/$ID/references?tenant_id=demo-shared&source_system=orders&entity_type=order&entity_id=smoke-1"
```

Deleting while referenced returns 409:

```powershell
curl.exe -X DELETE "http://localhost:8011/api/v1/files/$ID"
```

Detach as above, delete successfully, then repeat delete or resolve the URL to confirm 404:

```powershell
curl.exe -X DELETE "http://localhost:8011/api/v1/files/$ID"
curl.exe -X DELETE "http://localhost:8011/api/v1/files/$ID"
curl.exe "http://localhost:8011/api/v1/files/$ID/url"
```

For the 404 and 409 examples, use only a valid 32-character lowercase hexadecimal ID.

Bash equivalents are available by replacing `curl.exe` with `curl`; quote URLs containing `&`.

Run the existing end-to-end smoke script:

```powershell
.\scripts\smoke.ps1
```

```bash
pwsh -File ./scripts/smoke.ps1 -Base http://localhost:8011
```

The bash command works when PowerShell is installed. On systems with PowerShell but no `pwsh` on `PATH`, run:

```bash
powershell -File ./scripts/smoke.ps1 -Base http://localhost:8011
```

## Configuration

| Setting | Env override | Default | Meaning |
|---|---|---|---|
| APP_ENV | `APP_ENV` | unset | Set `docker` to merge `config/config.docker.php` |
| ConnectionStrings.StorageDatabase | `STORAGE_DB_CONNECTION` | `mysql:host=mysql;port=3306;dbname=storage_gateway;charset=utf8mb4` | Top-level MySQL PDO connection string |
| database user | `STORAGE_DB_USER` | `storage` | MySQL user |
| database password | `STORAGE_DB_PASSWORD` | `storage` | MySQL password |
| TenantPathPrefix | `StorageGateway__TenantPathPrefix` | `tenants` | First logical storage-key segment |
| SharedBucket | `StorageGateway__SharedBucket` | `storage-gateway` | Shared bucket fallback |
| SharedCdnDomain | `StorageGateway__SharedCdnDomain` | empty | Optional shared CDN domain |
| ImagesCdnEnabledDefault | `StorageGateway__ImagesCdnEnabledDefault` | `false` | Global public-image CDN default |
| PresignedUrlTtlSeconds | `StorageGateway__PresignedUrlTtlSeconds` | `3600` | Presigned URL lifetime |
| InternalToken | `StorageGateway__InternalToken` | empty | If set, requires `X-Internal-Token` |
| MaxUploadBytes | `StorageGateway__MaxUploadBytes` | `20971520` | Maximum uploaded file size |
| S3.Region | `StorageGateway__S3__Region` | `us-east-1` | Store region |
| S3.AccessKeyId | `StorageGateway__S3__AccessKeyId` | `storage` | Store access key |
| S3.SecretAccessKey | `StorageGateway__S3__SecretAccessKey` | `storage` | Store secret key |
| S3.ServiceUrl | `StorageGateway__S3__ServiceUrl` | `http://s3:8333` | Container-to-store IO endpoint |
| S3.PublicUrl | `StorageGateway__S3__PublicUrl` | `http://localhost:8333` | Host-visible presigning endpoint |
| S3.UsePathStyle | `StorageGateway__S3__UsePathStyle` | `true` | Use path-style object addressing |
| ThumbnailSizes | `StorageGateway__ThumbnailSizes__0__...` | 200x200 cover webp; 800x0 inside jpeg | Configured thumbnail definitions |

The hierarchical binder converts `StorageGateway__Section__Key` to nested `config['StorageGateway']['Section']['Key']` arrays. The suffix is split on `__`; booleans and numeric values are parsed where used.

Tenant profile seeding creates `demo-shared` (shared mode, shared bucket) and `demo-dedicated` (dedicated mode, dedicated bucket and CDN domain). Re-running the seed is safe because it uses insert-ignore behavior.

## Object storage

There are two endpoints: `S3.ServiceUrl` is used for container-to-store upload/delete IO, while `S3.PublicUrl` is used only for presigning. The host visible in a presigned URL must match the host used by the caller because that host is part of the signature.

## Error format

Errors use RFC 7807 `application/problem+json` with `type`, `title`, `status`, `detail`, `instance`, `code`, `requestId`, and optional validation `errors`.

| Status | Code |
|---|---|
| 400 | `invalid_input` |
| 401 | `unauthorized` |
| 404 | `not_found` |
| 409 | `conflict` |
| 413 | `payload_too_large` |
| 415 | `unsupported_media_type` |
| 502 | `storage_error` |
| 500 | `tenant_misconfigured` or `internal_error` |
| 405 | `method_not_allowed` |

Wrong methods on known route shapes return 405 problem JSON with `code: method_not_allowed` and an `Allow` response header listing the methods accepted by that route.

Internal authentication: when `StorageGateway.InternalToken` is set, `X-Internal-Token` is required. `/health`, `/swagger`, and `/openapi.yaml` are exempt. Token comparison is constant-time. JSON access logs contain method, path, status, duration, and `X-Request-Id`; requests return the same request ID in the response header and problem body.

## Tests

Unit tests:

```powershell
.\scripts\test.ps1
```

```bash
./scripts/test.sh
```

The scripts run both PHPUnit suites inside Docker:

```bash
docker compose run --rm api vendor/bin/phpunit --testsuite unit
docker compose run --rm api vendor/bin/phpunit --testsuite integration
```

Unit coverage exercises services, HTTP parsers, domain rules, and infrastructure adapters.
Integration coverage exercises MySQL repositories and SeaweedFS object storage through Docker Compose.

Run the end-to-end smoke check with `scripts/smoke.ps1`; it also verifies image/document upload, URL resolution, references, delete conflict, and delete 404 behavior.

## Design decisions and trade-offs

1. **Phalcon Micro instead of full MVC; raw PDO instead of an ORM.** Phalcon Micro keeps routes and HTTP handling small, and prepared PDO statements provide explicit SQL and less framework-specific model behavior.
2. **Interfaces only for ports that tests fake; everything else final classes.** Repositories, object storage, clock, and ID generation are replaceable for unit tests; services and infrastructure classes remain simple final implementations.
3. **Requested thumbnail sizes are stored in DB; variants use the original UTC `createdAt`.** This preserves the requested dimensions and keeps variants next to the original in the immutable date-based key layout.
4. **Variants are generated only at upload time, never on the fly.** Unknown variant names therefore fail with 404 instead of creating implicit variants later.
5. **CDN flag resolution is profile-first.** A tenant profile overrides the global default; no profile uses the global default; enabling CDN without a domain falls back to a presigned URL.
6. **A dedicated profile without a bucket is an error.** Silent fallback would break tenant isolation, so the service reports tenant misconfiguration instead.
7. **Presigned URLs use the bucket stored on the object record.** This keeps keys and buckets immutable and prevents a later profile change from changing an existing object's delivery address.
8. **Delete is DB-first, then best-effort object deletion.** The metadata transaction is the authority, and FK RESTRICT protects against an attach/delete race. Object deletion failures leave logged orphans rather than metadata pointing at known-missing objects.
9. **Upload writes objects before DB, with compensating deletes.** This avoids metadata for unwritten objects; thumbnails are staged and deleted together if any part fails.
10. **Upload idempotency is opt-in.** A new upload with an `Idempotency-Key` returns 201; replaying the same key with the same file bytes, tenant, category, visibility, and title returns the identical file-view body with 200 and does not upload objects again. Reusing the key for a different request returns 409. Without the header, uploads retain their current behavior. SHA-256 is stored for integrity.
11. **Generate thumbnails is strict and tenant-safe.** `generate_thumbnails=true` on non-images is ignored, only exact strings `true`/`false` are accepted, reference tenant mismatch is 400, and missing detach references are 204.
12. **Uploads have byte-level defenses.** Content type is sniffed from bytes, blocked extensions are rejected, decompression-bomb limits protect image processing, filenames are header-injection-safe, tokens use constant-time comparison, 500 bodies are generic, and secrets are omitted from logs.
13. **Known limitations.** Runtime behavior has not been measured by pasted smoke output; verify with `scripts/smoke.ps1`.

## What I would do with more time

- Add an asynchronous outbox and cleanup worker for orphaned objects and thumbnail staging failures.
- Move the API to php-fpm behind nginx and add readiness/liveness separation.
- Add minimal OpenTelemetry traces and metrics with correlation IDs.
- Move thumbnail rendering to a queue and add bounded retry/dead-letter handling.

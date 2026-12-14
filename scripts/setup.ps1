Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"
Set-Location (Join-Path $PSScriptRoot "..")

if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
}

docker compose up -d --build
if ($LASTEXITCODE -ne 0) { throw "docker compose up failed" }

$mysqlContainer = docker compose ps -q mysql
if (-not $mysqlContainer) { throw "MySQL container was not created" }

$healthy = $false
for ($i = 0; $i -lt 60; $i++) {
    $health = docker inspect --format '{{.State.Health.Status}}' $mysqlContainer 2>$null
    if ($LASTEXITCODE -eq 0 -and $health -eq "healthy") {
        $healthy = $true
        break
    }
    Start-Sleep -Seconds 2
}
if (-not $healthy) { throw "MySQL did not become healthy" }

docker compose exec -T api composer install --no-interaction --prefer-dist
if ($LASTEXITCODE -ne 0) { throw "composer install failed" }

docker compose exec -T api php vendor/bin/phinx migrate -c phinx.php -e docker
if ($LASTEXITCODE -ne 0) { throw "Phinx migrate failed" }

docker compose exec -T api php vendor/bin/phinx seed:run -c phinx.php -e docker
if ($LASTEXITCODE -ne 0) { throw "Phinx seed failed" }

if (-not (Test-Path "var/sample.png")) {
    docker compose run --rm api php bin/make-sample-image.php
    if ($LASTEXITCODE -ne 0) { throw "Sample image generation failed" }
}

Write-Host "API:      http://localhost:8011"
Write-Host "Swagger:  http://localhost:8011/swagger"
Write-Host "OpenAPI:  http://localhost:8011/openapi.yaml"
Write-Host "phpMyAdmin: http://localhost:8081"
Write-Host "S3:       http://localhost:8333"

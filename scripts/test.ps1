Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"
Set-Location (Join-Path $PSScriptRoot "..")

docker compose run --rm api vendor/bin/phpunit --testsuite unit
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

docker compose run --rm api vendor/bin/phpunit --testsuite integration
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

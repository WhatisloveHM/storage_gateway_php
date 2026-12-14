#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

docker compose run --rm api vendor/bin/phpunit --testsuite unit
docker compose run --rm api vendor/bin/phpunit --testsuite integration

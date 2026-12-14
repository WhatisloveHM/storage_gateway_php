#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

if [[ ! -f .env ]]; then
  cp .env.example .env
fi

docker compose up -d --build

mysql_container="$(docker compose ps -q mysql)"
if [[ -z "$mysql_container" ]]; then
  echo "MySQL container was not created" >&2
  exit 1
fi

healthy=false
for _ in $(seq 1 60); do
  if [[ "$(docker inspect --format '{{.State.Health.Status}}' "$mysql_container")" == "healthy" ]]; then
    healthy=true
    break
  fi
  sleep 2
done
if [[ "$healthy" != true ]]; then
  echo "MySQL did not become healthy" >&2
  exit 1
fi

docker compose exec -T api composer install --no-interaction --prefer-dist
docker compose exec -T api php vendor/bin/phinx migrate -c phinx.php -e docker
docker compose exec -T api php vendor/bin/phinx seed:run -c phinx.php -e docker

if [[ ! -f var/sample.png ]]; then
  docker compose run --rm api php bin/make-sample-image.php
fi

printf 'API:        http://localhost:8011\n'
printf 'Swagger:    http://localhost:8011/swagger\n'
printf 'OpenAPI:    http://localhost:8011/openapi.yaml\n'
printf 'phpMyAdmin: http://localhost:8081\n'
printf 'S3:         http://localhost:8333\n'

#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../../.."
case "${1:-}" in
start)
  docker network inspect admin-redesign-e2e >/dev/null 2>&1 || docker network create --internal admin-redesign-e2e >/dev/null
  if ! docker container inspect admin-redesign-db >/dev/null 2>&1; then
    docker run -d --name admin-redesign-db --network admin-redesign-e2e --network-alias admin-db -e POSTGRES_HOST_AUTH_METHOD=trust -e POSTGRES_DB=oficialdata_test_admin_e2e postgres:16 >/dev/null
  fi
  docker start admin-redesign-db >/dev/null
  for attempt in {1..30}; do docker exec admin-redesign-db pg_isready -U postgres >/dev/null && break; sleep 1; done
  if ! docker exec admin-redesign-db psql -U postgres -tAc "SELECT 1 FROM pg_database WHERE datname = 'oficialdata_admin_redesign_test'" | rg -q '^1$'; then
    docker exec admin-redesign-db createdb -U postgres oficialdata_admin_redesign_test
  fi
  if ! docker container inspect admin-redesign-http >/dev/null 2>&1; then
    mounts=()
    for path in app config database resources routes tests; do mounts+=(--mount "type=bind,src=$PWD/$path,dst=/var/www/html/$path,readonly"); done
    for path in css js images build binary_files; do mounts+=(--mount "type=bind,src=$PWD/public/$path,dst=/var/www/html/public/$path,readonly"); done
    docker run -d --name admin-redesign-http --network admin-redesign-e2e -p 127.0.0.1:8918:8918 \
      "${mounts[@]}" --mount "type=bind,src=$PWD/bootstrap/app.php,dst=/var/www/html/bootstrap/app.php,readonly" \
      -e APP_ENV=testing -e APP_NAME=OficialData -e APP_DEBUG=false -e APP_URL=http://127.0.0.1:8918 -e ASSET_URL=http://127.0.0.1:8918 -e PHP_CLI_SERVER_WORKERS=4 \
      -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
      -e DB_CONNECTION=pgsql -e DB_HOST=admin-db -e DB_DATABASE=oficialdata_test_admin_e2e -e DB_USERNAME=postgres -e DB_PASSWORD= \
      -e SESSION_DRIVER=database -e SESSION_SECURE_COOKIE=false -e SESSION_DOMAIN= -e CACHE_STORE=database \
      -e MAIL_MAILER=array -e QUEUE_CONNECTION=database -e ADMIN_E2E=1 --entrypoint php oficialdata:dev-amd64 \
      -d opcache.enable=0 -d opcache.enable_cli=0 -S 0.0.0.0:8918 -t public tests/Support/Admin/router.php >/dev/null
  fi
  docker start admin-redesign-http >/dev/null
  docker exec admin-redesign-http touch .env
  if [ "${ADMIN_E2E_RESET:-0}" = 1 ]; then
    docker exec -e ADMIN_E2E_RESET=1 admin-redesign-http php tests/Support/Admin/reset.php
  fi
  docker exec admin-redesign-http php tests/Support/Admin/prepare.php
  docker exec admin-redesign-http php tests/Support/Admin/trilha.php
  docker exec admin-redesign-http php tests/Support/Admin/pest.php
  umask 077
  destino=$(node --input-type=module -e "
    import { evidencias } from './tests/Frontend/support/caminhos.mjs';
    console.log(evidencias('admin-redesign-validacao/20261018'));
  ")
  docker cp admin-redesign-http:/tmp/admin-redesign-storage/admin-e2e-credentials.json "$destino/credentials.json"
  chmod 600 "$destino/credentials.json"
  docker cp admin-redesign-http:/tmp/admin-redesign-storage/admin-e2e-manifest.json "$destino/fixture-manifest.json"
  mkdir -p .trabalho
  printf '%s\n' "$destino" > .trabalho/admin-e2e-dir
  ;;
stop) docker stop admin-redesign-http admin-redesign-db;;
*) echo 'Uso: bash tests/Browser/Admin/environment.sh start|stop' >&2; exit 2;;
esac

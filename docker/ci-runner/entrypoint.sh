#!/usr/bin/env bash
# Sobe o Postgres do runner e entrega o processo ao runner do GitHub Actions.
#
# Postgres: em /tmp (tmpfs). Some a cada restart do container, de propósito — banco de teste não
# guarda nada, e cada job cria o próprio banco (`createdb ci_<run>`) e o apaga no fim. Durabilidade
# desligada (fsync/full_page_writes) porque perder o banco de teste num crash não custa nada.
#
# Registro: feito UMA vez, com o token de registro do repositório (vale 1 h e só registra).
# As credenciais que o runner gera ficam no volume /estado; nos boots seguintes elas são copiadas
# de volta e o token não é mais necessário — nenhum token do GitHub mora nesta máquina.
set -euo pipefail

RUNNER_DIR=/home/runner/actions-runner
ESTADO=/estado
PGDATA=/tmp/pg
CREDENCIAIS=(.runner .credentials .credentials_rsaparams)

if [ ! -s "$PGDATA/PG_VERSION" ]; then
    initdb -D "$PGDATA" -U postgres --auth=trust --encoding=UTF8 --locale=en_US.UTF-8 >/tmp/initdb.log
fi
pg_ctl -D "$PGDATA" -l /tmp/postgres.log -w start -o "\
    -c listen_addresses=127.0.0.1 -c unix_socket_directories=/tmp \
    -c timezone=America/Sao_Paulo -c datestyle='ISO, MDY' \
    -c max_connections=200 -c fsync=off -c synchronous_commit=off -c full_page_writes=off"

cd "$RUNNER_DIR"
if [ -s "$ESTADO/.runner" ]; then
    for f in "${CREDENCIAIS[@]}"; do cp "$ESTADO/$f" "$RUNNER_DIR/$f"; done
else
    : "${RUNNER_TOKEN:?primeiro boot exige RUNNER_TOKEN (token de registro do repositório)}"
    ./config.sh --unattended --replace \
        --url "$RUNNER_URL" --token "$RUNNER_TOKEN" \
        --name "$RUNNER_NAME" --labels "$RUNNER_LABELS" \
        --work /home/runner/_work
    for f in "${CREDENCIAIS[@]}"; do cp "$RUNNER_DIR/$f" "$ESTADO/$f"; done
fi

exec ./run.sh

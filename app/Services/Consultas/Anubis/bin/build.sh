#!/bin/sh
# Compila o solver do Anubis ESTÁTICO (musl) num alpine descartável. Rodar NO HOST:
#   sh app/Services/Consultas/Anubis/bin/build.sh
# Saída: app/Services/Consultas/Anubis/bin/anubis-pow (fora do git). `app/` é bind-mount em app,
# worker, scheduler e app-test: o binário aparece nos quatro sem rebuild de imagem.
# Nenhum container de produção tem compilador — por isso o alpine.
set -eu
DIR=$(cd "$(dirname "$0")" && pwd)
docker run --rm -v "$DIR":/w -w /w alpine:latest sh -c \
  'apk add -q gcc musl-dev openssl-dev openssl-libs-static && gcc -O3 -static -o anubis-pow anubis-pow.c -lcrypto -lpthread'
chmod 755 "$DIR/anubis-pow"
# Fumaça: dificuldade 4 resolve em milissegundos.
"$DIR/anubis-pow" "$(printf 'a%.0s' $(seq 1 128))" 4 1

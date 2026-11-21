#!/usr/bin/env bash
# Lançador do atendente PDPJ (busca de processos por CPF/CNPJ com filtro por tribunal) no rpa-1,
# pela sessão gov.br do Chrome `govbr-recuperacao` (:90). Idempotente; o religador do host chama
# este script quando o batimento (`rpa/pdpj/status.json`) envelhece. Ver pdpj-atendente.mjs.
# `pdpj-atendente.sh reserva` (19/11/2026): segunda instância no Chrome :97 (`pdpj-reserva`), status
# `status-reserva.json`, mesma fila; reloga a si mesma pelo certificado sob o freio do livro.
set -euo pipefail
raiz_projeto="$(cd "$(dirname "$0")/../../.." && pwd)"
container="oficialdata-rpa-1"
instancia="${1:-principal}"
case "$instancia" in principal|reserva) ;; *) echo "instância desconhecida: $instancia" >&2; exit 2 ;; esac
# Padrões distintos: a principal casa só a linha SEM `--instancia`; a reserva, só a com.
if [ "$instancia" = principal ]; then
  padrao='^node /app/pdpj-atendente.mjs --executar$'; args='--executar'; log=/tmp/pdpj-atendente.log
else
  padrao='^node /app/pdpj-atendente.mjs --executar --instancia reserva$'; args='--executar --instancia reserva'; log=/tmp/pdpj-atendente-reserva.log
fi
if docker exec "$container" pgrep -f "$padrao" >/dev/null; then
  echo "Atendente PDPJ ($instancia) já está ativo."
  exit 0
fi
# Dependências ao lado em /app (mesmo motivo do tjto-atendente.sh: sem elas, ERR_MODULE_NOT_FOUND).
for arquivo in pdpj-atendente.mjs cdp-browser-ws.mjs x11-toque.mjs govbr-relogar-certificado.mjs govbr-encadear.mjs; do
  docker cp "$raiz_projeto/docker/rpa/ferramentas/$arquivo" "$container:/app/$arquivo"
done
# Sessão sem intervenção (17/11/2026): com o marcador, a máquina clica o "Permitir" da conexão.
autonomia=()
if docker exec "$container" test -f /estado/infra-sessoes/relogin-automatico-adotado; then
  autonomia=(-e RPA_CONSENTIMENTO_AUTOMATICO=1)
  # As duas instâncias relogam a si mesmas (principal desde 20/11/2026); chave do solver do `.env`.
  chave="$(sed -n 's/^TWOCAPTCHA_KEY=//p' "$raiz_projeto/.env" | head -1 | tr -d '"\r')"
  [ -n "$chave" ] && autonomia+=(-e RPA_RELOGIN_AUTOMATICO=1 -e "TWOCAPTCHA_KEY=$chave")
fi
docker exec -d -u www-data "${autonomia[@]}" -e PDPJ_ARGS="$args" -e PDPJ_LOG="$log" "$container" sh -c 'exec node /app/pdpj-atendente.mjs $PDPJ_ARGS >>"$PDPJ_LOG" 2>&1'
echo "PDPJ ($instancia) iniciado; verificar rpa/pdpj/status*.json."

#!/usr/bin/env bash
# Lançador do atendente da certidão do MTE (eProcesso SIT) no rpa-1, pela sessão gov.br do e-CNPJ no
# Chrome `:93` (perfil abaixo). Idempotente; o religador do host chama este script quando o batimento
# (`rpa/mte/status.json`) envelhece. Ver mte-atendente.mjs.
# 19/11/2026: modo perfil (websocket consentido) com o clique automático do "Permitir"; os Chromes
# não expõem mais porta CDP, e o modo `--porta` do `login-humano-vnc.sh atendente` morreu em 10/11.
set -euo pipefail
raiz_projeto="$(cd "$(dirname "$0")/../../.." && pwd)"
container="oficialdata-rpa-1"
# Perfil no volume desde 20/11/2026 (antes em /tmp do container, sumia num recreate).
perfil="${MTE_PERFIL:-/estado/chromes/ecnpj/perfil}"
dir=/estado/mte-atendente
if docker exec "$container" pgrep -f '^node /estado/mte-atendente/atendente.mjs --atender' >/dev/null; then
  echo "Atendente MTE já está ativo."
  exit 0
fi
# O Chrome do e-CNPJ precisa estar de pé; sem ele o atendente só bateria SEM_CONEXAO.
docker exec "$container" sh -c "ps -eo args | grep -q '[u]ser-data-dir=$perfil'" \
  || { echo "Chrome do e-CNPJ ($perfil) não está rodando." >&2; exit 1; }
docker exec -u www-data "$container" mkdir -p "$dir"
# `cat >` e não `docker cp`: preserva dono www-data dos arquivos já existentes no volume.
for arquivo in cdp-cru.mjs cdp-browser-ws.mjs x11-toque.mjs govbr-garantir-sessao.mjs govbr-encadear.mjs govbr-relogar-certificado.mjs; do
  docker exec -i -u www-data "$container" sh -c "cat > $dir/$arquivo" < "$raiz_projeto/docker/rpa/ferramentas/$arquivo"
done
docker exec -i -u www-data "$container" sh -c "cat > $dir/atendente.mjs" < "$raiz_projeto/docker/rpa/ferramentas/mte-atendente.mjs"
autonomia=()
if docker exec "$container" test -f /estado/infra-sessoes/relogin-automatico-adotado; then
  autonomia=(-e RPA_CONSENTIMENTO_AUTOMATICO=1)
  # Relogin pelo certificado (20/11/2026); a chave do solver vem do `.env`, só para o processo.
  chave="$(sed -n 's/^TWOCAPTCHA_KEY=//p' "$raiz_projeto/.env" | head -1 | tr -d '"\r')"
  [ -n "$chave" ] && autonomia+=(-e RPA_RELOGIN_AUTOMATICO=1 -e "TWOCAPTCHA_KEY=$chave")
fi
docker exec -d -u www-data "${autonomia[@]}" -e MTE_PERFIL="$perfil" "$container" \
  sh -c 'exec node /estado/mte-atendente/atendente.mjs --atender --browser-ws-perfil "$MTE_PERFIL" >>/estado/mte-atendente/atendente.log 2>&1'
echo "MTE iniciado; verificar rpa/mte/status.json."

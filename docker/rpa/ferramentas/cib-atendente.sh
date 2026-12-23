#!/usr/bin/env bash
# Lançador do atendente do CIB do imóvel (Receita, "Consultar e Gerir Imóveis") no rpa-1, no Chrome
# próprio do CIB (display :98, perfil abaixo). Idempotente; o religador do host chama este script
# quando o batimento (`rpa/cib/status.json`) envelhece. Ver cib-atendente.mjs.
#
# O login do portal SEMPRE tem hCaptcha (medido em 22/12/2026, mesmo com o gov.br vivo no Chrome), e o
# Felipe autorizou o 2Captcha para ele no mesmo dia. Por isso a chave do solver vai sempre ao
# processo, sem depender do `relogin-automatico-adotado` dos outros atendentes. O gasto tem livro e
# teto próprios (`/estado/cib-atendente/relogin-livro.jsonl`), separados do livro do gov.br.
#
# O mesmo processo atende a fila das certidões da Receita (CND PJ/PF, obra, imóvel rural; `rfb-certidoes.mjs`),
# porque a porta da tela de certidões só abre neste Chrome logado no portal (22/12/2026).
set -euo pipefail
raiz_projeto="$(cd "$(dirname "$0")/../../.." && pwd)"
container="oficialdata-rpa-1"
perfil="${CIB_PERFIL:-/estado/chromes/cib/perfil}"
dir=/estado/cib-atendente
if docker exec "$container" pgrep -f '^node /estado/cib-atendente/atendente.mjs --atender' >/dev/null; then
  echo "Atendente do CIB já está ativo."
  exit 0
fi
# Sem o Chrome do CIB o atendente só bateria SEM_CONEXAO.
docker exec "$container" sh -c "ps -eo args | grep -q '[u]ser-data-dir=$perfil'" \
  || { echo "Chrome do CIB ($perfil) não está rodando." >&2; exit 1; }
chave="$(sed -n 's/^TWOCAPTCHA_KEY=//p' "$raiz_projeto/.env" | head -1 | tr -d '"\r')"
[ -n "$chave" ] || { echo "TWOCAPTCHA_KEY ausente no .env: o login do portal do CIB não passa sem ela." >&2; exit 1; }
docker exec -u www-data "$container" mkdir -p "$dir/evidencia"
# `cat >` e não `docker cp`: preserva dono www-data dos arquivos já existentes no volume.
for arquivo in cdp-cru.mjs cdp-browser-ws.mjs x11-toque.mjs govbr-relogar-certificado.mjs cib-login.mjs rfb-certidoes.mjs; do
  docker exec -i -u www-data "$container" sh -c "cat > $dir/$arquivo" < "$raiz_projeto/docker/rpa/ferramentas/$arquivo"
done
docker exec -i -u www-data "$container" sh -c "cat > $dir/atendente.mjs" < "$raiz_projeto/docker/rpa/ferramentas/cib-atendente.mjs"
docker exec -d -u www-data -e RPA_CONSENTIMENTO_AUTOMATICO=1 -e "TWOCAPTCHA_KEY=$chave" \
  -e CIB_PERFIL="$perfil" -e "CIB_CONSULTAS_HORA=${CIB_CONSULTAS_HORA:-120}" -e "CIB_LOGINS_DIA=${CIB_LOGINS_DIA:-12}" \
  -e "CERTIDOES_HORA=${CERTIDOES_HORA:-30}" \
  "$container" sh -c 'exec node /estado/cib-atendente/atendente.mjs --atender --browser-ws-perfil "$CIB_PERFIL" >>/estado/cib-atendente/atendente.log 2>&1'
echo "CIB iniciado; verificar rpa/cib/status.json."

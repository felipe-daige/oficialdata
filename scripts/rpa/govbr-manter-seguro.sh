#!/bin/bash
# Retoma apenas a manutenção dos alvos anteriormente inscritos no perfil govbr.
# Chrome ausente produz SEM_CHROME; nunca abre navegador, loga ou usa solver.
set -euo pipefail
repo="$(cd "$(dirname "$0")/../.." && pwd)"
container=oficialdata-rpa-1
perfil=/tmp/login-humano-govbr/perfil
catalogo=
espelho=/dados/app/private/rpa/govbr-manter/status.json
alvos=jucees,jucese,jucemg,ccc,pdpjprocessos,pdpjseeu
# O perfil isolado passa a ser o único produtor do sinal CCC após o cutover.
if docker exec "$container" test -f /estado/infra-sessoes/ccc-central-adotado; then
  alvos=jucees,jucese,jucemg,pdpjprocessos,pdpjseeu
fi
# O transportador central reúne os produtores isolados mantendo os horários originais.
# 07/12/2026 (Felipe): a JUCEMG saiu (sem fonte à venda; o relogin dela gastava o teto mensal dos relogins).
if docker exec "$container" test -f /estado/infra-sessoes/espelho-central-adotado; then
  alvos=pdpjprocessos,pdpjseeu
  espelho=/estado/govbr-manter/espelho-principal.json
fi
# Adoção explícita: somente arquivo privado instalado depois de validar a cópia fechada.
if docker exec "$container" test -f /estado/infra-sessoes/govbr-adotado; then
  perfil=/estado/chromes/govbr-recuperacao/perfil
  catalogo=/estado/infra-sessoes/catalogo.json
fi
if docker exec "$container" pgrep -f '^node /estado/govbr-manter/manter.mjs --manter ' >/dev/null; then
  echo 'Keep-alive já ativo; preservado.'
  exit 0
fi
for arquivo in govbr-manter.mjs govbr-encadear.mjs govbr-relogar.mjs cdp-cru.mjs; do
  destino="$arquivo"
  [ "$arquivo" != govbr-manter.mjs ] || destino=manter.mjs
  docker exec -i -u www-data "$container" sh -c "cat > /estado/govbr-manter/$destino" < "$repo/docker/rpa/ferramentas/$arquivo"
done
# 🔴 Os dois módulos de `infra-sessoes` TAMBÉM precisam vir da árvore, e não vinham: em 05/11/2026 a
# cópia instalada do `cdp-browser-ws.mjs` estava velha (sem `alvos()`) e o diagnóstico morreu em
# `browser.alvos is not a function`, obrigando instalação à mão. O loop acima só alimenta
# `/estado/govbr-manter`, que é outro diretório.
# `cat >` preserva inode, dono e modo — importante porque os dois destinos têm donos DIFERENTES
# (root:root 664 e www-data:www-data 644) e `docker cp` os trocaria.
# ⚠️ Escopo compartilhado: esses módulos servem também `ccc-atendente`, `tjto-atendente` e
# `sigef-atendente`. Religar o keep-alive passa a atualizar a infra deles para a versão COMMITADA,
# que é o desejado — mas não é mudança local, então quem mexer na infra deve rodar os testes dela.
docker exec -i -u root "$container" sh -c 'cat > /estado/infra-sessoes/ferramentas/cdp-browser-ws.mjs' \
  < "$repo/docker/rpa/ferramentas/cdp-browser-ws.mjs"
docker exec -i -u www-data "$container" sh -c 'cat > /estado/infra-sessoes/infra/sessoes.mjs' \
  < "$repo/docker/rpa/infra/sessoes.mjs"
# Sessão sem intervenção (Felipe, 17/11/2026): com o marcador abaixo o keep-alive clica "Permitir"
# pela tela virtual (`x11-toque.mjs`) e reloga pelo certificado quando a sessão cai no gov.br
# (`govbr-relogar-certificado.mjs`, desafio classificado pelo solver, freio e teto de gasto no
# livro `/estado/govbr-manter/relogin-livro.jsonl`). Sem o marcador nada muda: chave do solver
# vazia e os dois comportamentos desligados. Desligar = apagar o marcador e religar o keep-alive.
docker exec -i -u root "$container" sh -c 'cat > /estado/infra-sessoes/ferramentas/x11-toque.mjs' \
  < "$repo/docker/rpa/ferramentas/x11-toque.mjs"
for arquivo in x11-toque.mjs cdp-browser-ws.mjs govbr-relogar-certificado.mjs; do
  docker exec -i -u www-data "$container" sh -c "cat > /estado/govbr-manter/$arquivo" < "$repo/docker/rpa/ferramentas/$arquivo"
done
autonomia=(-e TWOCAPTCHA_KEY=)
if docker exec "$container" test -f /estado/infra-sessoes/relogin-automatico-adotado; then
  # A chave do solver não mora no ambiente do contêiner: vem do `.env` da produção, só para este processo.
  chave="$(sed -n 's/^TWOCAPTCHA_KEY=//p' "$repo/.env" | head -1 | tr -d '"\r')"
  autonomia=(-e RPA_CONSENTIMENTO_AUTOMATICO=1 -e RPA_RELOGIN_AUTOMATICO=1 -e "TWOCAPTCHA_KEY=$chave")
fi
# 🔴 RPA_INFRA_CONSENTIDO=1 troca a janela de consentimento CDP de 20 s para 180 s
# (`manter.mjs`: `consentimentoMs: RPA_INFRA_CONSENTIDO === '1' ? 180000 : 20000`). Com 20 s o
# clique humano no VNC chega SEMPRE tarde — foram três cliques perdidos no CCC em 04/11/2026 antes
# de alguém medir. Sem valor para instância `loopback`, que não pede consentimento; inofensivo lá e
# indispensável aqui. Ver docs/provedores/sefaz-rs/sintegra.md.
docker exec -d -u www-data "${autonomia[@]}" -e GOVBR_PERFIL="$perfil" -e RPA_INFRA_CATALOGO="$catalogo" -e RPA_INFRA_CONSENTIDO=1 -e GOVBR_ALVOS="$alvos" -e GOVBR_ESPELHO="$espelho" "$container" sh -c \
  'exec node /estado/govbr-manter/manter.mjs --manter --porta 9222 --perfil "$GOVBR_PERFIL" --alvos "$GOVBR_ALVOS" --intervalo 5 --status-compartilhado "$GOVBR_ESPELHO" >> /estado/govbr-manter/manter.log 2>&1'

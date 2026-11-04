---
status: pendente
atualizado: 2026-11-03
owner: OficialData
tags: [rpa, deploy, sessoes, runbook]
---

# Rebuild do `rpa-1` — o que morre, o que se resgata e em que ordem

Runbook para reconstruir a imagem do `oficialdata-rpa-1` **sem perder sessão logada**. Escrito em
03/11/2026, quando o porte do TJPA ([§11](../../provedores/tjpa/certidoes.md)) passou a exigir um
build — o código de `docker/rpa/src/` mora na IMAGEM, não em bind-mount.

> 🔴 **Não é passo de rotina.** Recriar este contêiner derruba cinco Chromes e três sessões que
> hoje sustentam venda. A janela é decisão do Felipe.

Autoridade do inventário: [`App\Support\Rpa\CatalogoSessoes`](../../../app/Support/Rpa/CatalogoSessoes.php)
e o painel `/app/admin/sessoes`. Este documento só acrescenta **o que foi medido em 03/11 sobre o
rebuild em si** — nenhuma das informações abaixo estava escrita em lugar nenhum.

## 1. 🔴 O achado que muda tudo: dois perfis vivem em `/tmp`

`docker-compose.yml` monta só três volumes no `rpa`: `zoneinfo` (ro), `rpa_estado:/estado` e
`app_storage:/dados`. **Tudo o mais é sistema de arquivos do contêiner e evapora no recreate.**

Medido em 03/11, com os cinco Chromes vivos:

| Chrome | Perfil | Display | Idade | Sobrevive? |
|---|---|---|---|---|
| `govbr-recuperacao` | `/estado/chromes/govbr-recuperacao/perfil` (2,0 G) | `:90` | 11,2 d | ✅ volume |
| `sefaz-sp-isolado-20261102` | `/estado/chromes/sefaz-sp-isolado-20261102/perfil` (205 M) | — | — | ✅ volume |
| `sefaz-humano-20261101-2` | `/estado/chromes/sefaz-humano-20261101-2/perfil` (225 M) | — | — | ✅ volume |
| **`tjsp-eproc-processos`** | `/tmp/login-humano-tjsp-eproc-processos/perfil` (**2,2 G**) | `:92` | — | 🔴 **MORRE** |
| **`govbr-diagnostico-20261019`** (e-CNPJ) | `/tmp/govbr-diagnostico-20261019/perfil` (**588 M**) | `:93` | 7,4 d | 🔴 **MORRE** |

⚠️ O `CatalogoSessoes` diz, para o eproc: *"mesmo perfil; o dispositivo confiável fica no disco"*.
**O disco é o do contêiner**, não o volume — a frase é verdadeira para um `restart` e falsa para um
`recreate`, e essa diferença é o assunto deste documento.

### O que depende de cada um dos dois que morrem

| Perfil | Sessões que ele segura |
|---|---|
| `tjsp-eproc-processos` (`:92`) | eproc TJSP processos · **juntas JUCEES/JUCESE/JUCEMG** · PDPJ (processos e SEEU) · CCC (inscrição estadual SVRS) |
| `govbr-diagnostico-20261019` (`:93`) | **MTE** (certidão de débitos, eProcesso SIT) · Jus Postulandi (experimental) |

## 2. 🔴 Arquivo que roda em produção e NÃO está no repositório

`/app/tjto-atendente.mjs` está **em execução** (`node /app/tjto-atendente.mjs --executar`, há
~6,9 dias) e **não existe em `docker/rpa/`**. Um rebuild o apaga sem possibilidade de recuperar.

Soltos em `/app`, também fora do repositório (rascunhos, risco menor, mas resgatar é barato):
`eproc-medir-navegador.mjs`, `sigef-correcao-smoke.mjs`, `sigef-login-menu.mjs`,
`sigef-pagina2.mjs`, `sigef-raw-smoke*.mjs`, `sigef-recuperar-menu.mjs`.

`ferramentas/eproc-transporte-atendente.mjs` **está** no repositório — esse volta sozinho.

## 3. Resgate — fazer HOJE, não no dia do rebuild

Copiar perfil para o volume é **gratuito, não interrompe nada e não depende da janela**. Fazer já
cria a rede de segurança; no dia do rebuild se repete com o Chrome fechado, que é a cópia boa.

```bash
# 3.1 — rede de segurança (cópia a quente; pode perder a última escrita de cookie)
docker exec oficialdata-rpa-1 sh -c '
  mkdir -p /estado/resgate-20261103 &&
  cp -a /tmp/login-humano-tjsp-eproc-processos /estado/resgate-20261103/ &&
  cp -a /tmp/govbr-diagnostico-20261019        /estado/resgate-20261103/ &&
  cp -a /app/tjto-atendente.mjs                /estado/resgate-20261103/ &&
  cp -a /app/eproc-medir-navegador.mjs /app/sigef-*.mjs /estado/resgate-20261103/ 2>/dev/null;
  du -sh /estado/resgate-20261103'
```

Espaço: 2,8 G de perfis contra **61 G livres** em `/estado` — folga confortável.

⚠️ **Cópia a quente de perfil de Chrome não é confiável por si só.** Os cookies ficam num SQLite
com journal, e copiar no meio de uma escrita traz um banco sem a última sessão. Serve de rede, não
de garantia. A cópia que vale é a do passo 5.2, com o Chrome encerrado.

## 4. O build

`COPY src ./src` no `docker/rpa/Dockerfile` já pega os arquivos novos
(`src/hcaptcha-canvas.js`, `src/tjpa/certidao.js`): **o Dockerfile não precisa de mudança.**

🔴 **O `docker-compose.yml` precisa de UMA linha, e ela não pode ser reconstruída por cima da
tag atual** — a regra está escrita no próprio compose, e já custou um diagnóstico inteiro em
2026-09-03, quando uma tag reconstruída fez o histórico de imagens mentir sobre a ordem.

```diff
-    image: felipedaige/oficialdata:rpa-20260923-a-amostra-amd64
+    image: felipedaige/oficialdata:rpa-20261103-tjpa-canvas-amd64
```

⚠️ `docker-compose.yml` está na lista de **edição coordenada** de
[`infraestrutura-chromes.md`](infraestrutura-chromes.md) ("sem escritor simultâneo"). O hunk acima
está proposto, **não aplicado** — integrar com quem detém a reserva.

Rollback: voltar a linha para `rpa-20260923-a-amostra-amd64`, que continua no host, e
`docker compose up -d --force-recreate rpa`.

## 5. Sequência do dia

### 5.1 Antes de tocar em qualquer coisa

1. Abrir `/app/admin/sessoes` e **fotografar o estado verde**: é contra essa foto que se confere o
   resultado. Sem a foto, "voltou" vira opinião.
2. Pausar o que consome sessão, para não haver pedido de cliente no meio do caminho.
3. Conferir que não há lote em voo.

### 5.2 Fechar e copiar, nesta ordem

```bash
# PIDs dos dois Chromes que morrem — pelo PID, nunca por `pkill -f`:
# `pkill -f` dentro de `sh -c` casa o PRÓPRIO shell e mata o comando no meio
# (memory feedback_pkill_casa_proprio_sh).
docker exec oficialdata-rpa-1 sh -c '
  ps -eo pid,cmd | grep "[u]ser-data-dir=/tmp/login-humano-tjsp-eproc-processos/perfil" | head -1
  ps -eo pid,cmd | grep "[u]ser-data-dir=/tmp/govbr-diagnostico-20261019/perfil" | head -1'

# Encerrar com SIGTERM (Chrome grava e fecha os bancos); conferir que saiu; só então copiar.
docker exec oficialdata-rpa-1 sh -c 'kill -TERM <PID_EPROC> <PID_ECNPJ>; sleep 8; ps -p <PID_EPROC>,<PID_ECNPJ> || echo "os dois saíram"'

docker exec oficialdata-rpa-1 sh -c '
  rm -rf /estado/chromes/tjsp-eproc-processos /estado/chromes/ecnpj &&
  mkdir -p /estado/chromes &&
  cp -a /tmp/login-humano-tjsp-eproc-processos/perfil /estado/chromes/tjsp-eproc-processos &&
  cp -a /tmp/govbr-diagnostico-20261019/perfil        /estado/chromes/ecnpj &&
  du -sh /estado/chromes/tjsp-eproc-processos /estado/chromes/ecnpj'
```

🟢 **Depois disso os dois perfis passam a morar no volume** e deixam de estar em risco em todo
rebuild futuro. É o ganho permanente desta operação, e vale mais que o próprio build.

### 5.3 Construir e trocar

```bash
docker compose build rpa          # com a linha de `image:` já subida (§4)
docker compose up -d --force-recreate rpa
docker exec oficialdata-rpa-1 sh -c 'node -e "import(\"/app/src/hcaptcha-canvas.js\").then(()=>console.log(\"canvas ok\"))"'
docker inspect oficialdata-rpa-1 --format '{{.Config.Image}} | {{.Created}}'
```

### 5.4 Religar, na ordem

| # | O quê | Como |
|---|---|---|
| 1 | Chrome do eproc | `docker/rpa/ferramentas/login-humano-vnc.sh abrir --rotulo tjsp-eproc-processos --url https://eproc1g.tjsp.jus.br/` apontando para o perfil resgatado |
| 2 | Keep-alive das juntas/PDPJ/CCC | `login-humano-vnc.sh manter --rotulo tjsp-eproc-processos --alvos jucees,jucese,jucemg,pdpjprocessos,pdpjseeu,ccc --intervalo 5` — **sem `--relogar`**, que usa 2Captcha pago e só com OK do Felipe |
| 3 | Atendente do CCC | `login-humano-vnc.sh atendente --rotulo tjsp-eproc-processos --qual ccc` |
| 4 | Chrome do e-CNPJ + MTE | `login-humano-vnc.sh atendente --qual mte --browser-ws-perfil <perfil resgatado>` e **clicar Permitir no VNC** (o atendente repete o pedido a cada minuto) |
| 5 | `tjto-atendente` | `node /app/tjto-atendente.mjs --executar` — **a partir da cópia resgatada**, já que não está no repositório (§2) |
| 6 | eproc certidões | `php artisan tjsp-eproc:sessao-importar --tribunal=tjsp` e `--tribunal=tjsc`, se o jar de `/estado/tjsp-eproc` não bastar |
| 7 | ONR | `php artisan rpa:sessao-importar`, se a janela de 4 h tiver vencido |

Os `sefaz-*` e o `govbr-recuperacao` sobem do volume — conferir, não religar à mão.

### 5.5 Conferir, e só então declarar pronto

1. `/app/admin/sessoes` contra a foto do passo 5.1. 🔴 **Processo vivo e CDP acessível NÃO contam
   como prova** — o painel exige prova de vida; sem ela aparece "sem prova", e é isso que vale.
2. `php artisan rpa:canario` (forma dos portais, R$ 0, não loga e não emite).
3. `php artisan rpa:juntas-vigiar`.
4. 🔴 Depois de recriar o contêiner, conferir o painel antes de declarar normalidade — regra que já
   existia (memory `feedback_restart_rpa_conferir_painel_sessoes`).

## 6. Pendência que o resgate cria

`CatalogoSessoes` traz os caminhos `/tmp/...` escritos à mão em quatro lugares (`chromes()` e os
passos de recuperação do MTE). Ao mover os perfis para `/estado/chromes/`, **esses textos passam a
mentir** e o runbook do painel manda para um caminho que não existe mais. Atualizar no mesmo dia da
mudança — é o tipo de divergência doc × código que o `CLAUDE.md` manda corrigir por quem a descobre.

## Log

- 2026-11-03 — Documento criado ao preparar o rebuild do porte do TJPA. Três achados que não
  estavam escritos: **dois perfis de Chrome vivem em `/tmp`** e morrem no recreate (eproc 2,2 G e
  e-CNPJ 588 M, segurando juntas, PDPJ, CCC, MTE e Jus Postulandi); **`/app/tjto-atendente.mjs`
  roda em produção e não está no repositório**; e o `Dockerfile` **não** precisa mudar, porque
  `COPY src ./src` já pega os arquivos novos. Nada foi executado: o resgate e o build aguardam
  janela do Felipe.

---
status: pendente
atualizado: 2026-12-20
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

## 2. Código que roda em produção fora do repositório — remedido em 03/11 (2ª parte)

🔴 **A afirmação anterior desta seção era falsa, e é bom que seja: `tjto-atendente.mjs`
não corre risco nenhum no rebuild.** Dizia-se que `/app/tjto-atendente.mjs` "não existe em
`docker/rpa/`" e que um rebuild o apagaria sem recuperação. Medido:

| Cópia | md5 | No git? |
|---|---|---|
| `/app/tjto-atendente.mjs` (em execução há 6,9 d) | `8101c772c31cac0989260c479f515b3a` | — |
| `/app/ferramentas/tjto-atendente.mjs` (**da imagem**) | mesmo | — |
| `docker/rpa/ferramentas/tjto-atendente.mjs` | mesmo | ✅ `ce7da457` |

E o caminho de `/app/tjto-atendente.mjs` não é acidente: `ferramentas/tjto-atendente.sh` faz
`docker cp` do arquivo **do repositório** para lá a cada religamento, e o religador do host chama
esse `.sh` de 2 em 2 min. Um rebuild apaga a cópia solta e o religador a repõe do git.

### O resíduo que SOBRA, e que é real

**26 rascunhos em `/app` ausentes do repositório**, medidos por md5 contra `docker/rpa/`:

| Situação | Arquivos |
|---|---|
| ausentes do repo | `eproc-medir-navegador.mjs` · `sigef-{correcao-smoke,login-menu,pagina2,raw-smoke*,recuperar-menu,revalidar-get,validacao-probe}.mjs` · `tjrs-medir.mjs` · `tjto-{medir,reentrada-verificar,seeu-*,sessao-medir}.mjs` · `tjto2-busca.mjs` · `trf6-browser{,-smoke}.mjs` |
| **divergentes** do repo | `sigef-smoke.mjs` · `tjto-atendente.test.mjs` |
| iguais ao repo | `tjto-atendente.mjs` |

🔴 **E um pior que todos: `node /tmp/es-pa.mjs` roda há ~22 h com o arquivo já APAGADO do
disco** (`/tmp/es-pa.mjs` não existe mais; o processo é `www-data`, PID 2484148). Não há cópia em
lugar nenhum — nem no repo, nem no resgate. É perda consumada, não risco futuro.

`ferramentas/eproc-transporte-atendente.mjs` **está** no repositório — esse volta sozinho.

> A regra 4 da frota (*"código que roda em produção está no repositório"*) é mais ampla que `/app`:
> rodam também de `/estado` o `mte-atendente/atendente.mjs`, o `sigef-atendente/`, o
> `govbr-manter/manter.mjs` e os `releases/` de `sefaz-pb` e `sefaz-estaduais`. O auditor da
> [Onda C](organizacao-da-frota.md) tem de olhar os dois diretórios.

## 3. 🟢 Resgate — FEITO em 03/11/2026, 22:47

Copiar perfil para o volume é **gratuito, não interrompe nada e não depende da janela**. A rede de
segurança está de pé; no dia do rebuild se repete com o Chrome fechado (§5.2), que é a cópia boa.

```bash
# 3.1 — rede de segurança (cópia a quente; pode perder a última escrita de cookie)
# 🔴 Sem `set -e` e sem `&&`: os dois perfis têm um arquivo de senha do VNC que é root:root
# 0600, e o `docker exec` do `rpa` entra como www-data (uid 33). O `cp` falha NAQUELE arquivo,
# segue com o resto e sai 1 — encadear com `&&` aborta o resgate inteiro por causa dele.
docker exec oficialdata-rpa-1 sh -c '
  mkdir -p /estado/resgate-20261103/scripts-app
  cp -a /tmp/login-humano-tjsp-eproc-processos /estado/resgate-20261103/
  cp -a /tmp/govbr-diagnostico-20261019        /estado/resgate-20261103/
  cp -a /app/*.mjs /estado/resgate-20261103/scripts-app/
  du -sh /estado/resgate-20261103/*'
```

O que ficou em `/estado/resgate-20261103/`, conferido:

| Item | Tamanho | Prova |
|---|---|---|
| `login-humano-tjsp-eproc-processos/` | 2,2 G (2.234.568 kB contra 2.235.072 na origem) | `perfil/Default/Cookies` 135 kB presente |
| `govbr-diagnostico-20261019/` | 588 M (601.624 kB contra 601.712) | `perfil/Default/Cookies` 57 kB presente |
| `scripts-app/` | 164 K | 26 `.mjs` |

Espaço: 2,8 G de perfis contra **58 G livres** em `/estado` depois da cópia — folga confortável.

⚠️ **Os dois arquivos de senha do VNC NÃO vieram** (`senha` e `senha-vnc`, root:root 0600), e não
precisam vir: `login-humano-vnc.sh abrir` os regera com `x11vnc -storepasswd` a cada abertura. A
diferença de ~500 kB nos perfis é o Chrome escrevendo durante a cópia — é exatamente a razão de a
cópia a quente ser rede, e não garantia.

⚠️ **Cópia a quente de perfil de Chrome não é confiável por si só.** Os cookies ficam num SQLite
com journal, e copiar no meio de uma escrita traz um banco sem a última sessão. Serve de rede, não
de garantia. A cópia que vale é a do passo 5.2, com o Chrome encerrado.

## 4. O build

A imagem `felipedaige/oficialdata:rpa-20261218-foto-clip-amd64` está no Docker Hub com digest
`sha256:4324948242d17d4dfb7e1a987504eff8be8c6e1aad1b1995d907a6dab34635b8`. A próxima
recriação depende da autorização do Felipe. Antes dela, refaça o inventário dos perfis e
dos arquivos de `/app` copiados em execução. Os demais passos deste guia registram 03/11.

A imagem em uso em 20/12, `rpa-20260923-a-amostra-amd64`, contém `src/pje/consulta.js`.
O delta local `rpa-20261105-proxylocal-amd64` herda as 22 camadas dela e soma apenas
`src/proxy-local.js`. O novo delta acrescenta `/app/cdp-browser-ws.mjs`, ausente em ambas
as imagens e já corrigido no contêiner. Os lançadores do TJTO e do PDPJ continuam copiando
`x11-toque.mjs` para o consentimento automático.

Para reproduzir na raiz do repositório, use a base de setembro do host. Se faltar a camada
de novembro, o primeiro comando a recompõe. Use outra tag para testes.

```sh
docker image inspect felipedaige/oficialdata:rpa-20261105-proxylocal-amd64 >/dev/null 2>&1 ||
  docker build -f docker/rpa/Dockerfile.proxy-local -t felipedaige/oficialdata:rpa-20261105-proxylocal-amd64 docker/rpa
docker build -f docker/rpa/Dockerfile.delta-foto-clip -t rpa-foto-clip:teste docker/rpa
docker run --rm --network none rpa-foto-clip:teste grep -n pageX /app/cdp-browser-ws.mjs
```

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

### 5.3 Conferir a imagem publicada

Antes da janela autorizada, confira o digest do §4. Reconstruir sobre a mesma tag perde
a referência da imagem testada. Em caso de recuo para `rpa-20261105-proxylocal-amd64`,
a cópia corrigida de `/app/cdp-browser-ws.mjs` volta a depender dos lançadores.

```sh
docker buildx imagetools inspect felipedaige/oficialdata:rpa-20261218-foto-clip-amd64
docker inspect oficialdata-rpa-1 --format '{{.Config.Image}} | {{.Created}}'
```

### 5.4 Ordem de religação proposta em 03/11

Antes de seguir o roteiro histórico, confira [as sessões atuais](sessoes-logadas.md) e
preserve as pausas deliberadas, inclusive a do CCC.

| # | O quê | Como |
|---|---|---|
| 1 | Chrome do eproc | `docker/rpa/ferramentas/login-humano-vnc.sh abrir --rotulo tjsp-eproc-processos --url https://eproc1g.tjsp.jus.br/` apontando para o perfil resgatado |
| 2 | Keep-alive das juntas/PDPJ/CCC | `login-humano-vnc.sh manter --rotulo tjsp-eproc-processos --alvos jucees,jucese,jucemg,pdpjprocessos,pdpjseeu,ccc --intervalo 5` — **sem `--relogar`**, que usa 2Captcha pago e só com OK do Felipe |
| 3 | Atendente do CCC | `login-humano-vnc.sh atendente --rotulo tjsp-eproc-processos --qual ccc` |
| 4 | Chrome do e-CNPJ + MTE | `login-humano-vnc.sh atendente --qual mte --browser-ws-perfil <perfil resgatado>` e **clicar Permitir no VNC** (o atendente repete o pedido a cada minuto) |
| 5 | `tjto-atendente` | nada a fazer à mão: `docker/rpa/ferramentas/tjto-atendente.sh` recopia do repositório e o religador do host o chama de 2 em 2 min (§2). Conferir o batimento em `rpa/tjto/status.json` |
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

- [x] 20/12/2026 • Publicado o delta de `foto(clip)` com 12 testes aprovados na imagem. O contêiner em produção permaneceu em execução.

- 2026-11-03 (2ª parte) — **Onda A executada**: os dois perfis de `/tmp` e os 26 `.mjs` de `/app`
  copiados a quente para `/estado/resgate-20261103/`, com os `Cookies` conferidos nos dois perfis.
  R$ 0,00, nada interrompido. E **uma correção de rumo**: a Onda G não existia. `tjto-atendente.mjs`
  tem md5 idêntico nas três cópias (execução, imagem e repositório) e o `.sh` o recopia do git a
  cada religamento — o rebuild nunca o apagaria. O resíduo verdadeiro são os 26 rascunhos (2 deles
  divergentes do repo) e, pior, `node /tmp/es-pa.mjs` rodando com o arquivo já apagado do disco.
  §2 e §3 reescritas.

- 2026-11-03 — Documento criado ao preparar o rebuild do porte do TJPA. Três achados que não
  estavam escritos: **dois perfis de Chrome vivem em `/tmp`** e morrem no recreate (eproc 2,2 G e
  e-CNPJ 588 M, segurando juntas, PDPJ, CCC, MTE e Jus Postulandi); **`/app/tjto-atendente.mjs`
  roda em produção e não está no repositório**; e o `Dockerfile` **não** precisa mudar, porque
  `COPY src ./src` já pega os arquivos novos. Nada foi executado: o resgate e o build aguardam
  janela do Felipe.

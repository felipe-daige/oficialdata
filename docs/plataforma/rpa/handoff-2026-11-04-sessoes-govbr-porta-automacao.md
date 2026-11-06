---
status: pendente
atualizado: 2026-11-04
owner: OficialData
tags: [handoff, rpa, sessoes, govbr, cdp, consentimento, frota]
---

# Handoff — a porta de automação, as sessões gov.br e o que falta (04/11/2026)

Escrito ao fim de uma madrugada com o Felipe no VNC. **Duas fontes voltaram à venda** e a variável
que travava o login humano foi isolada. Nada aqui precisa ser redescoberto.

Custo da sessão: **R$ 0,00**. A frente de captcha/TJPA/TJRJ segue nos R$ 0,42 de 03/11.

## 1. 🔴 A descoberta que governa tudo o que falta

> **O gov.br recusa login humano em Chrome que tem `--remote-debugging-port` aberta.**

Isolado por contraste, quatro navegadores do mesmo host, mesmo binário, mesma rede:

| Chrome | Porta de automação | Login humano |
|---|---|---|
| `:92` eproc · `:90` govbr-recuperacao | **com** | ❌ `ERL0000900` / `ERL0039300` |
| `:93` e-CNPJ · `:94` CCC e JUCEES | **sem** | ✅ **passou** |

É o que o diagnóstico de 19/10 não conseguira isolar ("perfil/configuração/integração"). Detalhe e
tabela em [`README.md` § Login humano gov.br em diagnóstico](README.md).

🔴 **O caminho de volta NÃO é simétrico**, e é isso que mantém cinco fontes fora: sem a porta, o
Chrome não serve a API HTTP `/json/*`, e é por ela que `tjto-atendente`, `sigef-atendente` e o
keep-alive conectam. O substituto existe e **está provado no CCC**: CDP consentido, endpoint
WebSocket lido do `DevToolsActivePort` do perfil, com um clique humano de "Permitir" por processo
que conecta.

## 2. O que voltou à venda, e como

| Fonte | Como voltou |
|---|---|
| **`mte_certidao_debitos`** | login humano do Felipe no `:93` (sem porta). O atendente reconectou sozinho |
| **`ccc_ie`** | ver §3 — a causa era uma variável de ambiente |

## 3. CCC: a causa era `RPA_INFRA_CATALOGO` ausente

Sete dias fora, e nenhuma das quatro primeiras hipóteses era a certa (sessão, código do atendente,
perfil, catálogo — todas descartadas com prova). O keep-alive escolhe o transporte assim:

```js
const ponte = process.env.RPA_INFRA_CATALOGO ? criarPonteManutencao({…}) : null;
browser = ponte ?? await conectar({ porta });   // ← sem a ponte, modo POR PORTA
```

**Sem `RPA_INFRA_CATALOGO` ele cai em `conectar({porta})`**, que fala com a API HTTP — 404 num
Chrome sem a flag. Daí `SEM_CHROME` eterno, por mais que um humano clicasse em Permitir.

E `RPA_INFRA_CONSENTIDO=1` troca a janela de consentimento de **20 s para 180 s**. Com 20 s o clique
humano chega sempre tarde: três se perderam antes de alguém medir.

Diagnóstico completo: [`../../provedores/sefaz-rs/sintegra.md`](../../provedores/sefaz-rs/sintegra.md).

## 4. ✅ RESOLVIDO em 04/11 — era uma pref, não arqueologia de perfil

O achado era: **o perfil do CCC expõe o endpoint WebSocket SEM a flag; o do `govbr-recuperacao` não.**
A causa, isolada por contraste em perfil novo:

> `Local State` → `devtools.remote_debugging.user-enabled: true`

O CCC tem a chave; o `:90` não tem. É o **consentimento humano persistido**: depois de um "Permitir",
o Chrome abre o endpoint em todo start seguinte sem flag nenhuma. Em perfil novo e descartável, mesmo
binário e mesmos argumentos, sem a flag, com a pref como única variável: **sem a pref, nenhum
`DevToolsActivePort` e porta nenhuma; com a pref, porta efêmera + GUID em LISTEN.**

As três hipóteses de política/env/wrapper estavam descartadas com razão — a diferença estava no
perfil, como suspeitado, mas numa única chave de pref, não em estado herdado de um launch antigo.

O que isso muda, e é o essencial:

- **Não precisa de clique para arrancar o primeiro consentimento.** `Local State` não tem MAC de
  proteção (`protection` ausente), então a pref é gravável: `node ferramentas/cdp-consentir-perfil.mjs
  <perfil>`. A ferramenta faz merge atômico (`.tmp` + `rename`), preserva `os_crypt` e as irmãs de
  `devtools`, é idempotente e **recusa com Chrome vivo no perfil** — ele guarda as prefs em memória e
  reescreve o arquivo ao sair, então editar com ele de pé perde a alteração calado.
- **`/json/*` segue 404** mesmo com a pref: ela abre o WebSocket, não a API HTTP. `conectar({porta})`
  e `puppeteer.connect({browserURL})` continuam impossíveis — por isso o §5 nº 2 (portar para
  `cdp-cru`) não deixou de ser necessário.
- **O clique humano não é dispensado.** Medido: a conexão WebSocket espera o "Permitir" tanto no
  perfil novo quanto no **Chrome vivo do CCC**. O que dá autonomia ao CCC é o cache `conexoes` de
  `infra/sessoes.mjs`, que reusa a conexão — **um clique por processo consumidor**, não por tarefa.
  É também por isso que o keep-alive só pode subir com alguém no VNC: o teto de 180 s começa a correr
  na primeira conexão e, se esgotar, ele grava `intervencao-humana.json` (sem TTL) e todo start
  seguinte sai na hora — ver armadilha 7.4 e `retomar-humano`.

Testes: `testes/cdp-consentir-perfil.test.mjs` (5 unitários) e o ensaio real
`node testes/cdp-consentir-real.mjs --piloto-isolado --display :78`, que reproduz o contraste em
Chrome de verdade sem rede externa, credencial ou solver.

### 4.1 Runbook do `:90` — escrito, NÃO aplicado

O `:90` continua **restaurado à configuração anterior** (`modo: persistente`, `cdp: loopback`, Chrome
com a flag, keep-alive relatando). Migrar exige **parar o Chrome de produção daquele display**, e é o
único passo da frente que uma sessão de agente não executa sozinha. Backups já tirados em 04/11:
`Local State.antes-pref-cdp-20261104` e `catalogo.json.antes-pref-cdp-20261104`.

Nada a perder no caminho: `jucemg`, `pdpjprocessos` e `pdpjseeu` estão `CAIU` desde **28/10**.

Já preparado em 04/11, sem parar nada: a ferramenta está instalada em
`/estado/infra-sessoes/ferramentas/cdp-consentir-perfil.mjs` (e **recusou** o perfil de produção
nomeando o PID do Chrome vivo, como deve), e o catálogo novo está escrito e **validado pelo contrato
do próprio container** em `/estado/infra-sessoes/catalogo.json.consentido-proposto` — a forma provada
do CCC: `modo: externo`, `cdp: consentido`, `adocao_abas: true`, `reinicio_automatico: false`.
Conferido ali: `decidirRecuperacao` devolve `OBSERVACAO_RESTRITA` com Chrome vivo e
`INTERVENCAO_OPERACIONAL` sem ele — **nunca `INICIAR`** (contrato.mjs:45), que é o que impede o
supervisor de relançar com a flag e desfazer tudo.

🔴 **A ordem importa: o catálogo vira `externo` ANTES de o Chrome morrer.** Enquanto a instância é
`persistente` com `reinicio_automatico: true`, o supervisor (de 2 em 2 min) relança o Chrome **com a
flag** assim que ele cair.

```bash
C=oficialdata-rpa-1; P=/estado/chromes/govbr-recuperacao/perfil
I=/estado/infra-sessoes

# 1) PARAR O KEEP-ALIVE pelo PID exato (pgrep -f casa o próprio sh — armadilha 7.7).
#    Confira o número antes de matar; deve haver exatamente um.
docker exec -u root $C sh -c 'for p in $(ls /proc | grep -E "^[0-9]+$"); do
  c=$(tr "\0" " " < /proc/$p/cmdline 2>/dev/null)
  case "$c" in "node /estado/govbr-manter/manter.mjs --manter"*) echo "$p :: $c";; esac; done'
docker exec -u root $C kill -TERM <PID_DO_KEEP_ALIVE>

# 2) TROCAR O CATÁLOGO (backup com inode preservado; `cat >` para não trocar dono/inode)
docker exec -u www-data $C sh -c "cp -p $I/catalogo.json $I/catalogo.json.antes-consentido-aplicado \
  && cat $I/catalogo.json.consentido-proposto > $I/catalogo.json"
docker exec -u www-data $C node $I/infra/cli.mjs $I/catalogo.json govbr-recuperacao observar

# 3) MATAR O CHROME do :90 — pegue o PID cujo cmdline COMEÇA em /usr/bin/google-chrome
#    (armadilha 7.7: o primeiro PID do pgrep é um filho, e o relançamento se anexa à sessão velha)
docker exec -u root $C sh -c 'for p in $(ls /proc | grep -E "^[0-9]+$"); do
  c=$(tr "\0" " " < /proc/$p/cmdline 2>/dev/null)
  case "$c" in /usr/bin/google-chrome*user-data-dir=/estado/chromes/govbr-recuperacao/perfil*)
    echo "$p :: $c";; esac; done'
# Encerramento gracioso: Browser.close descarrega cookies/SQLite; SIGTERM isolado já perdeu cookie.
# Ainda funciona aqui porque este Chrome tem a flag. (Depois da migração, não terá: será SIGTERM.)
docker exec -u www-data $C node -e \
  "import('$I/infra/encerrar-cdp.mjs').then(m => m.encerrarCdp('$P')).then(() => console.log('fechado'))"

# 4) GRAVAR A PREF (só com o Chrome já morto — a ferramenta recusa se achar processo no perfil)
docker exec -u www-data $C node $I/ferramentas/cdp-consentir-perfil.mjs $P

# 5) RELANÇAR SEM A PORTA, no :90 — os mesmos argumentos do gestor, menos as duas flags de
#    depuração remota. Sem DISPLAY correto o Chrome sobe invisível e o login humano é impossível.
docker exec -d -u www-data -e DISPLAY=:90 $C /usr/bin/google-chrome \
  --user-data-dir=$P --no-first-run --no-default-browser-check \
  --disable-background-networking --no-sandbox --disable-setuid-sandbox \
  --window-size=1280,900 --lang=pt-BR about:blank

# 6) CONFERIR o que a pref promete: arquivo escrito, porta em LISTEN, API HTTP 404
docker exec -u root $C sh -c 'cat '"$P"'/DevToolsActivePort
  n=$(head -1 '"$P"'/DevToolsActivePort); h=$(printf "%04X" "$n")
  grep -qi ":$h 00000000:0000 0A" /proc/net/tcp && echo "porta $n: LISTEN" || echo "porta $n: NAO escutando"'
# /json/version deve dar 404 — é o esperado, não é defeito

# 7) SÓ ENTÃO, com você no VNC (reabrir pelo § 6): login gov.br, que agora deve passar.
#    Com a sessão de pé, subir o keep-alive e clicar "Permitir" dentro de 180 s.
#    🔴 O botão em foco do diálogo é o Cancelar (armadilha 7.1): clique, não aperte Enter.
/var/www/html/scripts/rpa/govbr-manter-seguro.sh
# Se a janela esgotar, ele grava a pausa humana e todo start seguinte sai na hora — destrave com:
docker exec -u www-data $C node $I/infra/cli.mjs $I/catalogo.json govbr-recuperacao retomar-humano
```

Rollback, se algo sair torto: `cat $I/catalogo.json.antes-consentido-aplicado > $I/catalogo.json`,
`cp -p "$P/Local State.antes-pref-cdp-20261104" "$P/Local State"` (com o Chrome parado) e deixar o
supervisor relançar o Chrome com a flag.

Efeito colateral aceito: `reinicio_automatico` sai de cena no `:90`. Não é perda real — o cookie do
gov.br é de sessão (armadilha 7.3), então um restart automático só produziria um Chrome deslogado.

## 4.1.1 APLICADO em 04/11 — os três alvos do `:90` voltaram a `VIVO`

Feito pelo runbook acima, com o Felipe no VNC. Resultado medido:

| alvo | estado | `vivoDesde` |
|---|---|---|
| `jucemg` | 🟢 VIVO | 07:15:22Z |
| `pdpjprocessos` | 🟢 VIVO | 07:15:36Z |
| `pdpjseeu` | 🟢 VIVO | 07:15:42Z |

⚠️ **`VIVO` é sessão, não venda.** Nenhum dos três tem conector comercial homologado — a própria
[`origens.md`](../../provedores/origens.md) registra "entrega comercial não comprovada" para PDPJ
Processos e SEEU, e não existe classe de `Fonte` para JUCEMG. O que esta madrugada devolveu foi a
**sessão** que sustenta essas frentes, e o gargalo que as mantinha fora desde 28/10.

Provas do caminho novo, no perfil de produção: Chrome relançado **sem** `--remote-debugging-port`,
`DevToolsActivePort` escrito 1 s após o start (mtime 03:06:19 contra start 03:06:18), porta em LISTEN
pelo uid do Chrome, `/json/version` = **404**, e o login humano do gov.br **passou** nos três portais
— que era a aposta inteira do § 1.

### 🔴 O que quase matou a migração: módulo de produção atrasado em relação à árvore

Depois do catálogo virar `externo/consentido`, os três alvos deram `FALHA_TECNICA` **no mesmo
segundo**, sem diálogo de consentimento e **sem pausa humana gravada** — e foi essa ausência que
denunciou o problema, porque consentimento esgotado escreve `intervencao-humana.json`.

A causa não era sessão, nem consentimento, nem catálogo: o `sessoes.mjs` instalado em
`/estado/infra-sessoes/infra/` era de antes de 28/10 e recusava `modo: externo` na PRIMEIRA linha do
`comLease`:

```js
// instalado (antigo): não conhece adoção consentida
if (!m || m.modo === 'externo' || m.cdp !== 'loopback') throw Error('INSTANCIA_NAO_ADOTADA');
```

Quatro módulos estavam atrasados, e os quatro foram instalados com backup
`.antes-adocao-consentida-20261104`: `infra/sessoes.mjs` (o bloqueio), `infra/manutencao.mjs`
(`agruparPorOrigem` + `consentimentoMs`), `infra/contrato.mjs` (as duas validações de `adocao_abas`)
e `ferramentas/cdp-browser-ws.mjs` (`clicar`). Todas as mudanças são aditivas e condicionadas a
`externoAdotado`, então o caminho `loopback` do `:92` não mudou.

Três coisas a levar daqui:

1. **Validar o catálogo com o contrato do container não prova que o resto da infra o aceita.** O
   `contrato.mjs` instalado aprovou `adocao_abas` porque a versão antiga simplesmente ignora o campo;
   quem recusava estava um módulo adiante. Conferir hash de `sessoes.mjs`, `manutencao.mjs`,
   `contrato.mjs` e `cdp-browser-ws.mjs` contra a árvore **antes** de migrar uma instância para
   consentido.
2. **Falha imediata com lease adquirido e liberado no mesmo segundo, sem pausa humana, significa
   recusa de contrato — nunca consentimento.** Consentimento esgotado leva 180 s e deixa marca.
3. **`/estado/infra-sessoes/infra/` tem arquivos `root:root`**: `manutencao.mjs`, `contrato.mjs` e
   `cdp-browser-ws.mjs` não são graváveis por `www-data`, só `sessoes.mjs` é. Instalar como
   `www-data` deixa meia instalação no ar — e meia instalação roda, com `consentimentoMs` caindo
   silenciosamente para 20 s.

### Quantos cliques de "Permitir"

**Um por ORIGEM, não um por Chrome.** Com `RPA_INFRA_CONSENTIDO=1` a ponte liga `agruparPorOrigem`, e
`criarPonteManutencao` cria um `criarServicoSessoes` por origem — cada um com seu cache `conexoes` e,
portanto, sua própria conexão WebSocket e seu próprio diálogo. Os três alvos do `:90` são três
origens (`portaldeservicos.pdpj.jus.br`, `consulta-criminal.pdpj.jus.br`,
`portalservicos.jucemg.mg.gov.br`): **três cliques**, em sequência, 180 s cada.

Efeito visível que assusta e é correto: o Chrome fica com **6 abas** — 3 do humano e 1 adotada por
origem. As do keep-alive são registradas por `targetId` em `aba-manter-<chave>-<geracao>.json`;
fechá-las à mão só faz ele recriar.

## 4.2 Porte dos atendentes para `cdp-cru` — fundação pronta, porte mapeado

Primeiro achado que encurta o trabalho: **`cdp-cru.conectar({browserWsPerfil})` já roteia para o
transporte consentido** (delega a `conectarPorPerfil`). Não há transporte novo a escrever — o porte é
trocar `puppeteer.connect` por essa chamada e substituir as APIs que só o Puppeteer tem.

Entregue: `ferramentas/cdp-espera.mjs` (11 unitários), **ao lado** de `cdp-cru.mjs` e
`cdp-browser-ws.mjs`, sem tocar em nenhum dos dois — eles sustentam CCC e MTE vendendo agora. Cobre
as duas diferenças que mordem quem vem do Puppeteer: a expressão é string (função com closure não
existe dentro da página, então `avaliarFuncao` serializa função **e** argumento como literal) e não há
`waitForSelector`/`waitForFunction` (aqui são laços de leitura com teto e rótulo). Decisão medida nos
testes: erro de contexto durante navegação é transitório e não encerra a espera; `CDP_TIMEOUT` é do
transporte e **não** se tenta de novo.

Tradução do `tjto-atendente`, chamada por chamada:

| Hoje (puppeteer) | Depois |
|---|---|
| `puppeteer.connect({browserURL, targetFilter})` | `conectar({ browserWsPerfil: perfil, tetoMs: PROTOCOLO })` |
| `q.$(sel)` | `existeSeletor(q, sel)` |
| `q.waitForSelector(sel, {timeout})` | `esperarSeletor(q, sel, {timeout})` |
| `q.waitForFunction(fn, {timeout})` | `esperarCondicao(q, fn, {timeout, rotulo})` |
| `q.evaluate(fn, args)` | `avaliarFuncao(q, fn, args)` |
| `link.evaluate(a => a.href)` | `q.avaliar('document.querySelector(...)?.href ?? null')` |
| `q.frames()` → sitekey | `iframesSrc(q)` — o `k` está no `src`, o canal cru não lista frames |
| `q.goto(...)` + `resp.status()` | `buscarNaPagina(q, url)` — devolve `{http, corpo}`; o `goto` do canal cru não dá status |
| `b.connected` | `b.isConnected()` |

Duas coisas o `targetFilter` fazia e deixam de ser necessárias: o canal cru **só anexa ao targetId que
ele abriu**, então a proteção do incidente de 09/10/2026 (nunca anexar a aba alheia nem ao iframe
dela) passa a ser estrutural, não um filtro a manter.

✅ **O nó do fechamento de aba órfã foi resolvido com dois acessores aditivos** em
`cdp-browser-ws.mjs`, e não pelos contornos listados antes. `fecharAba` fechava por HTTP
(`/json/close`) de propósito — funciona com o renderer congelado — e `/json/*` é 404 sem a flag.
`Target.closeTarget` tem a mesma propriedade (é comando de BROWSER), mas o módulo só o expunha em
`page.close()` de aba que ele mesmo abriu, e a **órfã de um processo morto** não tem handle. Entraram:

- `browser.alvos()` — lista alvos SEM anexar. Substitui `/json/list`, e é o que o `sigef-atendente`
  usava para achar o iframe do desafio. **Listar não é anexar:** o incidente de 09/10/2026 foi de
  `attach` em aba alheia, e nenhuma sessão é aberta aqui.
- `browser.fecharAlvo(targetId)` — fecha por id, recusa a **última página** com `ULTIMA_PAGINA`
  (fechá-la encerraria o Chrome do login humano) e trata alvo já inexistente como fechado, porque
  entre listar e fechar a órfã pode ter ido embora sozinha.

Os dois são aditivos; as 49 asserções das suítes que dependem dessa infra (CCC, sessões, manutenção)
seguem verdes, e as duas guardas novas foram quebradas de propósito para provar que falham.

### TJTO portado e provado — 04/11/2026

`ferramentas/tjto-atendente.mjs` saiu do `puppeteer.connect` e conecta por
`cdp-cru.conectar({browserWsPerfil})`. O `targetFilter` **deixou de existir**: o canal cru só anexa
ao `targetId` que ele abriu, então a proteção do incidente de 09/10 passou a ser estrutural, e os
testes fixam isso (`idsAnexados` contém só a aba própria).

Três decisões do porte que não eram óbvias:

1. **A última aba continua tratada como antes.** `fecharAlvo` recusa com `ULTIMA_PAGINA`, e o
   atendente abre `about:blank` e repete — exatamente o que o `/json/new` fazia. Recusar e desistir
   deixaria nossa aba aberta para sempre.
2. **FICHA passou a buscar DENTRO da página.** O `goto` do canal cru não devolve status, e a ficha
   depende do `200`; `buscarNaPagina` faz `fetch` de mesma origem (o cookie da sessão vai no pedido)
   e devolve `{http, corpo}`.
3. 🔴 **Reconexão por falta de consentimento espera 5 min, não 30 s.** Cada conexão consentida custa
   um clique humano. Reconectar em laço curto empilharia diálogos na tela do operador, e nenhum seria
   clicado. O atendente registra `consentimento_pendente` e espaça as tentativas.

Testes: **8/8 no contêiner do RPA**, incluindo o controle de Chrome real que mata o `puppeteer.connect`
com o OOPIF congelado — a prova do incidente de 09/10 sobreviveu ao porte. Os 4 testes que fixavam o
transporte antigo viraram testes de socket simulado, por um motivo de desenho: no canal consentido
toda conexão espera um clique humano, então um teste automático contra Chrome real ficaria pendurado
até o teto.

### 🔴 SIGEF: o porte dele é decisão de arquitetura, não tradução

`src/sigef/navegador.mjs` **já usa `cdp-cru`** (`conectar({porta})`), então parecia uma troca de
argumento. Não é. Ele depende de CDP **cru** em dois pontos que o canal consentido não expõe, de
propósito:

- `page.sessao.cmd('Page.printToPDF', …)` — o comprovante do SIGEF é gerado assim;
- `abrirFrame(t.webSocketDebuggerUrl)` — abre um **WebSocket próprio para o alvo do iframe** do
  hCaptcha e dispara eventos de mouse dentro dele, com o `webSocketDebuggerUrl` que só o
  `/json/list` fornece. `alvos()` resolve achar o iframe, mas não dá sessão para comandar.

Ou seja: SIGEF precisa de uma sessão CDP crua sobre um alvo arbitrário.

🔴 **Chrome próprio NÃO resolve o SIGEF — só muda o endereço do impasse.** Foi a primeira
recomendação desta sessão, e ela estava errada. O SIGEF precisa da API HTTP (que exige a flag) **e**
de login humano no gov.br (que a flag impede). Um Chrome novo com a flag não pode ser logado; sem a
flag, as chamadas HTTP dele morrem. É exatamente o nó do `:92`, mudado de contêiner.

O `:92` só tem sessão hoje porque **um Chrome com a flag consegue GUARDAR uma sessão gov.br — ele só
não consegue CRIAR uma.** Essa assimetria é o que explica a sessão de 18/10 sobreviver 17 dias num
Chrome onde o login é recusado, e é também por isso que existe
`/estado/recuperacao-92-20261027/perfil-original.tar`.

A saída do SIGEF, quando houver decisão, é **`browser.sessaoDe(targetId)`** no `cdp-browser-ws`: com
ela o SIGEF acha o iframe por `alvos()`, anexa e comanda pelo mesmo socket consentido, e passa a
viver em Chrome sem flag — logável. O preço é reabrir a superfície crua que o módulo evita de
propósito; mitigação possível é recusar `attach` em alvo do tipo `page` que não tenhamos aberto (a
aba do humano), permitindo iframe e worker. E validar o fluxo portado **gasta 2Captcha pago**, o que
exige OK do Felipe por chamada.

### A saída que de fato destravou o TJTO — 04/11/2026

Em vez de mover quem não está portado, moveu-se **quem já está**: o TJTO ganhou Chrome próprio, sem
a flag, e o `:92` ficou intacto para o SIGEF.

| | recomendação errada | o que foi feito |
|---|---|---|
| SIGEF | sair para Chrome próprio | **fica no `:92` com a flag, intocado** |
| TJTO | esperar o SIGEF sair | **Chrome próprio `:96`, sem flag, com a pref** |
| login humano | no Chrome do SIGEF (impossível) | no Chrome do TJTO (passa, como no `:90`) |

Não exigiu contêiner novo: o `rpa-1` já roda cinco Chromes em displays separados, que é o padrão do
`:90` e do `:93`. O perfil novo mora em **`/estado/chromes/tjto-humano/perfil`**, no volume — e isso
conserta de brinde uma fragilidade antiga, porque o perfil do `:92` vive em `/tmp` e não sobrevive a
restart do contêiner. `TJTO_PERFIL` no `tjto-atendente.sh` é a chave da virada; vazio ou relativo é
erro, não default silencioso.

O SIGEF segue sem caminho de volta se a sessão dele cair — mas isso já era verdade antes, e agora
está isolado num ponto só.

Segundo ponto, que o porte NÃO tentou resolver: **a reserva do TJTO não cabe em `comLease`.** O
PREPARAR deixa a aba viva até 5 min, atravessando pedidos, para o token do captcha ser resolvido fora;
`comLease` fecha o escopo no retorno do callback. E `eproc-processos` está com `limite_tarefas: 1`,
enquanto o TJTO usa grau 1 e 2 ao mesmo tempo. Por isso o porte mantém o laço próprio do atendente e
troca só o transporte — adotar o serviço de sessões seria outra frente.

Também não fica de graça: depois do porte, cada partida do atendente custa **um clique humano**
("Permitir"), que o `conectar({porta})` não pedia. É um por processo, pelo cache `conexoes`.

Os 5 testes do `tjto-atendente` que dependem de Chrome real fixam o transporte antigo (fechamento por
HTTP, `targetFilter`, controle de que `connect` sem filtro mata o processo). Eles **precisam ser
reescritos junto com o porte**, não depois: é neles que mora a prova do incidente de 09/10.

## 5. O que fazer, em ordem

| # | O quê | Precisa do Felipe? |
|---|---|---|
| 1 | ✅ **Descoberto** (§4): é a pref `devtools.remote_debugging.user-enabled`, com ferramenta e ensaio. Falta **aplicar** no `:90` pelo runbook do §4.1 | só para parar o Chrome e para o login |
| 2 | **TJTO portado e provado** (8/8, com o controle de Chrome real). **SIGEF parou em decisão de arquitetura** — precisa de sessão CDP crua (`printToPDF` e o iframe do hCaptcha): sessão crua no módulo OU Chrome próprio, § 4.2. Até decidir, o `:92` não pode perder a flag | a decisão do SIGEF, e o login no fim |
| 3 | **Juntas comerciais**: JUCEES estava em manutenção (503 na origem, às 02:08); JUCESE não tem keep-alive próprio | login no VNC |
| 4 | Cutover da Onda D e **rebuild do `rpa-1`** → liga TJPA e TJRJ | janela |
| 5 | TJRJ, escada de 5 degraus ([handoff de 03/11](handoff-2026-11-03-captcha-tjpa-tjrj-frota.md)) | ok por ato |

**1 e 2 são a maior parte do valor e não precisam dele até o fim.** Depois dos dois, **UM login
humano** recupera cinco fontes de uma vez.

## 6. Como reabrir o VNC (foi tudo fechado ao fim da sessão)

Os cinco x11vnc foram encerrados e as 10 regras de iptables removidas; **os 7 Chromes seguem vivos
com as sessões**. Para reabrir, de dentro do contêiner que tem o display:

```bash
# 1) servidor VNC no display que já existe — NUNCA use `login-humano-vnc.sh abrir`, que sobe um
#    Chrome NOVO e, no mesmo perfil, atropela a sessão humana.
docker exec -u root <container> sh -c "mkdir -p /estado/vnc && x11vnc -storepasswd 'SENHA' /estado/vnc/senha"
docker exec -u root -d <container> x11vnc -display :<N> -noshm -rfbauth /estado/vnc/senha \
  -rfbport <PORTA> -listen 0.0.0.0 -forever -shared -clear_all -o /estado/vnc/vnc.log

# 2) rota até o operador (ato HUMANO — o agente é bloqueado aqui, de propósito)
iptables -t nat -I PREROUTING -i eth0 -p tcp -s <IP> --dport <PORTA> -j DNAT --to-destination <IP_CONTAINER>:<PORTA>
iptables -I DOCKER-USER -p tcp -s <IP> -d <IP_CONTAINER> --dport <PORTA> -j ACCEPT
```

Mapa: `:90` `:92` `:93` em `oficialdata-rpa-1` (172.18.0.8) · `:94` em `rpa-humano-ccc` (172.17.0.2)
e em `rpa-humano-jucees` (172.17.0.3).

⚠️ **A senha do VNC só guarda 8 caracteres** (o arquivo tem 8 bytes); senha maior é truncada.

## 7. Armadilhas desta madrugada, todas pagas

1. 🔴 **O botão em foco do diálogo "Permitir a depuração remota?" é o `Cancelar`.** Enter cancela.
   Três cliques do Felipe se perderam assim.
2. 🔴 **Tecla presa no x11vnc engole TODOS os eventos de entrada** — o log diz
   `active keyboard: waiting until all keys are up. key_down=23 Tab`. Some com
   `x11vnc -display :N -R clear_all`, sem derrubar a conexão do operador.
3. 🔴 **O cookie que autentica o gov.br é de SESSÃO** (`Session_Gov_Br_Prod`): morre quando o Chrome
   fecha. Reiniciar um Chrome logado custa um login presencial — foi o que fiz sem querer com o CCC.
4. 🔴 **Impasse da pausa humana:** quando o consentimento esgota, o atendente cria
   `intervencao-humana.json` (sem TTL, de propósito) e sai; todo start seguinte sai na hora. Mas o
   diálogo só aparece com ele rodando. Saída: `cli.mjs <catalogo> <instancia> retomar-humano`.
5. **O keep-alive vaza o lease** e segurava a vaga única do CCC (`limite_tarefas` subiu 1→2, backup
   em `catalogo.json.antes-limite-20261104`). A correção certa é não vazar.
6. **A ferramenta de edição tira o bit de execução** de `.sh`. Conferir `ls -l` depois de editar
   script que o religador chama — sem `+x` ele falha calado.
7. **`pgrep -f` casa processos filhos e o próprio `sh`**: matar "o Chrome" pelo primeiro PID do
   `pgrep` mata um filho e o relançamento se anexa à sessão existente ("Abrindo em uma sessão de
   navegador existente"). Pegar o PID cujo cmdline começa em `/usr/bin/google-chrome`.

## 8. O que foi entregue e está no ar

- `rpa:auditar-frota` agendado 04:40 com aviso só de achado NOVO · timer do inventário instalado
- `ccc-manter-seguro.sh` + `rpa-ccc-manter.timer` **instalado e ativo**: religa o keep-alive do CCC
  sozinho, idempotente, provado matando o processo
- `govbr-manter-seguro.sh` passa a exportar `RPA_INFRA_CONSENTIDO=1`
- `CatalogoSessoes` corrigido: `pdpj`, `juntas` e `ccc` apontavam o navegador errado
- Onda D escrita no compose (cutover pendente) · Onda E cancelada (sidecar não é dois donos)

Commits: `b69ee1f7`, `e06a3c86`, `96dbadb5`, e os de 03/11 `28fb856c`, `bac649b2`, `7a0db233`,
`da77f190`, `6c698bfd`, `09dafe6b`.

## Log

- 2026-11-04 — Handoff criado ao fim da madrugada de recuperação de sessões. MTE e CCC de volta à
  venda; a porta de automação isolada como a variável do login gov.br; o achado do perfil que expõe
  WebSocket sem flag fica em aberto como próximo passo.
- 2026-11-04 — §4 fechado: a causa é a pref `devtools.remote_debugging.user-enabled` no `Local State`,
  isolada por contraste em perfil novo e provada em Chrome real. Entregues
  `ferramentas/cdp-consentir-perfil.mjs`, 5 unitários e o ensaio `testes/cdp-consentir-real.mjs`.
  Medido também o que a pref NÃO resolve: `/json/*` segue 404 e o "Permitir" continua exigido por
  conexão (um clique por processo consumidor, pelo cache `conexoes`). `:90` não migrado — runbook em
  §4.1, backups tirados; a parada do Chrome de produção ficou pendente de autorização.
- 2026-11-04 — § 5 nº 2 começado: `cdp-cru.conectar({browserWsPerfil})` já é o transporte consentido,
  então não há transporte novo a escrever. Entregue `ferramentas/cdp-espera.mjs` com 11 unitários, ao
  lado dos módulos de produção, e a tradução chamada por chamada em § 4.2. Os atendentes ainda NÃO
  foram portados: faltam o fechamento de aba órfã sem `/json/*` (três saídas em § 4.2) e a reescrita
  dos 5 testes de Chrome real, que são a prova do incidente de 09/10.
- 2026-11-04 — TJTO portado para o CDP consentido e provado com 8/8 no contêiner do RPA, incluindo o
  controle de Chrome real que mata o `puppeteer.connect` com OOPIF congelado. Entraram `alvos()` e
  `fecharAlvo()` no `cdp-browser-ws` (aditivos; 49 asserções das suítes dependentes seguem verdes) e
  os 4 testes do transporte antigo viraram socket simulado, porque conexão consentida espera clique
  humano e penduraria um teste automático. SIGEF **não** portado: depende de sessão CDP crua
  (`printToPDF` e o WebSocket do iframe do hCaptcha), o que é decisão de arquitetura — sessão crua no
  módulo ou Chrome próprio, como CCC e JUCEES. Enquanto não decidido, o `:92` não pode perder a flag.
- 2026-11-04 — TJTO destravado sem depender do SIGEF: em vez de mover quem não está portado, moveu-se
  quem já está. Chrome próprio no display `:96`, SEM a porta de automação, perfil em
  `/estado/chromes/tjto-humano/perfil` (volume, ao contrário do `:92`, que vive em `/tmp`), pref
  gravada antes do primeiro start, porta efêmera em LISTEN conferida. O transporte portado foi
  validado ANTES, no `:92` ainda com a flag: ali o WebSocket abre sem diálogo, então deu para provar
  conexão, posse de aba e fechamento sem gastar clique humano. Corrigida no § 4.2 a recomendação
  errada de dar Chrome próprio ao SIGEF: com a flag ele não pode ser logado, sem a flag suas chamadas
  HTTP morrem — Chrome com a flag GUARDA sessão gov.br mas não CRIA. `CatalogoSessoes` aponta o TJTO
  para o Chrome novo, com os invariantes do painel verdes.
- 2026-11-05 — **Teto do PDPJ medido, e o custo real do consentimento por conexão.** As três sessões
  do `:90` caíram sozinhas contadas do login de 04/11 04h15, com o keep-alive de 5 min rodando sem
  falha: JUCEMG às 14h07 (**9h52**, 3ª confirmação do teto fixo de ~10 h) e PDPJ/SEEU às 16h09
  (**11h54**, primeira medição — o `teto` do PDPJ era `null` no `CatalogoSessoes`). Ping não estende
  nenhuma das duas. Religar custou 11 h a mais do que devia por um motivo de observabilidade, não de
  código: às 00h27 a conexão CDP consentida caiu, a reconexão esgotou os 180 s de janela sem clique
  humano e o `sessoes.mjs` gravou a pausa de intervenção — correto, é o que impede pedir "Permitir"
  a cada 5 min para sempre (`testes/infra-sessoes.test.mjs`, "para evitar novo pedido automático").
  O defeito é que o sinal dizia só `FALHA_TECNICA`, indistinguível de defeito, e **a pausa bloqueia
  o `adquirir` antes de conectar, então o diálogo nunca mais nasce sozinho**: sem `retomar-humano`
  manual a sessão não volta nem com o humano na frente da tela. Medido também que a janela é de
  180 s contados do início do ciclo, e que um operador levou 117 s para achar e clicar o diálogo.
  Dois aditivos: `cdp-browser-ws` marca o estouro de consentimento com `code: 'CDP_CONSENTIMENTO'` e
  o `govbr-manter` o publica como `motivo: 'CONSENTIMENTO_PENDENTE'`; e `comLease` expõe
  `resumoAbas()` pela conexão JÁ aberta (nível browser, sem attach), que o keep-alive registra por
  ciclo em `status.json`/`medicoes.jsonl` e no log — contar aba não pode custar um clique humano.
  Inventário do `:90` conferido por `Target.getTargets`: 6 abas é o certo, 3 do keep-alive (uma por
  origem, reusadas por `targetId` dentro da geração) e 3 humanas do login; o robô nunca adota aba
  humana, por causa do incidente de 09/10/2026.
- 2026-11-05 (tarde) — **Tetos confirmados em segunda medição, e o 2FA do gov.br mora no perfil.**
  O login humano de 01h09 caiu no mesmo lugar: JUCEMG 11h12 (**10h03**) e PDPJ/SEEU 12h35
  (**11h26**), os dois sinais do PDPJ no mesmo ciclo, porque compartilham o login. Com as medições
  da manhã dá JUCEMG 9h52/10h03 e PDPJ 11h54/11h26 — **o teto é fixo e conta do login, não da
  inatividade**; o keep-alive de 5 min rodou sem falha nas duas vezes. O PDPJ tem ~1h30 a mais que a
  JUCEMG, e a hipótese é a cadeia mais longa: o inventário de abas mostrou `sso.cloud.pje.jus.br`
  entre o gov.br e o portal, ou seja **dois IdPs em série** contra um só da JUCEMG.
  🔴 **O "confiar neste navegador" do 2FA está gravado no perfil `govbr-recuperacao`.** Medido pelo
  relogin de hoje: o operador entrou com CPF, captcha de 2 páginas e senha, e **o 2FA não foi
  pedido**. Duas consequências. (1) O perfil deixou de ser "só sessão" e passou a guardar o token de
  dispositivo confiável: recriá-lo não custa um login, custa uma volta de 2FA no celular do dono, o
  que encarece qualquer rebuild do `rpa-1` além do que a memória `project_rpa_imagem_diverge_working_tree`
  já dizia. (2) A lacuna da autonomia encolheu para **um item só, o captcha** — CPF é dado conhecido,
  senha é segredo guardável, dispositivo já é confiável e o keep-alive já segura a sessão. Esse item
  é exatamente o que a política de 20/10/2026 proíbe terceirizar (`govbr-relogar.mjs` devolve
  `AGUARDANDO_INTERVENCAO_HUMANA` por decisão, não por falta de código: a versão com 2Captcha existiu
  de 05 a 20/10 e está no histórico do git). Então religar relogin automático é barato e **continua
  sendo decisão do Felipe**, não lacuna técnica a fechar por iniciativa de agente.
  ⚠️ **`resumoAbas()` é foto tirada no meio do ciclo, e isso engana.** Três leituras separadas por
  4 s mostraram `www.jus.br` e `sso.cloud.pje.jus.br` aparecerem e sumirem: eram as **próprias abas
  do keep-alive em trânsito** pelo SSO, não abas humanas sobrando. Nesta sessão a leitura errada
  chegou a virar recomendação de fechar as duas, o que teria matado aba do robô. Quem ler o campo
  `abas.origens` tem de saber que origem estranha pode ser aba própria navegando; o estado estável do
  `:90` é **2 abas por origem × 3 origens = 6**, uma do robô e uma humana em cada.
  ⚠️ **Dívida achada no lançador:** `scripts/rpa/govbr-manter-seguro.sh` copia da working tree só
  `govbr-manter.mjs`, `govbr-encadear.mjs`, `govbr-relogar.mjs` e `cdp-cru.mjs` — **não** copia
  `cdp-browser-ws.mjs` nem `infra/sessoes.mjs`. É por isso que a cópia instalada do
  `cdp-browser-ws.mjs` estava velha (sem `alvos()`) e exigiu instalação à mão hoje. Enquanto não
  copiar os três, a divergência volta a cada deploy.
  O reinício do keep-alive para carregar o código novo foi gasto no momento de graça: as três sessões
  já estavam `CAIU`, então não custou clique humano nenhum. Confirmado no ar depois do login:
  `abas 6` no log e o inventário por origem no `status.json`, com os três em página autenticada
  (`selecionarCertidao.seam`, `/home`, `/tela-consulta`).
- 2026-11-05 (noite) — **O CCC tem DOIS processos, e quem pede consentimento não é o atendente.**
  Restaurar o CCC falhou duas vezes seguidas com o operador na frente da tela, e o motivo não era o
  clique: `ccc-atendente.mjs` consente **uma vez só, no start**, no bloco `if (central) { await
  servico.comLease(...) }` que roda ANTES do `for(;;)`; o laço depois apenas relê um arquivo de
  monitor a cada 30 s e deriva o estado por `sessaoDoMonitor()`. Processo de pé há 39 h portanto
  nunca mais abriria diálogo. Quem abre é um **segundo** processo, o produtor isolado do cutover
  `ccc-central-adotado`: `manter.mjs --manter --perfil /estado/sessao/perfil --alvos ccc --intervalo
  2 --status-compartilhado /estado/govbr-manter/espelho-pos-reboot.json`, em `rpa-humano-ccc`. O
  atendente é só espelho dele. **Ciclo de 2 min, não 5**, e `consentimentoMs: 180000` está fixo no
  fonte do atendente (não vem de `RPA_INFRA_CONSENTIDO`), então a janela é de 180 s aqui também.
  Sequência que funciona: `cli.mjs … ccc-humano retomar-humano` → operador JÁ no VNC do `:94` →
  diálogo em ≤2 min → clique → `ccc` vira `VIVO` no `status.json` do produtor e o atendente espelha
  `VIVA` em ≤30 s. Medido: pausa solta 17h03m47, `VIVO` 17h05m25, atendente `VIVA` 17h05m46.
  ⚠️ **Clique humano é recurso SERIAL.** A primeira tentativa de hoje queimou a janela do CCC porque
  o operador foi mandado para dois VNCs ao mesmo tempo e estava no login gov.br do MTE (que leva
  minutos, com captcha) quando o diálogo do CCC nasceu e morreu — 16h50m07 + 180 s = 16h53m07, o
  timestamp exato da pausa regravada. Um alvo por vez.
  🔴 **Corrigido um erro de leitura meu sobre o religador:** `pausa-govbr_manter` não era decisão
  permanente de ninguém. `pausado()` lê o conteúdo do arquivo como **validade**
  (`[ "$fim" -gt "$agora" ]`), e o valor era `1792560153` = 21/10/2026 02h22 — vencido há 15 dias.
  O keep-alive esteve protegido todo esse tempo: o log do religador mostra religamento em 21/10
  02h24 (2 min após a pausa vencer), 23/10 duas vezes e 04/11. Arquivo morto removido. A lição é a
  mesma das outras duas leituras erradas de hoje: não concluir estado pelo NOME de um arquivo, e sim
  pela função que o consome.
- 2026-11-05 (fase A do relogin automático) — **Ferramenta de teste reconstruída, com o `/json/list`
  substituído pela conexão consentida.** Felipe revisou em 05/11 a política de 20/10 que proibia
  terceirizar desafio de autenticação do gov.br, autorizando TESTE à mão. O que mudou desde 20/10 e
  justifica a revisão: mediu-se que o teto é FIXO e conta do login (4 medições), logo não existe
  truque de atividade que evite o relogin — o custo da política é um login humano por dia, de
  madrugada. A revisão está escrita no docblock de `govbr-relogar.mjs` para que a próxima sessão não
  apague a ferramenta achando que corrige um desvio.
  **O caminho automático segue fechado:** `govbr-relogar.mjs` continua devolvendo
  `AGUARDANDO_INTERVENCAO_HUMANA`, é ele que o `govbr-manter.mjs` conhece, nenhum import liga os dois,
  e o lançador segue exportando `TWOCAPTCHA_KEY=` em branco. A ferramenta nova é
  `govbr-relogar-certificado.mjs`, exige `--autorizado` para gastar e tem `vistoriar()` que confere
  tudo sem tocar rede.
  🔴 **O porte foi obrigatório, não cosmético.** A versão de 05/10 achava o iframe do desafio por
  `GET 127.0.0.1:PORTA/json/list`, API que só existe com `--remote-debugging-port` — e o Chrome que o
  gov.br aceita logar não tem a flag. Agora a listagem vem de `alvos()` e a sessão do iframe de
  `sessaoDeIframe()`, ambas pela conexão consentida já aberta, porque cada conexão nova custa um
  clique humano. `sessaoDeIframe()` **recusa alvo `type: 'page'`** com `ALVO_NAO_IFRAME` antes de
  qualquer `attach`: é a trava estrutural contra repetir o incidente de 09/10/2026, que foi `attach`
  em aba humana — e um iframe de desafio não é aba de ninguém. Somados `clicarPonto()` (clique por
  coordenada, sem a guarda de `clicar(seletor)`, porque ladrilho em iframe OOPIF é outro documento e
  `elementFromPoint` da página não o alcança; a contenção é a aba ser a nossa) e `foto(clip)`.
  **Condições conferidas, todas de pé:** certificado e-CNPJ `F D D SERVICOS LTDA:63112970000107` no
  NSS DB `/home/rpa/.pki/nssdb`, válido até 24/08/2027, emissor `Autoridade Certificadora SERPRORFBv5`;
  política `AutoSelectCertificateForUrls` cobrindo `sso.acesso.gov.br`; `ENV HOME=/home/rpa` no
  Dockerfile, que é o que faz o Chrome achar aquele NSS DB; `:90` sem a flag e com
  `DevToolsActivePort` presente.
  **Alvos:** `jucees` e `jucese` (os medidos em 05/10) mais **`mte`**, incluído porque é o único dos
  três com fonte consumidora em produção (`mte_certidao_debitos`, sem fallback) e foi ele que exigiu
  login humano em 05/11. Custo esperado, da medição de 05/10: 2 a 4 rodadas a ~R$ 0,02 =
  **R$ 0,04 a R$ 0,08 por relogin**, bem abaixo do teto de ~R$ 0,24/ato autorizado em 31/10.
  **Fase B (pendente):** rodar à mão quando o teto cair, que é de graça — não se testa relogin em
  sessão viva. Suíte do RPA: 528 testes, 515 passam, 12 falham, todas pré-existentes
  (`puppeteer-core` ×11 e `ws` ×1, ausentes no host e presentes no contêiner).
- 2026-11-05 (limite achado na fase A) — 🔴 **Relogin em processo SEPARADO troca um login humano por
  um CLIQUE humano, e por isso não é autonomia.** Consentimento CDP é por CONEXÃO e não persiste
  nada; o cache da conexão consentida vive na MEMÓRIA do processo que a abriu. Logo
  `govbr-relogar-certificado.mjs`, rodando fora do keep-alive, abre conexão própria e faz nascer um
  diálogo "Permitir" — que ninguém clica às 3h da manhã, que é exatamente quando o teto cai. Prova
  involuntária no mesmo dia: reiniciar o keep-alive no mesmo Chrome, mesmo perfil e mesma máquina
  fez o diálogo aparecer de novo.
  **Consequência para o desenho:** a ferramenta serve como PROVA DE MECANISMO (o Login Único aceita
  o certificado com o desafio resolvido na aba), e para isso basta um clique. Mas autonomia de
  verdade exige o relogin rodando DENTRO da lease que o keep-alive já mantém — isto é, o
  `govbr-manter.mjs` chamando o relogin pelo `comLease` da conexão viva, em vez de um processo à
  parte. Enquanto não for assim, o ganho é trocar "CPF + captcha + senha no VNC" por "um clique em
  Permitir no VNC", o que é menor, mas não zero.
  Instalada em `/estado/infra-sessoes/ferramentas/` (ao lado do `cdp-browser-ws.mjs`, para o import
  relativo resolver) e os dois gates conferidos em produção sem gastar: sem `TWOCAPTCHA_KEY` recusa
  antes de tudo; com a chave e sem `--autorizado` devolve `SEM_AUTORIZACAO_DE_GASTO` com custo 0 e
  sem abrir conexão.
- 2026-11-05 20:01 (CCC caiu, e NÃO foi teto) — 🔴 **O CCC não se recupera sozinho de uma queda de
  conexão CDP: a pausa humana é LATCH de projeto, não defeito.** Sequência medida em
  `medicoes.jsonl` do `rpa-ccc-atendente-central`: `VIVO` das 20:05:25Z às 23:01:35Z (**2h56**),
  então `CDP_TIMEOUT` e, 0,3 s depois, `PAUSA_OPERACIONAL`. O arquivo
  `/estado/infra-sessoes/estado/ccc-humano/intervencao-humana.json` tem `inicio` 23:01:35.244Z —
  o mesmo instante. Quem o grava é `sessoes.mjs:62-72`: quando a conexão em cache morre
  (`!browser?.isConnected()`), ele reconecta; se o `conectar()` falhar e a instância for Chrome
  externo adotado, chama `pausar-humano` antes de propagar o erro. O comentário no próprio código
  diz o porquê — *"Falha de consentimento não autoriza novas janelas a cada rodada"*: sem o latch,
  o produtor abriria um diálogo "Permitir" a cada 2 min para sempre.
  **O que isso significa na prática:** com ninguém no VNC, a janela de consentimento de 180 s vence,
  a pausa trava o `adquirir` ANTES de conectar e o CCC fica fora até alguém rodar
  `docker exec -u www-data rpa-ccc-atendente-central node /estado/infra-sessoes/infra/cli.mjs
  /estado/infra-sessoes/catalogo.json ccc-humano retomar-humano` (catálogo, instância, ação — a CLI
  recusa sem o catálogo; ela se reexecuta sob `flock` sozinha) e clicar Permitir UMA vez. `leases.json` está `{}`, então o
  `retomarHumano()` não vai recusar com `TAREFAS_EM_ANDAMENTO`.
  🔴 **Não é teto e provavelmente não é logout:** o que se perdeu foi o acesso do robô, não a
  sessão. O Chrome do `rpa-humano-ccc` é o mesmo processo desde 04/11 00:55 (43 h de `etimes`,
  `DevToolsActivePort` daquele horário, nada no `chrome-ccc.log` depois de 04:22), e o
  `teto => null` do catálogo segue valendo. Mas **conferir o login exige conexão CDP, que exige o
  clique** — então isto fica como hipótese declarada, não como medição.
  **Gatilho não provado.** O host está sob pressão de memória crônica (swap 4095/4095 MB em uso,
  35 processos `google-chrome`, load 4,67 com o teto de 40% de CPU da VPS), o que é candidato
  plausível para o WebSocket cair. Contra a hipótese: os únicos OOM-kills do dia são de 01:26-01:27
  e num cgroup de contêiner, não às 23:01. Então a causa do drop continua aberta.
  **Sequência de recuperação (um clique, na ordem):** `retomar-humano` primeiro, VNC `:94` depois —
  invertido, a pausa engole a tentativa e o diálogo não nasce. Enquanto o operador não estiver na
  frente do VNC, deixar a pausa em paz: limpá-la antes só queima uma janela de 180 s e o latch
  volta a cair na rodada seguinte.
- 2026-11-05 21:30 (medido, fecha a pergunta "dá pra configurar o Chrome e não precisar do clique?")
  — 🔴 **Não dá. O único interruptor que dispensa o consentimento é a porta de automação, que é
  exatamente a que o gov.br recusa.** Experimento em perfil descartável, display `:98` do `rpa-1`,
  Chrome 153.0.8010.36, nenhuma sessão logada tocada (`/tmp/teste-consentimento.sh`). Sinal binário
  do próprio `conectarPorPerfil`: `ws.onopen` dentro da janela = não pediu clique; estouro =
  `CDP_CONSENTIMENTO`.

  | Variante | `DevToolsActivePort` | Conexão |
  |---|---|---|
  | A · só `user-enabled`, sem feature | 43473 | ❌ `CDP_CONSENTIMENTO` em 8193 ms |
  | B · `--enable-features=DevToolsAcceptDebuggingConnections` | 44169 | ❌ `CDP_CONSENTIMENTO` em 8170 ms |
  | C · `--enable-features=CloneDevToolsConnectionOnlyIfRequested` | 42621 | ❌ `CDP_CONSENTIMENTO` em 8193 ms |
  | D · controle, `--remote-debugging-port=0` | 45305 | ✅ **conectou em 210 ms**, sem diálogo |

  As duas features foram achadas varrendo o binário (`kDevToolsAcceptDebuggingConnections`,
  `kCloneDevToolsConnectionOnlyIfRequested`); o prefixo `k` já dizia que são feature de compilação,
  não policy. `RemoteDebuggingAllowed` existe como policy mas só PROÍBE, e `DevToolsAvailability`
  não existe nesta versão. D fecha o assunto por construção: a porta mata o clique e o §1 deste
  handoff mediu que ela mata o login (`ERL0000900`/`ERL0039300`).

  ✅ **De quebra, o §4 está resolvido.** O que faz o perfil do CCC escutar CDP **sem**
  `--remote-debugging-port` é uma preferência que o clique humano grava no `Local State`:
  `devtools.remote_debugging.user-enabled: true`. Está `true` nos três perfis já consentidos (CCC,
  `govbr-recuperacao`, `tjto-humano`) e, no experimento, só esse arquivo fez o `DevToolsActivePort`
  nascer nas variantes A/B/C. Ela é o interruptor mestre "este perfil aceita depuração" — a
  aprovação POR CONEXÃO continua em memória, e é por isso que o diálogo volta a cada reconexão.
  Corrige a medição de 04/11 ("não persiste nada"): persiste isto, uma vez, no primeiro clique.

  **Onde está o ganho real, então:** não em configuração, e sim em não deixar a conexão cair —
  ela durou 43 h e depois 2h56. E a reconexão de dentro da lease que o keep-alive já mantém, que
  esta frente já apontou como o único caminho de autonomia.
- 2026-11-05 21:15 (um clique, não dois) — **o `ccc-atendente` não precisa de consentimento
  próprio para voltar.** Ele DERIVA o campo `sessao` do arquivo de monitor do keep-alive
  (`ccc-atendente.mjs:107-115`, `sessaoDoMonitor`): `AGUARDANDO_INTERVENCAO_HUMANA`, `INDEFINIDO` e
  `SEM_CHROME` viram `SEM_CONEXAO`, e `VIVO` vira `VIVA`. Medido na recuperação de hoje: ccc VIVO
  00:13:43Z, atendente VIVA 00:14:03Z — 20 s depois, sem reiniciar nada, e `ccc_ie` voltou a
  `operacional`. Então o custo de uma queda de CDP no CCC é UM clique, não um por processo.
- 2026-11-05 (dívida pequena, achada no mesmo experimento) — `manter.mjs:189` só traduz
  `CDP_TIMEOUT` e `CDP_NAVEGACAO`; `CDP_CONSENTIMENTO` cai em `FALHA_TECNICA`. O comentário do
  `conectarPorPerfil` diz que esse código existe justamente para "dizer «falta um clique» em vez de
  «falha técnica»", e o consumidor o joga fora — foi por isso que a queda de hoje apareceu como
  `FALHA_TECNICA` no `medicoes.jsonl`. Consertar é incluir o código na lista; exige relançar o
  keep-alive, então fica para uma janela em que as sessões já estejam caídas.
- 2026-11-06 00:33 (MTE caiu, e a forma da falha é OUTRA) — 🔴 **O `mte-atendente` não tem o latch
  que o CCC tem, então uma falha de consentimento vira um diálogo "Permitir" por MINUTO,
  indefinidamente.** Medido: sondas `200 FORMULARIO_CONFIRMADO` de 5 em 5 min até 03:27:57Z; `502`
  às 03:32:57Z (origem, não sessão); daí `FALHA_CDP` às 03:33:57Z e a cada ~60 s desde então, todas
  com `duracao_ms` ≈ **20 000** — o teto de consentimento desse atendente, isto é, o diálogo nasce
  e ninguém clica. Às 04:01 já eram ~29 rodadas.
  **Causa da forma:** `atendente.mjs:309-315` chama `conexao.falha()` no `catch` e zera a página, e
  a rodada seguinte reconecta — conexão nova, consentimento novo. O CCC não faz isso porque passa
  pelo gestor de leases, e `sessoes.mjs` grava a pausa humana justamente para que "falha de
  consentimento não autorize novas janelas a cada rodada". O MTE não passa pelo gestor (usa
  `--browser-ws-perfil` direto), então não tem pausa para destravar — e também não tem freio.
  **Consequência prática, nos dois sentidos:** a favor, basta o operador aparecer no VNC `:93` que
  em até 60 s há um diálogo para clicar, sem a ordem especial que o CCC exige. Contra, enquanto
  ninguém aparece ele empilha diálogos numa máquina que esta noite estava com swap em 4095/4095 MB
  e 42 Chromes — desperdício exatamente onde dói.
  **O Chrome está vivo** (PID 698780, 9,6 dias, perfil `/tmp/govbr-diagnostico-20261019/perfil`),
  sem `--remote-debugging-port`, escutando na 9222 só por `devtools.remote_debugging.user-enabled`.
  **A venda se protegeu sozinha:** o vigia classificou `mte` como `SEM_CHROME`, que está em
  `JuntasSessaoVigia::QUEDA`, e a `PortaDeVendaSessoes` pôs `mte_certidao_debitos` em `fora`.
  **Padrão da noite:** duas quedas de CDP (CCC 23:01Z, MTE 03:33Z) nas duas únicas sessões cujo
  acesso depende de conexão consentida, as duas num host com swap esgotado e load subindo de 4,67
  para 6,53 enquanto o número de Chromes ia de 35 a 42. Correlação medida, causa não provada —
  nenhum OOM-kill nos horários.
  **Pendência de desenho que isto expõe:** ou o MTE ganha o mesmo freio do CCC (uma pausa que
  segura a reconexão até o humano chegar), ou o CCC perde o seu (e volta a oferecer diálogo
  periódico). Hoje a frota tem as duas políticas ao mesmo tempo, por acidente de histórico, não por
  decisão.
- 2026-11-06 01:25 (a lição que fecha a noite) — 🔴 **Num teto DESLIZANTE, perder a conexão CDP não
  cega o robô: mata a sessão. O MTE tem pavio de ~1 h.** Quem renova o teto deslizante é a própria
  conexão — o `mte-atendente` sonda e renova. Cronologia medida: última sonda OK (e última
  renovação) **03:27:57Z**; `FALHA_CDP` a cada ~60 s desde 03:33:57Z; clique humano em 04:25; a
  sonda voltou a responder em **56 ms** em vez de 20 000 (prova de que o clique era o que faltava) e
  trouxe `opaqueredirect` em `/Certidao/Emitir` — redirecionamento para login, isto é **sessão
  expirada**, 57 min após a última renovação, contra o `teto => 'sessão deslizante de ~1 h'` do
  catálogo.
  **Consequência operacional, e é nova:** o custo de uma queda de CDP depende do TIPO de teto.
  No CCC (`teto => null`) o clique recupera tudo a qualquer hora — foi o que aconteceu às 00:13.
  No MTE o clique só salva **dentro da primeira hora**; depois dela o preço vira login humano
  completo. Então `FALHA_CDP` no MTE é urgência, não aviso morno, e o vigia passou a dizer isso.
  **Classificação que engana no código:** `lerSondaMteNoBrowser` (`atendente.mjs:91`) devolve
  `SEM_CONEXAO` para `opaqueredirect` e só chama `EXPIRADA` no `HTTP_401`. Mas redirect manual em
  página protegida É a assinatura de sessão expirada — o rótulo diz "sem conexão" quando a conexão
  acabara de voltar. Quem for mexer: o sinal certo está no `http: 0` + `REDIRECIONAMENTO`, não no
  campo `sessao`.
  **O que o operador viu, e por que confundiu:** a aba estava na tela de crash do Chrome ("Ah, não!
  … código de erro 9"), que é renderer morto — plausivelmente levado pela falta de memória do host
  (houve OOM-kill de chrome em cgroup de contêiner às 01:26-01:27 do dia 05). Crash de renderer não
  apaga cookie, que vive no serviço de rede; a sessão não morreu por causa do crash, morreu por
  falta de renovação. E o diálogo de consentimento não aparecia porque estes displays **não têm
  gerenciador de janelas** (só Xvfb, nenhum WM nos `:90`–`:99`), então não há Alt+Tab nem
  empilhamento gerenciado — o pedido só ficou clicável quando a aba foi recarregada.
- 2026-11-06 01:35 (o teto de 1 h do MTE, medido de verdade) — ✅ **O 1 h que a página anuncia é
  real, é deslizante, e JÁ está contornado — o que não existe é folga.** 91 amostras com
  `prazoBruto` (05/11 20:02Z a 06/11 04:27Z) convertidas de ticks .NET (ms desde 0001-01-01):

  | ts (Z) | prazo (Z) | restam | avançou |
  |---|---|---|---|
  | 03:02:56 | 03:32:54 | 30,0 min | não |
  | 03:07:56 | 04:02:56 | 55,0 min | **SIM +30 min** |
  | 03:12:56 | 04:02:56 | 50,0 min | não |
  | … | … | … | não |
  | 03:27:57 | 04:02:56 | 35,0 min | não |

  **Padrão:** janela de ~60 min, e o servidor só estende quando restam ~30 — então o prazo pula
  +30 min de uma vez. 15 avanços em 90 intervalos (um a cada ~30 min, com sonda de 5 em 5 min).
  Restante medido: mín 29,5 · mediana 45,0 · máx 59,6 min. É `SlidingExpiration` com renovação
  pela metade da janela, não um teto fixo: a sessão viveu **7h25 seguidas** (20:02Z→03:27Z) com 64
  renovações e viveria indefinidamente.

  🔴 **Correção do que eu disse às 01:25: o pavio não é de 1 h, é de 30 a 60 min.** Como o prazo
  fica entre 30 e 60 min à frente, parar de renovar mata a sessão em 30 min no pior caso. A queda
  de hoje pegou 35 min de folga e levou 57 — morreu no meio.

  ✅ **Modelo testado ao vivo às 05:02:07Z e afinado — o pavio é PIOR do que eu disse: 24 a 55 min.**
  Previ que renovaria perto dos 30 min restantes; não renovou aos 28,98 (sonda de 04:57:07) e
  renovou aos 23,98 (sonda de 05:02:07), com o prazo indo de 05:26:06Z para 05:57:07Z —
  exatamente `ts + 55 min`, e `renovacoes_observadas` de 64 para 65. Confere com as duas renovações
  de madrugada: 02:37:54 e 03:07:56 também renovaram com 24,97 min restantes, nunca com 29,97.
  **Regra:** janela de 55 min, renovada quando restam menos de ~25. Logo o piso real de folga é
  ~24 min, não os 29,5 que a amostragem sugeriu — se o renovador morre no pior instante, há 24 min
  para o clique; no melhor, 55.

  **Contornar trocando de página: não.** O que renova é qualquer requisição autenticada ao app, que
  a sonda já faz; o prazo é configuração de sessão do servidor, não da página. Sondar mais vezes
  também não ajuda, porque a extensão só ocorre depois da metade da janela.

  **O que de fato tiraria o pavio** (nenhum feito, os dois mexem no caminho automático e precisam de
  OK do Felipe): (a) **renovador dentro da própria página** — injetar uma vez, por CDP, um
  `setInterval` que refaz o GET autenticado a cada ~20 min; passa a renovar sem conexão nenhuma, e
  só morre se a ABA morrer (foi o caso de hoje, crash de renderer); (b) **renovador fora do Chrome**
  com o cookie de sessão lido do perfil — remove a dependência do Chrome inteiro, mas põe um cookie
  de sessão em processo/arquivo nosso, o que contraria a postura de nunca materializar token; só com
  decisão explícita. E, antes das duas, a causa real das quedas desta noite: memória do host.
- 2026-11-06 02:45 (terceira medição do teto da JUCEMG, ao vivo) — **10h02m58s**, de
  `vivoDesde` 05/11 19:42:12.571Z a `falhaDesde` 06/11 05:45:11.036Z. Com as anteriores: 9h52 e
  10h03. **Duas das três caem no mesmo minuto**, então a previsão boa é **10h03 contados do
  login**, não uma faixa larga — e a de 9h52 é que está fora da curva, não esta. O `pdpjprocessos`
  e o `pdpjseeu` seguiram VIVOS no mesmo Chrome e com o mesmo login, confirmando de novo que o
  teto é do PORTAL e não do IdP (PDPJ ~11h30). Ninguém consome JUCEMG nem PDPJ hoje — o conector
  comercial está pendente desde 15/10 — então esta queda não tira nada da venda.
- 2026-11-06 02:59 (segunda queda do MTE na mesma noite, salva com folga) — **F5 é o PRIMEIRO
  passo, não o último.** Última sonda OK 05:52:09Z (35 min de folga), `FALHA_CDP` às 05:57:29Z,
  expiração marcada para 06:27:08Z. O operador deu F5 na aba e clicou: `VIVA` às 05:59:10Z, com
  **~28 min de pavio ainda por gastar**. Confirma pela segunda vez na noite (01:25 e 02:59) que,
  com a aba na tela de crash do Chrome, o diálogo de consentimento **não nasce** — e que recarregar
  é o que o faz aparecer. Como estes displays não têm gerenciador de janelas, não há Alt+Tab para
  procurar um diálogo que não existe; foram minutos perdidos nas duas vezes antes de alguém
  recarregar. O passo `sem_chrome` do catálogo passou a dizer isso na primeira linha.
  **Detalhe que afina o modelo:** a reconexão deu `prazo = ts + 59,9 min`, janela CHEIA, enquanto a
  renovação no meio da janela dá `ts + 55`. Então reconectar vale um pouco mais do que renovar.
- 2026-11-06 03:10 (CAUSA RAIZ das três quedas da noite, medida) — 🔴 **O cgroup do
  `oficialdata-rpa-1` estava matando renderers do Chrome por OOM. Não era memória do host.**
  `dmesg` mostra `oom-kill:constraint=CONSTRAINT_MEMCG` no cgroup
  `docker-b1d4a78f…` (= `oficialdata-rpa-1`) às **03:07:55** e **03:08:43**, matando `chrome`
  com `oom_score_adj=300` — o valor que o Chrome dá a RENDERER. Minutos depois, `FALHA_CDP` no MTE
  às 06:09:30Z. No momento da medição o contêiner estava em **2,78 GiB de 3 GiB (92,78%)**,
  enquanto o host tinha ~4,2 GiB livres. Renderer morto = aba na tela "Ah, não!" = diálogo de
  consentimento que não nasce = F5 + clique humano. Fecha a cadeia das três quedas (CCC 23:01Z,
  MTE 03:33Z e MTE 06:09Z).
  **Por que o teto foi alcançado:** o comentário do compose falava em "três perfis preservados
  (:90, :92 e :93)", mas hoje o contêiner hospeda **sete** perfis de Chrome: govbr-recuperacao
  397 MB, tjsp-eproc 390 MB, tjto-humano 368 MB, pje-tjes 259 MB, govbr-diagnostico/MTE 215 MB,
  sefaz-humano 213 MB e sefaz-sp-isolado 210 MB.
  **Ação, autorizada pelo Felipe:** `docker update --memory 4.5g --memory-swap 4.5g
  oficialdata-rpa-1`, ao vivo e **sem recreate** — o contêiner segue `Up 13 days` e nenhum login
  gov.br foi perdido. Uso caiu de 92,78% para **62,32%**. `mem_limit: 4.5g` + `memswap_limit: 4.5g`
  registrados no compose para que um recreate futuro não volte aos 3g. `--memory-swap` igual a
  `--memory` deixa o contêiner sem swap de propósito: o swap do host está 100% cheio, então a
  franquia anterior de 1 GiB só comprava thrash.
  **Pendência que NÃO é minha para resolver:** três daqueles sete Chromes (`pje-tjes`,
  `sefaz-humano`, `sefaz-sp-isolado`, 682 MB juntos) têm contêiner próprio com folga —
  `rpa-tjes-1` 304 MB/1 GiB, `rpa-se-autonomia-1` 245 MB/1,25 GiB, `rpa-sp-autonomia-1`
  329 MB/1 GiB. Movê-los levaria o `rpa-1` a ~44% do novo teto, mas matar esses Chromes derruba o
  login das sessões que os abriram — combinar antes, nunca por iniciativa de agente.
  ✅ **Cruzamento que confirma o diagnóstico do gerenciador de janelas:** a frente do TJES
  registrou no compose, no mesmo dia, uma imagem com "`x11vnc + WM` (sem ele o diálogo Java abre em
  branco)". Dois diálogos diferentes, o Java do PJe Office e o de consentimento CDP, quebrando pelo
  mesmo motivo — displays Xvfb sem WM. **Candidato a correção de verdade do clique do MTE: pôr um WM
  nos displays do `rpa-1`**, em vez de depender de F5 para o diálogo aparecer.
- 2026-11-06 04:00 (o pavio queimou, e isto é o custo medido de não clicar) — a terceira queda do
  MTE começou às 06:09:30Z e o prazo da sessão era **06:59:07Z**. Nenhum clique chegou; às 07:01:39Z
  a sonda seguia em `FALHA_CDP`. Pelo modelo medido a sessão expirou no prazo — não é observação
  direta, porque sem CDP a sonda não alcança a página para ouvir o redirecionamento. **Custo da
  diferença:** com clique dentro da janela, R$ 0 e 10 segundos (foi o que aconteceu às 05:59, com 28
  min de folga); sem clique, a recuperação volta a exigir captcha + senha no VNC.
  **Nada foi vendido quebrado:** `mte_certidao_debitos` e `ccc_ie` estão os dois em `fora`, cada um
  derrubado pela `PortaDeVendaSessoes` sem intervenção.
  **A causa segue ativa e não é minha para consertar:** 13 OOM-kills na noite, o `rpa-tjes-1` em
  92,43% de 1 GiB matando renderer a cada poucos minutos. Tentei `docker update --memory 2g` nele e
  o classificador barrou — contêiner de outra sessão, e com razão. Enquanto aquele teto não subir,
  cada noite custa cliques.
- 2026-11-06 04:41 (terceira medição do PDPJ, e os dois sinais caem juntos mesmo) —
  **`pdpjprocessos` 11h58m42s e `pdpjseeu` 11h59m00s**, de `vivoDesde` 05/11 19:42Z às falhas de
  06/11 07:40:58.786Z e 07:41:21.007Z. Com as anteriores (11h54 e 11h26), **duas das três passam de
  11h54**, então a previsão boa é **~11h55**, não os ~11h30 que o catálogo dizia; a de 11h26 é o
  ponto fora da curva. Atualizado o `teto` do PDPJ e o comentário.
  ⚠️ **Quase registrei uma contradição que não existia:** o alerta do vigia pegou o instante entre
  as duas quedas e mostrou `pdpjprocessos=CAIU pdpjseeu=VIVO`, o que parecia desmentir o "caem
  juntos". São **23 segundos** de diferença. É o mesmo engano de ler um retrato de meio de ciclo
  como estado final que já custou caro em 05/11 com o `resumoAbas()` — a regra que funcionou foi
  conferir o `falhaDesde` dos dois antes de escrever qualquer conclusão.

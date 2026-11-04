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

A ordem importa — o catálogo vira `externo` ANTES de o Chrome morrer, senão o supervisor (de 2 em 2
min) o relança **com a flag** e desfaz tudo:

```bash
C=oficialdata-rpa-1; P=/estado/chromes/govbr-recuperacao/perfil
# 1) parar o keep-alive pelo PID exato (pgrep -f casa o próprio sh — armadilha 7.7)
#    procurar o cmdline 'node /estado/govbr-manter/manter.mjs --manter' e matar SÓ ele
# 2) catálogo: govbr-recuperacao -> modo externo, cdp consentido, adocao_abas true,
#    reinicio_automatico false (a forma provada do CCC). Com isso `gestor.iniciar()` recusa
#    ("Instância externa: somente observação") e `decidirRecuperacao` devolve
#    INTERVENCAO_OPERACIONAL, nunca INICIAR — contrato.mjs:45. Validar com `cli.mjs ... observar`
# 3) matar o Chrome do :90 pelo PID cujo cmdline COMEÇA em /usr/bin/google-chrome
# 4) gravar a pref, com o Chrome já morto
docker exec -u www-data $C node /estado/.../cdp-consentir-perfil.mjs $P
# 5) relançar SEM a porta, no display :90, mantendo os outros argumentos do gestor
# 6) conferir: DevToolsActivePort escrito, porta em LISTEN, /json/version 404 (esperado)
# 7) só então, com o Felipe no VNC: login gov.br (agora deve passar) e, no primeiro
#    "Permitir", subir o keep-alive — 180 s para o clique, com RPA_INFRA_CONSENTIDO=1
```

Efeito colateral aceito: `reinicio_automatico` sai de cena no `:90`. Não é perda real — o cookie do
gov.br é de sessão (armadilha 7.3), então um restart automático só produziria um Chrome deslogado.

## 5. O que fazer, em ordem

| # | O quê | Precisa do Felipe? |
|---|---|---|
| 1 | ✅ **Descoberto** (§4): é a pref `devtools.remote_debugging.user-enabled`, com ferramenta e ensaio. Falta **aplicar** no `:90` pelo runbook do §4.1 | só para parar o Chrome e para o login |
| 2 | **Portar `tjto-atendente` (156 linhas, 8 chamadas puppeteer) e `sigef-atendente` para `cdp-cru`.** Destrava `:92` → TJTO 1º/2º, SIGEF, eproc TJSP/TJSC | só o login, no fim |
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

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

## 4. 🔴 O achado EM ABERTO que bloqueia o próximo passo

Tentei migrar o `:90` (PDPJ + JUCEMG) para o modo consentido e parei aqui:

> **O perfil do CCC expõe o endpoint WebSocket SEM a flag. O do `govbr-recuperacao` não.**

Relançados os dois com argumentos idênticos, mesmo binário. O do CCC escreve `DevToolsActivePort`
com porta e GUID e aceita WebSocket; o do `:90` não escreve nada e não escuta porta alguma — então
o keep-alive não tem o que ler e **nem chega a pedir consentimento**.

Já descartados, os três conferidos e idênticos nos dois contêineres: **política do Chrome**
(`/etc/opt/chrome/policies/managed/`, só o `AutoSelectCertificateForUrls`), **variáveis de ambiente**
do processo, e o **wrapper** `/usr/bin/google-chrome` (o oficial do Google, sem injeção de flags).

**A diferença está no perfil, e descobri-la é o primeiro passo da próxima sessão.** Hipótese não
testada: o perfil do CCC nasceu de um Chrome lançado com `--remote-debugging-port=9222` e guarda
esse estado em `Local State`/`Preferences`; comparar os dois arquivos entre os perfis é barato.

O `:90` foi **restaurado à configuração anterior** (catálogo revertido e validado pelo validador do
projeto, Chrome relançado com a porta, keep-alive voltou a relatar). Nada ficou em meio-termo.

## 5. O que fazer, em ordem

| # | O quê | Precisa do Felipe? |
|---|---|---|
| 1 | **Descobrir o que no perfil do CCC abre o WebSocket sem flag** (§4). Destrava `:90` → PDPJ ×2 + JUCEMG, sem refatorar nada | não |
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

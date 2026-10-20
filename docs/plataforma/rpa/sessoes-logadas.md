---
status: pendente
atualizado: 2026-10-19
owner: Felipe
tags: [plataforma, rpa, sessoes, login, keep-alive, govbr, admin, monitoramento]
---

# Sessões logadas e keep-alive — mapa único, monitorado

> **Frente nova (19/10/2026), pedido do Felipe:** "precisamos organizar essa parte de logins e
> keep-alive. Quero juntar as partes espalhadas em algo sólido e monitorado, onde eu como admin
> consiga ver tudo." Hoje ninguém consegue responder de uma vez: quais sessões estão vivas, quando
> vencem, quem as mantém, e o que fazer quando o `rpa-1` reinicia.

## Contexto

As fontes que exigem login (gov.br, eproc, juntas, MTE, RI Digital/ONR, Jus Postulandi) foram sendo
ligadas uma a uma, cada uma com seu keep-alive, seu alerta (ou nenhum) e sua receita de relogin.
O conhecimento está espalhado em comandos do scheduler, scripts que entram por STDIN no `rpa-1`,
memórias e fichas de provedor. Exemplo do problema, relatado por outro agente em 19/10: *"O robô do
MTE continua rodando no Chrome logado. Se o rpa-1 reiniciar, ele precisa que alguém clique em
'Permitir' no Chrome pelo VNC e, se a sessão gov.br tiver caído, refaça o login."*

## Regras já medidas (não reabrir sem medição nova)

Fonte: [`playbook-rpa-novo.md`](playbook-rpa-novo.md) §1.1.1–1.1.4.

- **O gov.br cai em ~90 min mesmo com uso.** Serve só para LOGAR; não tentar mantê-lo vivo.
- **O 24/7 vem do keep-alive de cada APLICAÇÃO** (cookie da aplicação visitado antes do prazo).
  Ex.: eproc das certidões vivo desde 22/09 assim.
- **Algumas aplicações têm teto FIXO** que keep-alive não passa: JUCEMG 10 h (Keycloak SSO Session
  Max), Sigfácil/JUCEES 16h41. Ao vencer: relogin.
- **Relogin automático do gov.br no ar desde 05/10** (`docker/rpa/ferramentas/govbr-relogar.mjs`):
  dispositivo confiável + certificado + captcha de imagens resolvido por 2Captcha (~R$ 0,02 por
  grade); freios 1 tentativa/30 min, 12/dia. Depois dele, o `encadear` reabre os outros alvos.
- **Encadear** (`login-humano-vnc.sh encadear --rotulo … --alvos …`, catálogo em
  `govbr-encadear.mjs`): um login gov.br abre N aplicações sem nova senha, enquanto o gov.br vive.
- **Política aprovada na conversa de 19/10:** sessão que é só cookie (o site aceita o cookie fora
  do navegador) → exporta e mantém por HTTP, **fecha a aba**; sessão presa ao navegador
  (certificado, Turnstile/token da página, WAF) → **aba fixa** que robô nenhum fecha; aplicação que
  entra pelo gov.br → na lista do encadeamento, reaberta só se cair; trabalho pontual → abre, usa e
  fecha (3–4 abas por Chrome no máximo). **Um Chrome por CONTA/identidade, cada um com CDP desde o
  início.** Isolamento por nó (ONR, CJF) foi aprovado pelo Felipe — manter.

## Inventário conhecido em 19/10/2026 (VERIFICAR na Fase 1 — é afirmação datada)

### Chromes com login (todos no `oficialdata-rpa-1`)

| Rótulo / perfil | Display | Conta | CDP | Observação |
|---|---|---|---|---|
| `tjsp-eproc-processos` · `/tmp/login-humano-tjsp-eproc-processos/perfil` | :91 (VNC 5902) | gov.br PF, **dispositivo confiável** (02/10) | porta dinâmica em `DevToolsActivePort`, `/json` responde | Base do encadeamento SSO. **Nunca fechar** (memória `project_chrome_login_govbr_confiavel`). Processo de GPU (swiftshader) ~27% de CPU contínuo há ~35 h (medido 19/10 ~20:50) |
| `govbr-diagnostico-20261019` · `/tmp/govbr-diagnostico-20261019/perfil` | :93 | e-CNPJ → **Jus Postulandi** eproc SP/1º grau (19/10), 2FA "não pedir neste dispositivo" | sem `/json` HTTP; `DevToolsActivePort` antigo; o MTE conecta por **websocket consentido** (exige clique em "Permitir" após restart) | Também roda o `mte-atendente`. **Não reiniciar nem recriar o perfil.** Ver `docs/provedores/tjsp/README.md` (topo) e `docs/provedores/mte/README.md` |

Perfis vivem em `/tmp` do container: **recriar/rebuild do `rpa-1` apaga login e confiança**.

### Nós isolados

`rpa-onr` (Chrome próprio do RI Digital/ONR; contas em memória `project_onr_duas_contas`),
`rpa-cjf` (certidões CJF/MPF/TRF3/TRF6, sem login), `rpa-crf` (CRF FGTS, proxy ISP), `rpa-ceat`,
`rpa-sigef`. Confirmar quais guardam sessão.

### Keep-alives e vigias existentes

| Sessão | Quem mantém | Intervalo | Alerta hoje |
|---|---|---|---|
| RI Digital / ONR | `rpa:sessao-manter` (scheduler) | horário (janela 4 h rolante) | verificar |
| eproc TJSP/TJSC certidões (gov.br) | `tjsp-eproc:sessao-manter` + boot do scheduler + `manterSessaoEprocPropria()` dentro do `rpa-1` | 20 min (janela 1 h rolante) | verificar |
| Juntas JUCEES/JUCEMG | `govbr-manter.mjs` no `rpa-1` relata em `POST /api/rpa/juntas/sessao` | 5 min | `rpa:juntas-vigiar` (10 min) avisa o SILÊNCIO, 1× por episódio |
| MTE (certidão de débitos) | `mte-atendente.mjs` no Chrome :93 (`status.json` a cada 30 s) | — | verificar |
| Outros atendentes em Chrome compartilhado | `ccc-atendente.mjs`, `tjto-atendente.mjs`, `eproc-transporte-atendente.mjs`, `sigef-atendente.sh` | — | verificar quais dependem de sessão logada |
| Jus Postulandi (eproc SP 1º, e-CNPJ) | **ninguém** | — | **nenhum** |

Ferramentas: `docker/rpa/ferramentas/{login-humano-vnc.sh, govbr-encadear.mjs, govbr-manter.mjs,
govbr-relogar.mjs, govbr-sonda.mjs, mte-atendente.mjs, cdp-cru.mjs}` — entram por STDIN no `rpa-1`,
sem rebuild. Comandos Laravel: `RpaSessaoManterCommand`, `TjspEprocSessaoManterCommand`,
`RpaSessaoImportarCommand`, `RpaJuntasSessaoController`.

## O que construir (spec)

1. **Catálogo único de sessões** (uma fonte só; a tela, os alertas e o runbook leem dele). Por
   destino: chave, nome, conta/identidade, container, perfil/display do Chrome, **modo**
   (`cookie_http` · `aba_fixa` · `encadeado_govbr` · `atendente`), quem mantém (comando/ferramenta e
   intervalo), teto conhecido (rolante × fixo, valor medido), como reabrir (encadear · relogin
   automático · humano no VNC) e quais fontes comerciais dependem dela.
2. **Batimento padronizado.** Todo keep-alive/atendente relata `{destino, estado (viva · vence_em ·
   caiu · erro), checado_em, vence_em?, detalhe}` num ponto só (generalizar o padrão do
   `POST /api/rpa/juntas/sessao`). **Silêncio além do esperado = morto.**
3. **Painel no admin** (grupo Fontes e provedores do `AdminNav`, só admin): tabela por sessão com
   estado, última checagem, vence em, última queda, ação sugerida; bloco por Chrome/container com
   memória, CPU e se tem CDP. Claro/escuro, desktop/celular (regra do projeto).
4. **Alertas** (WhatsApp administrativo e/ou e-mail, 1× por episódio): antes de vencer teto fixo e ao
   cair, dizendo **exatamente** qual site, qual conta e onde agir (display/VNC, "clicar Permitir").
5. **Relogin orquestrado:** quando o modo permitir, tentar o relogin automático do gov.br e reabrir
   só o que caiu; humano só quando falhar — e o alerta diz isso.
6. **Runbook único "o `rpa-1` reiniciou"** (e "a VPS reiniciou"): ordem de religar, Permitir do MTE,
   relogin, encadear, conferência no painel. Substitui o conhecimento disperso.

## Chrome operável por qualquer sessão, sem humano (pedido do Felipe, 19/10)

Por que hoje não dá no Chrome `:93`: ele foi aberto à mão **sem** `--remote-debugging-port`; a
depuração foi ligada depois por `chrome://inspect/#remote-debugging`, modo em que o Chrome pede
**"Permitir" a cada conexão nova** e `/json/*` responde 404 (`docs/provedores/mte/README.md`). O
`mte-atendente` segura a única conexão aprovada; qualquer outra sessão dispara outro "Permitir". O
Chrome `:91` nasceu com a porta em `127.0.0.1` e é operável sem humano.

- [ ] **Todo Chrome logado nasce com CDP em `127.0.0.1` e porta fixa por rótulo**, com perfil
  próprio (`--user-data-dir`; o bloqueio do Chrome é só para o perfil padrão). Corrigir o `:93`
  num **reinício planejado, mesmo perfil** (confiança do 2FA fica no disco), com o MTE parado e
  alguém disponível caso a sessão do eproc, se for só de memória, peça relogin.
- [ ] **Relogin sem humano onde possível:** política `AutoSelectCertificateForUrls` para o e-CNPJ
  (Certisign / `sso.tjsp.jus.br`) e o dispositivo confiável do 2FA; medir se dispensa clique.
- [ ] **Porteiro por Chrome:** um processo segura a conexão e expõe comandos locais (abrir aba,
  navegar, ler, baixar, fechar) só em abas próprias, com fila, limite de abas e log. Robôs (MTE,
  CCC, TJTO…) e sessões de agente passam por ele em vez de conectar direto.

## Regras duras desta frente

- **Nunca** reiniciar/recriar o `rpa-1` nem fechar os Chromes logados sem OK explícito do Felipe;
  antes de qualquer restart, checar sondas/atendentes em execução.
- Conectar em Chrome compartilhado só com a receita de `docker/rpa/ferramentas/tjto-atendente.mjs`
  (`criarDono`/`targetFilter` pelo pai, `/json/close`, nunca a última aba, `disconnect`), ou CDP cru
  (`cdp-cru.mjs`) onde o puppeteer trava. Nunca anexar a aba alheia.
- Chamada paga (2Captcha, proxy, InfoSimples) **só com OK do Felipe por chamada**.
- Working tree = produção; várias sessões editam ao mesmo tempo: editar por trecho, commitar só os
  próprios caminhos (índice temporário quando o arquivo tem alteração alheia). **Nunca criar
  migration nova** (editar a existente; delta em prod à mão). Rota nova → `route:cache`; job/serviço
  novo no worker → reiniciar workers (CLAUDE.md).
- Não imprimir/gravar cookie, token ou query string de sessão em log, doc ou commit.

## Plano de fases

- [ ] F1 — Inventário VERIFICADO (só leitura): processos/Chromes/perfis por container, CDP de cada
  um, keep-alives agendados e em execução, alertas existentes, fontes que dependem de cada sessão.
  Corrigir este doc onde divergir.
- [ ] F2 — Catálogo + estado persistido (tabela ou cache; registrar em `plataforma/schema.md`).
- [ ] F3 — Batimentos: adaptar keep-alives/atendentes existentes para relatar no ponto único.
- [ ] F4 — Painel admin.
- [ ] F5 — Alertas + relogin orquestrado.
- [ ] F6 — Runbook de restart e ensaio planejado (só com OK e janela combinada).

## Decisões em aberto (perguntar ao Felipe)

- Canal e destinatário dos alertas (WhatsApp administrativo 67 99984-4366? e-mail?).
- Jus Postulandi entra no catálogo como sessão de produção ou segue experimental?
- Quando fazer o restart planejado que liga CDP no Chrome :93 e `--disable-gpu` no :91.

## Log

- 2026-10-19 — Frente aberta a partir da conversa do radar de distribuição; spec e inventário
  inicial (não verificado). Próximo: F1.

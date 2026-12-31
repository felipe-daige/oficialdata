---
status: em-andamento
atualizado: 2026-12-28
owner: Felipe
tags: [plataforma, rpa, sessoes, login, keep-alive, govbr, admin, monitoramento]
---

# Sessões logadas e keep-alive — mapa único, monitorado

## PDPJ: atendente da busca processual no vigia — 18/11/2026

`pdpj_atendente` entrou no `JuntasSessaoVigia` (modo `sessao`, batimento até 300 s) e na ficha `pdpj` do
`CatalogoSessoes`. O atendente grava `sessao` = `VIVA` | `EXPIRADA` (portal mandou ao SSO) | `SEM_CONEXAO`
(Chrome não atende) e, no erro, grava `ok:false` em vez de apagar o arquivo — o painel e o aviso
`JuntaSessaoCaiuAdmin` acusam a queda. Importa porque a busca nacional depende desta sessão para 6 cards, 28
reservas e 56 variantes por grau; a última queda do `pdpjprocessos` (17/11) durou 8h27.

## Recuperação em execução — 20/10/2026, 12:09 BRT

Esta leitura substitui o inventário histórico abaixo onde houver divergência.

- `CONCLUIDA_E_VALIDADA`: religador instalado com `OnBootSec=90s`, cooldown progressivo
  (10–60min), circuito de6h após6 tentativas, inspeção de identidade/fila antes de SIGTERM,
  sem SIGKILL/Chrome/container. Só relança após saída confirmada; fila/`.atendendo`,
  sessões TRF6 em uso e processo duplicado impedem intervenção. Processo que não encerra
  permanece pendente. SIGEF com heartbeat independente ainda pode travar uma operação sem
  vencer o batimento: não afirmar recuperação universal.
- Ensaio não destrutivo:5 testes Node do recuperador, incluindo processo descartável real,
  16 verificações shell,8 testes MTE,16 do mantenedor e2 de bloqueio/isolamento.
  O ensaio de subprocesso falhou no sandbox por timeout e passou no host (5/5).
  `RELIGADOR_SIMULADO=1 bash scripts/rpa/rpa-religador.sh` agora não grava inventário/estado.
  Não houve reboot nem restart de container para testar.
- `CONCLUIDA_E_VALIDADA` para a supervisão, **não para as sessões**: mantenedor JUCEES,
  JUCESE, JUCEMG, CCC e dois PDPJ retomado, seis relatos aceitos às15:09UTC com
  `SEM_CHROME`. Perfil `/tmp/login-humano-govbr/perfil` preservado, Chrome fechado.
  Supervisor reapresenta o lançador idempotente; não mata mantenedor travado.
  Arquivo DevTools antigo só é usado se há processo principal do mesmo perfil.
- MTE `AGUARDANDO_INTERVENCAO_HUMANA`: versão corrigida efetivamente implantada às14:56UTC,
  fila vazia, Chrome preservado. `SEM_CONEXAO` e vigia `sem_chrome` observados.
  Consentimento **Permitir** concluído pelo operador às17:47UTC: estado mudou para
  `EXPIRADA`. Após login e nova correção do conector, VIVA confirmado às21:52:48UTC,
  atendidos0. Vigia reconhece ambos os sinais VIVO; venda ainda fora/auto por motivo
  antigo de sessão, aguardando reconciliação periódica. VNC temporário encerrado.
  VNC privado172.18.0.6:5902, senha existente, sem publicação de porta externa,
  autorizado pelo operador depois de bloqueio inicial da revisão automática.
  Posteriormente o operador autorizou acesso direto restrito ao seu IP; regras temporárias
  com encerramento automático em30min. A senha falhava por root600 com processo UID33;
  propriedade corrigida e autenticação RFB aceita. Encerrar só VNC após intervenção.
- TRF6 2º: abertura real via `NavegadorTransporte::requisitar` retornou HTTP200,
  `frmProcessoLista` e `txtNumProcesso`; sessão temporária fechada. Sem consulta por alvo,
  solver ou emissão. SIGEF continua comercialmente operacional por batimento, **sem
  nova prova funcional de consulta**. TJTO continua dois graus false, CCC fora.
- `CONCLUIDA_E_VALIDADA`: reexecução da suíte PHP RPA391/391,1277 asserções,
  banco `oficialdata_test_rpa`, token fictício. As44 falhas históricas já estavam corrigidas
  antes desta retomada; relatório em `/tmp/rpa-recuperacao-testes-20261020.log`.
- Relogin por2Captcha **já existia**, contradizendo relatório anterior. Política desta missão:
  solver de autenticação gov.br desativado nos pontos de entrada, implantação conferida;
  retorna `AGUARDANDO_INTERVENCAO_HUMANA`, custo0, sem conexão/rede. Autorização histórica
  não autoriza novas chamadas. Não foi implementado novo mecanismo de contorno.
- ERL0039300: pesquisa oficial não encontrou significado específico publicado. NTP
  sincronizado; sucesso humano histórico no perfil93 impede atribuir categoricamente aoIP.
  Não foi repetida autenticação nem apagado cookie. Causa continua não isolada.

Rollback do religador: cópias anteriores em `/var/lib/rpa-religador/backup-20261020/`;
restaurar script/timer e `systemctl daemon-reload`, restart **apenas do timer**.
Backup MTE em `/estado/mte-atendente/recuperacao-20261020/atendente-anterior.mjs`;
rollback do processo também exige consentimentoCDP, não reiniciar Chrome.

Log20/10/2026 — Recuperação de supervisão implantada e ensaiada; MTE ativado aguardando
Permitir, seis alvos voltaram a relatar SEM_CHROME, TRF6 formulário confirmado. Missão aberta.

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

## Inventário VERIFICADO — 19/10/2026 ~21:30 SP (F1)

Medido só por leitura: `ps`, `/proc`, `DevToolsActivePort`, `status.json`, cache do vigia,
`rpa:juntas-vigiar --sem-aviso` e `integracao_statuses`. Nenhuma conexão CDP no Chrome `:93`.

**Contexto da medição:** o **host** reiniciou em 17/10 às 10:01 (todos os containers subiram juntos).
Os processos soltos do `rpa-1` (keep-alive das juntas e atendentes, que entram por `docker exec -d`)
pararam entre 09:29 e 09:33 e **ninguém os religou**. O Chrome do eproc foi relançado à mão em 18/10
10:09, já no display `:92`.

### Chromes com login (todos no `oficialdata-rpa-1`)

| Display | Perfil | CDP | No ar desde | Conta e uso |
|---|---|---|---|---|
| **`:92`** (não mais `:91`; o socket `X91` é órfão) | `/tmp/login-humano-tjsp-eproc-processos/perfil` | `127.0.0.1`, porta dinâmica em `DevToolsActivePort`; `/json` responde | 18/10 10:09 | gov.br PF com dispositivo confiável. Atendentes TJTO e SIGEF dependem dele. Abas medidas: eproc 1º grau TJSP, login do gov.br (gov.br caído), Certisign, em branco. Processo de GPU 67% de CPU no instante (29% de média) |
| `:93` | `/tmp/govbr-diagnostico-20261019/perfil` | só websocket consentido na 9222 (`127.0.0.1`); `/json` = 404 | 19/10 10:34 | e-CNPJ: MTE (`mte-atendente`, a única conexão aprovada) + Jus Postulandi (sessão do radar). GPU 35% |
| `:90` (rótulo `govbr`) | `/tmp/login-humano-govbr/perfil` | — | **fechado em 19/10** | Perfil continua no disco. O keep-alive das juntas e o atendente do CCC ficaram sem Chrome |

`rpa-1`: 1,44 de 2 GB de RAM e 158% de CPU no instante. Perfis vivem em `/tmp`: **restart preserva,
recreate/rebuild apaga** login e confiança do 2FA. O volume `/estado` sobrevive aos dois.

### Nós isolados

`rpa-onr` guarda o jar da conta `pj-a1` (`/estado/onr`, volume próprio). `rpa-cjf`, `rpa-crf` e
`rpa-ceat` abrem contexto por operação, sem login humano. `rpa-sigef` serve só o `servidor.mjs`: o
**atendente do SIGEF roda no `rpa-1`**, no Chrome `:92`.

### Sessões, quem mantém e o que vende

| Sessão | Onde vive / modo | Quem mantém | Sinal no vigia (19/10 21:30) | Reabrir | Fontes à venda |
|---|---|---|---|---|---|
| eproc certidões TJSP/TJSC | jar HTTP em `/estado/tjsp-eproc` · `cookie_http` | 3 camadas: `tjsp-eproc:sessao-manter` */20, corrida no boot do scheduler, laço interno do `rpa-1` (20 min) | `eproc_tjsp`/`eproc_tjsc` VIVO | login humano + importar | certidões eproc |
| ONR / RI Digital | jar no `rpa-onr`, conta `pj-a1` · `cookie_http` | `rpa:sessao-manter` horário (janela de 4 h rolante) | `onr` VIVO | `rpa:sessao-importar` (humano) | as 3 de imóveis |
| MTE eProcesso | aba no `:93` · `aba_fixa` + atendente | `mte-atendente` (renova a cada 600 s, batimento 30 s) | `mte` e `mte_atendente` VIVO | Permitir no VNC; gov.br caído → login pelo e-CNPJ | `mte_certidao_debitos` operacional |
| Jus Postulandi (eproc SP 1º grau) | `:93` · `aba_fixa` | ninguém | sem sinal | — | radar (experimental) |
| CIB do imóvel (Receita, Sinter), 22/12/2026 | Chrome próprio `:98` · `aba_fixa` + atendente | `cib-atendente` (batimento 30 s); login quando chega pedido, hCaptcha pelo 2Captcha | `cib_atendente` | religador; sessão expirada é o repouso | `cib_imovel` (fechada até a prova) |
| JUCEES/JUCESE/JUCEMG, PDPJ processos/SEEU | Chrome + `govbr-manter` · `encadeado_govbr` | **parado desde 17/10 09:29** | silêncio (já `CAIU` desde 16/10 e 17/10 00:48) | relogin automático + encadear | nenhuma ligada ao breaker |
| CCC (SVRS) | Chrome `:90` (fechado) + `ccc-atendente` parado | — | silêncio + `processo_parado` | encadear + atendente | `ccc_ie` FORA |
| TJTO 1º/2º grau | atendente no `:92` | — | `processo_parado` desde 17/10 09:32 | religar + gov.br no `:92` | `tjto_eproc_primeiro_grau`/`segundo_grau` FORA |
| SIGEF parcelas/detalhes | atendente no `rpa-1`, Chrome `:92` | — | `processo_parado` | religar (`sigef-atendente.sh iniciar`) | `sigef_parcelas`/`sigef_detalhes_parcela` FORA |
| eproc-transporte (TRF6 2º) | atendente, Chrome descartável sem login | — | `processo_parado` | religar (`eproc-transporte.sh`) | `trf6_eproc_segundo_grau` FORA |
| CDT da SEFAZ-MG | sem navegador: mTLS com o A1, token de 300 s (`SefazMgSessao`) | sob demanda | só a validade do A1 | automático | CND estadual MG |
| Certificado A1 de sistema | PFX lido pelo vigia | `rpa:juntas-vigiar` | `certificado_a1` VIVO (até 24/08/2027) | renovar o PFX | CDT, JUCESP, NSS |

As 6 fontes FORA saíram da venda em 19/10 às 09:20, quando o vigia foi ligado ao breaker (commit
`5feafee6`). O conserto das fontes é de outra sessão; esta frente cuida de elas não caírem de novo
sem aviso.

### Monitor que já existe (é o catálogo parcial)

- `App\Services\Rpa\JuntasSessaoVigia`: 31 chaves de sessão (`JUNTAS`) mais os canários `http_*`;
  batimentos de atendentes por `status.json` (`PROCESSOS`); validade do A1; incidente por episódio
  (`rpa:juntas:incidente:*`) com lembrete de 6 h; `sincronizarVenda` tira e devolve a venda.
- Relatam a ele: `govbr-manter.mjs` (`POST /api/rpa/juntas/sessao`), `rpa:sessao-manter` (`onr`),
  `tjsp-eproc:sessao-manter` (`eproc_*`), `rpa:canario-publico`; os atendentes por arquivo.
- A telemetria do host (`telemetria-*.timer`, `scripts/telemetria/`) vigia o tick do scheduler e os
  containers RPA, independente do Laravel. Tabela de monitores: [`origens.md`](../../provedores/origens.md).
- **Nenhuma tela do admin lê o vigia.**

### Divergências encontradas na F1

- O Chrome confiável está no `:92`, não no `:91`.
- "Restart do scheduler/app derruba o eproc" é afirmação antiga: as 3 camadas de keep-alive cobrem, e
  a sessão sobreviveu ao reboot de 17/10. Sobra o risco de `rpa-1` e scheduler fora juntos por mais de 1 h.
- **O status do MTE mente quando a conexão cai:** se a conexão ao `:93` falha com a sessão VIVA, o
  `catch` não muda o estado; o `status.json` segue VIVA e a próxima tentativa só sai em 600 s (os 60 s
  valem só fora de VIVA). Cada tentativa deixa um "Permitir" na tela, e vigia e venda seguem verdes.
- **O alerta do TJTO/SIGEF/TRF6 existiu** (e-mail + Telegram desde 17/10, repetido a cada 6 h). Ninguém
  agiu porque o aviso vinha junto com outros 11 iguais e não dizia o comando de recuperação.
- No momento da medição a sessão do radar mantinha VNC no `:93` (x11vnc 5914 + proxy na 5913 do IP do
  container) com regra DNAT/ACCEPT para um IP diferente do do Felipe. Registrado, não alterado.

## Desenho aprovado (19/10/2026, Felipe)

Objetivo, nas palavras do Felipe: *"garantir que após arrumar não caiam ou, se caírem, saibamos a hora
exata e como recuperar."* Princípio: **evoluir o vigia que já existe**, nada paralelo.

1. **Catálogo** `App\Support\Rpa\CatalogoSessoes` — classe, não `config/`, porque o mapa de venda tem
   condições e o `config:cache` não serializa closures. Duas listas: Chromes (rótulo, container,
   display, perfil, modo CDP, conta) e sessões (nome, conta, Chrome, modo `cookie_http` · `aba_fixa` ·
   `encadeado_govbr` · `atendente` · `sem_navegador`, sinais do vigia, quem mantém e intervalo, teto,
   religa sozinho?, passos de recuperação por causa). As fontes dependentes saem de
   `JuntasSessaoVigia::mapaVenda()`, extraído do `sincronizarVenda` — fonte única.
2. **Estado:** cache permanente + espelho atuais, mais `vivo_em` (último sinal bom) e `ultima_queda`
   (`desde`, `ate`, `motivo`, `minutos`) por alvo. Sem tabela nova.
3. **Hora exata:** a queda é o último sinal bom, não a hora em que o vigia percebeu; alerta e painel
   mostram as duas.
4. **MTE:** o atendente passa a publicar `SEM_CONEXAO` quando não alcança o Chrome e volta a tentar a
   cada 60 s; o vigia lê como `SEM_CHROME`, com o passo "clicar Permitir no VNC do `:93`". Ativar exige
   reiniciar o atendente, o que pede um Permitir humano: **só com o Felipe presente**.
5. **Religador no host** (timer systemd, molde de `scripts/telemetria/`), aprovado pelo Felipe: a cada
   2 min, para TJTO, SIGEF e eproc-transporte, batimento vencido + Chrome do qual dependem vivo → roda
   o script de instalação existente (idempotente). Freio: 1 tentativa a cada 10 min por atendente.
   **Nunca** reinicia container, abre ou fecha Chrome, faz login ou chama solver pago. MTE (Permitir),
   CCC (sem Chrome) e o keep-alive das juntas (`--relogar` usa 2Captcha) ficam fora.
6. **Inventário dos Chromes:** o mesmo timer roda `docker/rpa/ferramentas/inventario-chromes.mjs` por
   STDIN no `rpa-1` e grava `storage/app/private/rpa/inventario/chromes.json` (display, perfil, desde,
   memória, CPU, porta CDP e VNC escutando). Contagem de abas só onde `/json` responde — nunca no `:93`.
7. **Painel** `/app/admin/sessoes` (Fontes e provedores → "Sessões e logins"), só leitura: "Precisa de
   você agora" com a ação exata, tabela de sessões, Chromes, fontes fora por sessão e o runbook.
   Claro/escuro, desktop/celular.
8. **Alertas:** mesmo canal (e-mail + Telegram, `JuntaSessaoCaiuAdmin`). Texto com último sinal bom,
   causa e passo exato do catálogo; lembrete passa de 6 h para 24 h; a recuperação diz quanto tempo
   ficou fora.
9. **Runbook** na seção abaixo, mostrado também no painel.

## Runbook — restart e recuperação

**Antes de qualquer restart planejado:** conferir atendentes e sondas em execução
(`docker exec oficialdata-rpa-1 ps -eo pid,etimes,args | grep -E 'atendente|manter|sonda'`) e pedidos
na fila (`storage/app/private/rpa/*/pedidos`). Nada de restart com pedido em voo.

### `docker restart oficialdata-rpa-1` ou reboot do host

1. Morrem Xvfb, Chromes de login e todos os processos soltos. Ficam os perfis em `/tmp` e o volume `/estado`.
2. eproc certidões: **nada a fazer** — o laço interno do `rpa-1` renova no boot e o scheduler também.
3. ONR: nada a fazer (nó `rpa-onr`, manutenção horária). Conferir no painel na hora seguinte.
4. Chrome `:92`: relançar no MESMO perfil com `login-humano-vnc.sh abrir --rotulo tjsp-eproc-processos`.
   O gov.br provavelmente pede login (dispositivo confiável fica no disco).
5. TJTO, SIGEF e eproc-transporte: o religador do host (`rpa-religador.timer`, `scripts/rpa/`) os sobe em
   até 2 min depois do Chrome `:92` voltar. Log: `/var/log/rpa-religador.log`; simular:
   `RELIGADOR_SIMULADO=1 bash scripts/rpa/rpa-religador.sh`.
   **Parou um atendente de propósito?** Pause o religador, senão ele o sobe de volta em até 2 min:
   `echo $(( $(date +%s) + 3600 )) > /var/lib/rpa-religador/pausa-tjto` (só o TJTO, 1 h; `pausa` = todos).
   O arquivo guarda o fim da pausa: nunca pausa eterna.
6. Chrome `:93` (e-CNPJ): relançar no mesmo perfil; subir o `mte-atendente` e clicar **Permitir** no
   VNC; se o gov.br caiu, login pelo e-CNPJ.
7. Conferir o painel `/app/admin/sessoes` até tudo verde.

### Recreate ou rebuild do `rpa-1`

Apaga os perfis: login humano completo e nova confiança do 2FA em todos os Chromes. Só com janela
combinada e alguém no VNC. Os jars de `/estado` (eproc) sobrevivem.

### Restart do `scheduler-1` ou do `app-1`

Nada a fazer: o scheduler roda `tjsp-eproc:sessao-manter` no boot e o `rpa-1` mantém o eproc sozinho.
O vigia volta no próximo */10. Conferir o painel.

### Sessão caiu, por causa

| Causa | O que fazer |
|---|---|
| `processo_parado` | Religador sobe sozinho (TJTO/SIGEF/transporte); demais: script do atendente |
| `SEM_CONEXAO` do MTE | Abrir VNC do `:93` e clicar **Permitir** |
| `caiu` (gov.br ou aplicação) | Login humano + `encadear`; relogin automático (2Captcha) só com OK do Felipe |
| teto fixo vencido (JUCEMG 10 h, Sigfácil 16h41) | Relogin |
| `silencio` | Conferir se o mantenedor está de pé (`manter-status`, `atendente-status`) |


## Incidente 17–20/10/2026 — atendentes parados depois do reboot do host

**Impacto:** 6 fontes fora da venda por até 64 h (`ccc_ie`, `sigef_parcelas`,
`sigef_detalhes_parcela`, `tjto_eproc_primeiro_grau`, `tjto_eproc_segundo_grau`,
`trf6_eproc_segundo_grau`); keep-alive das juntas e do PDPJ parado. MTE seguiu à venda.

| Quando (SP) | O que aconteceu |
|---|---|
| 16/10 15:19–18:18 | JUCEES, JUCESE e JUCEMG caem por teto fixo da aplicação; ninguém reloga |
| 17/10 09:29–09:33 | Keep-alive das juntas e os atendentes (CCC, TJTO, SIGEF, eproc-transporte) recebem SIGTERM |
| 17/10 10:01 | Host reinicia; todos os containers sobem juntos. Processos soltos do `rpa-1` não voltam |
| 17/10 → 19/10 | Vigia avisa silêncio e processo parado a cada 6 h — 12 avisos iguais por ciclo, sem hora da queda nem comando. Ninguém age |
| 18/10 10:09 | Chrome do eproc relançado à mão, agora no display `:92` (era `:91`) |
| 19/10 09:20 | Vigia ligado ao breaker de venda (`5feafee6`): as 6 fontes saem da venda de uma vez |
| 19/10 ~21:30 | F1 desta frente acha os 6 atendentes parados desde o reboot |
| 20/10 00:06–00:08 | Religador do host instalado; 1º ciclo sobe TJTO, SIGEF e eproc-transporte. SIGEF e TRF6 voltam à venda às 00:10 |
| 20/10 ~00:30–01:10 | Outra sessão tenta o login humano do TJTO no `:92`; o gov.br recusa (`ERL0039300`). Causa não isolada |
| 20/10 01:10–01:12 | TJTO e eproc-transporte parados de propósito pela outra sessão; o religador os sobe de volta em 2 min (sem pausa ainda). TRF6 sai e volta à venda (01:20) |
| 20/10 01:30 | Religador ganha pausa com prazo (`04c6fec6`) |

**Causas:**
1. Atendentes rodam como processo solto dentro do `rpa-1` (`docker exec -d`): todo restart os mata e
   nada os religava.
2. Alerta existia, mas afogado: 12 avisos iguais a cada 6 h, sem hora da queda nem passo de recuperação.
3. Ninguém olhava um lugar único: não havia painel; o estado vivia em cache, arquivos e logs.
4. Sessões com teto fixo (juntas) caíram antes do reboot e não tinham dono para relogar.
5. Na retomada, duas ferramentas navegaram as mesmas abas (`encadear` e atendente TJTO) → redirect infinito.

**O que mudou:** religador no host com freio e pausa; painel `/app/admin/sessoes`; alertas com último
sinal bom, causa e passo exato, 1× por dia por sessão; catálogo de sessões; MTE passa a publicar
`SEM_CONEXAO` (ativação pendente).

**Pendente:** login humano do gov.br para TJTO, CCC, juntas e PDPJ (recusa `ERL0039300` no `:92` sem
causa isolada — decisão com o Felipe); ativar o `SEM_CONEXAO` do MTE (Permitir humano); ensaio do runbook.

### Regras para não repetir

1. **Depois de qualquer restart** (host, `rpa-1`, scheduler, app): abrir `/app/admin/sessoes` e só
   encerrar quando "Precisa de você agora" estiver vazio ou com dono. O religador cuida dos atendentes
   que voltam sozinhos; o resto o painel lista com o passo.
2. **Parou um atendente de propósito?** Antes, pausa com prazo do religador
   (`/var/lib/rpa-religador/pausa-<nome>`); ao terminar, apagar a pausa.
3. **Um mantenedor por sessão e por aba.** Nunca rodar `encadear` com o atendente da mesma sessão
   navegando; nunca dois keep-alives no mesmo alvo.
4. **Chrome compartilhado entre sessões de agente** (ex.: `:93` com o radar): avisar a outra sessão
   antes de abrir VNC, parar atendente ou abrir aba.
5. **PIDs:** `docker top` mostra PID do host; para matar dentro do container, usar o PID de
   `docker exec <c> ps`.
6. **Recreate/rebuild do `rpa-1` só com janela** e alguém no VNC: apaga perfis e confiança do 2FA.
7. **Alerta sem ação em 24 h é incidente:** quem recebe o lembrete diário abre o painel e registra
   dono e prazo no Log desta spec.

## Chrome operável por qualquer sessão, sem humano (pedido do Felipe, 19/10)

Por que hoje não dá no Chrome `:93`: ele foi aberto à mão **sem** `--remote-debugging-port`; a
depuração foi ligada depois por `chrome://inspect/#remote-debugging`, modo em que o Chrome pede
**"Permitir" a cada conexão nova** e `/json/*` responde 404 (`docs/provedores/mte/README.md`). O
`mte-atendente` segura a única conexão aprovada; qualquer outra sessão dispara outro "Permitir". O
Chrome do eproc (`:92` desde 18/10) nasceu com a porta em `127.0.0.1` e é operável sem humano.

- [ ] **Todo Chrome logado nasce com CDP em `127.0.0.1` e porta fixa por rótulo**, com perfil
  próprio (`--user-data-dir`; o bloqueio do Chrome é só para o perfil padrão). Corrigir o `:93`
  num **reinício planejado, mesmo perfil** (confiança do 2FA fica no disco), com o MTE parado e
  alguém disponível caso a sessão do eproc, se for só de memória, peça relogin.
- [ ] **Relogin sem humano onde possível:** política `AutoSelectCertificateForUrls` para o e-CNPJ
  (Certisign / `sso.tjsp.jus.br`) e o dispositivo confiável do 2FA; medir se dispensa clique.
- [ ] **Porteiro por Chrome:** um processo segura a conexão e expõe comandos locais (abrir aba,
  navegar, ler, baixar, fechar) só em abas próprias, com fila, limite de abas e log. Robôs (MTE,
  CCC, TJTO…) e sessões de agente passam por ele em vez de conectar direto.

## Sessão sem intervenção — 17/11/2026 (Felipe: "fazer sozinho, sem eu precisar intervir")

Revê duas decisões: a de 20/10/2026 (não terceirizar o desafio do gov.br) e a de 05/11/2026
(conviver com o clique manual em "Permitir"). Liga e desliga por UM marcador no contêiner:
`/estado/infra-sessoes/relogin-automatico-adotado`. Sem ele nada muda; apagar e religar desfaz.

| Peça | Onde | Estado |
|---|---|---|
| Clique em "Permitir" pela tela virtual (XTEST, Node puro, sem pacote novo) | `docker/rpa/ferramentas/x11-toque.mjs`, chamado por `conectarPorPerfil` com `RPA_CONSENTIMENTO_AUTOMATICO=1` | **Provado**: conexão nova em 3,3 s no `:90` e 2,2 s no `:96`; keep-alive e atendente TJTO religados sem humano |
| Relogin pelo certificado dentro da lease do keep-alive | `entrarPeloCertificado` em `govbr-relogar-certificado.mjs`, chamado por `govbr-manter.mjs` com `RPA_RELOGIN_AUTOMATICO=1` | **Provado** em queda real (17/11: TJTO 08h47, JUCEMG+PDPJ 19h19; 18/11: 5 de 5 aceitos) |
| Relogin do TJTO (broker `idp.tjto.jus.br` → Login Único) | `relogarGrau` em `tjto-atendente.mjs` | Armado, **não provado**; a tela do IdP do tribunal nunca foi medida |

- O botão é achado por pixel (duas pílulas `#D3E3FD` lado a lado sobre a caixa branca, tela
  escurecida) e só enquanto uma conexão NOSSA espera consentimento. Na dúvida não clica.
  🔴 O ponteiro precisa sair de cima do botão entre leituras: o hover muda a cor.
- Com o clique automático, falha de conexão não grava mais `intervencao-humana.json` (a pausa
  existia para poupar o humano de diálogos repetidos).
- Freio do relogin: 1 a cada 30 min e 6 por dia **por navegador**, teto de gasto de **R$ 15 por
  mês civil de São Paulo** (Felipe, 18/11; era R$ 2,00 no total desde 17/11, que acabaria em ~22/11
  no ritmo medido de ~R$ 0,30/dia). Livro append-only em `/estado/govbr-manter/relogin-livro.jsonl`,
  com reserva do pior caso antes de começar. Estourou o teto, volta a esperar humano.
- A chave do solver não fica no ambiente do contêiner: os lançadores (`scripts/rpa/govbr-manter-seguro.sh`,
  `docker/rpa/ferramentas/tjto-atendente.sh`) a leem do `.env` só para o processo.
- Conferir: `grep relogin /estado/govbr-manter/manter.log` e `grep relogin /tmp/tjto-atendente.log`.
- Testes: `docker/rpa/testes/sessao-sem-intervencao.test.mjs`.
- **Primeiras quedas reais (17/11):** TJTO 2º grau relogou sozinho às 08h47 (2 rodadas, R$ 0,04).
  No keep-alive do gov.br falhou por dois defeitos, corrigidos às 19h: (1) a aba visitada fica em
  segundo plano e o clique em "Seu certificado digital" não reage — agora `bringToFront` e conferir
  `visibilityState` antes; (2) com várias abas paradas no Login Único, o iframe do desafio era o
  primeiro `frame=challenge` do navegador, de outra aba — agora casado pelo `src` da própria aba.
  A cópia instalada era anterior ao `grupo` do freio e contou o TJTO junto (limite diário cedo).
  **Provado às 19h19:** relogin do JUCEMG aceito sem humano (4 rodadas, R$ 0,08) e PDPJ processos
  e SEEU voltaram VIVOS na mesma volta, pela sessão gov.br renovada. Gasto do dia: R$ 0,12 de R$ 2,00.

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

- [x] F1 — Inventário VERIFICADO (19/10, só leitura). Doc corrigido acima.
- [x] F2 — Catálogo (`CatalogoSessoes`) + `mapaVenda()` + `vivo_em`/`ultima_queda` no estado do vigia.
- [x] F3 — Batimentos: `SEM_CONEXAO` no `mte-atendente` (ativação com o Felipe presente: pendente) e
  inventário dos Chromes (`inventario-chromes.mjs`).
- [x] F3b — Religador de atendentes no host (TJTO, SIGEF, eproc-transporte). No ar desde 20/10 00:06.
- [x] F4 — Painel `/app/admin/sessoes`.
- [x] F5 — Alertas com hora exata e passo do catálogo; lembrete de 24 h; recuperação com duração.
- [ ] F6 — Ensaio planejado do runbook (só com OK e janela combinada).

## Decisões

- 19/10 — Canal dos alertas: o mesmo de hoje (e-mail + Telegram do `JuntaSessaoCaiuAdmin`).
- 19/10 — Jus Postulandi entra no catálogo como sessão experimental, sem fonte à venda.
- 19/10 — Religador automático dos atendentes aprovado pelo Felipe; nunca reinicia container ou Chrome.
- Em aberto: quando fazer o restart planejado que liga CDP com porta fixa no `:93` e `--disable-gpu` no `:92`.

## Log

- 2026-12-28 — **Queda da VPS por falta de memória às 17:46; CCIR não voltou sozinho.** Memória e swap (6 GB) acabaram com várias sessões rodando testes de navegador ao lado dos Chromes dos robôs; o kernel matou processos por falta de memória das 17:35 às 17:45 e a máquina reiniciou. O religador trouxe 11 atendentes entre 17:50 e 18:02. O do CCIR ficou parado até 20:27 por dois motivos: a cópia em `/usr/local/bin/rpa-religador.sh` era anterior a ele, e faltava a linha dele em `religador-processo.mjs`. Correção: cópia atualizada, linha incluída, e o `puxar` avisa quando a cópia do host difere do repositório. Testes: 2 navegadores e 2 suítes Pest por vez na máquina toda, contêiner de teste com teto de 2 GB, prints em `/var/tmp` (o `/tmp` é memória). O swap de apoio entrou no `fstab`.
- 2026-12-07 — **Saldo do 2Captcha sem alarme falso de silêncio.** O `rpa:saldo-solver` grava de hora em hora e o vigia usava os 20 min padrão: o sinal `solver_2captcha` ficava em "silêncio" uns 40 min de cada hora desde 20/11. Agora o silêncio dele é 130 min, e o batimento de 2 h continua acusando o processo parado.
- 2026-12-07 — **Grade do hCaptcha recarregando não derruba o relogin.** A sessão principal do PDPJ venceu às 04h (teto de ~12 h do gov.br) e o relogin, depois de pedir outro desafio, fotografou a grade ainda sem tamanho: `Cannot take screenshot with 0 width`. A leitura do desafio (`lerGeo`) devolve nulo para elemento sem tamanho e o relogin relê até ~5 s antes de fotografar; só então acusa formato inesperado. A reserva manteve a busca processual no ar.
- 2026-12-07 — **Teto do relogin sobe para R$ 40 por mês; JUCEMG parada.** Decisão do Felipe depois do gasto de novembro (R$ 14,96 dos R$ 15) e de dezembro (R$ 8,94 até o dia 7): `TETO_MENSAL_BRL = 40` em `govbr-relogar-certificado.mjs`, ainda um só para todos os relogins (`RPA_RELOGIN_TETO_BRL` sobrepõe). A JUCEMG saiu do keep-alive (`govbr-manter-seguro.sh` mantém só `pdpjprocessos,pdpjseeu`) e da vigilância (`FORA_DA_VIGILANCIA`): sem fonte à venda, gastava R$ 1,32 do teto no mês. A ficha `juntas` do painel fica sem sinais (paradas de propósito). Vale quando cada processo sobe de novo (o módulo é copiado na subida).
- 2026-12-07 — **O teto do relogin é mensal e compartilhado, e está perto do fim.** Novembro gastou R$ 14,96 dos R$ 15; dezembro, R$ 8,94 até 07/12 (PDPJ reserva 2,52, TJTO 1º 1,42, PDPJ principal 1,36, JUCEMG 1,32, TJTO 2º 1,06, PDPJ processos 0,62, CCC 0,48, SEEU 0,16), com ~40% das tentativas bem-sucedidas (0 de 6 em 07/12 até as 06h30 UTC). Estourado o teto, todo relogin automático responde `FREIO_TETO_DE_GASTO` até o mês virar, inclusive os das fontes à venda. O CCC (só admin, sem consulta em 30 dias) ficou com o religador pausado até 14/12 (`/var/lib/rpa-religador/pausa-ccc`) para não gastar o teto; subir o teto ou tirar a JUCEMG do relogin é decisão do Felipe.
- 2026-12-07 — **Resposta quebrada do 2Captcha não derruba mais o relogin.** Na madrugada, o relogin pelo certificado do CCC (já com o conserto do `nav`) e o do JUCEMG caíram em `Unexpected token '<'`: o 2Captcha devolveu uma página HTML no meio das rodadas (a API respondia JSON minutos depois). `classificar` agora lê a resposta por `lerResposta`: ilegível vira `ERROR_RESPOSTA_INVALIDA`, que na espera do resultado só consulta de novo (a tarefa já paga não se perde) e, na criação, pede outro desafio como o `UNSOLVABLE` (`solverPodeTentarDeNovo`). O freio de gasto segue igual: R$ 15 POR MÊS para todos os relogins juntos (`RPA_RELOGIN_TETO_BRL`, padrão 15; o livro é `/estado/govbr-manter/relogin-livro.jsonl`), mais 30 min entre tentativas e 6 por dia em cada navegador. Entra no ar quando cada processo que instala o módulo sobe de novo (CCC, keep-alive gov.br, MTE, SIGEF, PDPJ, TJTO, relogin eproc).
- 2026-12-06 — **CCC volta a se religar sozinho; juntas do ES e de SE paradas de propósito.** Consulta R$ 0 no CNPJ da casa respondeu `sessao_expirada`: o atendente relogou pelo certificado e caiu em `Cannot read properties of null (reading 'alvos')`, porque `garantirSessao` repassava `nav = null` (o CCC chama dentro da lease, sem `nav`); agora vai `nav ?? page`. A venda do `ccc_ie` passou a depender só de `ccc_atendente` (`mapaVenda`): o sinal `ccc` saiu do keep-alive em novembro (`govbr-manter-seguro.sh` mantém só JUCEMG e PDPJ) e, mudo desde 06/11, deixava a fonte FORA com o atendente vivo. `JuntasSessaoVigia::FORA_DA_VIGILANCIA` (`jucees`, `jucese`, `ccc`): silêncio deles não é queda nem lembrete. JUCEES e JUCESE paradas por decisão do Felipe (sem fonte à venda, teto de 16h41, login humano diário); os contêineres `rpa-humano-jucees`, `rpa-humano-ccc` e `rpa-ccc-atendente-central` pararam no reboot do host de 09/11 (sem `restart`). A ficha `juntas` vigia só JUCEMG.
- 2026-11-21 — **SIGEF reloga sozinho, sob demanda.** A sessão gov.br do SIGEF dura **1 h** (medido: uma hora depois do login humano o "Entrar" já caía no Login Único). Vigia periódico relogaria ~24×/dia, acima do teto de R$ 15/mês; com ~10 pedidos/mês, o certo é sob demanda: pedido com `SESSAO_EXPIRADA` → `docker/rpa/src/sigef/atendente.mjs` roda `/estado/sigef-relogin/sigef-relogar.mjs --uma` (aba própria do `:92`, botão "Entrar", Login Único → relogin pelo certificado sob o freio, grupo `sigef`) e, sobrando 90 s do prazo de 180 s, refaz o pedido uma vez; senão o próximo já encontra a sessão nova. Prova real: relogou em 97 s, 2 rodadas. `govbr-garantir-sessao` ganhou `seguirEm` (seguir o login a partir de estado OUTRO).
- 2026-11-20 (noite) — **Todos os Chromes de sessão no volume e com relançamento.** `:96` (TJTO) entrou no `chromes.json` com `relanca: true`, e a linha `tjto` do religador passou a vigiar o perfil certo (era o do `:92`). `:92` (eproc/SIGEF) migrado de `/tmp/login-humano-tjsp-eproc-processos/perfil` para `/estado/chromes/eproc-processos/perfil` (navegador do SIGEF, religador, painel, `tjto-atendente` padrão, catálogo do serviço de sessões); `chrome-perfil.sh` ganhou `cdp: porta` (porta efêmera no loopback). 🔴 Lições: (1) o serviço de sessões do `rpa-1` tem `reinicio_automatico` no catálogo e relançou o Chrome no caminho novo, VAZIO, no meio da cópia — desligar antes de mover perfil; (2) sem `--use-gl=angle --use-angle=swiftshader` o WebGL vem nulo sob Xvfb e o hCaptcha do gov.br recusa até resposta certa — as flags valem para os dois modos agora. Login gov.br do `:92` refeito pelo Felipe; clique "Entrar" do SIGEF volta logado. Perfil antigo em `/tmp` ficou como reserva. Só o PJe TJES (outro nó) segue fora do relançamento.
- 2026-11-20 — **Vigia cobre o relogin.** `rpa:saldo-solver` (hora em hora, só `getBalance`) grava `rpa/solver/status.json`; o `rpa:juntas-vigiar` acusa `solver_2captcha` abaixo de R$ 5 e o batimento `eproc_relogin` (vigia das certidões TJSP/TJSC), pelo e-mail + Telegram de sempre. Painel: sessão `solver_captcha`. Retrato do vigia às 02:40 BRT: 16 de 40 sessões/atendentes vivos; fora: JUCEMG (`CAIU`, relogin com captcha recusado), JUCEES/JUCESE (`INDEFINIDO` desde outubro), MTE (logout de teste, relogin em curso), TJTO 2º grau, PJe TJES e TJMS sem relato; 16 juntas nunca tiveram sessão. Relogin: volta extra quando o gov.br recusa a resposta do captcha (`FERL0010000`) e "novo desafio" no `UNSOLVABLE`.
- 2026-11-20 — **Relogin único e manifesto de Chromes (passos 1 e 2 do plano "todo perfil reloga sozinho").** `docker/rpa/ferramentas/govbr-garantir-sessao.mjs`: abre a entrada do alvo de `govbr-encadear.mjs` (`ALVOS`, 29 fontes, mesmo detector de logado), segue broker/botão gov.br uma vez e, no Login Único, chama o relogin pelo certificado sob o freio (`reloginDoAmbiente(grupo)`). Ligado em MTE (sonda EXPIRADA, grupo `mte`), CCC (partida e `sessao_expirada`, grupo `ccc`, dentro do lease) e PDPJ principal (`relogaSozinha: true`). `docker/rpa/chromes.json` é o manifesto único dos Chromes: `chrome-perfil.sh` lê dele e `scripts/rpa/rpa-religador.test.sh` trava religador e painel contra ele. Pendentes: `:92` e `:96` (`relanca: false`), juntas e TJTO no módulo único, vigia funcional por fonte.
- 2026-11-20 — **Chrome morto volta sozinho.** `docker/rpa/ferramentas/chrome-perfil.sh <perfil>` relança no MESMO perfil (tabela: `:90` govbr-recuperacao, `:97` pdpj-reserva, `:93` ecnpj), sobe o Xvfb se faltar, limpa `Singleton*` de processo morto e liga `session.restore_on_startup=1` antes de lançar; Chrome vivo nunca é tocado. O religador o chama quando um atendente cai em `sem_chrome` (freio de 10 min por perfil). `:92` e `:96` seguem fora (ritual próprio). Perfil do e-CNPJ movido de `/tmp/govbr-diagnostico-20261019/perfil` (sumia num recreate do rpa-1) para `/estado/chromes/ecnpj/perfil`, pelo próprio relançador: a sessão do eProcesso sobreviveu e a emissão real saiu em 25 s. A cópia antiga em `/tmp` ficou como reserva.
- 2026-11-19 (noite) — **MTE e CCC de volta, no religador.** Os dois morreram em 10/11 por ainda conectar pela porta CDP. MTE: `mte-atendente.sh` (Chrome e-CNPJ `:93`, modo perfil, reconexão sem humano com clique automático). CCC: `ccc-atendente.sh` no `rpa-1`, modo central na instância `govbr-recuperacao`. Painel (`CatalogoSessoes`) marca os dois como `religa_sozinho`. Login gov.br pelo certificado, nos dois perfis, pediu só captcha.
- 2026-11-19 — **Relogin automático nas certidões eproc TJSP/TJSC e segunda sessão PDPJ.**
  `docker/rpa/ferramentas/eproc-certidoes-relogar.mjs --vigiar` (lançador `.sh`, religador
  `eproc_relogin`) confere a cada 5 min. Se a sessão caiu, reloga no Chrome `govbr-recuperacao` (:90)
  pelo certificado, sob o freio (grupo `eproc-certidoes`). Depois lê os cookies do host na aba própria
  (`cookiesDe` no `cdp-browser-ws.mjs`) e importa pela rota `/tjsp-eproc/sessao/importar`.
  Estavam fora desde 13/11; voltaram com login humano no VNC e importação sem solver.
  Reserva PDPJ no Chrome `:97` (`pdpj-reserva`), login feito pelo Felipe com 2FA lembrado neste
  navegador. Atendente `pdpj-atendente.sh reserva`. Failover provado: principal parado, TJES pela
  reserva em 0,8 s. 🔴 O Chrome `:97` NÃO religa sozinho se o `rpa-1` reiniciar (igual ao :90).
  🔴 No mesmo dia o 2Captcha zerou (`ERROR_ZERO_BALANCE`): sem saldo, NENHUM relogin automático anda.
  VNC temporário só do IP do Felipe (DNAT `vnc-felipe-temp`), removido ao fim.

- 2026-11-06 — **PJe TJES inscrito no painel** (sinal `pjetjes`). A sessão saiu do `rpa-1` para o nó
  próprio `oficialdata-rpa-tjes-1` (Xvfb `:99`, VNC `5907`) porque o PJe 2.x exige o agente **PJe
  Office** em `localhost:8800` — certificado por mTLS de navegador não participa do fluxo. O
  keep-alive relata no mesmo canal das juntas; `CatalogoSessoes` passou a apontar nó, perfil e o
  passo humano real (verificação da AWS WAF, não login). Estado e scripts:
  [TJES processual](../../provedores/tjes/processual.md).

- 2026-10-19 — Frente aberta a partir da conversa do radar de distribuição; spec e inventário
  inicial (não verificado). Próximo: F1.
- 2026-10-19 — F1 concluída: inventário verificado (Chrome confiável no `:92`, keep-alive das juntas e
  6 atendentes parados desde o reboot de 17/10, 6 fontes fora da venda, status do MTE que mente na
  queda de conexão); desenho aprovado pelo Felipe. Próximo: F2.
- 2026-10-19 — F2 (parte 1): vigia guarda `vivo_em` (último sinal bom), `desde` no incidente e
  `ultima_queda` (início, fim, motivo, minutos) por alvo; `estados()` e `mapaVenda()` públicos para o painel.
- 2026-10-19 — F2 (parte 2): `App\Support\Rpa\CatalogoSessoes` com Chromes, sessões, tetos e passo de
  recuperação por causa; teste trava coerência com o vigia e o mapa de venda. Próximo: F3 (MTE `SEM_CONEXAO`).
- 2026-10-20 — F3 (parte 1): `mte-atendente` publica `SEM_CONEXAO` e o vigia lê como `SEM_CHROME`;
  ativação em produção pendente (reinício do atendente pede Permitir humano).
- 2026-10-20 — F3 (parte 2) e F3b: `inventario-chromes.mjs` (display, perfil, memória PSS, CPU, CDP,
  VNC; nunca conecta no Chrome consentido) e religador no host (`scripts/rpa/rpa-religador.{sh,service,timer}`),
  provados em modo simulado em produção: TJTO, SIGEF e eproc-transporte com batimento de ~62 h → `religar`.
- 2026-10-20 — F3b no ar: `rpa-religador.timer` instalado no host; no 1º ciclo (00:08) religou TJTO, SIGEF e
  eproc-transporte. SIGEF e TRF6 voltaram à venda sozinhos (fora de 17/10 09:32 a 20/10 00:10); TJTO segue fora
  porque o gov.br está caído no Chrome do eproc (atendente vivo, graus em `falha_tecnica`).
- 2026-10-20 — F4: painel `/app/admin/sessoes` (Fontes e provedores → Sessões e logins), só leitura: "Precisa de
  você agora" com hora da queda, detecção, fontes fora e passo do catálogo; sessões; Chromes; religador.
  Validado em claro/escuro, 1280 e 390 px (o transbordo de 10 px no celular é da topbar global).
- 2026-10-20 — F5: `JuntaSessaoCaiuAdmin` diz, por alvo, o último sinal bom (horário de SP) e o passo do
  catálogo, com botão para o painel; recuperação diz quanto tempo ficou fora; sessões relembram 1× por dia
  (canários públicos seguem 6 h). Próximo: F6 (ensaio do runbook, com janela combinada) e ativar `SEM_CONEXAO` do MTE.
- 2026-10-20 — Religador ganhou pausa por arquivo com prazo: às 01:10 alguém parou TJTO e eproc-transporte
  de propósito (SIGTERM apaga o `status.json`) e o religador os subiu de novo às 01:12, como desenhado.
- 2026-10-20 — Incidente 17–20/10 registrado (linha do tempo, causas, regras para não repetir).
- 2026-10-20 — Acesso: atalho "Sessões e logins" na Central do admin (com a contagem do que precisa de ação),
  contagem somada ao grupo Fontes e provedores na sidebar; Trilha de consultas virou grupo próprio da sidebar.


## SIDEB/SP — mantenedor de aplicação implantado03/11/2026

Revisão solicitada pelo usuário: havia apenas monitor passivo/sob demanda emSP, semGET
periódico da aplicação. Corrigido com unidadeisolada `oficialdata-sefaz-sp-manter.timer`,
perfilSP existente, sem reiniciarChrome/PE/3018. Usa GET de aplicação, não pinggov.br ou
emissão; pausa persistida quando autenticação/diagnóstico exige intervenção. Monitor
estadual consome estado/último sucesso/idade sem cookies. Cadência5min experimental, pois
FedAuth não publicaExpires e prazo interno/teto não estão medidos. Não estender oTTL90min
histórico do gov.br aoSIDEB nem prometer renovação indefinida.

PrimeirosGETs reais200/reuso sem novo login19h25. Estado em
`/estado/sefaz-sp/manter/estado.json`; rollback para somente o timer. PID/início/perfil e
ociosidade/atos conferidos; corrida com emissor ainda não homologada, gates fechados.
Não foi incluído automaticamente noCatalogoSessoes/PainelSessoes compartilhado: sinal está
no monitor estadual existente. Contrato/runbook/limites no [órgãoSP](../../provedores/sefaz-sp/README.md#preservação-da-aplicação-conforme-playbook-031119h25),
provas no[ledgerSP](../../provedores/sefaz-sp/smokes.md). Log03/11 — lacuna de manutenção
identificada e corrigida, observação de duração/renovação continua ativa.

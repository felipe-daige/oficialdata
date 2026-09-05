---
status: concluido
atualizado: 2026-07-13
owner: OficialData
tags: [plataforma, emails, hardening]
---

# E-mails transacionais — hardening pós-entrega

> **Status:** ✅ **fechado.** As 6 fases estão marcadas `[x]` com commit, e as três "Decisões
> em aberto" do fim do arquivo foram decididas dentro delas: F3 saiu na **Opção A**, F8 **mantém**
> os dois e-mails de signup, e F6 dispensa `POSTMARK_MESSAGE_STREAM_ID` enquanto tudo for
> transacional. O cabeçalho "aberto" era do dia em que a spec nasceu (nota de 2026-08-15).
> **Escopo:** deixar o código impecável + corrigir descobertas da auditoria pós-entrega
> **Base:** commit `8008776` (fases 3-5 + rebrand). Design fechado; isto é polimento.

## Por que esta spec existe

As 5 fases estão entregues e bonitas, mas uma auditoria de código (2026-07-12,
verificada no banco/código, não de cabeça) achou pendências. **Uma bloqueia ligar
o disparo real em prod** (flood). As demais são segurança, robustez e cobertura.

Este doc é a fonte de verdade do trabalho de acabamento. Cada achado tem
severidade, prova e correção. Fases ordenadas por risco.

---

## Achados (verificados no código/banco)

### F1 — 🔴 BLOQUEADOR: flood de alertas antigos no 1º `alertas:recalcular`

**Prova:** `SELECT count(*) FROM alertas WHERE status='ativo' AND severidade IN
('alta','media') AND notificado_em IS NULL` = **29** (prod, 2026-07-12).

`notificarSeRelevante` dispara e-mail imediato para todo alerta ativo alta/média
com `notificado_em IS NULL`. Esses 29 são alertas **antigos** (criados antes do
gate existir). No primeiro `alertas:recalcular` rodando em prod com
`MAIL_MAILER=postmark`, os 29 viram e-mail de uma vez — spam de coisa velha para
usuários reais, e queima de reputação Postmark logo no começo.

**Correção:** backfill `notificado_em = now()` em TODOS os alertas ativos
existentes **antes** de o scheduler rodar com Postmark ligado. Alertas antigos já
foram "vistos" na central; não devem gerar e-mail retroativo. Só alertas
detectados **a partir** do ligamento devem notificar.

- Command one-off `alertas:marcar-notificados-existentes` (idempotente:
  `whereNull('notificado_em')->update(['notificado_em' => now()])`), rodar 1× em
  prod. Não é migration (é dado operacional, reversível só no sentido de "não
  desfazer").
- Alternativa considerada e descartada: gate por data de criação do alerta —
  frágil (fuso, alerta reativado). Backfill é mais simples e explícito.

### F2 — 🟠 Segurança: `email_verified_at` em `$fillable` (mass-assignment)

**Prova:** `app/Models/User.php` linha 26 — `'email_verified_at'` está no
`$fillable` (eu adicionei junto com `pending_email`).

Qualquer `User::create($request->all())` / `->fill()` que receba
`email_verified_at` marca o e-mail como verificado **sem confirmação**. Hoje
nenhum fluxo faz isso, mas é uma mina: um endpoint futuro de edição em massa
concederia verificação de graça.

**Correção:** remover `email_verified_at` do `$fillable`. Setar sempre explícito
(`markEmailAsVerified()` / `forceFill()` no `EmailVerificationController`, que já
é como o `confirmarTroca` faz). `pending_email` pode ficar no fillable (só o
controller o escreve, e é inócuo).

**Factory: sem impacto (confirmado).** `UserFactory` já setava
`email_verified_at` no array de `create` **antes** de o campo entrar no fillable,
e os testes sempre passaram — prova empírica de que a factory ignora o fillable
(cria unguarded). Remover do fillable é seguro; nenhuma factory/teste quebra.

### F3 — 🟠 Flood secundário: N alertas alta/média numa execução = N e-mails

**Prova:** `recalcular` chama `upsertAlerta` em loop. Um único run pode criar
vários alertas alta/média para o mesmo usuário (ex.: importar SPED com 15
fornecedores irregulares → 15 `fornecedor_irregular` alta). Cada um dispara
`AlertaImediatoNotification` separada → 15 e-mails no mesmo minuto.

**Correção (decisão de design a tomar):**
- **Opção A (recomendada):** juntar em digest por execução. `recalcular` acumula
  os alertas notificáveis numa lista e, ao final, envia **1** e-mail agrupado
  (reusa `listaAlertas`/`placar` do resumo). `notificado_em` marcado em todos.
- **Opção B:** cap por execução (ex.: manda os N primeiros individuais + 1
  "e mais X"). Mais código, pior UX.
- **Opção C:** manter 1-por-alerta mas com teto duro (ex.: máx 5 e-mails
  imediatos por user por execução; resto entra só no resumo).

Recomendo A. Exige mover o envio do `upsertAlerta` (que é por-alerta) para o fim
do `recalcular` (que é por-usuário) — refatorar o choke point para **coletar** e
o `recalcular`/`registrarAlertaMonitoramento` para **descarregar**. Cuidado: o
`registrarAlertaMonitoramento` é chamado 1-a-1 pelo fluxo de monitoramento, não
dentro de um `recalcular` — ali o digest não se aplica (é 1 evento = 1 e-mail),
então o mecanismo precisa funcionar nos dois modos.

### F4 — 🟡 Robustez: memo da logo por `spl_object_id` fura em worker vivo

**Prova:** `Blocos::logoSrc` memoiza o CID em
`self::$cidPorMensagem[spl_object_id($message)]`. No worker (`queue:work`,
processo longo), `spl_object_id` é **reciclado** após o GC do objeto anterior.
Duas `MailMessage` distintas podem receber o mesmo id em jobs diferentes → a 2ª
recebe o CID (string) embutido da 1ª, que aponta para um anexo de **outra**
mensagem → logo quebrada intermitente.

**Correção:** trocar o array keyed-por-id por `\WeakMap` keyed pelo próprio
objeto `$message` (PHP 8.0+). WeakMap não sofre reuso de id: a entrada só existe
enquanto o objeto vive, e some com ele. Sem risco de colisão entre mensagens.

### F5 — 🟡 Cobertura: nenhum teste trava marca/tema

**Prova:** `grep -rl "cid:\|logoSrc\|Blocos\|173e6b\|d19a2e" tests/` = vazio.
Todos os 21 testes de `Feature/Emails` cobrem **comportamento** (dispara/gate/
idempotência), nenhum cobre **aparência**. Uma regressão de tema (logo caiu,
navy virou preto, etiqueta sumiu) passa 100% verde.

**Correção:** teste de render por notification que assere, no HTML final:
- assunto pt-BR (sem vazar cópia em inglês do Laravel);
- `cid:` presente + ≥1 anexo inline (logo embutida);
- navy da marca presente (`#173e6b`/`#102c4d`) e acento dourado (`#d19a2e`);
- etiqueta (kicker) presente quando a notification usa `comEtiqueta`.
- Casos faltando de comportamento: welcome dispara **verify junto**;
  `RecargaAutomaticaPausada` renderiza no tema novo (é Mailable, não Notification);
  `confirmarTroca` com `pending_email` já limpo; link de verificação expirado.

### F6 — 🟢 Postmark: tudo no stream default

**Prova:** `config/mail.php` tem `message_stream_id` via
`POSTMARK_MESSAGE_STREAM_ID`, provavelmente não setado → stream `outbound`
default. Postmark separa streams transacional × broadcast pra proteger
reputação. Alertas/resumo/pagamentos são todos transacionais (ok no mesmo
stream), mas convém fixar explicitamente o stream transacional e reservar espaço
pra um futuro broadcast (se o resumo semanal um dia virar "newsletter").

**Correção:** setar `POSTMARK_MESSAGE_STREAM_ID` no `.env` prod (stream
transacional). Baixa prioridade; não bloqueia nada.

### F7 — 🟢 `verification.notice` não existe

**Prova:** `route:list` tem `verification.verify` e `verification.send`, não
`verification.notice`. O middleware nativo `verified` redireciona para
`route('verification.notice')` — que daria 500. Hoje **não usamos** `verified`
em lugar nenhum (MustVerifyEmail é soft), então é inócuo. Vira problema só se
alguém adicionar o middleware sem registrar a rota.

**Correção:** preventiva — ou registrar um `verification.notice` (redireciona pra
`/app/perfil`), ou deixar comentário no `EmailVerificationController` avisando.
Baixíssima prioridade.

### F9 — 🟠 Dark mode do aparelho invertia as cores — ✅ FEITO 2026-07-12

**Sintoma (reportado pelo usuário):** no celular em dark mode, as cores do e-mail
mudavam (cliente de e-mail auto-inverte fundo/texto).

**Correção:** `color-scheme: light only` + `supported-color-schemes: light only` no
`:root` e no `body` (além do meta que já existia) trava Apple Mail / iOS no tema
claro. Bloco `@media (prefers-color-scheme: dark)` re-força a paleta (fundos
estruturais + textos do corpo; blocos coloridos já são inline e não são tocados).
Validado renderizando com `chromium --force-dark-mode`: o e-mail mantém card
branco, header navy, texto escuro e acento dourado. **Ressalva:** Gmail no Android
usa inversão própria mais agressiva que ignora `color-scheme` em algumas versões —
é o limite do que dá pra garantir; Apple Mail/iOS (maioria dos "celular") coberto.

### F8 — 🟢 UX: signup manda 2 e-mails (boas-vindas + verificação)

**Prova:** `createTrialAccount` chama `notify(BoasVindas)` **e**
`sendEmailVerificationNotification()`. Dois e-mails no mesmo segundo. Funciona,
mas polui a caixa no primeiro contato.

**Correção (decisão de produto):** ou fundir o CTA de confirmação **dentro** do
boas-vindas (1 e-mail com botão "confirmar e-mail") e dropar o verify separado no
signup, ou manter os dois (verify continua disponível via "reenviar"). Deixar
como está é aceitável; anotar a decisão.

---

## Revisão de código (2026-07-12, commit `9584095`)

`code-review high` sobre o próprio trabalho achou 6 pontos, todos corrigidos:

| # | Sev | Correção |
|---|---|---|
| R1 | 🟠 | `AuthController`: notify pós-commit em try/catch próprio (não cai no rollBack) |
| R2 | 🟠 | Links de e-mail deslogados caíam no /login sem aviso → `redirectConfirmacao` + banner no /login |
| R3 | 🟠 | Resumo semanal exclui `deletion_requested_at` (LGPD) |
| R4 | 🟡 | `notify()` não aborta mais o recalcular (`enviarSemFalhar`) |
| R5 | 🟡 | `AlertaImediatoNotification` copia primitivos (não serializa o model) |
| R6 | 🟡 | `Blocos::etiqueta` default unificado (NAVY) |

## Revisão `max` das preferências (2026-07-13, commit `969c63f`)

`/code-review max` sobre a página de preferências (`e86daf3`) achou **7**, todos
corrigidos. Os 2 primeiros são bugs de correção que os testes não pegavam:

| # | Sev | Achado | Correção |
|---|---|---|---|
| M1 | 🔴 | **Resumo mensal perdia alertas**: janela fixa `subDays(30)`, mas o intervalo entre 1as-segundas é 28 **ou 35** dias — com 35 (02/03→06/04/2026), 5 dias de alertas não entravam em resumo nenhum | Janela **ancorada** em `users.ultimo_resumo_em` |
| M2 | 🔴 | **Cadência mensal sem idempotência**: `day <= 7` é "1ª semana", não "1ª segunda" — só funcionava porque o cron é Monday-only; run manual num dia 1-7 disparava pra todos os mensais, e de novo no run seguinte | Guarda por `ultimo_resumo_em` (mensal 1×/mês civil, semanal 1×/6d), independente do schedule |
| M3 | 🟠 | `campo` como array → `(string)` cast → ErrorException → **HTTP 500** | `is_string` antes de usar como chave → 422 |
| M4 | 🟠 | Toggles eram `<span>` com onclick → **inacessíveis por teclado**; `<label>` não propagava clique | `<input type=checkbox class=sr-only>` + trilho decorativo |
| M5 | 🟡 | SPA buscava `/js/configuracoes.js` (404) | `configuracoes: null` em `_spaScriptOverrides` |
| M6 | 🟡 | `configuracoes()` montava `recursos`/`preferencias`/`resumo` + query `empresaPropria()` que a view não usa | removido |
| M7 | 🟡 | `Carbon::setTestNow()` resetado no fim do corpo → relógio vaza se um assert falhar | `afterEach` |

**Semântica final do `--force`:** reenvia com a janela **nominal** (a âncora deixaria a
janela vazia num reenvio imediato) e **não move a âncora** — um teste manual não pode
suprimir o envio real do ciclo. Período vazio também não move a âncora.

## Plano de fases

- [x] **Fase 1 — Destravar prod (F1). ✅ FEITO 2026-07-12 (commit `dfaba5b`).**
      Command `alertas:marcar-notificados-existentes` (idempotente, `--dry-run`) +
      **rodado em prod: 31 marcados (29 alta/média), 0 pendentes**. 4 testes. O
      `recalcular` diário não dispara mais e-mail de alerta antigo.
- [x] **Fase 2 — Segurança (F2). ✅ FEITO 2026-07-12 (commit `603ce0e`).**
      `email_verified_at` fora do `$fillable`; `AdminAcaoService::criarUsuario`
      passou a setar via `forceFill` (o toggle admin dependia do fillable — teria
      re-quebrado; o update já usava forceFill). 5 testes (mass-assign bloqueado +
      admin OK). Descoberta: minha adição na fase 3 tinha, de brinde, consertado um
      bug latente onde o toggle admin era silenciosamente descartado — preservado.
- [x] **Fase 3 — Anti-flood (F3). ✅ FEITO 2026-07-12 (commit `a1fbee2`, Opção A).**
      `recalcular` coleta os notificáveis (try/finally, reset por usuário) e
      descarrega: 0→nada, 1→`AlertaImediatoNotification`, 2+→`AlertaDigestNotification`
      (exposição somada + lista priorizada, top 8). `registrarAlertaMonitoramento`
      (1-a-1) segue imediato. `notificado_em` marcado na coleta. 5 testes.
- [x] **Fase 4 — Robustez da logo (F4). ✅ FEITO 2026-07-12 (commit `e80a04b`).**
      `WeakMap` keyed pelo `$message` no `Blocos::logoSrc` (era `spl_object_id`,
      reciclado no worker). 3 testes (memo 1×, isolamento entre mensagens, fallback).
- [x] **Fase 5 — Cobertura de tema (F5). ✅ FEITO 2026-07-12 (commit `4a13729`).**
      `TemaEmailTest` renderiza as 11 notifications + o Mailable pro MIME final (array
      transport) e trava por e-mail: navy/dourado + wordmark, logo por CID (1 anexo),
      `color-scheme: only light` + `linear-gradient`, assunto pt-BR sem vazamento da
      cópia em inglês. 45 testes — regressão de tema agora falha o CI.
- [x] **Fase 6 — Polimento (F6/F7/F8). ✅ FEITO 2026-07-12.**
      - **F7** (código): rota `verification.notice` registrada preventivamente
        (redireciona perfil/login) — se alguém adicionar o middleware `verified` no
        futuro, não dá mais 500. 1 teste.
      - **F6** (decisão, sem código): `config/mail.php` já tem
        `message_stream_id => env('POSTMARK_MESSAGE_STREAM_ID')`. A stream default
        `outbound` do Postmark **é** transacional — todos os e-mails atuais são
        transacionais, então nenhuma ação é necessária. Setar
        `POSTMARK_MESSAGE_STREAM_ID` só se um dia o resumo semanal virar "broadcast"
        (stream separado protege reputação). Não bloqueia nada.
      - **F8** (decisão, sem código): signup manda 2 e-mails (boas-vindas + verificação).
        **Mantido de propósito** — é o padrão de mercado (welcome de onboarding +
        verify transacional são coisas distintas); o verify também é acessível pelo
        badge/reenviar no perfil. Fundir não vale a complexidade.

## Operacional (fora do código, pré-requisito do ligamento)

- **Worker de pé** (`queue:work`, fila `database`) — sem ele nenhum e-mail sai
  (todos são `ShouldQueue`).
- **Scheduler de pé** — o resumo semanal depende do cron.
- **F1 rodado** antes de o `alertas:recalcular` diário bater com Postmark ligado.

## Decisões em aberto

- F3: Opção A/B/C (recomendo A).
- F8: fundir ou manter os dois e-mails de signup.
- Resumo semanal: transacional ou broadcast no Postmark (afeta F6)?

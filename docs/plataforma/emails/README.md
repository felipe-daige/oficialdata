---
status: concluido
atualizado: 2026-10-17
owner: Felipe / Claude
tags: [plataforma, emails, verticais]
---

# E-mails transacionais

> **Status:** entregue (2026-07-12) — 5 fases fechadas; em hardening
> **Última auditoria:** 2026-08-31 — enumeração refeita (12 → 21 e-mails ao usuário) e
> **filtro por vertical** plugado no gate. Ver [`disparos.md`](disparos.md).
> **Owner:** Felipe / Claude
> **Backlog:** `docs/backlog.md` (linhas 10/11/12 da tabela "Falta construir")
> **Design original:** `docs/superpowers/specs/2026-07-01-emails-transacionais-design.md`
> **Commit da entrega:** `8008776` (fases 3-5 + rebrand do tema)

## Contexto

Toda a comunicação transacional do OficialData sai por `Notification` +
`MailMessage`, renderizada pelo tema Markdown customizado (marca navy + acento
dourado). Transporte: **SMTP da Hostinger** em prod (`smtp.hostinger.com:587`,
STARTTLS — a 465 está bloqueada na saída da VPS; remetente
`contato@oficialdata.com.br`), Mailpit em dev. Fila `database` (worker
existente). As 5 fases do design 2026-07-01 estão entregues:

| Fase | Entrega |
|---|---|
| 0 | Transporte + tema + Mailpit |
| 1 | Redefinir senha |
| 2 | Pagamentos MP (compra, recarga, assinatura renovada/falhou) |
| 3 | Verificação + troca de e-mail (`MustVerifyEmail` soft) |
| 4 | Boas-vindas |
| 5 | Alertas imediatos + resumo semanal |

## Arquitetura (estado atual)

- **Notifications** (`app/Notifications/`): 24 classes `ShouldQueue` (19 ao usuário +
  5 de plantão ao admin), incluindo os 2 nativos sobrescritos (`ResetPassword`/`VerifyEmail`).
  Eram 9 em 2026-07-12 — a matriz de [`disparos.md`](disparos.md) tem a lista fechada.
- **Blocos de marca** (`app/Support/Mail/Blocos.php`): fonte única de cor/HTML —
  `etiqueta`, `hero`, `placar`, `passos`, `ficha`, `destaque`, `listaAlertas`,
  `chipSeveridade`. Estilo sempre inline (cliente de e-mail descarta `<style>`).
- **Tema** (`resources/views/vendor/mail/*` + `vendor/notifications/email.blade.php`):
  header slim preso a 600px, logo por CID (de `resources/mail-assets/`, porque
  `public/binary_files/` não é bind-mount).
- **Motivo do envio (rodapé)**: o rodapé fecha com a frase de LGPD, e o texto padrão afirma
  que quem lê **tem** conta na OficialData. No convite de equipe isso é falso — o
  destinatário é justamente quem ainda não tem. A notification sobrescreve a frase com
  `$mail->viewData['motivo']`, que desce como prop pela cadeia
  `notifications/email.blade.php` → `mail/html/message.blade.php` → `footer.blade.php`
  (componente anônimo não enxerga `viewData` sozinho). Sem `motivo`, o texto padrão continua.
- **Gate de alertas**: `AlertaCentralService::upsertAlerta` → `notificarSeRelevante`
  (choke point único; `notificado_em` = guarda anti-reenvio diário). Desde 2026-08-31 ele
  também consulta `CatalogoAlertas::serveAVisao()`: alerta que não é da área de quem recebe
  fica na Central e no resumo, **mas não vira e-mail** — exceto o de `categoria =
  monitoramento`, que é serviço contratado e passa em qualquer visão. Regras completas na
  seção "A vertical decide quem recebe" de [`disparos.md`](disparos.md).
- **Resumo periódico**: `ResumoSemanalService` + comando `alertas:enviar-resumo-semanal`
  (agendado seg 08:00). Conteúdo, placar e cópia são **da vertical** de quem recebe; alerta de
  monitoramento já entregue pelo canal próprio não é recontado (era a duplicata das 07h/08h de
  segunda).

Detalhe de decisões duradouras: memory `project-emails-transacionais`.

## Como inspecionar visualmente (sem enviar)

Há um chromium na máquina. Fluxo usado no desenvolvimento (scripts em scratchpad):

1. `preview.php <Notification>` renderiza a notification, troca `cid:` por data-URI
   e grava `/tmp/preview.html` no container.
2. `chromium --headless --screenshot` gera o PNG pra leitura.

Enviar de verdade pro inbox: `Notification::route('mail', $email)->notifyNow(...)`
(fura a fila) ou `$user->notifyNow(...)` com user em memória (`exists=true`).
**Links ficam quebrados** (user id fictício) — serve pra layout/copy, não pra clicar.

## Roadmap de disparos — ver `disparos.md`

[`disparos.md`](disparos.md) é a matriz canônica de **todo** e-mail: quando dispara,
de onde no código, e o teste que trava o gatilho. Enumerada por `grep` de todos os
`->notify(`/`Mail::to` — todo disparo tem teste de gatilho.

## Hardening — ver `hardening.md`

Auditoria pós-entrega (2026-07-12) achou pendências reais (1 bloqueia o ligamento
em prod). Plano de fases e checkboxes em [`hardening.md`](hardening.md).

## Log de progresso

- 2026-10-17 — Resumo de certidões preserva dados, resultados e datas, sem preço, tabela,
  gratuidade ou valores de saldo; trata também os textos antigos. Digest/anexos: 44 testes
  aprovados; prévias desktop/celular claro/escuro revisadas, sem envio real.

- 2026-10-17 — Resumo de certidões anexa comprovantes da fonte quando há apontamento ou
  regularização; PDF único ou pacote identificado até 15 MB, também no WhatsApp, sem alterar
  originais. [Contrato e testes](../../produtos/consulta-cnpj/monitoramento-continuo/renovacao-avisos.md#comprovantes-anexos--17102026).
- 2026-07-12 — Fases 3/4/5 entregues + rebrand do tema (commit `8008776`). Design
  100% fechado. Auditoria de hardening aberta (`hardening.md`).
- 2026-08-31 — Sanitização: enumeração refeita (a matriz declarava 12 e-mails ao usuário e eram
  21), gate de e-mail passou a ler `CatalogoAlertas::serveAVisao()`, resumo periódico virou
  por-vertical (cópia + placar + piso de relevância) e parou de recontar o que o resumo de
  monitoramento das 07h já entregou. Testes: `tests/Feature/Emails/VerticalDoEmailTest.php`
  (12 casos) + 3 casos novos em `ResumoSemanalVisualTest`.
- 2026-09-16 — 🔴 **Os 4 e-mails que entregam resultado passaram a levar a RESSALVA DE LEITURA de
  cada fonte.** Antes nenhum levava: a ressalva morava só no chip da vitrine, e os e-mails recebem
  `chave` + `status`. O pior era a **certidão pronta**, que estampava *"Negativa · Nada consta contra
  o documento consultado na base do órgão"* em cartão grande sobre uma certidão do TJMG que cobre
  UMA das 298 comarcas. Mecanismo: campo `leitura` (frase curta, pós-compra) no próprio chip de
  `advocacia.catalogo_fontes`, lido por `App\Support\RessalvaDeLeitura` (fonte única, molde do
  `FonteSemVeredito`) e renderizado por `VereditoFonte::linhaComRessalva()` ("· ver ressalva" na
  linha) + `Blocos::ressalvas()` (bloco âmbar "Como ler estes resultados"). O cartão e o assunto
  deixam de dizer "nada consta" seco quando há ressalva. 24 frases em 18 fontes (TJDFT, TJMG, TJSP,
  MPSP, TJRS, TJAL). ⚠️ Achado no render a 400px, **anterior a esta mudança**: o rótulo da
  `Blocos::ficha` era `white-space: nowrap` e, com nome de fonte longo, empurrava o VEREDITO para
  fora da tela — no celular nenhuma linha mostrava "Negativa". Hoje só rótulo curto (≤ 20) não
  quebra. Testes: `tests/Unit/Support/RessalvaDeLeituraTest.php` +
  `tests/Feature/Emails/RessalvaNosEmailsTest.php`.

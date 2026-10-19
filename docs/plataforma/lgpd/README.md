---
status: em-andamento
atualizado: 2026-10-19
owner: OficialData
tags: [plataforma, lgpd]
---

# LGPD — Conformidade

## Reaceite pessoal em conta compartilhada — 19/10/2026

- [x] `RequireCurrentTerms` consulta o ator de `AccountContext`, preservando o aceite individual mesmo quando os fluxos de dados recebem o dono da conta. Um membro em dia com dono defasado entrava em loop entre `/app/dashboard` e `/app/reaceite`; o dono continua obrigado a aceitar em seu próprio acesso.

Log: 19/10/2026 — Incidente de redirecionamento em assento corrigido; regressão reproduzida antes da mudança e aprovada depois, 55 testes/614 asserções de reaceite e portal API e Pint aprovados. Gate conferido no container de produção com os registros afetados, sem alterar consentimentos; retomada no navegador da usuária ainda depende de novo acesso.

## Reaceite na entrada API — 18/10/2026

- [x] Pendência de termos conserva a entrada canônica da API antes do interstitial; conclusão ou versões já em dia retornam por `/entrar` com destino filtrado e novo estado. Plataforma conserva o dashboard após aceite comum. Leitura/aceite por documento, trilha e exigência integral preservados. O gate antecipado de `ResolveAccountContext` delega somente `app.api.conectar` a `RequireCurrentTerms`, já aplicado na passagem.
- [x] 93 testes/614 asserções de portal/login/segurança/senha/reaceite e Pint aprovados, incluindo senha e termos na mesma entrada. [Contrato e limites](../api/area-isolada.md#retorno-à-api-depois-de-senha-e-termos--18102026).

Log: 18/10/2026 — Aceite concluído a partir da API retorna ao portal sem perder o destino solicitado.

## Banner mobile — 17/10/2026

- [x] Polimento visual: margens menores e Aceitar/Recusar opcionais lado a lado em 320/390 px, com áreas de toque iguais e pelo menos 44 px. Texto, armazenamento da decisão e bloqueio dos scripts opcionais até o aceite preservados. Tema continua no contrato global existente.

Log: 2026-10-17 — Banner compactado durante os polimentos da landing; presença validada em `CookieConsentTest`, seis cenários de controles em 320/390/1440 px claro/escuro, contraste/foco e persistência de aceite/recusa após reload. Analytics externos bloqueados no teste. Capturas e scripts em `assets-privados/criativos/landing-home-2026-10/polimento-qa/`. Limites: Chromium headless, sem aparelho físico.

## Leitura dos PDFs — 14/10/2026

- [x] Comprovante de consentimento: número de eventos primeiro e trilha em três colunas, preservando campos e datas no fuso operacional. [Inventário, evidências e limites](../../produtos/relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


Centraliza o que existe e o que falta para conformidade LGPD da OficialData.

## Fase 1 — Entregue (2026-05-16)

- Termos de Uso reescritos com identificação do controlador, definições, planos, suspensão, foro de Dourados/MS.
- Política de Privacidade reescrita com encarregado, papel de controlador/operador, bases legais por finalidade, lista nominal de sub-operadores, retenção por categoria, direitos do titular e canal ANPD.
- Banner de cookies em `landing_page/partials/cookie-consent.blade.php`, com Aceitar opcionais / Recusar opcionais e decisão sem prazo de expiração em `localStorage` (`od_cookie_consent`). ⚠️ **Não existe rota `/cookies`**; as páginas legais públicas são `/termos` e `/privacidade`, e o texto para o leitor em modal sai de `/legal/{documento}/conteudo`.
- O banner é um painel discreto e não modal. Os scripts de Meta Pixel e Google (GA4/Ads) só carregam depois de `accepted`, quando configurados em `config/tracking.php`.
- Signup com consentimento granular: dois checkboxes obrigatórios separados (Termos / Privacidade), mini-resumo LGPD acima.
- Link "Cookies" no rodapé do layout público.
- Spec: `docs/superpowers/specs/2026-05-16-lgpd-fase-1-design.md`. Plano: `docs/superpowers/plans/2026-05-16-lgpd-fase-1.md`.

## Fase 2 — Centro de privacidade ENTREGUE (2026-06-16), resto pendente

**✅ Entregue (commit `4c092c1`, branch `feat/xml-decidir-depois-auto-cliente`, 7 testes verdes):**
Centro de privacidade autenticado em **`/app/privacidade`** (`PrivacidadeController`) — link no menu do usuário:
  - Ver consentimentos ativos (termos + marketing).
  - Revogar marketing (colunas `marketing_opt_in*` existentes).
  - Exportar os próprios dados (DSAR) em JSON: perfil, consentimentos, saldo/transações + contagem da titularidade (dados de clientes administrados são contagem, não dados pessoais do titular).
  - Solicitar exclusão de conta: **flag `deletion_requested_at`** (coluna nova na `users`, ALTER aditivo aplicado em prod), idempotente, **nunca hard-delete** — processamento/anonimização off-line respeitando retenção fiscal. Cancelável enquanto pendente.

## Fase 2.1 — Trilha de consentimento ENTREGUE (2026-06-16)

**✅ Entregue (commit `1729232`, branch `feat/xml-decidir-depois-auto-cliente`, 13 testes verdes; suíte 878):**
Prova de consentimento auditável (LGPD art. 7/8):
- Tabela **`consent_logs`** append-only (`user_id, tipo, acao, valor, versao, ip, user_agent, created_at`), apensada à migration `2026_01_14_000002` (guard `hasTable`) + `CREATE TABLE` aplicado em prod.
- **`ConsentLog`** model (consts de tipo/ação, `UPDATED_AT=null`) + **`ConsentLogService::registrar()`** como ponto único (trunca UA p/ 500 chars).
- **`config/legal.php`** = fonte única das versões vigentes dos documentos (`terms_version`/`privacy_version` = `'1.0'`); cada evento carimba a versão vigente.
- **Wiring** nos eventos que já existiam: signup (`AuthController` → termos+privacidade sempre, marketing só quando opta) e centro de privacidade (revogar marketing, solicitar/cancelar exclusão), todos com IP/UA.
- **Centro de privacidade**: seção "Histórico de consentimentos" (lista os eventos) + a trilha entra no DSAR JSON (`trilha_consentimento`).

## Fase 2.2 — Re-aceite forçado + CSV + anonimização ENTREGUE (2026-06-17)

**✅ Entregue (branch `feat/xml-decidir-depois-auto-cliente`, 15 testes verdes; suíte 893):**
- **Re-aceite forçado por versão**: colunas `users.terms_version`/`privacy_version` (migration `0001_...users` + ALTER no prod, **backfill dos existentes p/ `'1.0'`** → ninguém é forçado agora). Middleware FQCN **`RequireCurrentTerms`** no grupo `auth` — em GET full-page com versão defasada redireciona pro interstitial standalone `/app/reaceite` (`TermosReaceiteController`). **Não intercepta AJAX/POST** (não quebra o SPA; pega no próximo full-load). O aceite re-carimba versão + `terms_accepted_at` e grava na trilha `consent_logs`. `config/legal.php` é a fonte da versão vigente.
- **Export CSV** da trilha de consentimento (`/app/privacidade/exportar-csv`), além do JSON.
- **Comando `lgpd:processar-exclusoes`** (`--force`, `--apos-dias=N`): dry-run por padrão (só lista); com `--force` anonimiza a PII do titular (nome/e-mail/telefone/CNPJ/empresa…) + desabilita login (`anonimizado_em`), **preservando dados fiscais** (clientes/SPED/XML).

## Fase 2.3 — Anonimização da empresa própria + scheduler dry-run ENTREGUE (2026-07-12)

- **`lgpd:processar-exclusoes --force` agora anonimiza também a EMPRESA PRÓPRIA** do titular (o cliente `is_empresa_propria`): documento (placeholder por-id — coluna NOT NULL + UNIQUE `(user_id, documento)`), razão social/nome/nome fantasia, e-mail, telefone, endereço completo, IE, `cnpj_matriz`, e **`qsa`** (nomes/CPFs de sócios = PII de terceiros). Mantém os campos fiscais-estatísticos que não identificam pessoa (UF, município, porte, CNAE, regime, situação). Tudo dentro de uma `DB::transaction`.
- **A carteira ADMINISTRADA (demais `clientes`) é deliberadamente preservada** — dado de terceiros com retenção fiscal legal. Decisão do usuário 2026-07-12: escopo = só empresa própria.
- **Scheduler em DRY-RUN** (`routes/console.php`, diário 05:30, **sem `--force`**): só lista/loga quem seria anonimizado, dá visibilidade sem mutar prod. A anonimização real continua manual (`--force`) de propósito — é irreversível. Decisão do usuário 2026-07-12.
- Testes: `ProcessarExclusoesCommandTest` (+2: empresa própria anonimizada, carteira administrada intocada). Suíte Lgpd 39✓.

**Pendente (fase 2.4+):**
- Gap conhecido do re-aceite: sessão SPA já aberta no momento do bump só é pega no próximo full-load (aceitável p/ evento raro). Se quiser bloqueio imediato, fazer o SPA tratar um header/409 do middleware.
- Avisos contextuais LGPD em formulários públicos (`/agendar`, lead capture do banner).
- Bloqueio efetivo de scripts de terceiros via `data-consent` quando entrar GA/Pixel.
- DPIA/RIPD por operação de tratamento; substituir placeholders de sub-operadores na Política.
- Avisos contextuais LGPD em formulários públicos (`/agendar`, lead capture do banner) — explicação curta + link à política.
- Bloqueio efetivo de scripts de terceiros via `data-consent` quando entrar Google Analytics, Meta Pixel etc.
- DPIA/RIPD documentado por operação de tratamento (XML, SPED, consultas InfoSimples, lead capture).
- Substituir os placeholders `[a confirmar antes da publicação definitiva]` na Política de Privacidade (seção 7, sub-operadores) com os provedores reais de hospedagem e e-mail transacional.

## Fase 2.5 — Redesign do centro de privacidade + comprovante PDF (2026-08-08)

Reforma de UI/UX de `/app/privacidade` (a tela ocupava `max-w-4xl` numa página de `max-w-7xl` e
empilhava tudo numa coluna só) mais duas lacunas funcionais que o layout escondia.

**Layout** — `max-w-7xl` na época (`w-full` desde 2026-08-16), grid 12 colunas (`lg:col-span-7` conteúdo / `lg:col-span-5` ações):

- Cabeçalho com eyebrow + card **Situação** (documentos legais · marketing · conta), que responde
  as três perguntas da tela sem rolagem.
- **Pedido de exclusão pendente virou banner no topo** — antes só aparecia dentro do último bloco
  da página, e é estado da conta inteira.
- **Dados desta conta** saiu da tela em 2026-08-17; contagens de volume administrado continuam nas exportações.
- Direita: Exportar · Outros direitos do titular (canal de contato + ANPD) · Exclusão de conta.

**Correções de conteúdo:**

- `Sem registro de aceite` fundia dois estados diferentes. Agora são três, e cada um com a ação
  certa: **Em dia** · **Desatualizado** (versão carimbada ≠ `config('legal.*_version')` → link pro
  `/app/reaceite`) · **Sem registro** (conta anterior à trilha; nada a fazer, e o texto diz isso).
  Termos e Política aparecem em linhas separadas, cada uma com versão aceita × vigente.
- **Marketing deixou de ser mão única.** Só existia `marketing/revogar`: quem revogava (ou nunca
  optou no signup) não voltava atrás pelo produto. Nova rota `POST /app/privacidade/marketing/conceder`
  (`concederMarketing`), com registro na trilha (`tipo=marketing`, `acao=aceite`, versão vigente da
  Política). LGPD art. 8º, §5º — consentimento é revogável **e** renovável.
- **Histórico não some mais quando está vazio** — some o card era não dizer se não houve eventos ou
  se o produto não registra nada. Empty state explica que conta anterior à trilha não tem registro
  retroativo. O teste que fixava o comportamento antigo (`assertDontSee`) foi invertido de propósito.
- Trilha ganhou filtro por tipo (chips, `style.display` — `[hidden]` perde pra utilitário de layout
  no Tailwind v4), cor por ato, tempo relativo em **pt_BR** (`app.locale` é `'en'`: o
  `diffForHumans()` saía "1 month ago") e rodapé dizendo quantos de quantos.
- Exclusão de conta trocou `window.confirm()` por **modal com confirmação digitada** (`EXCLUIR`).
  Server-side segue permissivo de propósito — o pedido é reversível e a trava é de atenção, não de
  autorização.

**Comprovante PDF** (`GET /app/privacidade/exportar-pdf` → `exportarPdfTrilha`):

`resources/views/reports/lgpd-trilha-consentimento.blade.php` no padrão compartilhado
(`reports.layout`): identificação do titular · situação vigente dos 4 consentimentos · trilha
completa (sem o teto de 50 da tela) · volume administrado · hash de integridade no rodapé
(`PdfReport::hashDocumento`, sobre identificadores e não sobre a hora de emissão — reemitir dá o
mesmo hash).

- Divisão de papéis das três exportações: **PDF** = documento que o titular arquiva/apresenta;
  **JSON** = portabilidade legível por máquina (art. 18, V); **CSV** = a mesma trilha em planilha,
  rebaixado a link de texto no card (não sumiu — rota e teste seguem vivos).
- `pdfExecutivo => false`: comprovante de um direito do titular não leva selo de entregável
  comercial.
- ⚠️ **A marca d'água do plano Free continua valendo neste PDF** — a regra é global no
  `AppServiceProvider` (`View::composer('reports.layout')`) e diz explicitamente que controller
  nenhum a remove. Decisão comercial em aberto: um comprovante de direito LGPD sair estampado com
  "assine para remover" é discutível; mudar isso exige exceção no composer, não no controller.
- `App\Support\UserAgentResumo::curto()` resume o UA para a coluna Dispositivo (o UA cru rendia 5
  linhas por registro). O valor cru continua íntegro no `consent_logs`, no CSV e no JSON — o resumo
  é só apresentação.

Testes: `CentroPrivacidadeTest` (+3: conceder marketing, PDF com trilha, PDF sem trilha) e
`ConsentHistoricoTest` (empty state). Suíte `tests/Feature/Lgpd` 53✓.

## Fase 2.6 — Leitura e aceite dentro do produto (2026-08-08)

Spec dedicada: [`leitura-e-aceite-no-modal.md`](leitura-e-aceite-no-modal.md).

Termos e Política passam a ser lidos e aceitos **dentro** do OficialData, no leitor em modal
(`<x-legal-leitor />`). `/termos` e `/privacidade` viram superfície só pública.

- **`App\Support\DocumentoLegal`** é o registro único (slug → título, texto, versão, coluna do
  `users`, tipo na trilha). O TEXTO saiu das blades da landing para
  `resources/views/legal/conteudo/*` — página pública e modal incluem o **mesmo parcial**.
- **Aceite é por documento** (`AceiteDocumentoService`): coluna própria, linha própria na trilha.
  O interstitial lista só o pendente e **recusa aceite parcial**.
- **Read gate** no modal pós-cadastro e no interstitial (no formulário de signup **não** — ver a
  decisão revista no fim deste arquivo). O gate é **um botão que nunca fica inerte**: `Continuar
  lendo` avança o texto, `Li e concordo` confirma. A primeira versão (checkbox travado + botão
  travado) foi relatada como "os botões não funcionam" — dois cliques sem resposta.
- **Versões subiram para 1.1** (`legal.terms_version` / `legal.privacy_version`, vigência
  2026-08-08) porque o texto mudou. Isso dispara re-aceite para todos; segurar em prod é
  `LEGAL_TERMS_VERSION=1.0` / `LEGAL_PRIVACY_VERSION=1.0` no `.env`.

- **GUI do interstitial refeita:** "O que mudou" por documento (`legal.*_novidades`), card inteiro
  como gatilho do leitor (clique e teclado), barra de progresso, estado verde por card e motivo
  sob o CTA travado. Ao subir versão, TROCAR os itens de `*_novidades`.

Testes: `LeituraDocumentosLegaisTest` (11 novos) + `ReaceiteTermosTest` (+5). Suíte
`tests/Feature/Lgpd` 68✓ (211 assertions).

## Operacional contínuo

- Manter `docs/lgpd/sub-operadores.md` atualizado quando trocar provedor (hospedagem, e-mail, gateway).
- Atualizar o texto do banner e a Política de Privacidade quando adicionar/remover qualquer cookie ou script de terceiro.
- Atualizar a data de "Última atualização" e (na Fase 2) incrementar a versão sempre que houver mudança material em Termos ou Privacidade.
- E-mail `contato@oficialdata.com.br` precisa ter monitoramento ativo para responder direitos do titular em até 15 dias (Art. 19).

## Cobertura de testes (Fase 1)

- `tests/Feature/Lgpd/CentroPrivacidadeTest.php` — GET das 3 páginas + marcadores LGPD essenciais (4 testes).
- `tests/Feature/Lgpd/ConsentLogWiringTest.php` — validação granular dos checkboxes + view (4 testes).
- `tests/Feature/Lgpd/CookieConsentTest.php` — presença do banner na landing pública e do link para a Política de Privacidade (1 teste). Não testa `/cookies`, que não existe.

Total Fase 1: 9 testes verdes (52 assertions).

## Decisões registradas

- **Não forçar scroll-to-bottom no aceite — REVISTO na fase 2.6 (2026-08-08).** Segue valendo **no
  formulário de signup**: lá o checkbox continua livre, para não pôr fricção no funil (LGPD exige
  consentimento "livre, informado, inequívoco e específico", Art. 5º, XII — checkbox desmarcado por
  padrão + texto acessível satisfaz). O gate de rolagem entrou onde não custa conversão e onde a
  prova importa: **modal pós-cadastro (etapa 2)** e **interstitial de re-aceite**. É o que separa
  "havia um link" de "o texto foi apresentado".
- **`terms_accepted_at` permanece como única coluna** no `users` durante a Fase 1. Log granular por tipo/versão/IP entra na Fase 2 com `consent_logs`.
- **Banner não bloqueia o conteúdo** (sem cookie wall). Alinhado à orientação da ANPD.
- **Consentimento de opcionais:** `accepted` libera o carregamento de Meta Pixel e Google (GA4/Ads) quando configurados; `rejected` mantém esses scripts bloqueados. O evento de aceite é `od:cookie-consent-accepted`.

## Ajustes da interface

- [x] Situação com três painéis responsivos e exportação em botão único com modal na rota `/app/perfil/privacidade`.

## Log de progresso

- 2026-10-16 — **Termos v1.2** (vigente 16/10, re-aceite de todos): empresa responsável, preços com aviso de 30 dias, planos e assinaturas, saldo pré-pago, recarga automática, cancelamento no fim do período pago, arrependimento de 7 dias, nota fiscal e foro. Motivo imediato: análise da tokenização no Asaas. A versão entrou no config em cache trocando só as chaves `legal.*` em `app-1` (outras sessões tinham config pela metade); o próximo `config:cache` lê a mesma fonte. Interstitial e textos conferidos claro/escuro, 1280/390.

- 2026-10-05 — Situação com badges por estado e orientação de reaceite na tela; card compacto com botão Exportar meus dados e modal JSON/PDF/CSV com cores por formato e descrições sem truncamento.

- 2026-10-04 — Banner redesenhado como painel claro e compacto, com botões de escolha explícitos e texto alinhado ao tracking de análise e publicidade; documentação corrigida conforme o código vigente.
- **Foro de Dourados/MS, ressalvado o do consumidor** (Termos v1.2, decisão do dono em 2026-10-16; antes era sem ressalva). Empresa nos Termos: F. D. D. Serviços Ltda., CNPJ `Marca::cnpj()` (o e-CNPJ e o Asaas mostram `F D D SERVICOS LTDA`).

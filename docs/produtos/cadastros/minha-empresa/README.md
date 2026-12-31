---
status: concluido
atualizado: 2026-12-22
owner: Felipe + Claude
tags: [produtos, cadastros, minha-empresa]
---

# Minha Empresa — redesign (cockpit fiscal da empresa própria)

> **Status:** concluído (2026-07-15) — cockpit reestruturado em fluxo vertical e validado em desktop/mobile.
> **Owner:** Felipe + Claude
> **Backlog:** `docs/backlog.md` → "Minha Empresa redesign"

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|
| 🧊 `congelado` | [`selecao-card-principal.md`](selecao-card-principal.md) | Histórico: seleção da empresa principal pelo card — fluxo REMOVIDO em 2026-07-15 |

## Contexto

`/app/minha-empresa` é hoje uma página rasa: certidões, KPIs básicos, alertas ad-hoc e certificado A1. Inversão constatada: o perfil de um cliente comum (`clientes/show.blade.php`) é mais rico que o da própria empresa do usuário — e `DashboardController::clienteDetalhes` **redireciona** a empresa própria pra cá, barrando-a do perfil rico. Decisão (2026-07-05): redesign completo — a página vira o cockpit fiscal da empresa própria, reusando os serviços que já alimentam os perfis de cliente/participante.

**Bug corrigido antes do redesign (commit `0584f2e`, independente):** pós-cutover, consulta com alvo cliente grava `ConsultaResultado.cliente_id` e score em `participante_scores.cliente_id`; a página lia só o antigo lado Participante → tudo "NÃO CONSULTADO". Desde 2026-07-23, Cliente e Participante são identidades mutuamente exclusivas e a empresa própria usa somente o Cliente.

## Estado atual

- Controller: `app/Http/Controllers/Dashboard/MinhaEmpresaController.php` (index, historico, salvarCertificado, removerCertificado).
- View: `resources/views/autenticado/minha-empresa/index.blade.php` — ~147 linhas de `@php` com classificação de badge feita na mão (não usa `CertidaoBadge`).
- Dados: empresa própria é somente Cliente; o GET nunca cria Participante espelho. `totalNotas`
  usa a base unificada XML + EFD.

## Design aprovado (estrutura da página, cima pra baixo)

1. **Header** — nome, CNPJ, badges situação/regime + **badge de monitoramento** no alvo Cliente. A empresa própria é estrutural e não pode ser trocada pela UI.
2. **KPI strip** — Score (cores corrigidas: ALTO ≠ MÉDIO), Situação, Saldo, Base monitorada (**notas = XML + EFD**).
3. **Compliance** — certidões classificadas por `App\Support\CertidaoBadge` (canônico) + link de comprovante por linha quando existir; "última consulta" sai da tabela e vira metadado no header do card; alertas mantêm motor local por ora. **CNDT permanece** — remoção é task separada já planejada (`project_remocao_cndt_trabalhista`).
4. **Movimentação & Análise Fiscal** — `ClienteMovimentacaoService::kpisEResumoParaPreview($empresa)` (mesmo preview do perfil de cliente).
5. **Top Produtos / CFOPs** — `TopMovimentacaoQuery::produtos/cfops` + partial `autenticado.monitoramento._movimentacao-listas`.
6. **Principais Negociantes** — contrapartes do ledger próprio, badge de risco, consultar inline. Bloco hoje vive inline em `monitoramento/participante.blade.php` (~linha 893+) → **extrair pra partial compartilhada**.
7. **Notas recentes** — `NotaFiscalService::listarUnificadas` paginada AJAX (padrão `notasAjaxUrl` do clienteDetalhes).
8. **Card Monitoramento** — status da assinatura + CTA "Monitorar minha empresa" quando não monitorada.
9. **Certificado A1** — mantém como está.
10. **Ações contextuais** — sem consulta → primário "Fazer 1ª consulta"; com consulta → "Atualizar" (link direto `/app/consultas?participante=`, sem passar pelo 301 de `/nova`); Histórico, Score, Baixar relatório.

## Transversais

- As ~147 linhas de `@php` da view migram pro controller (padrão do projeto).
- `dadosConsulta` morto sai do payload.
- Empty states com CTA: sem consulta → consultar; sem notas → importar EFD/XML.
- Redirect de `clienteDetalhes` pra cá **permanece** — esta página passa a ser a rica.
- Design System DANFE: badges sempre `style="background-color:#hex"` inline, nunca classe Tailwind de cor.
- SPA: links pra rotas `/app/*` com `data-link`; download sem `data-link`.

## Serviços/partials a reusar (nada novo de dados)

| Bloco | Fonte |
|---|---|
| Movimentação KPIs | `App\Services\Clientes\ClienteMovimentacaoService::kpisEResumoParaPreview` |
| Top produtos/CFOPs | `App\Services\Consultas\Fiscal\TopMovimentacaoQuery` |
| Notas unificadas | `App\Services\NotaFiscalService::listarUnificadas` |
| Negociantes | `App\Services\Consultas\ParticipanteFiscalResumoService` (relacionamentos) |
| Certidões | `App\Support\CertidaoBadge` |
| Score detalhado | `App\Services\RiskScoreService::detalhar` |
| Monitoramento | `App\Models\MonitoramentoAssinatura` (alvo cliente/participante) |

## Gaps / Plano de fases

- [x] Fase 1 — quick wins: CertidaoBadge no controller (`montarCertidaoLinhas`), totalNotas XML+EFD (`listarUnificadas`), cores do score (teste "score alto usa cor distinta do medio"), link direto `/painel` (ação contextual linha ~73 da view).
- [x] Fase 2 — lógica no controller (677 linhas; view com só 2 blocos `@php` pequenos) + ações contextuais ("Fazer 1ª consulta"/"Atualizar Consultas").
- [x] Fase 3 — seções fiscais: panorama via `ClienteFiscalResumoService::paraClientes` + partial `relacionamento-fiscal` (movimentação + top produtos/CFOPs), notas recentes `listarUnificadas` paginação AJAX (`notas-fiscais-card`).
- [x] Fase 4 — Negociantes: contrapartes dentro do partial `relacionamento-fiscal` compartilhado com o perfil de cliente.
- [x] Fase 5 — Monitoramento: badge MONITORADA no header (`MonitoramentoAssinatura` no Cliente) + card com CTA "Monitorar minha empresa".
- [x] Fase 6 — validado via render real da rota em prod (2026-07-05): todas as seções presentes (panorama, notas, monitoramento, comprovante, alertas reais FGTS vencida + CND Federal não concluída), Pint verde, 20 testes verdes. Falta apenas conferência visual no browser pelo usuário.
- [x] Fase 7 — refinamento visual do cockpit (2026-07-05): pares de grids com alturas acopladas substituídos por colunas independentes; dados cadastrais consolidados; alertas ocupam a lateral; monitoramento + certificado compartilham um painel 4/8 sem lacunas entre cards.
- [x] Fase 8 — substituir o grid assimétrico por um fluxo vertical estável: documento de identidade + faixa de indicadores, seções em ordem única, estados vazios no próprio bloco e gestão sem colunas acopladas.

## Testes

- Existente: `tests/Feature/MinhaEmpresaTest.php` (12 testes, inclui os 3 do bugfix cliente_id).
- Novos por fase: feature test por seção (dados presentes/ausentes), smoke 200 já coberto por `SmokeAuthenticatedPagesTest`.
- Rodar SEMPRE em `oficialdata-app-test-1` (nunca app-1; RefreshDatabase × prod).

## Decisões já tomadas

- Abordagem A (composição na própria página) — não matar o redirect nem dividir em 2 URLs.
- CNDT não sai aqui (task própria).
- Alertas continuam no motor local do controller (integração com motor central = depois).
- `is_empresa_propria` é definido apenas pela criação automática da conta; cockpit e CRUD de clientes não podem reatribuí-lo.
- Nenhuma migration nova; zero mudança de schema.

- [x] O cabeçalho oferece a consulta e o histórico da empresa própria.

## Log de progresso

- 22/12/2026 | Retirado o atalho “Baixar Dossiê” com a remoção do [PDF de cadastro](../perfil-cliente-participante/README.md#exportação-do-perfil).

- 2026-07-05 — composição visual refeita para eliminar espaços reservados por cards de alturas diferentes; breakpoint das colunas principais movido para `xl`; Blade, Vite e suíte `MinhaEmpresaTest` validados (20 testes, 53 asserções; 1 skip preexistente por configuração de sessão).
- 2026-07-15 — removidos “Alterar empresa”, tela/endpoint de seleção e mutação de `is_empresa_propria` pelo CRUD de clientes; ver [`remover-alteracao-empresa-propria.md`](remover-alteracao-empresa-propria.md).
- 2026-07-15 — revisão visual reaberta após reprovação do grid 7/5 e dos cards de KPI independentes; direção aprovada para implementação: fluxo vertical sem pareamento de alturas e com estados estáveis.
- 2026-07-15 — fase 8 concluída: removidos grid 7/5, cards de KPI independentes e painel de gestão 4/8; cadastro virou lista semântica + grupos retráteis, score/alertas/certidões mantêm posição com ou sem dados. Render revisado em 1440 px e 390 px; Blade/Vite/Pint verdes; `MinhaEmpresaTest` com 21 testes e 75 asserções verdes (1 skip preexistente).
- 2026-07-23 — removida definitivamente a criação/leitura do Participante espelho. Consulta,
  histórico, score e monitoramento da empresa própria usam somente o Cliente; ver
  [`../perfil-cliente-participante/identidade-exclusiva.md`](../perfil-cliente-participante/identidade-exclusiva.md).
- 2026-10-02 — **Empresa própria PF leva o nome da PESSOA.** O cadastro antigo gravava o campo
  "empresa" (nome do escritório) como nome do CPF da dona — ela não se reconhecia na lista de
  alvos e certidão de PF pedida para si sairia no nome do escritório. Regra única em
  `GarantirEmpresaPropria::nomes()` (usada também pelo `AuthController`): PF = `name` + `sobrenome`,
  escritório vai para `nome_fantasia`; PJ inalterado. Os 12 cadastros existentes foram corrigidos
  por `empresa-propria:corrigir-nome-pf --aplicar` (ensaio sem a flag; nome antigo que já era da
  pessoa fica o mais completo, sem fantasia). Estado anterior guardado em
  `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/backups-historicos/empresa-propria-nome-pf-antes-2026-10-02.json`.

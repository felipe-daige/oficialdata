---
status: concluido
atualizado: 2026-12-23
owner: Felipe
tags: [verticais, advocacia, feats, relatorio-pdf-do-processo]
---

# Relatório PDF do processo

> **Status:** F1–F5 entregues (F1/F2/F4/F5 em 2026-08-01, F3 em 2026-08-02) — **fechada**
> **23/12/2026:** individual e lote migrados para a Exportação de [`plataforma/pdf.md`](../../../plataforma/pdf.md#exportação).
> O recorte é o processo (número, vara, classe), a lista são os eventos do recorte por dia (prazos em "Pedem Atenção")
> e valores, onde tramita, partes e processos ligados vêm no fim. O lote acrescenta a coluna do número CNJ, a cobertura
> e as respostas da busca. A ressalva e o aviso das 5 últimas movimentações ficam na nota final. Os templates
> `reports/processo/*` saíram.
> **Owner:** Felipe
> **Índice:** [`README.md`](README.md)

## Contexto

O escritório presta contas ao cliente final. Hoje ele copia a tela, cola no e-mail e reescreve o
resumo à mão.

A infraestrutura já está pronta e paga: **dompdf está na imagem**, e há PDF executivo em vários
pontos (`AtualizacaoJudicialController::exportarPdf`, dossiê de clientes, alertas, BI, custo de
processo). O padrão visual dos PDFs vive em `docs/reports/pdf-executivo-redesign.md`.

E o conteúdo já existe: a linha do tempo unificada (`LinhaDoTempoProcesso`) é exatamente o corpo do
relatório.

## O produto

"Relatório do processo" que o advogado **repassa ao cliente final com a marca do escritório**. É o
tipo de entregável que faz o assinante justificar a mensalidade para o próprio cliente — e o que faz
o produto parecer caro sem custar nada a mais.

## Estado atual

**Entregue em 2026-08-01.** `App\Support\PdfReport::render` + layout `reports.layout`, como o
resto dos PDFs do produto.

- **A marca d'água foi REMOVIDA** dos PDFs executivos (decisão registrada em memory
  `project_pdf_executivo_redesign`) — **não reintroduzir**. O `reports.layout` ainda aplica marca
  d'água em conta Free por regra global do `AppServiceProvider`; isso é do layout, não desta feature.

## Plano de fases

- [x] **F1 — PDF do processo** (`GET /app/processos/{id}/relatorio.pdf`). Identificação, valor
      atualizado, onde tramita, partes, processos ligados e a linha do tempo. O corpo vive em
      `ProcessosController::pdfDeProcessos`, **fonte única do individual e do lote** — dois
      markups para o mesmo documento divergiriam, e o que divergiria primeiro é a ressalva.
- [x] **F2 — recorte por período e por tipo.** `?grupo=` e `?dias=` (30/90/180/365). Valor
      inventado cai em "trilha completa": o PDF nunca sai vazio por causa de query param forjado.
- [x] **F3 — valor atualizado na capa.** Duas seções, porque são duas perguntas: **Débito
      atualizado** (do `CalculoAtualizacao` salvo do processo, com juros, multa e honorários que o
      próprio advogado definiu) vem primeiro, e a **prévia** (`PreviaValorDoProcesso`, só correção
      monetária do valor da causa) fica abaixo. Sozinha, a prévia subestimaria o débito num
      documento que vai ao cliente final. O total é **recalculado**, nunca congelado: a série de
      índices continua sendo publicada depois que o usuário salvou. Honorários entram declarados e
      **fora** do total. Fonte de índices fora do ar derruba a seção, nunca o relatório.
- [x] **F4 — lote** (`GET /app/processos/relatorio-lote.pdf?alvo=participante:12`). Teto de 40
      processos, com aviso na capa quando trunca. **A chave é a canônica do acervo**
      (`participante:12` / `cliente:5`, via `alvoDaRequest`), não `?cliente=`: no acervo real os 50
      processos de produção estão vinculados ao PARTICIPANTE e nenhum ao cliente — uma versão só
      com cliente nunca dispararia. Parte inválida devolve 404, não o acervo inteiro.
- [x] **F5 — gate de export.** `RequiresEntitlement:export` sem formato = PDF universal (Free
      recebe com marca d'água pela regra global). Nenhuma permissão nova foi inventada aqui.

## Testes

`tests/Feature/Monitoramento/RelatorioProcessoPdfTest.php` — 16 testes / 40 asserções.

- [x] PDF gera para processo com trilha cheia e para processo **sem nenhum evento**.
- [x] Bytes de verdade (>1 KB), não só `assertOk` — que passaria com um PDF vazio.
- [x] Processo de outro usuário devolve 404 (escopo por `user_id`); sem sessão, redireciona.
- [x] Teor longo não estoura o layout (célula com `overflow-wrap:anywhere`).
- [x] O recorte por tipo aplicado na tela é o que sai no PDF.
- [x] A ressalva aparece no rodapé — verificado em 2/2 páginas do PDF real de produção.
- [x] Lote pela chave de participante E pela de cliente.
- [x] Lote de parte de outra conta, sem chave e com chave malformada devolvem 404.
- [x] Capa mostra o débito do cálculo salvo, com honorários fora do total e o critério declarado.
- [x] Sem cálculo salvo, a capa segue só com a prévia — sem bloco de débito.
- [x] Cálculo de outra conta com o mesmo número **não** entra no relatório.
- [x] PDF individual e em lote saem para plano SEM export. ⚠️ O item antigo pedia **403**, mas o
      gate `RequiresEntitlement:export` sem formato passa **de propósito**: PDF é universal e o
      Gratuito e Essencial recebem com marca d'água, virando canal de aquisição em vez de parede. O teste crava o
      comportamento real — um 403 aqui seria a regressão.

## Decisões já tomadas

- **Sem marca d'água.** Decisão registrada e vigente para todos os PDFs executivos.
- **Ressalva no rodapé de todas as páginas.** O mesmo aviso da tela ("serviço auxiliar, não
  substitui o Diário de Justiça, não é aviso oficial de prazo"). Fora do produto, o documento
  circula sozinho — a ressalva tem que viajar junto.
- **dompdf não roda Tailwind.** O CSS do PDF é próprio; não tentar reaproveitar as classes da view.

## Decisões em aberto

- Marca do escritório (logo/nome) no cabeçalho: exige upload de logo por conta, que hoje não existe.
  Fase 1 saiu com a identidade do OficialData, como previsto.
- Excel também? A trilha é tabular e `CsvExport`/openspout já existem. Provável, mas o PDF é o
  entregável que o cliente final lê.

## Log de progresso

- 2026-08-01 — doc aberto a partir da auditoria do corpus.
- 2026-08-02 — **F3 entregue.** A memória de cálculo saiu de dentro do
  `AtualizacaoJudicialController` para `App\Services\Correcao\MemoriaAtualizacao` — o relatório
  precisava do mesmo número, e dois lugares recalculando juros por conta própria divergiriam
  exatamente no valor que o escritório manda ao cliente. O controller passou a delegar.
- 2026-08-01 — **F1, F2, F4 e F5 entregues; F3 parcial.** Views `reports/processo/{individual,lote,
  _processo}`, recorte por grupo/período, lote pela chave canônica de parte e gate `:export`.
  Ressalva no rodapé de todas as páginas via `@section('rodape_nota')` novo no
  `reports/partials/_footer`. Validado em produção: processo 120 → **2 páginas / 129 KB**, ressalva
  em 2/2; lote do participante 1528 → **25 processos / 66 páginas / 789 KB**.
  12 testes em `tests/Feature/Monitoramento/RelatorioProcessoPdfTest.php`.
- 2026-12-23 — Individual e lote no esqueleto da Exportação (`ProcessosController::pdfDeProcessos` → `Exportacao::pdf`), sem
  `LimiteMemoria` de 1 GB: a lista sai em trechos com memória limitada. Testes reescritos para ler o texto do PDF.

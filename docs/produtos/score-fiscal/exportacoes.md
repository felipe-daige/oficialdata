---
status: concluido
atualizado: 2026-07-10
owner: Codex
tags: [produtos, score-fiscal, exportacoes]
---

# Exportações do Score Fiscal

> **Status:** concluído (2026-07-10)
> **Owner:** Codex
> **Backlog:** solicitação direta em 2026-07-10; área `Score Fiscal`

## Contexto

A tela `/app/score-fiscal` consolida CNPJs avaliados e ainda não consultados, mas não oferece um
arquivo para análise, compartilhamento ou acompanhamento fora do sistema. A exportação deve respeitar
o recorte atual da tela e remover apenas a paginação.

## Estado atual / Arquitetura

- Fonte: `participante_scores`, com alvo polimórfico informal por `participante_id` ou `cliente_id`.
- Filtros da tela: cliente, classificação e busca por CNPJ/razão social.
- A tela separa avaliados e não consultados, exclui CPF e a duplicata `Participante` de
  `origem_tipo = PROPRIO`.
- O padrão de exportação do produto é um botão único `Exportar`, modal de formato, download em iframe,
  cookie `bi_download` e overlay de geração.

## Fluxos

1. O usuário aplica filtros no Score Fiscal.
2. `Exportar` abre o modal com PDF, XLSX e CSV.
3. O backend recompõe todo o recorte, sem paginação e sempre escopado pelo usuário autenticado.
4. Os três formatos leem o mesmo payload de relatório.

## Gaps / Plano de fases

- [x] Fase 1: definir contrato do relatório e filtros.
- [x] Fase 2: criar builder compartilhado e formatos PDF/XLSX/CSV.
- [x] Fase 3: adicionar rotas, controller e botão/modal na tela.
- [x] Fase 4: cobrir segurança, filtros, conteúdo e downloads com testes.

## Contrato do relatório

- Resumo: avaliados, baixo, médio, alto, crítico, inconclusivo e não consultados.
- Linhas: status, CNPJ, razão social, nome fantasia, tipo, papel comercial, UF, score total,
  classificação, subscores cadastral/CND Federal/CND Estadual/FGTS/CNDT, crédito IBS/CBS e datas de
  consulta.
- PDF: papel A4 retrato, resumo executivo e tabela condensada, com limite visual sinalizado quando
  necessário.
- XLSX: aba `Resumo` e aba `Score Fiscal`, sem corte de linhas e com scores numéricos.
- CSV: uma tabela plana, UTF-8 com BOM e separador `;`, sem corte de linhas.

## Testes

- Builder respeita usuário, cliente, classificação e busca; não vaza dados de outro usuário.
- Export inclui avaliados e não consultados, exclui CPF e participante `PROPRIO`.
- PDF, XLSX e CSV retornam arquivos válidos e o cookie do overlay.
- View contém botão único, três opções e overlay.

## Decisões já tomadas

- **2026-07-10:** exportar o recorte filtrado completo, sem depender dos 20 itens da página atual.
- **2026-07-10:** manter não consultados no arquivo mesmo com filtro de classificação, igual à tela;
  classificação só existe e só filtra os avaliados.
- **2026-07-10:** usar CSV único porque o dataset é tabular; XLSX ganha aba de resumo adicional.
- **2026-07-10:** seguir a matriz global de exportação por plano: PDF usa o gate `:export` genérico
  (Free com marca-d'água), XLSX exige `:export,excel`, CSV exige `:export,csv`; trial ativo libera os
  formatos conforme a política central de entitlements.
- **2026-07-10:** PDF obrigatório em A4 retrato; os cinco subscores são condensados em uma célula para
  manter legibilidade sem girar a página.

## Decisões em aberto

- Nenhuma para o MVP.

## Log de progresso

- 2026-07-10 — Spec criada e contrato definido.
- 2026-07-10 — Entregues builder compartilhado, PDF A4 retrato, XLSX, CSV, botão/modal, overlay e
  três rotas protegidas pela matriz de exportação por plano.
- 2026-07-10 — Testes focados: 6 testes/33 asserções da feature + 28 casos/28 asserções da matriz de
  entitlements. Blade compilado e validado com `php -l`; Pint limpo.
- 2026-07-10 — A suíte ampla de views permanece com falhas preexistentes porque
  `public/js/mobile-filters.js` está ausente no ambiente de teste e o layout chama `filemtime()` nele;
  os testes de geração e de resposta parcial do Score estão verdes.

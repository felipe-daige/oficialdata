---
status: concluido
atualizado: 2026-07-08
owner: OficialData
tags: [produtos, bi, export-planilhas]
---

# Export de planilhas do BI — XLSX (design) + CSV ZIP

> Reformulação 2026-07-02. Os dois exports passam a espelhar o PDF executivo por completo
> (mesma fonte única: `BiExportService::relatorioCompleto()`). O XLSX é o **modelo de design**
> a replicar nos demais relatórios que têm botão de PDF (clearance, dossiês, catálogo,
> consulta-lote) — pendente veredito do usuário sobre o visual.

> **UI dos botões (2026-07-08):** os 3 botões inline foram unificados num **botão único "Exportar" →
> modal de formato** (padrão canônico em [`plataforma/design-system/README.md`](../../plataforma/design-system/README.md) › Exportação). Este doc trata do
> **conteúdo/estrutura** dos arquivos (builders, abas, colunas); a apresentação dos botões vive no design
> system. O PDF do BI encadeia no 2º modal de escopo; XLSX/CSV baixam direto com `dossies=20`.

## O que mudou

Antes: XLSX e CSV ZIP exportavam só 4 seções (faturamento, tributos, apuração, CFOP),
valores como string BRL ("1.234,56") e sem estilo além de negrito.

Agora:

| Entrega | Arquivo | Conteúdo |
|---|---|---|
| XLSX | `app/Services/Bi/Export/BiXlsxBuilder.php` | Resumo (KPIs + score da carteira + alerta de consulta) · Cobertura (FALTA em laranja ReportTheme::ALERTA) · 1 aba por seção na ordem de `ordem_secoes` (Faturamento, Tributos, Declarado x Computado, Contrapartes, CFOP, Top Notas, Catálogo, UF, Devoluções, Riscos) |
| CSV ZIP | `app/Services/Bi/Export/BiCsvZipBuilder.php` (novo — extraído do controller) | `01-resumo.csv`, `02-cobertura.csv` + 1 CSV por seção com prefixo numérico preservando a ordem do relatório |

## Design do XLSX (o "modelo")

Implementado no wrapper canônico `app/Support/Reports/XlsxReport.php` (todo XLSX do
sistema passa por ele — o da consulta-lote herdou o visual automaticamente):

- **Barra de título slate** (`#1F2937`, branco, mesclada na largura da tabela) — mesma
  linguagem do `.secao-header` dos PDFs (`docs/reports/pdf-executivo-redesign.md`).
- **Subtítulo** com modo (carteira/cliente), período e data de geração.
- **Header de colunas** slate `#374151` branco, **congelado** (freeze pane).
- **Larguras de coluna** definidas por seção.
- **Números reais com formato Excel**: moeda `"R$" #,##0.00`, percentual `0.00"%"`,
  inteiro `#,##0`. As strings BRL dos datasets são reconvertidas via `Dinheiro::deBrl()`
  (novo inverso de `Dinheiro::brl()`) — o contador soma/filtra/pivota direto.
- **Badges coloridos** pela fonte única `ReportTheme`: classificação de risco
  (`riscoHex`) em Contrapartes, situação cadastral (`statusHex`) nas abas de Riscos.
- **Linha de totais** (cinza, negrito, formatada) só em séries completas
  (mensal/UF/CFOP) — nunca em top-N, para não sugerir soma do universo.
- **Seção vazia** ganha linha discreta "Sem dados no período." em vez de aba oca.

## Ajustes pós-veredito parcial (2026-07-02, mesma data)

Feedback do usuário sobre os arquivos de exemplo:

- **XLSX — "colunas vazias à direita / linha vazia"**: diagnóstico via render
  LibreOffice→PDF: abas largas quebravam em várias páginas de impressão e a barra
  de título mesclada aparecia vazia nas páginas de continuação. Fix no
  `XlsxReport::paraArquivo()`: `PageSetup` padrão paisagem A4 com
  `fitToWidth=1` — cada aba imprime em 1 página de largura. Também: linha de
  totais usa "—" nas colunas não somáveis (célula cinza vazia parecia defeito).
- **CSV — alinhamento misto nas colunas (Excel)**: causa era tipo inconsistente
  por coluna. Fix no `BiCsvZipBuilder`: floats saem com vírgula decimal ("18,25"
  vira número no Excel pt-BR), "—" vira célula vazia, resumo sem prefixo "R$ "
  (unidade no rótulo, ex.: "Faturamento (R$)"), score "6 / 48" dividido em duas
  linhas numéricas. Mesmo tratamento no Resumo do XLSX (irregulares/ativos em
  linhas próprias).

## Ajuste de larguras (2026-07-02, 3ª rodada)

Feedback "duas colunas que pra esquerda tão vazias" nas abas estreitas (Resumo,
Cobertura, Faturamento, UF, Devoluções): colunas numéricas folgadas demais —
número alinha à direita, sobrava um vão vazio à esquerda dentro da célula que
parecia coluna vazia. Larguras reajustadas para o conteúdo preencher a coluna
(ref.: "R$ 1.842.310,45" ≈ 15 chars). Também corrigido corte do rótulo
"Score da carteira — participantes ativos" (41 chars) na coluna A do Resumo
(36 → 42). Verificação visual via LibreOffice headless → PDF (imagem por aba).

## Robustez visual entre visualizadores (2026-07-02, 4ª rodada)

Feedback persistente de "colunas/linhas vazias" não reproduzível em LibreOffice
(print e HTML), leitura OpenSpout nem XML — causa provável: renderização
divergente do visualizador do usuário. Eliminada a classe inteira de artefato:

- **Título sem merge, sem células de preenchimento e sem fundo**: agora é texto
  slate bold em UMA célula (merge + células vazias estilizadas renderizam
  diferente em Excel/Sheets/mobile; fundo escuro com texto branco transbordando
  coluna estreita ficaria branco-sobre-branco). A cor do design fica no header.
- **Resumo em formato rótulo→valor com `XlsxReport::linhaKV()`**: valor alinhado
  à ESQUERDA, colado no rótulo. Número à direita numa coluna dimensionada pelo
  maior rótulo (42 chars) deixava um vão central que parecia "2–3 colunas
  vazias" — a contagem do usuário acompanhou a largura da coluna A (36→"duas",
  42→"3"), confirmando o diagnóstico.

## Decisões

- Tipos de coluna por seção declarados em `BiXlsxBuilder::SPECS` (t/m/i/p/n) — a
  conversão string→número fica confinada à camada de export; `relatorioCompleto()`
  segue formatando BRL para o PDF (fonte única intacta).
- Contrapartes (estrutura `itens`) é achatada por `BiExportService::contrapartesTabela()`,
  consumida por XLSX **e** CSV. Colunas variam por modo: cliente tem "Papel",
  portfólio tem "Ticket médio".
- CSV mantém valores BRL string (padrão canônico `CsvExport`, BOM + `;`, Excel pt-BR).
- `score-carteira` não vira aba/CSV próprio — entra no Resumo.

## Testes

- `tests/Unit/Reports/BiXlsxBuilderTest.php` — workbook lido de volta (OpenSpout Reader):
  ordem das abas, números reais, totais, FALTA, modos portfólio/cliente.
- `tests/Unit/Reports/BiCsvZipBuilderTest.php` — nomes/ordem dos CSVs e conteúdo.
- Regressão: `tests/Unit/Reports` + `tests/Feature/Bi` + `ConsultaExportTest` verdes
  (2 falhas pré-existentes na branch em `BiEndpointsTest`/`BiExportModalDossiesTest`,
  confirmadas com `git stash` — página do dashboard, não relacionadas ao export).

## Padronização nos demais relatórios (2026-07-02 — veredito aprovado)

Modelo replicado em todos os pontos com botão de PDF:

| Relatório | Builder | Rota / acesso | Botão |
|---|---|---|---|
| Clearance DF-e | `app/Services/Clearance/Export/ClearanceXlsxBuilder.php` (Resumo KV + Concentração + Divergências com badge de severidade + Sem Divergência; valores crus do payload, sem parse BRL) | `GET /app/clearance/notas/resultado/{lote}/xlsx` (entitlement `export`) | "Exportar Planilha" ao lado do PDF em `clearance/notas-resultado` |
| Dossiê cliente/participante | `app/Services/Dossie/DossieXlsxBuilder.php` (1 builder para os dois — payloads idênticos; Resumo KV com score colorido, Certidões, Por Competência com totais, CFOP, CST, Top Produtos, Top CFOPs) | mesma rota do PDF + `?formato=xlsx` (herda gates/ownership) | "Planilha (XLSX)" no modal do cliente e na tela do participante |
| Catálogo de itens | `app/Services/Bi/Export/CatalogoItensXlsxBuilder.php` (aba única + subtítulo com filtros + totais; alíquota nula → "—") | `GET /app/bi/catalogo-itens/exportar-xlsx` (entitlement `export`) | "Excel (XLSX)" no menu Exportar |
| Consulta-lote | `ConsultaXlsxBuilder` alinhado: Resumo via `linhaKV` (ints/float reais) + larguras | rota existente | existente |

Testes: `tests/Unit/Reports/{Clearance,Dossie,CatalogoItens}XlsxBuilderTest.php`
(workbook lido de volta) + rotas em `ClearanceRelatorioPdfTest`, `DossiePdfTest`,
`DossieClientePdfTest`, `BiCatalogoItensTest` (200 + content-type + ownership 404).

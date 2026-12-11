---
status: congelado
atualizado: 2026-12-10
owner: OficialData
tags: [produtos, bi]
---

# BI — Cruzamentos analíticos

> 🔴 **Área apagada em 10/12/2026** (reforma da navegação, entrega 3): rotas, telas, código e tabelas
> saíram da plataforma. Este documento ficou como registro histórico; não descreve nada que exista.
> Dump dos dados no servidor: `/root/backup-fiscal-20261210/fiscal.dump`.


## Leitura dos PDFs — 14/10/2026

- [x] Exports PDF: indicadores primeiro, tabelas largas em fichas e índices de contrapartes legíveis. [Inventário, evidências e limites](../relatorios-pdf/pdf-executivo-redesign.md#revisão-integral-de-leitura--14102026).

Log: 14/10/2026 — Revisão PDF validada com exemplos renderizados locais; sem chamadas pagas ou substituição de documentos arquivados.


> Camada de inteligência fiscal: cruzamentos entre consultas, EFD, clearance e catálogo. Cada análise vira uma tela dedicada (não tudo dentro do dashboard único).

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|
| ✅ `concluido` | [`ampliacao-apuracao-cfop-export.md`](ampliacao-apuracao-cfop-export.md) | BI Fiscal — Ampliação: Apuração × Notas, CFOP analítico, Export CSV |
| ✅ `concluido` | [`auditoria-bruto-vs-apresentado.md`](auditoria-bruto-vs-apresentado.md) | Auditoria — SPED bruto × o que apresentamos ao contador (bate 1:1 no perfil auditado) |
| ✅ `concluido` | [`regras-faturamento-cfop.md`](regras-faturamento-cfop.md) | BI Fiscal — Saldo Líquido e CFOPs fora da base comercial |

## Tasks

| Doc | Status | Conteúdo |
|---|---|---|
| [`consultas-efd.md`](consultas-efd.md) | ❄️ **congelado** — implementação removida | Desenho de 2026-05-03. A rota `/app/bi/consultas-efd` e o `BiConsultasEfdService` **não existem mais**: o cruzamento Consultas CNPJ × acervo vive hoje em `/app/bi/cruzamentos` (`BiCruzamentosController` + `CruzamentosConsultasClearanceService`), somando EFD **+** XML. Ler só pelo racional |
| [`cruzamentos.md`](cruzamentos.md) | Planejamento | BI cross consultas × clearance — regularidade/certidões dos participantes vs status SEFAZ/XML |
| [`auditoria-pos-extracao-2026-05-16.md`](auditoria-pos-extracao-2026-05-16.md) | Fix crítico aplicado; 4 achados documentados | Revisão do `BiService` após fechar a auditoria de extração EFD. Fix em `getVolumePorBlocoEfd` (classifica por modelo, não por tipo da escrituração) + 4 achados secundários para decisão futura (dedup XML+EFD em `getResumoGeral`, IPI/devoluções EFD, KPI `notas_em_risco`, perf de subquery em `getTributarioPorRegime`) |
| [`export-planilhas.md`](export-planilhas.md) | Código entregue (2026-07-02), aguarda veredito de design | XLSX e CSV ZIP do BI espelhando o PDF executivo completo (todas as seções, números reais com formato Excel, cores ReportTheme). Modelo de design a replicar nos demais relatórios com botão de PDF |

## Convenções

- Nova rota fora das abas do `/app/bi/dashboard` quando a análise for substancial (ex.: `/app/bi/cruzamentos`, `/app/bi/catalogo-itens`).
- Render server-side com filtros via query string. AJAX só quando o gráfico exige (ApexCharts).
- Junções analíticas usam **documento normalizado** dentro de `user_id`, não `participante_id` de importação — esse último é identidade operacional, pode divergir entre origens.
- Cálculos derivados (concentração, ticket médio, etc.) feitos **em memória sobre Collection já materializada** quando possível, para não inflar a contagem de queries do painel.

## Referências — conferido em 2026-08-15

A lista anterior citava três services que **não existem** (`BiConsultasEfdService` foi removido com
a rota `/app/bi/consultas-efd`; `BiCatalogoItensService` nunca existiu com esse nome) e afirmava um
"controller único", que já eram três. O mapa real:

| Camada | Arquivos |
|---|---|
| Services analíticos | `app/Services/Bi/` — `CruzamentosConsultasClearanceService`, `CruzamentosEfdInternosService`, `BiDossieAnexoService`, `Export/` |
| Base fiscal | `app/Services/BiService.php` (fora de `Bi/`, é anterior ao namespace) e `app/Services/EfdAgregadorService.php` (ponto único de agregação EFD) |
| Catálogo unificado | `app/Services/Catalogo/NotaItemUnificadoService.php` |
| Controllers | `BiController.php` (abas do dashboard) · `BiCruzamentosController.php` · `BiCatalogoItensController.php` |

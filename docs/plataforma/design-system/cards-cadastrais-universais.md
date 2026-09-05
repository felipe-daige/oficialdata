---
status: concluido
atualizado: 2026-07-15
owner: Codex
tags: [plataforma, design-system, cards-cadastrais-universais]
---

# Cards cadastrais universais — Cliente e Participante

> **Status:** concluído (2026-07-15)
> **Owner:** Codex
> **Backlog:** auditoria transversal solicitada para as views autenticadas

## Contexto

Cards de Cliente e Participante eram montados diretamente em cada Blade. Campos opcionais eram
omitidos, fazendo cards lado a lado terminarem com alturas diferentes; forçar `items-stretch`
apenas transferia o problema para um grande espaço vazio. A decisão é padronizar o conteúdo, não
compensar a divergência com CSS.

## Estado atual / Arquitetura

- `<x-dados-tabela>` é o renderer visual universal de pares `label`/`valor` em células DANFE.
- `<x-parte-operacao-card>` padroniza cabeçalho, nome, status, tabela e rodapé de entidades
  cadastrais comparadas.
- `ParteOperacaoPresenter` centraliza formatação, links e os contratos `completo` (nove campos) e
  `compacto` (quatro campos), aceitando fallbacks vindos do documento.
- Os detalhes EFD e XML usam os componentes; expansíveis do Clearance reutilizam o mesmo partial.
- Certidões continuam fora do card cadastral e usam o partial canônico `detalhe-blocos`.

## Contrato canônico

- Entidades lado a lado recebem a mesma quantidade de campos, na mesma ordem.
- Ausência de valor aparece como `—`; o elemento não desaparece.
- Célula regular: `h-14`, uma linha visível; célula `full`: `h-16`, até duas linhas.
- Cabeçalho, nome, status e rodapé têm altura/estrutura única em `<x-parte-operacao-card>`.
- Conteúdo complementar variável fica no cadastro completo ou em bloco vertical próprio.
- Badges usam `background-color: #hex` inline.

## Inventário das views

| View / componente | Tipo encontrado | Decisão | Status |
|---|---|---|---|
| `autenticado/importacao/efd-nota.blade.php` | Cliente + Participante, detalhe EFD | contrato completo | ✅ aplicado |
| `autenticado/notas/partials/efd-inline.blade.php` | Cliente + Participante, drill-down EFD | contrato compacto | ✅ aplicado |
| `autenticado/notas/xml-nota.blade.php` | Emitente/Destinatário classificados como Cliente/Participante | partial XML + contrato completo; removido card duplicado do Cliente | ✅ aplicado |
| `autenticado/notas/partials/xml-inline.blade.php` | Mesmas partes no drill-down XML | partial XML + contrato compacto | ✅ aplicado |
| `autenticado/notas/partials/_partes-xml.blade.php` | Mapeamento compartilhado das partes XML | fallback documental quando não há cadastro | ✅ criado |
| `autenticado/clearance/partials/_perfil-nota-listagem.blade.php` | Perfis Cliente/Participante lado a lado | contrato compacto | ✅ aplicado |
| `_detalhes-nota-listagem` + `_preview-historico-notas` | Consumidores do perfil do Clearance | cobertos pelo partial compartilhado | ✅ coberto |
| `autenticado/partials/notas-fiscais-card.blade.php` | Drill-down de notas dentro de Cliente/Participante | carrega `efd-inline`/`xml-inline` | ✅ coberto indiretamente |
| `importacao/efd-detalhes/_cliente` + `importacao/xml-detalhes` | Cliente associado à importação, sozinho | manter resumo horizontal denso; não há comparação | exceção documentada |
| `clientes/show`, `monitoramento/participante`, `risk/show` | Dossiês completos de uma entidade | não truncar nem limitar ao contrato de nota | exceção documentada |
| `clearance/buscar*`, `historico-buscas`, `clearance/nota` | Snapshot/identificação documental SEFAZ | não são fichas cadastrais comparáveis | exceção documentada |
| `alertas/*` e preview do formulário de participante | Ação/alerta/edição | preservar semântica operacional própria | exceção documentada |
| Listagens, tabelas, filtros, seletores, rankings, BI e KPIs | Menção a Cliente/Participante | nunca converter em card cadastral | fora de escopo por design |

## Gaps / Plano de fases

- [x] Criar `<x-dados-tabela>` e `<x-parte-operacao-card>`.
- [x] Aplicar ao detalhe EFD com contrato de nove campos.
- [x] Mapear cards cadastrais em todas as views autenticadas.
- [x] Aplicar o componente onde houver ficha/resumo cadastral equivalente.
- [x] Documentar exceções legítimas: listas, tabelas, KPIs, seletores e cards de produto.
- [x] Cobrir componentes e cada integração alterada com testes.
- [x] Persistir a regra na memória do projeto.

## Testes

- `tests/Feature/DesignSystem/DadosTabelaTest.php` cobre placeholders, células fixas e card wrapper.
- `tests/Unit/Support/ParteOperacaoPresenterTest.php` garante contratos idênticos e fallback sem perfil.
- `tests/Feature/NotaEfdDetalheRefactorTest.php` exige dois cards, duas tabelas e 18 células.
- `NotasItensXmlViewsTest`, `NotaFiscalF5Test`, `ClearanceListagemDetalhesTest` e
  `HistoricoNotasPreviewTest` exercitam os consumidores completo/compacto.

## Decisões já tomadas

- 2026-07-15 — Um renderer genérico não conhece models; recebe somente arrays de apresentação.
- 2026-07-15 — `<dl>` preserva semântica de lista descritiva, embora visualmente use células de
  tabela DANFE.
- 2026-07-15 — Não converter tabelas de listagem, KPIs, filtros ou seletores em cards cadastrais.
- 2026-07-15 — O contrato completo tem nove campos; o compacto tem quatro. A densidade muda por
  contexto, mas Cliente e Participante dentro do mesmo contexto nunca divergem.
- 2026-07-15 — Cards XML representam os papéis Emitente/Destinatário e recebem badges de
  Cliente/Participante. O antigo card separado de Cliente era redundante e foi removido.

## Decisões em aberto

- Nenhuma.

## Log de progresso

- 2026-07-15 — Componentes universais criados e detalhe EFD migrado; 19 testes / 96 assertions
  verdes no lote direcionado inicial.
- 2026-07-15 — Auditoria transversal iniciada após solicitação explícita do usuário.
- 2026-07-15 — Auditoria concluída, presenter central criado e EFD/XML/Clearance migrados.
- 2026-07-15 — Suíte transversal final (incluindo catálogo e nota gêmea) verde: 32 testes / 227
  assertions; Pint e `git diff --check` direcionado sem erros.
- 2026-07-15 — Regra persistida em
  `memory/feedback_cards_cadastrais_tabela_universal.md` e indexada em `MEMORY.md`.

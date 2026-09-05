---
status: concluido
atualizado: 2026-06-24
owner: OficialData
tags: [produtos, clearance, pdf-executivo]
---

# PDF Executivo — Resultado de Clearance

> **Status:** ✅ MVP ENTREGUE (2026-06-16) — commit `6cb5eaa`, branch `feat/xml-decidir-depois-auto-cliente`. 15 testes verdes. Falta só validação visual no browser (baixar 1 PDF de lote real) + push (do usuário).
> **Backlog:** `docs/backlog.md` → "PDF executivo do clearance"
> **Decisões de escopo (2026-06-16, aprovadas pelo usuário):**
> 1. **Sem gate de tratamento.** A feature de "tratamento de divergências" (estados justificada/reescriturada/estornada) **não existe** — não bloquear o PDF por ela. O botão fica sempre disponível; o PDF reflete o resultado atual do lote. A coluna "Tratamento aplicado" sai do MVP (fase 2, quando o tratamento existir).
> 2. **Exposição = valor divergente + multa 75% + decadência.** Multa de ofício (art. 44 Lei 9.430/96 = base × 0,75) e decadência (5 anos da emissão, art. 173 CTN). **Selic acumulada fica fase 2** (precisa tabela Selic mensal).
> 3. **Render via `barryvdh/laravel-dompdf`** (já na imagem Docker, zero rebuild). Layout table-based + estilos inline (dompdf não suporta flex/grid — casa com a regra DANFE de cor inline).

## Contexto

Fase 2 da tela `/app/clearance/notas/resultado/{id}`. Exportação do resultado consolidado em PDF pronto para entrega ao cliente final pelo escritório contábil. Substitui a saída manual hoje feita em planilhas.

**Reuso:** o PDF NÃO recalcula nada — chama o mesmo caminho do `ClearanceController::resultadoNotas` (`listarConsultasDfePorLote` + `DivergenciaService::analisar`) e só acrescenta exposição monetizada, concentração top-5 e metadados de capa.

## Conteúdo mínimo

> **Header/chrome compartilhado:** o relatório estende `reports.layout`, então herda o header padrão (logo + **wordmark "OficialData"** navy `#1e4679`), marca d'água diagonal, rodapé (domínio de `Marca::dominio()` + hash + "Página N") e a orientação A4 retrato.
> **Corpo migrado pro padrão barra-slate (2026-06-24):** seções via `.secao`/`.secao-header`/`.secao-body`, tabelas via `.table` compartilhada, resumo via `_kpi-strip`, capa em `.card-slate`, badges via `_badge`. Só restyle — bindings e `RelatorioExecutivoService` intactos. Detalhe em `docs/reports/pdf-executivo-redesign.md` → "Atualização 2026-06-24 (3)".

### Capa
- Logo OficialData
- Dados do escritório contábil (razão social, CNPJ, contato)
- Cliente auditado (razão social, CNPJ, regime tributário aplicado + origem da informação)
- Período do lote, data de emissão, lote `#ID`

### Resumo executivo
- Veredito do lote em linguagem clara (não-contador)
- Total de documentos auditados
- Total de divergências identificadas
- Total tratado por estado: justificadas, reescrituradas, estornadas, contestadas
- Exposição fiscal total monetizada (crédito indevido + multa 75% + Selic acumulada)

### Metodologia
- Fonte da verdade: InfoSimples → Receita Federal
- Tolerância de ruído: R$ 5 ou 0,5%
- Critério de severidade: crítica / revisar
- Regime tributário aplicado com origem (cascata cliente → participante → empresa_propria → presumido)

### Exposição fiscal detalhada
- Quebra por tipo: ICMS indevido, PIS/COFINS indevido, multa, juros Selic
- Tabela com data de decadência por documento
- Comparativo entre regimes (Presumido / Real / Simples) quando for fallback presumido

### Concentração de risco
Ranking dos top 5 emitentes do lote:
- Nome, CNPJ
- Quantidade de divergências
- Valor exposto
- Flag de recorrência cross-lote ("esse emitente apareceu em X lotes anteriores")

### Divergências por documento
Uma seção por documento com severidade crítica/revisar:
- Chave de acesso, número/série, emitente, data de emissão
- Declarado vs SEFAZ
- Δ absoluto e percentual
- Categoria (fria, cancelada, valor, partes, operacional)
- **Tratamento aplicado:** estado + nota do contador + timestamp + quem tratou
- Recomendação técnica por categoria

### Anexo — sem divergência
Lista resumida de documentos auditados sem divergência e dentro do ruído tolerado (evidência de cobertura 100%).

### Rodapé legal
- Disclaimer sobre natureza estimativa da exposição fiscal
- Citação da base legal (art. 44 Lei 9.430/96 — multa de ofício)
- Hash de integridade do PDF
- Assinatura digital do contador responsável (campo opcional)

## Requisitos técnicos

- Geração server-side: **`barryvdh/laravel-dompdf`** (já instalado na imagem)
- Layout paginado A4 retrato, table-based + estilos inline (limitação dompdf)
- Identidade visual DANFE Modernizada
- **Idempotência de dados:** o hash de integridade é calculado sobre o *payload de dados* do lote (chaves + valores + veredito), não sobre os bytes do PDF nem sobre a data de emissão. Mesmo lote → mesmo hash.
- **Gate:** entitlement `export` (FQCN `RequiresEntitlement:export`, consistente com BI/Resumo). "Trial libera tudo".
- **Ownership:** lote precisa ser do `user_id` autenticado (404 caso contrário).
- **Auditoria (MVP):** registrar download via `Log` (user_id, lote_id, ip, timestamp). Tabela dedicada `clearance_relatorios` = fase 2 (evita migration nova).

## Plano de fases (MVP escopado)

- [x] Fase 0: decisões de escopo (acima) + reuso confirmado do caminho de resultado
- [x] **Task 1 — `ExposicaoFiscalService`:** multa 75%, decadência (emissão + 5 anos), total. 5 testes unit verdes.
- [x] **Task 2 — `RelatorioExecutivoService`:** view-model do PDF a partir de (`lote`, `resultados`, `divergencia`): capa, resumo, exposição agregada, concentração top-5, hash de integridade. 6 testes verdes.
- [x] **Task 3 — rota + `ClearanceController::resultadoPdf`:** ownership 404, gate `export`, dompdf download, log de auditoria. 4 testes HTTP/render verdes (sem route cache em prod → live).
- [x] **Task 4 — template Blade** `clearance/pdf/relatorio.blade.php` (dompdf-compatible): capa, resumo, metodologia, exposição, concentração, divergências por documento, anexo sem-divergência, rodapé legal + hash. Coberto pelo teste HTTP (render real).
- [x] **Task 5 — UI:** botão "Exportar PDF" na `notas-resultado.blade.php` (visível com lote finalizado + resultados; link direto, fora do SPA).
- [x] **Task 6 — regressão:** Clearance 71 verdes + Entitlements 29 verdes + Painel HTML 2 verdes. Pint limpo.

## Fora do escopo inicial (fase 2)

- Coluna "Tratamento aplicado" (depende da feature de tratamento de divergências)
- Selic acumulada na exposição (precisa tabela Selic mensal)
- Recorrência cross-lote do emitente na concentração
- Tabela `clearance_relatorios` (auditoria persistida) + "quem baixou"
- Envio automático por e-mail/WhatsApp
- Assinatura digital ICP-Brasil
- Personalização de template por escritório / versionamento

---
status: concluido
atualizado: 2026-12-23
owner: OficialData
tags: [produtos, score-risco, alertas]
---

# Central de Alertas — racional auditável

> Objetivo: **transparência**. Todo alerta declara sua fonte de dado, gatilho, janela de tempo e
> limiar — para o contador auditar o que a plataforma afirma. O texto "Como calculamos" no detalhe
> de cada alerta (`resources/views/autenticado/alertas/show.blade.php`) é gerado a partir do campo
> `metodologia` de `App\Services\GuiaAlertaService` — **este README é a fonte canônica desses textos**.

## Documentos neste diretório

> Índice gerado em 2026-08-15 — estes arquivos existiam sem estar linkados de lugar nenhum.
> Título e status vêm do próprio arquivo.

| Status | Doc | Assunto |
|---|---|---|
| ✅ `concluido` | [`mobile.md`](mobile.md) | Central de Alertas no mobile |

## Onde os alertas nascem

`App\Services\AlertaCentralService::recalcular($userId)` — roda no botão "Recalcular" da Central e no
scheduler `alertas:recalcular` (diário, 06:00, todos os usuários). Persiste em `alertas` com dedup por
`(user_id, hash)`; alertas não mais detectados numa rodada são **auto-resolvidos**.

Classes (abas) da Central espelham `AlertaCentralService::CLASSES` (fonte única, também consumida pela
exportação PDF e pelo `tabTipos` de `central.blade.php`).

O PDF (`DashboardController::alertasExportarPdf`) usa a Exportação de [`plataforma/pdf.md`](../../../plataforma/pdf.md#exportação)
desde 23/12/2026: um alerta por linha agrupado pelo dia em que nasceu, com cliente, classe por ícone e vencimento,
os de severidade alta em "Pedem Atenção" e sem o valor fiscal em risco. `?senha=1` protege o arquivo como antes.
CSV e XLSX seguem com o valor em risco para quem soma na planilha.

## Catálogo de detectores

| tipo | classe | fonte de dado | gatilho | janela | severidade |
|---|---|---|---|---|---|
| `notas_duplicadas` | Notas Fiscais | `efd_notas` | ≥2 notas com mesmo numero+série+modelo+participante | histórico | — (detector NF) |
| `notas_valor_zerado`, `notas_sem_itens`, `cfops_inconsistentes`, `participantes_sem_cnpj` | Notas Fiscais | `efd_notas`/`efd_notas_itens` | valor 0 / sem itens / CFOP cruzado / CNPJ inválido | histórico | — |
| `ncm_faltando` | Notas Fiscais | catálogo `efd_catalogo_itens` | item do catálogo sem NCM | atual | — |
| `pis_cofins_incompleto` | PIS/COFINS | itens EFD Contribuições | alta proporção de itens sem imposto/alíquota | histórico | — |
| `situacao_irregular` | Compliance | `participantes.situacao_cadastral` (Receita, via monitoramento) | situação ∉ {`02`,`ATIVA`} | atual | alta |
| `fornecedor_irregular` | Compliance | `participantes.situacao_cadastral` × `efd_notas` | situação irregular **e** possui notas | histórico (valor) | alta |
| **`certidao_positiva`** | Compliance | **`participante_scores`** (última consulta de regularidade) | ≥1 certidão POSITIVA | ver abaixo | alta/média |
| **`certidao_vencendo`** | Compliance | **`participante_scores`** (`data_validade` das certidões) | certidão REGULAR vence em ≤30 dias ou já venceu | `vence_em` = a que vence primeiro | alta (vencida/≤7d) / média |
| `consulta_vencida` | Compliance | `participante_scores.ultima_consulta_em` | última consulta > 90 dias | 90 dias | média |
| `nunca_consultado` | Compliance | participantes c/ notas × sem consulta | nunca consultado (agregado) | — | baixa |
| `gap_importacao` | Importação | `efd_importacoes` (por competência) | mês sem EFD | últimos 12 meses | média |

## `certidao_positiva` — detalhe (2026-07-04)

- **Fonte:** `participante_scores` (cobre **participante E cliente**; já mescla consultas parciais).
  Subscore de certidão `> 0` = irregular. Texto do status vem de `dados_consultados`.
- **"Positiva":** padrão `App\Support\CertidaoBadge` — **"Negativa" e "Positiva com efeitos de
  negativa" são REGULARES**; só "Positiva" pura dispara.
- **Gravidade / severidade:** `RiskScoreService::GRAVIDADE_CERTIDAO` (fonte única, também aplica o
  piso do Score): CND Federal/Estadual = **alta**; FGTS/CNDT = **média**. Alerta agregado por CNPJ,
  severidade = a maior entre as certidões.
- **Escopo:** fornecedores e clientes (inclui empresa própria).
- **Complementa** `fornecedor_irregular` — aquele olha só situação cadastral e ignora certidões.

### Valor comprado e política de período

Semântica **idêntica ao Cruzamentos** (`origem_arquivo='fiscal'` + `tipo_operacao='entrada'`,
sem recorte de cliente) — assim o **total** do alerta reconcilia com aquela tela. Exibimos
**três janelas** por `data_emissao`:

- **Últimos 12 meses** — número principal: mede **exposição corrente** (risco vivo / relação ativa).
- **5 anos (decadência)** — **exposição sujeita a glosa de crédito**. Créditos de compras fora dessa
  janela em regra escapam à revisão do Fisco (decadência tributária, CTN). É o "valor em risco" real.
- **Total histórico** — contexto e reconciliação com o Cruzamentos.

**Racional (por que essas janelas):** uma certidão é um status pontual; o que varia é a exposição.
O risco acionável (glosa de crédito, contrato a renovar, crédito IBS/CBS) recai sobre compras
**recentes/vigentes** — daí os 12 meses como headline. A **decadência de ~5 anos** (CTN art. 150 §4º /
173) limita o alcance da fiscalização: compra mais antiga que isso praticamente não tem risco de glosa,
então esse é o teto realista de "valor em risco" (all-time superdimensiona). Ex.: BRENCO tem R$ 311.870
no total mas **R$ 0 nos últimos 12 meses e R$ 0 nos últimos 5 anos** → débito informativo, sem exposição
corrente nem a glosa. O texto do alerta adapta a redação conforme a compra caia em cada janela.

> 5 anos a partir da emissão é **aproximação** para triagem — o marco exato de decadência varia
> (art. 150 §4º conta do fato gerador; art. 173 do 1º dia do exercício seguinte). Refino fino fica
> como evolução se houver demanda.

## Convenção de fonte única (single source of truth)

Sempre que possível, uma feature deve ler do **mesmo store canônico** que as demais features do mesmo
domínio, para as telas não se contradizerem. Estado atual do domínio "regularidade de contraparte":

| Superfície | Lê de | Observação |
|---|---|---|
| Cruzamentos (`CruzamentosConsultasClearanceService`) | `consulta_resultados` (cru) | flag binário por certidão |
| Score de Risco (`RiskScoreService`/`RiskScoreController`) | `participante_scores` | ponderado + piso |
| Alerta `certidao_positiva` | `participante_scores` | alinhado ao Score |

`participante_scores` é a **projeção canônica** de `consulta_resultados` para regularidade (via
`FecharLoteService`/`atualizarScore`). Alertas e Score já leem dela; o Cruzamentos ainda lê o cru —
candidato a migrar para a mesma fonte. Ver seção correspondente na discussão de arquitetura.

---
status: concluido
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, consulta-cnpj, product-spec]
---

# Compliance — Especificação do produto

> **Atualização 2026-06-05 — execução migrou para o Laravel.** As consultas rodam na camada
> `app/Services/Consultas/`. Gate do provider por `CONSULTAS_INFOSIMPLES_ATIVO` + token (cutover
> concluído em 2026-06-07, sem fallback). Ver memory `project_camada_consultas_laravel`.
>
> 🔴 **A lista de fontes deste parágrafo estava errada nas duas pontas (revisto em 2026-08-15):**
> - **`cnd_municipal` não falta** — `CndMunicipalFonte` existe e o `FonteRegistry` resolve o slug
>   por UF+cidade (`:70`).
> - **`cgu_cnc` e `cnj_improbidade` não existem mais.** Foram removidos da escada do contador em
>   2026-07-07; `cnj_improbidade` não aparece em nenhum lugar de `app/` nem `config/`. A escada
>   fiscal hoje é a de [`README.md`](README.md): cadastro (grátis) + 6 pagas.
> - Fonte nova **não entra aqui** — vai para o catálogo à la carte do vertical advocacia.

Produto de consulta de CNPJ da OficialData. Agrega múltiplas fontes oficiais em uma única consulta atômica, cobrando em R$ por participante consultado.

## Visão geral

Compliance é o "pacote de regularidade" do participante. Cada consulta executa em paralelo as fontes abaixo e persiste em `consultas.resultado_dados.{chave}`. Novas fontes entram no pacote sem mudar a interface de cobrança — o cliente paga por consulta Compliance, não por fonte.

## Fontes

| # | Fonte | Slug InfoSimples | Categoria | Status | Chave em `resultado_dados` |
|---|---|---|---|---|---|
| 1 | minhareceita.org | (externo) | Cadastral | Ativo | `cadastro` |
| 2 | CND Federal (PGFN/RFB) | `receita-federal/pgfn` | Fiscal obrigatória | Em implementação | `cnd_federal` |
| 3 | CND Estadual | `sefaz/certidao-debitos` | Fiscal obrigatória | Em breve | `cnd_estadual` |
| 4 | CND Municipal | `pref/{uf}/{cidade}/cnd` | Fiscal obrigatória | Em breve | `cnd_municipal` |
| 5 | CNDT (TST) | `tribunal/tst/cndt` | Trabalhista obrigatória | Em breve | `cndt` |
| 6 | CRF FGTS (Caixa) | `caixa/regularidade` | FGTS obrigatória | Em breve | `crf_fgts` |
| 7 | CGU CNC | `cgu/cnc-tipo1` | Sanções | Em breve | `cgu_cnc` |
| 8 | CNJ Improbidade | `cnj/improbidade` | Reputacional | Em breve | `cnj_improbidade` |
| 9 | SINTEGRA | `sintegra/unificada` | Cadastral estadual | Em breve | `sintegra` |

## Escada comercial atual

Apresentação 100% em **R$**. Saldo, preço, débito e estorno são valores monetários com duas casas decimais. Quatro planos lineares + Gratuito (Due Diligence descontinuado):

| Plano | Preço por consulta | Inclui (além de situação/dados/endereço/CNAEs/QSA) |
|---|---:|---|
| Gratuito | R$ 0,00 | — |
| Validação | R$ 3,00 | Regime tributário + histórico Simples + parecer fiscal (sem CND) |
| Licitação | R$ 4,00 | Regime tributário + CND Federal + CRF FGTS + CNDT |
| Compliance | R$ 5,00 | Licitação + SINTEGRA + CND Estadual + CND Municipal |

Composição **autoritativa** em `PlanoCatalog::definitions()` (resolve em runtime via `MonitoramentoPlano`, sobrepondo a coluna do DB). `simples_nacional`/`mei` foram **consolidados em `regime_tributario`** na composição (o `CadastroFonte` ainda produz os dois como dado). `cgu_cnc`/`cnj_improbidade` só no Due Diligence (inativo).

Preços aplicados (re-base 2026-06-25): `PlanoCatalog::custo_creditos` **já em R$** = 0/3/4/5 (Gratuito/Validação/Licitação/Compliance). DB sincronizado via `MonitoramentoPlanoSeeder`; `due_diligence`/`enterprise` `is_active=false`. UI/billing derivam de `custo_creditos` (peg=1,0, `creditsToCurrency` = identidade, sem hardcode). Verificado em runtime: `MonitoramentoPlano::ativos()` → R$ 0/3/4/5.

### Liberação por primeira compra

`Compliance` fica bloqueado para usuários que ainda só possuem trial, bônus ou saldo adicionado manualmente (`FIRST_PURCHASE_LOCKED_PRODUCTS = ['compliance']`). A liberação acontece após a primeira compra positiva confirmada:

- `type = purchase`
- `amount > 0`

Não criar booleano duplicado em `users` por padrão. Se no futuro houver necessidade de cache/segmentação comercial, o campo pode ser criado explicitamente, mas a regra atual usa o histórico de compras de saldo como fonte de verdade.

## Ordem sugerida de rollout

1. CND Federal (em curso, 2026-04-07)
2. CND Estadual (SEFAZ) — maior demanda após Federal
3. CRF FGTS — exigência direta em contratação
4. CNDT — exigência de licitação
5. SINTEGRA — proteção de ICMS
6. CND Municipal — complexo (resolver slug UF+cidade)
7. CGU CNC — sanções consolidadas
8. CNJ Improbidade — requer busca por sócios (passo a mais)

## Contratos das fontes

Fonte única: [`../../provedores/infosimples/`](../../provedores/infosimples/README.md) — §2.3 para os códigos
`600–622` e a regra de `billable`, §4.1 para params e shape das 6 fontes da escada fiscal.

Os arquivos que existiam em `compliance/infosimples/` foram apagados em 2026-07-29 (contratos
inferidos, escritos antes das fontes existirem).

---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, portal-transparencia, cgu, catalogo, slugs]
---

# Portal da Transparência (CGU) — catálogo e precificação

**Origem:** `https://api.portaldatransparencia.gov.br/api-de-dados` — API oficial de dados abertos da
Controladoria-Geral da União. Serve para *localizar o slug e precificar*. **Contrato (auth, params
exatos, shape, códigos) só em [`README.md`](portal-transparencia.md)** — nunca inferir daqui.

## O que localiza

Sanções e impedimentos publicados pela CGU, por CPF/CNPJ:

| Slug interno | Endpoint da CGU | Base | Pessoa |
|---|---|---|---|
| `portal-transparencia/ceis` | `/ceis` | Cadastro de Empresas Inidôneas e Suspensas | PF + PJ |
| `portal-transparencia/cnep` | `/cnep` | Cadastro Nacional de Empresas Punidas (Lei 12.846/2013) | PF + PJ |
| `portal-transparencia/cepim` | `/cepim` | Entidades Privadas Sem Fins Lucrativos Impedidas | PJ |
| `portal-transparencia/leniencia` | `/acordos-leniencia` | Acordos de leniência firmados com a CGU | PJ |

**Fotografia histórica03/09:** CEAF ficou fora da primeira onda. Em16/10/2026, `EndpointCgu::CEAF` e o provider nativo existem; seleção segue `consultas.ceaf_provider`, sem mudança comercial por esta auditoria. Endpoint `/ceaf`, filtro `cpfSancionado`, PF-only, shape próprio. Os cinco endpoints agora têm canários independentes; [contrato e limites](portal-transparencia.md#canários-de-credencial-e-contrato-por-endpoint--16102026).

## Precificação

| Item | Valor |
|---|---|
| **Emolumento da origem** | **R$ 0,00** — a CGU não fatura dados abertos |
| **Custo de provedor** | **R$ 0,00** nas 4 fontes (a coluna existe só para paridade com os outros ledgers) |
| **Custo operacional** | automação + varredura completa de páginas + arquivamento do comprovante |
| **Preço ao cliente** | `config('consultas.fontes.{ceis,cnep,cepim,leniencia}')` — **R$ 1,00** default (`CONSULTA_CREDITOS_{CEIS,CNEP,CEPIM,LENIENCIA}`), integrado nos planos de advocacia |

Antes da migração essas 4 custavam **R$ 0,24/chamada** pela revenda InfoSimples (linha de preços em
[`../../verticais/advocacia/fontes.md`](../../verticais/advocacia/fontes.md)). O caminho nativo zera
o custo de provedor **e** remove o truncamento em 15 registros da revenda.

## Flip por fonte

`CONSULTAS_{CEIS,CNEP,CEPIM,LENIENCIA}_PROVIDER` — default `infosimples` (revenda, estado anterior
reversível), `portal_transparencia` liga o caminho nativo. Migrável em ondas, sem deploy; ligar em
prod exige `config:cache` (app + worker + scheduler) **e** `queue:restart`.

## Disponibilidade

- Pública, sem restrição de conta. Requer chave gratuita de dados abertos (`chave-api-dados`).
- Rate-limit: 400 req/min (06h–24h), 700 req/min (00h–06h) → `403`/`429`.
- HTTP puro, `GET`/JSON, sem captcha e sem login nas chamadas.
- A base atualiza 1×/dia (`cache-control: public, max-age=7200`).

---

**Contrato operacional:** [`README.md`](portal-transparencia.md) · **Ledger de smokes:** [`smokes.md`](portal-transparencia-smokes.md)

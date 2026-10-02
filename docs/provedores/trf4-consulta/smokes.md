---
status: em-andamento
atualizado: 2026-10-01
owner: OficialData
tags: [provedor, trf4, smokes]
---

# Evidência operacional — TRF4

Ledger append-only. Sonda: `assets-privados/smokes/eproc-tjsp-20261001/trf4.php` (Turnstile pelo
CapSolver sem proxy, saída direta). Nada persistido, nenhum débito de cliente.

## 2026-10-01 — medição inicial

| chamada | alvo | resposta | custo |
|---|---|---|---|
| GET eproc `eproc.jf{pr,rs,sc}.jus.br/eprocV2` `processo_consulta_publica` | — | `200` ~29 KB, só menu; "Consulta Processo sem Chave" → `consulta.trf4.jus.br` | R$ 0 |
| GET `consulta.trf4.jus.br` CP | — | formulário com Turnstile `0x4AAAAAAAz9OO6niUx_NsLp` | R$ 0 |
| CNPJ PR | INSS `29979036000140` | "CPF/CNPJ não cadastrado. Tente outra forma de consulta…" | 1 Turnstile, R$ 0,01 |
| CNPJ RS | Caixa `00360305000104` | **8.391 processos**, uma página, 3,1 MB, 63 s | 1 Turnstile, R$ 0,01 |
| Número RS | `5000021-27.2010.4.04.7101` | ficha completa: capa, partes, advogados, 10 eventos (36→27), prazo e data final no evento | 1 Turnstile, R$ 0,01 |
| Ficha na mesma sessão | `5000055-93.2010.4.04.7103` | abriu SEM token (16.844 b) | R$ 0 |

Total: 3 Turnstile, ~R$ 0,03 estimados (não conciliado). Artefatos em `/tmp/eproc-tjsp/trf4-*` do
`oficialdata-app-1` e copiados para `assets-privados/smokes/eproc-tjsp-20261001/artefatos/`.

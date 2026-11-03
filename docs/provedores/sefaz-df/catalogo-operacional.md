---
status: em-andamento
atualizado: 2026-11-03
owner: OficialData
tags: [provedor, sefaz-df, cnd-estadual, descoberta]
---

# DF — catálogo operacional

[Contrato parcial](README.md) · [Ledger](smokes.md)

| Chave vendida | Origem | Executor vigente | Caminho próprio |
|---|---|---|---|
| `cnd_estadual`, `uf=DF` | Secretaria de Economia do Distrito Federal | `infosimples`, `sefaz/df/certidao-debitos`, conformeconfiguração | `sefaz_df_certidao` via DF3020 no nó CJF; negativa própria/API privada comprovadas, gate fechado |

Instituição,executor e chave comercial são distintos. Sondagem não prova venda,saúde ou
homologação. Sem alteração de fonte/card/preço/plano/cota;abertura das novasUFs conjunta.


Contrato: [certidão de débitos](certidao-debitos.md). `CaminhoDiretoResolver` seleciona
execução própria somente conforme gate/UF/alvo; API em manutenção não volta à revenda.
Status de processo ou `pronta()` não comprovam cobertura integral/disponibilidade.

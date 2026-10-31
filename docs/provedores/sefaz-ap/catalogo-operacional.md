---
status: em-andamento
atualizado: 2026-10-31
owner: OficialData
tags: [provedor, catalogo, sefaz-ap]
---

# SEFAZ-AP — catálogo operacional

[Estado](README.md) · [Contrato](certidao-debitos.md) · [Ledger](smokes.md)

| Chave vendida | Executor atual | Caminho próprio |
|---|---|---|
| `cnd_estadual`, `uf=AP` | `infosimples`, `sefaz/ap/certidao-debitos` | `sefaz_ap_certidao`, fonte AP fora do registry; gate`cnd_estadual_direta_ap` fechado, serviço RPA não implantado/baseURL vazia |

Origem institucional, executor e chave comercial são distintos. Preço/cota continuam em
`CatalogoFontesAvulsas`, `config/consultas.php` e planos; não criar card/chave nova.
Gate fechado; sem fallback pago após selecionar executor próprio. Abertura conjunta das novas UFs.
Ato CNPJ próprio: custo externoR$0, PDF original negativo arquivado no segundo ato autorizado.
Tempo E2E/volume e demais desfechos pendentes; controles/horários novos nos dois atos, sem dedup
observada. Fonte própria limitada a PJ/CNPJ numérico; CPF/IE continuam no caminho
comercial existente, sem prometer sua homologação própria.

---
status: em-andamento
atualizado: 2026-11-01
owner: OficialData
tags: [provedor, catalogo, sefaz-pe]
---

# SEFAZ-PE — catálogo operacional

[Contrato e estado](README.md) · [Ledger](smokes.md)

| Chave vendida | Executor atual | Caminho próprio |
|---|---|---|
| `cnd_estadual`, `uf=PE` | `infosimples`, `sefaz/pe/certidao-debitos` | Provider`sefaz_pe_certidao`/fonte condicional preparados; gate`cnd_estadual_direta_pe` fechado/baseURL vazia; ponte não implantada |

Chave, preço, cota e card permanecem nas autoridades existentes. Não substituir negativa/narrativa
por regularidade fiscal por semelhança de nome. Sem fallback pago após troca de executor;
abertura das novas UFs conjunta. Nenhum custo próprio de emissão foi homologado.

Em01/11,18:38, **único ato próprio autorizado** entregou PDF negativo original, válido até
29/01/2027, R$0. Abrange dívida ativa PE e declara **inválida para licitação**; não substituir
regularidade fiscal GCC. Provider/parser/integração offline e ponte de sessão preparados/testados;
serviço não implantado, TTL/terceiros/outros desfechos pendentes. Gate fechado, sem chamada de
descoberta ao intermediário. Contrato/limites e hash no ledger.

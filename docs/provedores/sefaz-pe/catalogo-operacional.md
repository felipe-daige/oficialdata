---
status: em-andamento
atualizado: 2026-11-02
owner: OficialData
tags: [provedor, catalogo, sefaz-pe]
---

# SEFAZ-PE — catálogo operacional

[Contrato e estado](README.md) · [Ledger](smokes.md)

| Chave vendida | Executor atual | Caminho próprio |
|---|---|---|
| `cnd_estadual`, `uf=PE` | Normal:`infosimples`,`sefaz/pe/certidao-debitos`;condicional:`sefaz_pe_certidao` | Gate`cnd_estadual_direta_pe` fechado; ponte implantada em`http://rpa:3018`,E2E próprio2,57s/PDF original;TTL/terceiros pendentes |

Chave, preço, cota e card permanecem nas autoridades existentes. Não substituir negativa/narrativa
por regularidade fiscal por semelhança de nome. Sem fallback pago após troca de executor;
abertura das novas UFs conjunta. Ato próprio de01/11 teve custo externoR$0.

Em01/11,18:38, **único ato próprio autorizado** entregou PDF negativo original, válido até
29/01/2027, R$0. Abrange dívida ativa PE e declara **inválida para licitação**; não substituir
regularidade fiscal GCC. Provider/parser/integração offline e ponte de sessão preparados/testados;
ponte implantada em02/11,conexão humana/TTL/terceiros/outros desfechos pendentes. Gate fechado, sem chamada de
descoberta ao intermediário. Contrato/limites e hash no ledger.

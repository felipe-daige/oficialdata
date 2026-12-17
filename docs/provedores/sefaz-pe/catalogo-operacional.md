---
status: em-andamento
atualizado: 2026-12-15
owner: OficialData
tags: [provedor, catalogo, sefaz-pe]
---

# SEFAZ-PE: catálogo operacional

[Contrato e estado](README.md) · [Ledger](smokes.md)

| Chave vendida | Executor atual | Caminho próprio preparado |
|---|---|---|
| `cnd_estadual`, `uf=PE` | `infosimples`, `sefaz/pe/certidao-debitos`, negativa de dívida ativa com ressalva de licitação | `sefaz_pe_regularidade`, CRF da Central de Serviços para CNPJ ou CPF, atendente 3033, gate `cnd_estadual_direta_pe` aberto desde 17/12/2026 (caminho próprio substitui a revenda) |

A chave comercial permanece `cnd_estadual`. A confirmação de situação, prazo e uso
para licitação depende do texto da CRF. O Turnstile é gratuito e o relogin pode consumir
2Captcha. O histórico a seguir se refere à negativa GPF/Portal, com a ponte humana na 3018.

Atualização02/11,20h25: original emitido no endereçoGPF publicado pela revenda, CNPJ próprio
sem IE ativa, tem texto igual aoPortal exceto controle/instante; hash e limites noREADME/ledger.
Isso prova correspondência deste desfecho, não contratosCPF/IE/narrativa/positiva/CRF nem
execução do intermediário. Restrição licitação preservada,PE ainda excluída daAPI/gate fechado.

Em01/11,18:38, **único ato próprio autorizado** entregou PDF negativo original, válido até
29/01/2027, R$0. Abrange dívida ativa PE e declara **inválida para licitação**; não substituir
regularidade fiscal GCC. Provider/parser/integração offline e ponte de sessão preparados/testados;
ponte implantada em02/11,dois alvos/PDFs conferidos e sonda corrigida validada. TTL/volume/outros desfechos e equivalência comercial pendentes. Gate fechado, sem chamada de
descoberta ao intermediário. Contrato/limites e hash no ledger.

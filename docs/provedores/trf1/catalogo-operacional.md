---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [provedor, catalogo, trf1]
---

# TRF1 — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry em **16/10/2026**, sem usuário, sem consulta à origem e sem cobrança.
“Selecionável” não garante sucesso nem dispensa requisitos do alvo, saldo ou acordo. `pronta()`
sozinha não determina venda.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [trf1_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf1PjePrimeiroGrauFonte.php) | `trf1_pje` | Próprio (PJe 1.x, HTTP, sem captcha) | sim | sim / sim (Consulta Processual) | — |
| [trf1_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf1PjeSegundoGrauFonte.php) | `trf1_pje` | Próprio (PJe 1.x, HTTP, sem captcha) | sim | sim / sim (Consulta Processual) | — |

## Evidência e regras compartilhadas

- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Núcleo RichFaces](../../../app/Services/Consultas/PjeLegado/RichFacesPje.php): mesmo parsing do PJe 1.x do TJBA.

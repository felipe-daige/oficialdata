---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, trt22]
---

# TRT22 — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [trt22_pje_consulta_api_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trt22PjeConsultaApiPrimeiroGrauFonte.php) | `pje_consulta_api` | Processos / descoberta | sim | 1 | sim / não / — |
| [trt22_pje_consulta_api_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trt22PjeConsultaApiSegundoGrauFonte.php) | `pje_consulta_api` | Processos / descoberta | sim | 2 | sim / não / — |

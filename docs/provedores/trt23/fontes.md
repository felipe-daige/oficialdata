---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [judicial, tribunal, trt23]
---

# TRT23 — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [trt23_pje_consulta_api_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trt23PjeConsultaApiPrimeiroGrauFonte.php) | `pje_consulta_api` | Processos / descoberta | sim (Anubis via [passaporte](pje-consulta-anubis.md); em manutenção comercial) | 1 | sim / não / — |
| [trt23_pje_consulta_api_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trt23PjeConsultaApiSegundoGrauFonte.php) | `pje_consulta_api` | Processos / descoberta | sim (Anubis via [passaporte](pje-consulta-anubis.md); em manutenção comercial) | 2 | sim / não / — |

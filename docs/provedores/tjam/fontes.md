---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjam]
---

# TJAM — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [tjam_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjamEsajPrimeiroGrauFonte.php) | `esaj` | Processos / descoberta | sim | 1 | sim / sim / não |
| [tjam_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjamEsajSegundoGrauFonte.php) | `esaj` | Processos / descoberta | sim | 2 | sim / sim / não |

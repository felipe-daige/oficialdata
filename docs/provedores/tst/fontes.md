---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tst]
---

# TST — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [cndt](../../../app/Services/Consultas/Fontes/CndtFonte.php) | `rpa_cndt` | Certidão | sim | — | — / — / — |
| [falencias](../../../app/Services/Consultas/Fontes/Advocacia/FalenciasFonte.php) | `infosimples` | Índice nacional | sim | — | — / — / — |

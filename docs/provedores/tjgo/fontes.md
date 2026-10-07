---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjgo]
---

# TJGO — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [tjgo_projudi_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjgoProjudiProcessosFonte.php) | `projudi_tjgo` | Processos / descoberta | sim | 1, 2 | sim / sim / não |

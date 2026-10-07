---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjto]
---

# TJTO — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [tjto_sproc_historico](../../../app/Services/Consultas/Fontes/Advocacia/TjtoSprocHistoricoFonte.php) | `tjto_sproc` | Processos / descoberta | sim | — | não / não / não |
| [tjto_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjtoEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / não |
| [tjto_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjtoEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / não |

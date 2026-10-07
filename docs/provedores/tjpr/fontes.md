---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjpr]
---

# TJPR — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [tjpr_scmpp_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprScmppPrimeiroGrauFonte.php) | `tjpr_scmpp` | Processos / descoberta | não | 1 | sim / não / não |
| [tjpr_scmpp_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprScmppSegundoGrauFonte.php) | `tjpr_scmpp` | Processos / descoberta | não | 2 | sim / não / não |
| [tjpr_projudi_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprProjudiPrimeiroGrauFonte.php) | `projudi` | Processos / descoberta | sim | 1 | sim / sim / não |
| [tjpr_projudi_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprProjudiSegundoGrauFonte.php) | `projudi` | Processos / descoberta | sim | 2 | sim / sim / não |

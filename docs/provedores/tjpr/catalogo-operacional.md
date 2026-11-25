---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, tjpr]
---

# TJPR — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [tjpr_scmpp_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprScmppPrimeiroGrauFonte.php) | `tjpr_scmpp` | Próprio | não | fora da vitrine / fora da vitrine | — |
| [tjpr_scmpp_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprScmppSegundoGrauFonte.php) | `tjpr_scmpp` | Próprio | não | fora da vitrine / fora da vitrine | — |
| [tjpr_projudi_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprProjudiPrimeiroGrauFonte.php) | `projudi` | Próprio | sim | sim / sim | — |
| [tjpr_projudi_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprProjudiSegundoGrauFonte.php) | `projudi` | Próprio | sim | sim / sim | — |
| [tjpr_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprEprocPrimeiroGrauFonte.php) | `eproc` | Próprio | sim | busca nacional/varredura PF e PJ / sim | — |
| [tjpr_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprEprocSegundoGrauFonte.php) | `eproc` | Próprio | sim | busca nacional/varredura PF e PJ / sim | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.

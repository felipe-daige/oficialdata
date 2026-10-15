---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [provedor, catalogo, tjmt]
---

# TJMT — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, revista em **15/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [tjmt_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjmtProcessosFonte.php) | `tjmt_consulta` | Próprio (API pública) | sim | sim / sim | — |
| [certidao_tjmt_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Próprio (SEC, reCAPTCHA v3) | não (até a liberação) | sim (após liberação) / não | — |
| [certidao_tjmt_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Próprio (SEC, reCAPTCHA v3) | não (até a liberação) | sim (após liberação) / não | — |
| [certidao_tjmt_civel_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Próprio (SEC, reCAPTCHA v3) | não (até a liberação) | sim (após liberação) / não | — |
| [certidao_tjmt_criminal_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Próprio (SEC, reCAPTCHA v3) | não (até a liberação) | sim (após liberação) / não | — |
| [certidao_tjmt_eleitoral_1g](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Próprio (SEC, reCAPTCHA v3) | não (até a liberação) | sim (após liberação) / não | — |
| [certidao_tjmt_eleitoral_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Próprio (SEC, reCAPTCHA v3) | não (até a liberação) | sim (após liberação) / não | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.

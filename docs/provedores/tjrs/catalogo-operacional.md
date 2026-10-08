---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, tjrs]
---

# TJRS — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [certidao_tjrs_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjrsCivelFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjrs_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjrsFalenciaFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjrs_familia](../../../app/Services/Consultas/Fontes/Advocacia/TjrsFamiliaFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjrs_orfanologica](../../../app/Services/Consultas/Fontes/Advocacia/TjrsOrfanologicaFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjrs_insolvencia](../../../app/Services/Consultas/Fontes/Advocacia/TjrsInsolvenciaFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjrs_execucao_patrimonial](../../../app/Services/Consultas/Fontes/Advocacia/TjrsExecucaoPatrimonialFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjrs_execucao_fiscal](../../../app/Services/Consultas/Fontes/Advocacia/TjrsExecucaoFiscalFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjrs_folha_corrida](../../../app/Services/Consultas/Fontes/Advocacia/TjrsAlvaraFolhaCorridaFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / fora da vitrine | — |
| [certidao_tjrs_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjrsCriminalFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / fora da vitrine | — |
| [certidao_tjrs_inelegibilidade_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjrsInelegibilidadeCriminalFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / fora da vitrine | — |
| [certidao_tjrs_inelegibilidade_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjrsInelegibilidadeCivelFonte.php) | `tjrs_certidoes` | Próprio | sim | sim / fora da vitrine | — |
| [tjrs_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrsEprocPrimeiroGrauFonte.php) | `eproc` | Próprio | não | fora da vitrine / fora da vitrine | — |
| [tjrs_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrsEprocSegundoGrauFonte.php) | `eproc` | Próprio | não | fora da vitrine / fora da vitrine | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.

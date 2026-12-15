---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, tjba]
---

# TJBA — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

Em 15/12/2026, as duas chaves PJe passaram a declarar o provider `pje_consulta_publica`
no código. As linhas abaixo preservam as medições de seleção de 07/10. O [contrato atual](sistemas.md)
registra os testes e a homologação pendente da nova porta.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [certidao_tjba_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjbaCivelFonte.php) | `tjba_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjba_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjbaFalenciaFonte.php) | `tjba_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjba_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjbaCriminalFonte.php) | `tjba_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjba_criminal_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjbaCriminalSegundoGrauFonte.php) | `tjba_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjba_juizado_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjbaJuizadoCivelFonte.php) | `tjba_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjba_inventario](../../../app/Services/Consultas/Fontes/Advocacia/TjbaInventarioFonte.php) | `tjba_certidoes` | Próprio | sim | sim / fora da vitrine | — |
| [certidao_tjba_interdicao](../../../app/Services/Consultas/Fontes/Advocacia/TjbaInterdicaoFonte.php) | `tjba_certidoes` | Próprio | sim | sim / fora da vitrine | — |
| [certidao_tjba_eleitoral_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjbaEleitoralSegundoGrauFonte.php) | `tjba_certidoes` | Próprio | sim | sim / fora da vitrine | — |
| [certidao_tjba_juizado_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjbaJuizadoCriminalFonte.php) | `tjba_certidoes` | Próprio | sim | sim / fora da vitrine | — |
| [tjba_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaEprocPrimeiroGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |
| [tjba_saj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaSajPrimeiroGrauFonte.php) | `tjba_saj` | Próprio | sim | sim / sim | — |
| [tjba_saj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaSajSegundoGrauFonte.php) | `tjba_saj` | Próprio | sim | sim / sim | — |
| [tjba_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaPjePrimeiroGrauFonte.php) | `tjba_pje` | Próprio | sim | sim / sim | — |
| [tjba_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaPjeSegundoGrauFonte.php) | `tjba_pje` | Próprio | sim | sim / sim | — |
| [tjba_projudi_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjbaProjudiPrimeiroGrauFonte.php) | `tjba_projudi` | Próprio | sim | sim / sim | — |
| [tjba_carteira_cnpj](../../../app/Services/Consultas/Fontes/Advocacia/TjbaCarteiraCnpjFonte.php) | `tjba_certidoes` | Próprio | sim | fora da vitrine / sim | — |
| [tjba_carteira_falencias_cnpj](../../../app/Services/Consultas/Fontes/Advocacia/TjbaCarteiraFalenciasCnpjFonte.php) | `tjba_certidoes` | Próprio | sim | fora da vitrine / sim | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.

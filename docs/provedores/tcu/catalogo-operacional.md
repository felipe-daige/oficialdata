---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, tcu]
---

# TCU — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [certidao_tcu](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTcuFonte.php) | `tcu_certidoes` | Próprio | sim | fora da vitrine / sim | — |
| [tcu_cnp](../../../app/Services/Consultas/Fontes/Advocacia/TcuCnpFonte.php) | `tcu_certidoes` | Próprio | sim | sim / sim | — |
| [tcu_cni_inidoneo](../../../app/Services/Consultas/Fontes/Advocacia/TcuCniInidoneoFonte.php) | `tcu_certidoes` | Próprio | sim | sim / sim | — |
| [tcu_cni_inabilitado](../../../app/Services/Consultas/Fontes/Advocacia/TcuCniInabilitadoFonte.php) | `tcu_certidoes` | Próprio | sim | sim / fora da vitrine | — |
| [tcu_contas_irregulares](../../../app/Services/Consultas/Fontes/Advocacia/TcuContasIrregularesFonte.php) | `tcu_certidoes` | Próprio | sim | sim / sim | — |
| [tcu_contas_irregulares_eleitoral](../../../app/Services/Consultas/Fontes/Advocacia/TcuContasIrregularesEleitoralFonte.php) | `tcu_certidoes` | Próprio | sim | sim / fora da vitrine | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [Medições de caminhos próprios de sanções](../../plataforma/camada-consultas/fontes-sancao-caminho-proprio.md): contexto compartilhado e provas por seção.

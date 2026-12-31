---
status: em-andamento
atualizado: 2026-12-28
owner: OficialData
tags: [provedor, catalogo, cgu]
---

# CGU — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [ceis](../../../app/Services/Consultas/Fontes/Advocacia/CeisFonte.php) | `portal_transparencia` | Próprio | sim | sim / sim | — |
| [cnep](../../../app/Services/Consultas/Fontes/Advocacia/CnepFonte.php) | `portal_transparencia` | Próprio | sim | sim / sim | — |
| [cgu_cnc](../../../app/Services/Consultas/Fontes/Advocacia/CguCncFonte.php) | `infosimples` | Terceiro | sim | sim / sim | — |
| [cgu_cnc_agente_publico](../../../app/Services/Consultas/Fontes/Advocacia/CguCncAgentePublicoFonte.php) | `infosimples` | Terceiro | sim | sim / fora da vitrine | — |
| [cepim](../../../app/Services/Consultas/Fontes/Advocacia/CepimFonte.php) | `portal_transparencia` | Próprio | sim | fora da vitrine / sim | — |
| [leniencia](../../../app/Services/Consultas/Fontes/Advocacia/LenienciaFonte.php) | `portal_transparencia` | Próprio | sim | fora da vitrine / sim | — |
| [ceaf](../../../app/Services/Consultas/Fontes/Advocacia/CeafFonte.php) | `portal_transparencia` | Próprio | sim | sim / fora da vitrine | — |
| [garantia_safra](../../../app/Services/Consultas/Fontes/Advocacia/GarantiaSafraFonte.php) | `portal_transparencia` | Próprio | não | fechada até a prova real / fora da vitrine | [Contrato](README.md#garantia-safra) |
| [pep_cgu](../../../app/Services/Consultas/Fontes/Advocacia/PepCguFonte.php) | `listas_publicas` | Base própria (28/12/2026) | não (exige lista carregada e liberação ao público) | fechada ao público | não há |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.
- [Medições de caminhos próprios de sanções](../../plataforma/camada-consultas/fontes-sancao-caminho-proprio.md): contexto compartilhado e provas por seção.

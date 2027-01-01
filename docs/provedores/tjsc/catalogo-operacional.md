---
status: em-andamento
atualizado: 2026-12-31
owner: OficialData
tags: [provedor, catalogo, tjsc]
---

# TJSC — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [certidao_tjsc](../../../app/Services/Consultas/Fontes/Advocacia/TjscPedidoCertidaoFonte.php) | `infosimples` | Terceiro | não | não / não | — |
| [certidao_tjsc_civel_1g](../../../app/Services/Consultas/Fontes/Advocacia/TjscCivelEprocFonte.php) | `eproc_certidoes` | Próprio, cível de 1º grau | não | não / não | [Contrato](certidoes.md) |
| [certidao_tjsc_civel_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjscCivelEprocFonte.php) | `eproc_certidoes` | Próprio, cível de 2º grau | não | não / não | [Contrato](certidoes.md) |
| [tjsc_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjscEprocPrimeiroGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |
| [tjsc_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjscEprocSegundoGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |

Atualização local de 31/12/2026. As duas chaves cíveis próprias ficam fora do registro com as travas fechadas. [Condições de abertura](certidoes.md).

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.

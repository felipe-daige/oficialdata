---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, tjto]
---

# TJTO — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [tjto_sproc_historico](../../../app/Services/Consultas/Fontes/Advocacia/TjtoSprocHistoricoFonte.php) | `tjto_sproc` | Próprio | sim | fora da vitrine / sim | — |
| [tjto_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjtoEprocPrimeiroGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |
| [tjto_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjtoEprocSegundoGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |
| `certidao_tjto_civel_1g` / `TjtoCertidaoFonte` | `tjto_certidoes` | Próprio automático eproc | sim | sim / sim | — |
| `certidao_tjto_criminal_1g` / `TjtoCertidaoFonte` | `tjto_certidoes` | Próprio automático eproc | sim | sim / sim | — |
| `certidao_tjto_falencia_1g` / `TjtoCertidaoFonte` | `tjto_certidoes` | Próprio automático eproc | sim | sim / fechado por custas | — |
| `certidao_tjto_execucao_fiscal_1g` / `TjtoCertidaoFonte` | `tjto_certidoes` | Próprio automático eproc | sim | sim / fechado por custas | — |
| `certidao_tjto_geral_1g` / `TjtoCertidaoFonte` | `tjto_certidoes` | Próprio automático eproc | sim | sim / sim | — |
| `certidao_tjto_tutela_curatela_1g` / `TjtoCertidaoFonte` | `tjto_certidoes` | Próprio automático eproc | sim | sim / sim | — |
| `certidao_tjto_civel_2g` / `TjtoCertidaoFonte` | `tjto_certidoes` | Próprio automático eproc | sim | sim / sim | — |
| `certidao_tjto_criminal_2g` / `TjtoCertidaoFonte` | `tjto_certidoes` | Próprio automático eproc | sim | sim / sim | — |
| `certidao_tjto_geral_2g` / `TjtoCertidaoFonte` | `tjto_certidoes` | Próprio automático eproc | sim | sim / sim | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.

Certidões homologadas pelo produto nos lotes 868/869/870, não apenas por `pronta()`. [Contrato](certidoes.md), [matriz/preços](certidoes-catalogo.md), [ledger](certidoes-smokes.md). Requerimento manual não integra a entrega e permanece fechado.

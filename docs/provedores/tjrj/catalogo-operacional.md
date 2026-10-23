---
status: em-andamento
atualizado: 2026-10-23
owner: OficialData
tags: [provedor, catalogo, tjrj]
---

# TJRJ — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [certidao_tjrj_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjrjCivelDiretaFonte.php) | `tjrj_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjrj_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjrjFalenciaDiretaFonte.php) | `tjrj_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjrj_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjrjCriminalDiretaFonte.php) | `tjrj_certidoes` | Próprio | sim | sim / sim | — |
| [certidao_tjrj_fazendaria](../../../app/Services/Consultas/Fontes/Advocacia/TjrjFazendariaDiretaFonte.php) | `tjrj_certidoes` | Próprio | sim | sim / sim | — |
| [tjrj_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrjEprocPrimeiroGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |
| [tjrj_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrjEprocSegundoGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |
| [tjrj_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjrjProcessosFonte.php) | `infosimples` | Terceiro | não | fora da vitrine / fora da vitrine | — |
| [tjrj_dcp_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjrjDcpProcessosFonte.php) | `tjrj_dcp` | Próprio (23/10/2026) | sim | fora da vitrine / fora da vitrine | monitoramento por número do `0…` do sistema antigo; ver [dcp.md](dcp.md) |
| [tjrj_eproc_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjrjEprocProcessosFonte.php) | `infosimples` | Terceiro | sim | fora da vitrine / fora da vitrine | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.

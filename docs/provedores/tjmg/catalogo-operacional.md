---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, tjmg]
---

# TJMG — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [certidao_tjmg_civel](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTjmgCivelFonte.php) | `rpa_tjmg` | Próprio | sim | sim / sim | — |
| [certidao_tjmg_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTjmgCriminalFonte.php) | `rpa_tjmg` | Próprio | sim | sim / sim | — |
| [tjmg_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjmgProcessosFonte.php) | `infosimples` | Terceiro | sim | fora da vitrine / fora da vitrine | — |
| [tjmg_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmgEprocPrimeiroGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |
| [tjmg_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmgEprocSegundoGrauFonte.php) | `eproc` | Próprio | sim | sim / sim | — |
| [tjmg_pje_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjmgPjeProcessosFonte.php) | `tjmg_pje` | Próprio (23/10/2026) | sim | fora da vitrine / fora da vitrine | monitoramento por número do `5…` não migrado; ver [pje.md](pje.md) |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.
- [InfoSimples — contrato](../infosimples/README.md) e [ledger](../infosimples/smokes.md): conferir slug, parâmetros e provas; não gastar para descobrir contrato.

---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, catalogo, tjdft]
---

# TJDFT — catálogo operacional

[Visão geral](README.md) · [Todas as origens](../origens.md)

Fotografia do registry e `CatalogoFontesAvulsas::grupos(PF/PJ)` em **07/10/2026**, sem usuário,
sem consulta à origem e sem cobrança. “Selecionável” não garante sucesso nem dispensa requisitos
do alvo, saldo, acordo, depósito ou cotação. `pronta()` sozinha não determina venda.
Preços, custo de captcha e reservas não são inferidos: autoridade em catálogo/config e contrato.

| Chave / implementação | Provider declarado | Natureza do caminho | `pronta()` | Selecionável PF / PJ | Caminho direto relacionado |
|---|---|---|---|---|---|
| [certidao_tjdft_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjdftCivelFonte.php) | `tjdft_certidoes` | Próprio | sim | sim, desde a prova de 22/12/2026 / sim | — |
| [certidao_tjdft_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjdftFalenciaFonte.php) | `tjdft_certidoes` | Próprio | sim | fora da vitrine / sim | — |
| [certidao_tjdft_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjdftCriminalFonte.php) | `tjdft_certidoes` | Próprio | sim | fora da vitrine / sim | — |
| [certidao_tjdft_especial](../../../app/Services/Consultas/Fontes/Advocacia/TjdftEspecialFonte.php) | `tjdft_certidoes` | Próprio | sim | fora da vitrine / sim | — |
| [tjdft_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjdftPjePrimeiroGrauFonte.php) | `pje_consulta_publica` | Próprio | sim | sim / sim | — |
| [tjdft_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjdftPjeSegundoGrauFonte.php) | `pje_consulta_publica` | Próprio | sim | sim / sim | — |

## Evidência e regras compartilhadas

- [Resolver do caminho direto](../../../app/Services/Consultas/CaminhoDiretoResolver.php): a seleção pode depender de UF, município, alvo e sessão; ter par não significa fallback automático.
- [Resolver de providers](../../../app/Services/Consultas/ProviderResolver.php): execução concreta e envelope observado.
- [Catálogo comercial](../../../app/Services/Advocacia/CatalogoFontesAvulsas.php): seleção/preço/acordo; não copiar valores para outra autoridade.
- [Contrato comercial das fontes](../../plataforma/rpa/contrato-fonte-comercial.md): disponibilidade, autenticação, custo, duração e falhas.

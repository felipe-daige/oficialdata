---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [judicial, tribunal, tjdft]
---

# TJDFT — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjdft_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjdftCivelFonte.php) | `tjdft_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjdft_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjdftFalenciaFonte.php) | `tjdft_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjdft_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjdftCriminalFonte.php) | `tjdft_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjdft_especial](../../../app/Services/Consultas/Fontes/Advocacia/TjdftEspecialFonte.php) | `tjdft_certidoes` | Certidão | sim | — | — / — / — |
| [tjdft_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjdftPjePrimeiroGrauFonte.php) | `pje_consulta_publica` | Processos / descoberta | sim | 1 | sim / sim / não |
| [tjdft_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjdftPjeSegundoGrauFonte.php) | `pje_consulta_publica` | Processos / descoberta | sim | 2 | sim / sim / não |

## Vigilância e contrato revalidados — 15/10/2026

O contrato do PJe público exige `result` como lista e cada linha com `numeroProcesso`. HTTP200 com null, texto, objeto ou linhas de erro é falha técnica/retry; não vira lista vazia. Sem novas chamadas, mudanças de fonte ou gates nesta auditoria.

Detalhes e pendências na [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

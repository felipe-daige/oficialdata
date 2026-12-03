---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [judicial, tribunal, tjmt]
---

# TJMT — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **2026-10-15**. `pronta()` é requisito operacional, não veredito de venda.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus | Número / documento / OAB |
|---|---|---|---|---|---|
| [tjmt_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjmtProcessosFonte.php) | `tjmt_consulta` | Processos; motor interno (monitoramento, vigilância, OAB) | sim (fora da vitrine desde 02/12/2026) | 1 e 2 | sim / sim / sim |
| [tjmt_processos_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmtProcessosPrimeiroGrauFonte.php) | `tjmt_consulta` | Processos / descoberta | sim (à venda, 02/12/2026) | 1 | sim / sim / não |
| [tjmt_processos_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmtProcessosSegundoGrauFonte.php) | `tjmt_consulta` | Processos / descoberta | sim (à venda, 02/12/2026) | 2 | sim / sim / não |
| [certidao_tjmt_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Certidão online PF (cível 1º) | sim (à venda) | 1 | — / PDF próprio / — |
| [certidao_tjmt_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Certidão online PF (criminal 1º) | sim (à venda) | 1 | — / PDF próprio / — |
| [certidao_tjmt_civel_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Certidão online PF (cível 2º) | sim (à venda) | 2 | — / PDF próprio / — |
| [certidao_tjmt_criminal_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Certidão online PF (criminal 2º) | sim (à venda) | 2 | — / PDF próprio / — |
| [certidao_tjmt_eleitoral_1g](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Certidão online PF (eleitoral 1º) | sim (à venda) | 1 | — / PDF próprio / — |
| [certidao_tjmt_eleitoral_2g](../../../app/Services/Consultas/Fontes/Advocacia/TjmtCertidaoFonte.php) | `tjmt_sec` | Certidão online PF (eleitoral 2º) | sim (à venda) | 2 | — / PDF próprio / — |

Contratos: [Consulta Processual unificada](consulta-processual.md) e [certidões pelo SEC](certidoes-sec.md).

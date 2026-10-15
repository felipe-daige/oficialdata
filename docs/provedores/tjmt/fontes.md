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
| [tjmt_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjmtProcessosFonte.php) | `tjmt_consulta` | Processos / descoberta | não (até a liberação) | 1 e 2 (card único) | sim / sim / após prova |

Contrato: [Consulta Processual unificada](consulta-processual.md). Certidões (`certidao_tjmt_civel`,
`certidao_tjmt_criminal`) seguem sem classe, em manutenção, até o S2 (SEC).

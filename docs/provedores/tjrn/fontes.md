---
status: em-andamento
atualizado: 2026-11-16
owner: OficialData
tags: [judicial, tribunal, tjrn]
---

# TJRN — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus | Número / documento / OAB |
|---|---|---|---|---|---|
| [tjrn_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrnPjePrimeiroGrauFonte.php) (16/11/2026) | `pje_consulta_publica` (`via_navegador`) | Processos / descoberta | sim (com a ponte de pé) | 1º | sim / CNPJ / não |
| [tjrn_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrnPjeSegundoGrauFonte.php) (16/11/2026) | `pje_consulta_publica` (`via_navegador`) | Processos / descoberta | sim (com a ponte de pé) | 2º | sim / CNPJ / não |

Provas em [smokes.md](smokes.md). Certidões do TJRN não tratadas.

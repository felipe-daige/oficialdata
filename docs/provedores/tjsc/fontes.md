---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjsc]
---

# TJSC — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjsc](../../../app/Services/Consultas/Fontes/Advocacia/TjscPedidoCertidaoFonte.php) | `infosimples` | Certidão | não | — | — / — / — |
| [tjsc_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjscEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjsc_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjscEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / não |

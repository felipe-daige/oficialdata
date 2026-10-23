---
status: em-andamento
atualizado: 2026-10-23
owner: OficialData
tags: [judicial, tribunal, tjrj]
---

# TJRJ — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjrj_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjrjCivelDiretaFonte.php) | `tjrj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrj_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjrjFalenciaDiretaFonte.php) | `tjrj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrj_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjrjCriminalDiretaFonte.php) | `tjrj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjrj_fazendaria](../../../app/Services/Consultas/Fontes/Advocacia/TjrjFazendariaDiretaFonte.php) | `tjrj_certidoes` | Certidão | sim | — | — / — / — |
| [tjrj_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrjEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjrj_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjrjEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / não |
| [tjrj_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjrjProcessosFonte.php) | `infosimples` | Processos / descoberta | não | 1 | não / sim / — |
| [tjrj_eproc_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjrjEprocProcessosFonte.php) | `infosimples` | Processos / descoberta | sim | 1 | sim / sim / — |
| [tjrj_dcp_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjrjDcpProcessosFonte.php) | `tjrj_dcp` | Processos (só monitoramento por número, fora da vitrine) | sim (23/10/2026) | 1 | sim / não / não |

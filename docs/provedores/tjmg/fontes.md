---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjmg]
---

# TJMG — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjmg_civel](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTjmgCivelFonte.php) | `rpa_tjmg` | Certidão | sim | — | — / — / — |
| [certidao_tjmg_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTjmgCriminalFonte.php) | `rpa_tjmg` | Certidão | sim | — | — / — / — |
| [tjmg_processos](../../../app/Services/Consultas/Fontes/Advocacia/TjmgProcessosFonte.php) | `infosimples` | Processos / descoberta | sim | — | — / — / — |
| [tjmg_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmgEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjmg_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmgEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / não |

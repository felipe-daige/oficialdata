---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, trf6]
---

# TRF6 — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_trf6_civel](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CivelFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_trf6_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CriminalFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_trf6_civel_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CivelDiretaFonte.php) | `rpa_trf6` | Certidão | sim | — | — / — / — |
| [certidao_trf6_criminal_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6CriminalDiretaFonte.php) | `rpa_trf6` | Certidão | sim | — | — / — / — |
| [certidao_trf6_eleitoral](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf6EleitoralFonte.php) | `rpa_trf6` | Certidão | sim | — | — / — / — |
| [trf6_eproc_processos](../../../app/Services/Consultas/Fontes/Advocacia/Trf6EprocProcessosFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / não |
| [trf6_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf6EprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / não |

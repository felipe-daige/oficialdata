---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjms]
---

# TJMS — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjms](../../../app/Services/Consultas/Fontes/Advocacia/TjmsPedidoFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_tjms_direta](../../../app/Services/Consultas/Fontes/Advocacia/TjmsCivelDiretaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjms_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjmsCriminalFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjms_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjmsFalenciaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjms_crime_militar](../../../app/Services/Consultas/Fontes/Advocacia/TjmsCrimeMilitarFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjms_inventarios](../../../app/Services/Consultas/Fontes/Advocacia/TjmsInventariosFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [tjms_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEsajSegundoGrauFonte.php) | `esaj` | Processos / descoberta | sim | 2 | sim / sim / sim |
| [tjms_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEsajPrimeiroGrauFonte.php) | `esaj` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjms_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjms_eproc_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjmsEprocSegundoGrauFonte.php) | `eproc` | Processos / descoberta | sim | 2 | sim / sim / sim |

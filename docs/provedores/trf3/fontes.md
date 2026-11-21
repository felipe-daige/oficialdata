---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, trf3]
---

# TRF3 — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_trf3](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf3Fonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_trf3_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf3DiretaFonte.php) | `rpa_trf3` | Certidão | sim | — | — / — / — |
| [certidao_trf3_criminal](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf3CriminalFonte.php) | `rpa_trf3` | Certidão | sim | — | — / — / — |
| [trf3_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf3PjePrimeiroGrauFonte.php) (15/11/2026) | `pje_legado` (`via_navegador`) | Processos / descoberta | sim | 1º | sim / CNPJ (CPF sem prova) / não |
| [certidao_trf3_eleitoral](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoTrf3EleitoralFonte.php) | `rpa_trf3` | Certidão | sim | — | — / — / — |

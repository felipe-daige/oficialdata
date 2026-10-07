---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, stj]
---

# STJ — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_stj](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoStjFonte.php) | `infosimples` | Certidão | sim | — | — / — / — |
| [certidao_stj_direta](../../../app/Services/Consultas/Fontes/Advocacia/CertidaoStjDiretaFonte.php) | `stj_certidoes` | Certidão | sim | — | — / — / — |

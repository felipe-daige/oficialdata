---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjal]
---

# TJAL — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [certidao_tjal_civel](../../../app/Services/Consultas/Fontes/Advocacia/TjalCivelFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjal_criminal](../../../app/Services/Consultas/Fontes/Advocacia/TjalCriminalFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [certidao_tjal_falencia](../../../app/Services/Consultas/Fontes/Advocacia/TjalFalenciaFonte.php) | `saj_certidoes` | Certidão | sim | — | — / — / — |
| [tjal_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjalEsajPrimeiroGrauFonte.php) | `esaj` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjal_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjalEsajSegundoGrauFonte.php) | `esaj` | Processos / descoberta | sim | 2 | sim / sim / não |

---
status: em-andamento
atualizado: 2026-10-24
owner: OficialData
tags: [judicial, tribunal, tjce]
---

# TJCE — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [tjce_esaj_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjceEsajPrimeiroGrauFonte.php) | `esaj` | Processos / descoberta | sim | 1 | sim / sim / sim |
| [tjce_esaj_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjceEsajSegundoGrauFonte.php) | `esaj` | Processos / descoberta | sim | 2 | sim / sim / não |
| [tjce_pje_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjcePjePrimeiroGrauFonte.php) | `tjce_pje` | Processos (só monitoramento por número, fora da vitrine) | sim (24/10/2026) | 1 | sim / não / não |
| [tjce_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjcePjeSegundoGrauFonte.php) | `tjce_pje` | Processos (só monitoramento por número, fora da vitrine) | sim (24/10/2026) | 2 | sim / não / não |

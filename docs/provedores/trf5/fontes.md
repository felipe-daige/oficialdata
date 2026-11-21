---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, trf5]
---

# TRF5 — inventário de fontes

[Visão geral](README.md)

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [trf5_processos](../../../app/Services/Consultas/Fontes/Advocacia/Trf5ProcessosFonte.php) | `infosimples` | Processos / descoberta | não | — | — / — / — |
| [trf5_pje_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf5PjeSegundoGrauFonte.php) (15/11/2026) | `pje_legado` | Processos / descoberta | sim | 2º | sim / CPF e CNPJ / não |

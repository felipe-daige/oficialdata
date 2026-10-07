---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjpr]
---

# TJPR — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **PR**.

## Onde retomar

SCMPP e Projudi são portas distintas. A presença de relações Projudi e gate pronto não comprova leitura de movimentações nem carteira integral. Certidões de 1º grau podem depender do distribuidor da comarca e custas; a spec não é emissão homologada.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [tjpr_scmpp_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprScmppPrimeiroGrauFonte.php) | `tjpr_scmpp` | Processos / descoberta | não | 1 | sim / não / não |
| [tjpr_scmpp_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprScmppSegundoGrauFonte.php) | `tjpr_scmpp` | Processos / descoberta | não | 2 | sim / não / não |
| [tjpr_projudi_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprProjudiPrimeiroGrauFonte.php) | `projudi` | Processos / descoberta | sim | 1 | sim / sim / não |
| [tjpr_projudi_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjprProjudiSegundoGrauFonte.php) | `projudi` | Processos / descoberta | sim | 2 | sim / sim / não |

## Contratos, provas e contexto

- [tjpr-scmpp — contrato](../tjpr-scmpp/README.md) · [smokes](../tjpr-scmpp/smokes.md)
- [certidoes-distribuicao-tjpr.md](../../verticais/advocacia/certidoes-distribuicao-tjpr.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

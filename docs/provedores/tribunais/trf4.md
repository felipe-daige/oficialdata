---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, trf4]
---

# TRF4 — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **PR, RS, SC**.

## Onde retomar

Consulta oficial própria, diferente da busca interna do eproc. Contrato registra que a descoberta por documento no PR/SC alcança processos antigos; não prometer carteira integral a partir dela. OAB não homologada no ledger inicial.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [trf4_processos_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf4ProcessosPrimeiroGrauFonte.php) | `trf4_consulta` | Processos / descoberta | sim | 1 | sim / sim / não |
| [trf4_processos_segundo_grau](../../../app/Services/Consultas/Fontes/Advocacia/Trf4ProcessosSegundoGrauFonte.php) | `trf4_consulta` | Processos / descoberta | sim | 2 | sim / sim / não |

## Contratos, provas e contexto

- [trf4-consulta — contrato](../trf4-consulta/README.md) · [smokes](../trf4-consulta/smokes.md)
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

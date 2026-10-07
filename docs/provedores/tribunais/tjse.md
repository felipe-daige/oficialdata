---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjse]
---

# TJSE — memória de cobertura

[Estados](estados.md) · [Convenções e índice](README.md) · [Fontes nacionais](fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **SE**.

## Onde retomar

Eproc de 1º grau tem contrato próprio. O censo não comprovou acervo eproc de 2º grau; não criar fonte gêmea por suposição. Sistema próprio/legado e certidões exigem medição específica.

## Fontes verificadas no código e runtime

Leitura local em **07/10/2026**, sem chamadas aos tribunais. `pronta()` é requisito operacional,
não veredito de venda, saúde externa ou homologação. Preço/seleção: `CatalogoFontesAvulsas`.

| Fonte / implementação | Provider | Tipo | `pronta()` | Graus declarados | Número / documento / OAB declarados |
|---|---|---|---|---|---|
| [tjse_eproc_primeiro_grau](../../../app/Services/Consultas/Fontes/Advocacia/TjseEprocPrimeiroGrauFonte.php) | `eproc` | Processos / descoberta | sim | 1 | sim / sim / sim |

## Contratos, provas e contexto

- [tjse-eproc — contrato](../tjse-eproc/README.md) · [smokes](../tjse-eproc/smokes.md)
- [Inventário documental completo](referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

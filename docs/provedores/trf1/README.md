---
status: em-andamento
atualizado: 2026-10-16
owner: OficialData
tags: [judicial, tribunal, trf1, pje]
---

# TRF1 — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Federal**. Recorte territorial para organizar o trabalho: **AC, AP, AM, BA, DF, GO, MA, MT, PA, PI, RO, RR, TO**.

## Onde retomar

**S4 da frente Mato Grosso (2026-10-16).** `trf1_pje_processos` — consulta pública do PJe 1.x, 1º e
2º grau, card único: busca por CPF/CNPJ com partição por data de autuação contra o teto de 30, ficha
e monitoramento por número. Prova técnica R$ 0 feita (ver [smokes](smokes.md)). **Próximo passo:**
liberar em janela de admin e provar pelo produto (lote real na conta admin); abrir ao cliente só com
OK do Felipe.

Limites declarados: só o PJe (autos físicos ficam no processual legado, só por número); parte com
mais de 30 processos num mesmo dia sai parcial; de dia, parte muito grande no 1º grau pode estourar
o tempo da origem ("Falha na transação") — vira período pendente/retry, nunca ausência. Carteira por
OAB: o filtro responde (ver contrato), ainda não implementada.

## Documentos neste diretório

- [Contrato do PJe 1.x](pje-consulta-publica.md): transporte, busca, teto, partição, ficha.
- [Smokes](smokes.md): ledger das provas (R$ 0).
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Catálogo operacional](catalogo-operacional.md): chave, provider, `pronta()` e vitrine.

## Contratos, provas e contexto

- Certidão do TRF1: Unificada do CJF (`certidao_trf`), em `docs/provedores/cjf/`.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [x] Conferir sistemas e graus: PJe 1º e 2º grau medidos; processual legado (autos físicos) fora, só por número.
- [ ] Homologar as buscas: número ✅ (1º e 2º grau), CPF ✅ (controle positivo), CNPJ grande — ver smokes; OAB medida, não implementada.
- [x] Certidões: cobertas pelo CJF.
- [ ] Janela de admin, prova pelo produto e abertura com OK.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-16 — S4: provider/fonte do PJe 1.x registrados (núcleo RichFaces compartilhado com o TJBA), contrato e prova técnica R$ 0.

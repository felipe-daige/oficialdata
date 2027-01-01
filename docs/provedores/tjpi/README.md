---
status: pendente
atualizado: 2026-12-02
owner: OficialData
tags: [judicial, tribunal, tjpi]
---

# TJPI — memória de cobertura

**Processos por CNPJ, 18/11/2026:** pelo PDPJ do CNJ (`pdpj_processos_tjpi`), base nacional filtrada por este
tribunal, R$ 0, na varredura PJ e na busca nacional. Capa e último ato, sem a trilha; CPF sem prova.
Contrato e prova: [CNJ](../cnj/README.md#pdpj-fonte-por-tribunal--18112026).

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **PI**.

## Onde retomar

Nenhuma fonte específica deste tribunal foi identificada no recorte do registry inspecionado. Isso não prova ausência de software, acervo ou acesso público. Próximo passo: Fase 1, identificar sistemas e certidões antes de implementar.

## Documentos neste diretório

- [Certidão cível de distribuição](certidoes.md) — medição por leitura da Plataforma Europa e da norma em 31/12/2026.
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- Contrato específico ainda precisa ser consolidado; não criar parâmetros ou prometer cobertura com base apenas no nome do tribunal.
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-02 — PDPJ vendido por grau na tela: `pdpj_processos_tjpi_g1` e `_g2` (a origem não filtra grau; a relação é varrida até 2.000 e ficam os do grau). A combinada `pdpj_processos_tjpi` saiu da vitrine e segue na busca nacional, numa chamada. [CNJ](../cnj/README.md#2026-12-02--pdpj-vendido-por-grau-na-vitrine).
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

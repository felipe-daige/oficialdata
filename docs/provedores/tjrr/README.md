---
status: em-andamento
atualizado: 2026-11-14
owner: OficialData
tags: [judicial, tribunal, tjrr]
---

# TJRR — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **RR**.

## Onde retomar

🟢 **14/11/2026 — Projudi 1º grau por número e CNPJ** (`tjrr_projudi_primeiro_grau`, provider
`TjrrProjudiProvider`). O sistema do tribunal é o **Projudi**, lido pela consulta nova
`consultaprojudi.tjrr.jus.br` (API `consilium-api`). O PJe (`pje.tjrr.jus.br/pje` e `pje2.tjrr.jus.br/pje`)
**não** tem o acervo: não acha processo de 2026 publicado no DJEN e o CNPJ do Banco do Brasil volta 0.

Contrato medido (do IP de produção, sem proxy):

- Toda chamada leva `Authorization: {randstr}:{ticket}` do captcha **Tencent** (app `189992716`), pelo 2Captcha
  com o script `TCaptcha-global.js`. O `TJNCaptcha-global.js` que a página carrega dá `ERROR_CAPTCHA_UNSOLVABLE`.
  Sem ticket: `401 "Captcha expirado"`. **O ticket vale ~50 chamadas** (401 na 52ª, medido 2×), não tempo.
- `GET /processos?cpfCnpj=&comarca=&vara=&page=&size=` — página de 10, base 0 (`size` é ignorado):
  `{data, totalElements, totalPages, size}`. Linha: número, classe, assunto, `versusDescricao`, último andamento.
- Recorte grande: `400 "A consulta excedeu o limite de resultados"`. Teto pequeno (19 passou; o BB estoura até
  numa vara de São Luiz do Anauá). Só se refina por `comarca` (`/comarcas`, 12) e `vara` (`/varas`, 254). O provider
  desce raiz → comarca → vara; vara que ainda estoura fica declarada no card.
- `GET /processos/{CNJ com máscara}` — ficha com polos, advogados, 20 movimentações e `totalMovimentacoes`;
  o resto em `/movimentacoes?page=&size=20`. Inexistente: `404 "Item não encontrado"`. A ficha **não** traz CPF/CNPJ.
- `/recursos` (turmas): o BB estoura na raiz e dá 0 por comarca — **fora**, sem prova.

Pendências: **PF** (falta CPF em laço fechado; a origem não imprime documento de parte), **recursos/2º grau**, e o
teto de tempo (BB: 260 s, 5 captchas, 101 processos, 75 unidades pendentes). Provas: [smokes](smokes.md).

## Documentos neste diretório

- [Certidão cível de distribuição](certidoes.md) — medição por leitura do portal, do JavaScript e da norma em 31/12/2026.
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Smokes](smokes.md): ledger das medições e gastos de captcha.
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

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-11-14 — Projudi 1º grau por número e CNPJ na busca processual; PJe descartado por não ter acervo; captcha Tencent pago.

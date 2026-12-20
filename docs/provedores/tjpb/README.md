---
status: em-andamento
atualizado: 2026-12-20
owner: OficialData
tags: [judicial, tribunal, tjpb]
---

# TJPB — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **PB**.

## Onde retomar

**PJe de 1º grau por CNPJ e número CNJ.** A fonte `tjpb_pje_primeiro_grau` usa o
formulário público pela ponte do navegador. A prova de novembro fechou um positivo com
corte em 30 linhas e um vazio declarado. Em 16/12 a fonte degradou durante a navegação.
A correção de 20/12 foi validada com respostas simuladas. Falta a prova completa por
CNPJ após a atualização da ponte. Acompanhar o [ledger](smokes.md).

A ficha expõe CPF de advogado, sem confirmar o documento da parte. O 2º grau permanece
fora da oferta por falta de resposta consistente. A varredura estadual própria da PB vale só para PJ.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Smokes](smokes.md): ledger das medições.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [Contrato da pesquisa e atualização da ponte](fontes.md#consulta-do-pje-de-1º-grau).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [x] Testar a leitura do formulário já carregado e os limites de tempo e custo com respostas simuladas.
- [ ] Confirmar uma pesquisa completa do 1º grau após a publicação da ponte.

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-20 — A ponte aproveita a página autorizada da sessão do 1º grau. O Laravel limita o tempo e o gasto por sessão da PB. Prova real pendente.
- 2026-12-16: 1º grau `degradado`, desafio passa mas a página estoura 45 s ([smokes](smokes.md)).
- 2026-11-16 — 2º grau remedido (125 s num vazio, fora); custo do desafio passa a ir para `provedor_custos`.
- 2026-11-16 — Desafio do Cloudflare resolvido na aba (autorizado); 1º grau por CNPJ no ar ([smokes](smokes.md)).
- 2026-11-16 — Consulta pública medida: desafio do Cloudflare não cede ao navegador honesto + residencial sem solver.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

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
Em 20/12 a ponte carregou o formulário, mas o PJe devolveu HTTP 403 ao receber o CNPJ.
A [prova real](smokes.md) custou R$ 0,00. A busca nacional por CNPJ usa a consulta
combinada do PDPJ enquanto o PJe estiver degradado e a reserva estiver operacional
com sonda válida. O estado do PJe continua visível na lista de fontes.

A ficha expõe CPF de advogado, sem confirmar o documento da parte. O PJe próprio de 2º grau permanece
fora da oferta por falta de resposta consistente. A varredura estadual própria da PB vale só para PJ.

## Documentos neste diretório

- [Certidão de distribuição cível para PF e PJ](certidoes.md) — medição por leitura de 31/12/2026.
- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- [Smokes](smokes.md): ledger das medições.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [Contrato da pesquisa e atualização da ponte](fontes.md#consulta-do-pje-de-1º-grau).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [x] Testar a leitura do formulário já carregado e os limites de tempo e custo com respostas simuladas.
- [x] Conferir as tramitações do TJPB pelo PDPJ e identificar a origem e os cortes na Ficha.
- [ ] Confirmar uma pesquisa completa por CNPJ no PJe próprio de 1º grau quando ele aceitar o envio.

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-12-20 — A ponte aproveita a página autorizada da sessão do 1º grau. O PJe recusou o envio. A busca nacional usa o PDPJ para os dois graus em uma só consulta quando a reserva atende ao [contrato](fontes.md).
- 2026-12-16: 1º grau `degradado`, desafio passa mas a página estoura 45 s ([smokes](smokes.md)).
- 2026-11-16 — 2º grau remedido (125 s num vazio, fora); custo do desafio passa a ir para `provedor_custos`.
- 2026-11-16 — Desafio do Cloudflare resolvido na aba (autorizado); 1º grau por CNPJ no ar ([smokes](smokes.md)).
- 2026-11-16 — Consulta pública medida: desafio do Cloudflare não cede ao navegador honesto + residencial sem solver.
- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

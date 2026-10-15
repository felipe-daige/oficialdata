---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [judicial, tribunal, tjmt]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJMT — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **MT**.

## Onde retomar

**Frente MT (2026-10-15, pedido após reunião): cobertura integral, todas as justiças.**

**Processos — S1 (2026-10-15):** `tjmt_processos` pela [Consulta Processual unificada](consulta-processual.md)
— PJe 1º/2º grau, Apolo e Projudi numa busca, JSON público sem captcha. Pesquisa por CPF/CNPJ,
monitoramento por número (`8.11`) e carteira por OAB (três grafias da origem). **À venda desde
2026-10-15**, com a busca por OAB ligada (carteira MT "completa"). Provas em [smokes](smokes.md).

**Certidões — próximo (S2):** SEC (`sec.tjmt.jus.br`) — negativa PF 1º/2º grau, PJ e busca
avançada por pedido com guia; reCAPTCHA v3 + captcha próprio; ainda não medido. Os cards
`certidao_tjmt_civel`/`certidao_tjmt_criminal` seguem sem classe, em manutenção.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [Consulta Processual unificada](consulta-processual.md): contrato medido de processos (busca, detalhe, OAB, limites).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [x] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações (PJe 1º/2º, Apolo, Projudi — mesmo CNJ em várias instâncias).
- [x] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade — número, CNPJ, OAB e CPF provados em 2026-10-15 (CPF sem controle positivo de PF).
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-15 — Consulta Processual unificada medida e integrada (`tjmt_processos`), liberada em janela de admin; achados: CNJ em várias instâncias e OAB por grafia gravada.
- 2026-10-15 — `tjmt_processos` aberto ao cliente e busca por OAB/MT ligada, com OK do usuário.

---
status: em-andamento
atualizado: 2026-12-19
owner: OficialData
tags: [judicial, tribunal, tst]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TST — memória de cobertura

- [x] 18/10/2026 — API CNDT dispensa `Idempotency-Key`; cada POST sem header inicia nova consulta,
  mesmo com CPF/CNPJ igual. GET acompanha o protocolo. [Contrato](cndt.md) e [ledger](cndt-smokes.md).
  Log: replay automático por corpo substituído após esclarecimento do Felipe; sem emissão real.

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Superior / nacional**. Recorte territorial para organizar o trabalho: **Nacional**.

## Onde retomar

**Dossiê PJ — revisão 01/11/2026:** CNDT é certidão de débitos trabalhistas, com negativa,
positiva e positiva com efeitos de negativa; contrato e provas em [CNDT](cndt.md) e seu ledger.
Não é relação de todas as ações trabalhistas e uma negativa não interrompe a busca processual.
`falencias` é outro serviço: revenda `tribunal/tst/banco-falencias`, parâmetros CNPJ da base
`FonteListaInfoSimples`, listas esperadas `falencias/processos/registros/ocorrencias` e recorte
de resumo. O [contrato do intermediário](../infosimples/README.md) registra 615/pausa;
não há homologação integral ou disponibilidade atual deduzida do cadastro da classe.
Permanece fora do preset; conferir origem, controle positivo e tarifa antes de propor novo smoke.

Há fontes específicas no inventário abaixo. Revisar contrato, fixture e ledger por operação antes de ampliar; disponibilidade não comprova todos os acervos.

## Documentos neste diretório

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

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.
- 2026-10-16 — CNDT aberta na API pública (`/v1/consultas/cndt`, beta, R$ 0,30); contrato e decisão em [cndt.md](cndt.md#api-pública-post-v1consultascndt--aberta-em-2026-10-16-beta); roteiro de review de 03/09 congelado.

- 19/12/2026 — A certidão trabalhista usa a tabela de assinantes da Ficha. [Regras comerciais](../../produtos/ficha-do-imovel.md). A integração e a cobrança da API permanecem iguais.

---
status: em-andamento
atualizado: 2026-10-15
owner: OficialData
tags: [judicial, tribunal, tjsp]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJSP — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **SP**.

## Onde retomar

Separar e-SAJ, eproc por sessão, índice nominal de distribuições e certidões. Índice diário não é todo o acervo antigo; migração pode conservar o CNJ e congelar o histórico no sistema antigo. Não usar a OAB pessoal do Felipe. Decisão de unificar cards é de produto, não autorização para alterar a UI nesta organização.

## Documentos neste diretório

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [certidoes-distribuicao-tjsp.md](../../verticais/advocacia/certidoes-distribuicao-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [trocas-de-card-tjmg-tjsp.md](../../produtos/monitoramento-processos/trocas-de-card-tjmg-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [eproc-distribuicao-tjsp.md](../../produtos/monitoramento-processos/eproc-distribuicao-tjsp.md) (contexto datado; pode ser documento local não versionado).
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

## Sessão de certidões eproc no vigia compartilhado — 15/10/2026

- [x] Auditoria de sessão/sinais e correção do monitor/contrato, preservando gates.

O comando existente */20 agora relata por tribunal ao mesmo vigia (silêncio em 35min), distinguindo falha técnica e sessão expirada. Jar e prazo declarados atuais preservados; ausência inicial de sessão não inscreve integração artificial. Nenhuma certidão ou processo novo consultado.

Ver [matriz de sessões e intervenção](../origens.md#auditoria-de-sessões-e-intervenção--15102026).

Log 15/10/2026: sessão de certidões eproc no vigia compartilhado revisado com implementação e produção; evidências e limites no ledger do órgão.

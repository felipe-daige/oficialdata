---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [judicial, tribunal, tjto]
---

> **Catálogo e execução (07/10/2026):** [inventário operacional](catalogo-operacional.md), com chaves comerciais e caminhos próprios/revenda. [Todas as origens](../origens.md).

# TJTO — memória de cobertura

[Estados](../tribunais/estados.md) · [Convenções e índice](../tribunais/README.md) · [Fontes nacionais](../tribunais/fontes-nacionais.md)

Ramo: **Estadual / Distrito Federal**. Recorte territorial para organizar o trabalho: **TO**.

## Onde retomar

**Frente atual: certidões.** Eproc 1º/2º e SPROC cível PJ têm homologação registrada em 06/10. SPROC exige razão social + CNPJ publicado; não oferece acompanhamento após migração. SEEU (WAF) e SICAP judicial (porta não localizada) ficam pendentes, sem retomar antes das certidões salvo orientação do usuário.

Não há fonte de certidão TJTO identificada no registry desta leitura. Próxima Fase 1: separar emissão automática e manual, tipos cível/criminal/falência, graus, PF/PJ, autenticação, custo, prazo e PDF verificável. A [página oficial de certidões](https://www.tjto.jus.br/servicos/certidoes) é ponto de investigação; não equivale a integração pronta. Não foi feita nova emissão nesta organização.

Preservar Chrome `tjsp-eproc-processos` e rpa-1; não usar OAB pessoal do Felipe. Consulta pública não cobre segredo de justiça. **Cobertura integral não comprovada.**

## Documentos neste diretório

- [Spec de certidões](certidoes-spec.md): plano executável para a próxima sessão, com fases, critérios e restrições de produção.

- [Fontes](fontes.md): implementações, providers, capacidades e configuração verificados.
- Contratos e provas por sistema nos links abaixo; pendência não significa integração entregue.

## Contratos, provas e contexto

- [tjto-sproc — contrato](sproc.md) · [smokes](sproc-smokes.md)
- [tjto-eproc — contrato](eproc.md) · [smokes](eproc-smokes.md)
- [Inventário documental completo](../tribunais/referencias.md): specs, produto, sistemas e memórias anteriores.

## Critério para encerrar a frente

- [ ] Conferir todos os sistemas e graus relevantes, inclusive legado e migrações.
- [ ] Homologar as buscas necessárias (número, CPF, CNPJ, OAB/nome), com limites e identidade.
- [ ] Homologar as certidões necessárias por tipo/grau/PF/PJ, com PDF, prazo e custo.
- [ ] Registrar lacunas e próximo passo; não chamar inventário documental de cobertura integral.

## Log

- 2026-10-07 — Memória separada por tribunal; inventário de código/runtime e referências consolidados, sem nova consulta externa.

- 2026-10-07 — Spec de certidões criada para retomada após clear; implementação pendente.

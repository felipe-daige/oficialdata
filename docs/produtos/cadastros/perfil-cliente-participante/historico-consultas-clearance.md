---
status: concluido
atualizado: 2026-10-18
owner: Codex
tags: [produtos, cadastros, perfil-cliente-participante, historico-consultas-clearance]
---

# Histórico unificado nos perfis de Cliente e Participante

> **Navegação vigente — 18/10/2026:** o card unificado passou para `?secao=historico`, aberto, nos dois perfis. Conserva cinco eventos por página e `consultas_page`, com o parâmetro da seção nos links. A visão geral oferece o atalho; `?secao=consultas` é outra tela, com execuções por fonte e 12 cards por página. [Contrato visual atual](README.md#perfil-executivo-e-todas-as-consultas--18102026).

> **Status:** concluído (2026-07-14)
> **Owner:** Codex
> **Backlog:** solicitação direta em 2026-07-14

## Contexto

Os perfis exibiam apenas parte da trilha de consultas do CNPJ. O Participante listava lotes de
Consulta CNPJ, enquanto Cliente não tinha histórico contextual. Consultas de documentos fiscais
persistidas em `nfe_consultas` e `cte_consultas` não apareciam em nenhuma das duas fichas.

O Clearance completo já reutiliza a camada de Consulta CNPJ para investigar a contraparte da
nota. Esse braço interno persiste `consulta_resultados`, atualiza `participante_scores` e alimenta
os cards de certidões. A lacuna é de leitura: a ficha também precisa mostrar a verificação do
documento fiscal que originou essa investigação.

## Estado atual / Arquitetura

- Consulta CNPJ: `consulta_lotes` + `consulta_resultados`, com alvo por `participante_id` ou
  `cliente_id`.
- Clearance NF-e/CT-e: último snapshot por chave em `nfe_consultas` / `cte_consultas`, ligado ao
  lote por `consulta_lote_id`.
- Clearance completo: `RegularidadeContraparteService` dispara `ProcessarConsultaJob` para as
  fontes cadastral, SINTEGRA e CND Federal; `FecharLoteService::persistirScores()` atualiza a
  projeção usada pelos cards fiscais do Participante.
- Os snapshots são UPSERT por `(user_id, chave_acesso)`, portanto o histórico DF-e disponível é a
  última verificação de cada documento, não uma trilha imutável de todas as reconsultas.

## Gaps / Plano de fases

- [x] Mapear as persistências de Consulta CNPJ e Clearance DF-e.
- [x] Remover os cards laterais residuais do perfil de Cliente e liberar a largura total.
- [x] Criar leitura unificada das últimas consultas por CNPJ, com isolamento por usuário.
- [x] Compartilhar o card final entre Cliente e Participante.
- [x] Validar que o Clearance completo atualiza histórico e certidões do Participante.
- [x] Cobrir Cliente, Participante, NF-e/CT-e e ownership com testes.
- [x] Paginar o histórico unificado em cinco consultas por página.
- [x] Melhorar a hierarquia visual do card Dados Cadastrais nos dois perfis.

## Testes

- Cliente exibe Consulta CNPJ e clearance no mesmo card final.
- Participante exibe o snapshot da nota e o braço de regularidade CNPJ sem perder os cards de
  certidões.
- Consultas de outro usuário, mesmo com o mesmo CNPJ, não aparecem.
- O perfil de Cliente não mantém a antiga coluna lateral.
- A primeira página exibe somente as cinco consultas mais recentes e a segunda página preserva a
  ordenação global entre Consulta CNPJ, NF-e e CT-e.

## Decisões já tomadas

- 2026-07-14 — A união é feita no read-side, sem migration e sem duplicar persistência.
- 2026-07-14 — A correspondência DF-e considera o `cliente_id` explícito e os papéis do CNPJ no
  snapshot; a Consulta CNPJ considera os cadastros equivalentes de Cliente/Participante do mesmo
  usuário.
- 2026-07-14 — O card identifica a origem de cada evento; não apresenta consulta básica de nota
  como se tivesse consultado certidões.
- 2026-07-14 — A paginação usa o parâmetro isolado `consultas_page`, cinco itens por página e
  mantém os demais parâmetros da URL.

## Decisões em aberto

Nenhuma.

## Log de progresso

- 2026-07-14 — Fluxos auditados; confirmado que as certidões do Clearance completo usam o pipeline
  canônico de Consulta CNPJ e `participante_scores`.
- 2026-07-14 — `PerfilConsultaHistoricoService` entregue com união por CNPJ, suporte aos seis papéis
  do CT-e, distinção entre clearance em lote e busca avulsa e isolamento por `user_id`.
- 2026-07-14 — Cliente ficou em largura total; card compartilhado posicionado ao final dos dois
  perfis, fora do grid condicional de assinatura do Participante.
- 2026-07-14 — Regressão final verde: 30 testes / 125 assertions; Blade compilado e Pint aprovado
  nos quatro arquivos PHP alterados.
- 2026-07-14 — Histórico paginado em cinco itens; cards Dados Cadastrais reorganizados em blocos
  responsivos com identificação, contato, localização e enquadramento. Regressão final verde:
  31 testes / 140 assertions; Blade compilado e Pint aprovado.

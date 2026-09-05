---
status: concluido
atualizado: 2026-05-02
owner: Codex
tags: [produtos, consulta-cnpj, aba-clientes-cnpj-proprio]
---

# Consulta CNPJ por cliente seleciona apenas o proprio CNPJ

> **Status:** concluído (2026-05-02)
> **Owner:** Codex
> **Backlog:** [docs/backlog.md](../../backlog.md)

## Contexto
Na tela de nova consulta de CNPJ, a aba `Clientes` estava selecionando todos os participantes vinculados ao cliente. O comportamento esperado para essa aba e consultar apenas o CNPJ do proprio cliente selecionado.

## Decisão / Approach
Manter a UX atual da aba `Clientes`, mas trocar a resolucao backend de `cliente_ids -> participante_ids` para buscar apenas o participante equivalente ao documento do cliente dentro do mesmo usuario.

## Plano de fases
- [x] Fase 0: localizar o endpoint usado pela aba `Clientes`
- [x] Fase 1: ajustar a resolucao para retornar apenas o participante equivalente ao documento do cliente
- [x] Fase 2: adicionar teste de feature cobrindo cliente com participantes vinculados

## Testes
Executar `php artisan test tests/Feature/ConsultaClienteCnpjSelectionTest.php`.

## Decisões em aberto
- Se existir cliente sem participante equivalente para o proprio documento, a selecao nao adiciona nenhum item ao lote. A criacao automatica desse participante nao faz parte desta correcao.

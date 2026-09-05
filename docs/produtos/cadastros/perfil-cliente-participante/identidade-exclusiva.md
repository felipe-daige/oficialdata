---
status: concluido
atualizado: 2026-07-23
owner: Codex
tags: [produtos, cadastros, perfil-cliente-participante, identidade-exclusiva]
---

# Identidade exclusiva entre Cliente e Participante

> **Status:** concluído (2026-07-23)
> **Owner:** Codex
> **Backlog:** [`../../../backlog.md`](../../../backlog.md)

## Contexto

O mesmo documento podia existir em `clientes` e `participantes` dentro do mesmo usuário.
Além de duplicar a pessoa, isso dividia consultas, score, certidões, movimentação e histórico entre
duas fichas. A correção tornou as duas categorias mutuamente exclusivas.

O caso que motivou a correção é a HIDRATOP: `clientes.id = 3` e
`participantes.id = 4996`, ambos do usuário 1 e com o CNPJ `97.551.165/0001-93`.
A criação do participante ocorreu pelo endpoint legado de troca da empresa própria em
2026-07-05; esse endpoint já havia sido removido. A guarda criada nesta task fechou também os
demais caminhos de cadastro e importação.

## Estado atual / Arquitetura

- `clientes` representa empresas administradas pelo usuário.
- `participantes` representa somente contrapartes externas.
- A identidade de negócio é `(user_id, documento normalizado)`.
- Alguns consumidores ainda unem dados históricos equivalentes por retrocompatibilidade.
- A guarda no PostgreSQL cobre Eloquent, importadores Laravel e qualquer escritor externo.

## Fluxos

### Participante recebido quando já existe Cliente

O cadastro de Participante é recusado/ignorado e o Cliente existente permanece como a única
identidade. Importações preservam os dados do documento fiscal sem criar uma segunda ficha.

### Cliente criado quando já existe Participante

O Participante é promovido/consolidado no Cliente: vínculos compatíveis são transferidos,
históricos equivalentes são mesclados sem sobrescrever informação mais nova e a linha redundante
é removida na mesma transação.

### Higienização da base

Todas as interseções encontradas foram consolidadas por `(user_id, documento)`, não apenas a
HIDRATOP. O comando é idempotente e emite um resumo auditável.

## Gaps / Plano de fases

- [x] Fase 1: inventariar criadores e tabelas dependentes de `participante_id`.
- [x] Fase 2: implementar consolidação transacional e guarda central da identidade.
- [x] Fase 3: adaptar cadastro manual, empresa própria, importadores e SQL canônico do n8n.
- [x] Fase 4: cobrir a invariável, concorrência lógica e preservação de histórico com testes.
- [x] Fase 5: consolidar a base atual e validar que a interseção ficou vazia.

## Testes

- Não criar Participante quando já existe Cliente com o mesmo documento no usuário.
- Promover Participante existente ao criar Cliente, preservando resultados, scores e certidões.
- Permitir o mesmo documento em usuários diferentes.
- Importações EFD/XML não recriam participante para um Cliente.
- Consolidação idempotente não perde histórico nem viola índices únicos.
- Consulta de verificação final retorna zero interseções entre as duas tabelas.

Validação executada em 2026-07-23:

- `migrate:fresh --force` no banco de teste: verde.
- Suíte focada: 100 testes aprovados, 340 asserções e 1 skip preexistente.
- Pint nos 20 arquivos PHP do escopo, `node --check` e `git diff --check`: verdes.
- Banco principal: 9 colisões antes da consolidação e 0 depois.
- Guarda de produção: tentativa de inserir participante para o CNPJ da HIDRATOP inseriu 0 linhas.

## Decisões já tomadas

- 2026-07-23 — Dentro do mesmo usuário, Cliente e Participante são categorias mutuamente
  exclusivas para o mesmo documento.
- 2026-07-23 — Cliente tem precedência: quando houver colisão, a identidade final é o Cliente.
- 2026-07-23 — A correção deve preservar histórico; apagar em cascata sem remapeamento não é
  aceitável.
- 2026-07-23 — A regra cobre todas as duplicidades atuais e todos os caminhos de escrita, não
  somente o registro HIDRATOP.

## Decisões em aberto

- Nenhuma.

## Log de progresso

- 2026-07-23 — Causa da HIDRATOP confirmada no endpoint legado
  `POST /app/minha-empresa/definir-principal`.
- 2026-07-23 — Iniciada a implementação da invariável global solicitada pelo usuário.
- 2026-07-23 — Criada a guarda transacional no PostgreSQL. Participante recebido depois do
  Cliente é descartado; Cliente recebido depois do Participante consolida resultados, score,
  certidões, monitoramento e vínculos documentais antes de remover a linha redundante.
- 2026-07-23 — EFD ganhou `contraparte_cliente_id`, pois `efd_notas.cliente_id` continua sendo
  exclusivamente a empresa dona da escrituração. XML usa os vínculos de cliente separados por lado.
- 2026-07-23 — Cadastro manual, Minha Empresa, Consulta, Monitoramento, importadores EFD/XML,
  seeder demonstrativo e SQL canônico do n8n adaptados à identidade exclusiva.
- 2026-07-23 — Base principal consolidada: participantes 292, 3022, 4996 e 5183–5188 removidos
  após remapeamento. O resultado 1020 da HIDRATOP passou a `cliente_id = 3`; 876 notas EFD e
  75 notas XML demonstrativas mantiveram suas contrapartes nos Clientes 404–409.

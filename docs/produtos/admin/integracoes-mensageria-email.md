---
status: concluido
atualizado: 2026-07-08
owner: Codex
tags: [produtos, admin, integracoes-mensageria-email]
---

# Admin Integracoes - Mensageria / E-mail

> **Status:** concluido (2026-07-08)
> **Owner:** Codex
> **Backlog:** `docs/backlog.md` -> "Admin console"

## Contexto
A tela `/app/admin/integracoes` lista o catalogo fixo de servicos monitorados em `integracao_statuses`.
O operador admin ajusta manualmente `status` e `mensagem`; usuarios veem a versao read-only em
`/app/status`.

## Estado atual / Arquitetura
- Catalogo: `database/seeders/IntegracaoStatusSeeder.php`.
- Model/cache: `app/Models/IntegracaoStatus.php`.
- Admin: `app/Http/Controllers/Dashboard/AdminIntegracaoController.php` +
  `resources/views/autenticado/admin/integracoes/index.blade.php` ⚠️ (removida em 2026-08-10 — Integrações foi absorvida por Fontes, que responde por 301).
- Status publico autenticado: `app/Http/Controllers/Dashboard/StatusController.php` +
  `resources/views/autenticado/status/index.blade.php`.

## Gaps / Plano de fases
- [x] Adicionar a integracao `Mensageria / E-mail` ao grupo `plataforma`.
- [x] Atualizar testes do seeder para a nova contagem.
- [ ] Rodar teste focado. Bloqueado no ambiente atual: container sem dependencias dev/Pest e host sem `php`.
- [x] Validar sintaxe PHP dos arquivos alterados.

## Testes
Foco em `tests/Unit/IntegracaoStatusSeederTest.php` e smoke da tela admin em
`tests/Feature/Admin/AdminIntegracaoTest.php`.

Validacao executada em 2026-07-08:
- `php -l database/seeders/IntegracaoStatusSeeder.php` no container: ok.
- `php -l tests/Unit/IntegracaoStatusSeederTest.php` no container: ok.
- `./vendor/bin/pest ...` no container: nao disponivel (`vendor/bin/pest` ausente).
- `./vendor/bin/pest ...` no host: nao disponivel (`php` ausente no PATH).

## Decisoes ja tomadas
- 2026-07-08 - A nova integracao entra pelo seeder idempotente, sem migration nova e sem sobrescrever
  status/mensagem ja configurados pelo admin.

## Decisoes em aberto
Nenhuma.

## Log de progresso
- 2026-07-08 - Task criada para incluir Mensageria / E-mail no catalogo de integracoes.
- 2026-07-08 - Seeder e teste de contagem atualizados; registro `mensageria_email` criado no banco via `firstOrCreate`.
- 2026-07-08 - Rotulo da integracao `whatsapp` simplificado de `WhatsApp (Evolution)` para `WhatsApp`.

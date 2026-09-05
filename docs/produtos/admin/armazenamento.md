---
status: concluido
atualizado: 2026-07-13
owner: Codex
tags: [produtos, admin, armazenamento]
---

# Admin — monitoramento de armazenamento

> **Status:** concluído (2026-07-13)
> **Owner:** Codex
> **Backlog:** [`../../backlog.md`](../../backlog.md)

## Contexto

Com a central `/app/arquivos`, o operador precisa enxergar tanto o consumo lógico
de cada conta quanto a ocupação física da VPS antes que o disco local fique cheio.
A medição é somente leitura e serve como ponte operacional até uma futura migração
dos documentos privados para bucket.

## Estado atual / Arquitetura

- Tela administrativa: `GET /app/admin/armazenamento`, protegida por `EnsureAdmin`.
- Disco físico: `disk_total_space()` + `disk_free_space()` sobre a raiz do disco
  Laravel `local`, sem `df`, `du` ou subprocessos em requisições HTTP.
- Uso lógico por conta: uploads em `arquivos/{user_id}`, comprovantes em
  `comprovantes/{user_id}`, EFD pelo tamanho decodificado de `arquivo_base64` e XML
  por `tamanho_total_bytes`.
- Quota: mesma capability `armazenamento_mb` e os mesmos fallbacks de `/app/arquivos`.
- A varredura dos dois prefixos é única e agrupada por `user_id`; EFD/XML usam
  consultas agregadas por usuário, sem N+1.

Snapshot de implantação em 2026-07-13: `/dev/sda1` com aproximadamente 75 GB de
capacidade, 19 GB livres e 75% ocupados. O volume `app_storage` está no mesmo
filesystem, portanto a leitura feita dentro do container representa o disco que
efetivamente pode lotar.

## Plano de fases

- [x] Fase 1: confirmar mount e espaço físico disponível na VPS.
- [x] Fase 2: implementar serviço de medição física e lógica, rota e controller admin.
- [x] Fase 3: criar tela responsiva com estado do disco, KPIs, busca, ordenação e tabela por conta.
- [x] Fase 4: cobrir autorização, agregação, quotas, ordenação e limites com Pest.
- [x] Fase 5: executar testes, Pint, compilação Blade e fechar documentação.
- [ ] Futuro: persistir snapshots para tendência histórica e previsão de esgotamento.
- [ ] Futuro: trocar a origem da medição por metadados/eventos quando os arquivos migrarem para bucket.

## Testes

- Visitante redirecionado, usuário comum com 403 e admin com acesso full-page/AJAX.
- Paridade entre o consumo da conta na tela admin e o resumo de `/app/arquivos`.
- Agrupamento de upload, comprovante, EFD e XML, inclusive diretório órfão.
- Quota Free, plano ilimitado, conta acima da quota, busca e ordenação.
- Bordas físicas: saudável abaixo de 70%, atenção em 70% e crítico em 85%.
- Filesystem indisponível degrada para aviso, sem erro 500.

## Decisões

- **Conta = usuário SaaS.** Quota e paths pertencem a `user_id`; não há atribuição
  confiável de uploads manuais aos registros de CNPJ da tabela `clientes`.
- **Dois números separados.** O disco da VPS inclui PostgreSQL, Docker, logs e SO;
  a tabela mostra o consumo lógico contratado das contas. Os totais não são conciliáveis.
- **Alerta somente visual.** Não cria e-mail, pendência automática nem histórico nesta fase.
- **Faixas 70/85.** Atenção entre 70% e 84,9%; crítico a partir de 85%.
- **Sem cache no MVP.** Cada abertura produz uma leitura atual; indexação persistida fica
  para quando o número de objetos tornar a varredura do filesystem insuficiente.

## Log de progresso

- 2026-07-13 — volume Docker confirmado no mesmo `/dev/sda1` da VPS; snapshot 75/19 GB.
- 2026-07-13 — serviço, rota, aba administrativa, view e testes focados implementados.
- 2026-07-13 — 5 testes focados/42 asserções e suíte Admin+Arquivos com 131 testes/493
  asserções verdes; Pint, `view:cache`, rota e leitura real do volume validados.
- 2026-07-13 — UI refinada no padrão DANFE Modernizado: barra explicita usado/total/livre,
  marcos preventivos, KPIs divisórios, filtros canônicos e tabela responsiva; build Vite validado.
- 2026-07-13 — badge de situação travado em linha única para preservar “Dentro da quota” no mobile.

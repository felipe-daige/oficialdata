---
status: em-andamento
atualizado: 2026-10-19
owner: Felipe
tags: [produtos, processos, eproc, tjsp, distribuicao, radar, captacao, admin]
---

# Radar de distribuição — processo novo por tema e região

> **Retomar daqui (19/10/2026):** no ar em produção **só para admin**, commit `09c36a31`. Falta o
> teste real (criar um radar, esperar uma coleta, conferir o e-mail) e decidir preço/liberação. O
> pedido do cliente e a análise do que dá e do que não dá para entregar estão em
> [viabilidade.md](viabilidade.md).

## Documentos neste diretório

| arquivo | o que é |
|---|---|
| `README.md` | contrato, arquitetura, decisões, pendências e log (este) |
| [`viabilidade.md`](viabilidade.md) | pedido do cliente, medições no índice, inicial/anexos, e-SAJ, outros estados, ética OAB |

## Contexto

Em 19/10/2026 um cliente pediu para "captar novos processos distribuídos por tema e em uma região" —
o exemplo foi recuperação judicial em SP, com a inicial e os anexos. O Felipe esclareceu que RJ era
só exemplo: **o produto é tema + região, genérico**. Decisão: montar o alerta e testar primeiro
liberando **só para admin**.

Diferente da [vigilância da parte](../../verticais/advocacia/feats/vigilancia-da-parte.md), aqui não
há parte conhecida: o alvo é a **classe/assunto** (tema) e a **localidade/órgão** (região). A
matéria-prima já existia: o índice diário da Lista de Distribuição pública do eproc do TJSP
([eproc-distribuicao-tjsp](../monitoramento-processos/eproc-distribuicao-tjsp.md)), que traz número,
classe, assunto, localidade, órgão, data e partes por nome. Medido em 19/10/2026: **2.871.030**
processos no 1º grau e **315.018** no 2º desde 2025; 112 classes, 775 assuntos e 343 localidades no
1º grau (159/728/344 nos últimos 90 dias, os dois graus).

## Estado atual / Arquitetura

| peça | onde |
|---|---|
| tabelas | `radares_distribuicao`, `radar_distribuicao_achados` — método `prepararRadarDistribuicao()` da migration `2026_07_31_000003_create_processos_tables.php`; aplicado em prod à mão em 19/10/2026 (tinker chamando o método, guardado por `hasTable`) |
| models | `App\Models\RadarDistribuicao` (`filtros()`), `App\Models\RadarDistribuicaoAchado`; `EprocDistribuicao::numeroFormatado()` |
| serviço | `App\Services\Monitoramento\RadarDistribuicaoService` — `liberadoPara()`, `consulta()`, `previa()`, `varrer()`, `opcoes()`, `linha()` |
| gatilho | fim de `eproc:distribuicao-coletar` (`EprocDistribuicaoColetarCommand`), depois de `VigilanciaPartes::varrerIndiceDistribuicao()`, em `try/catch` — falha do radar não derruba a coleta |
| e-mail | `App\Notifications\RadarDistribuicaoNotification` (fila, só `mail`) |
| alerta | tipo `radar_distribuicao` no `CatalogoAlertas` (classe `processos`, vertical `advogado`) |
| tela | `RadarDistribuicaoController`; views `autenticado/processos/radar.blade.php`, `radar-show.blade.php`, `_radar-checklist.blade.php`, `_radar-tabela.blade.php`; CSS `public/css/radar-distribuicao.css` (prefixo `rd-`, só tokens `--ui-*`, sem Tailwind novo) |
| aba | `AbasConta::produto('processos')` acrescenta **Radar** só quando `liberadoPara(auth()->user())` |
| testes | `tests/Feature/Monitoramento/RadarDistribuicaoTest.php` (13 testes) |

### Rotas (`routes/web.php`, prefixo `app/processos/radar`, nome `app.processos.radar.*`)

| método | caminho | ação |
|---|---|---|
| GET | `/app/processos/radar` | `index` — cadastro + lista de radares |
| POST | `/app/processos/radar` | `store` |
| GET | `/app/processos/radar/{id}` | `show` — achados (paginado 50) + prévia de 30 dias |
| GET | `/app/processos/radar/{id}/csv` | `csv` — achados, `;`, UTF-8 com BOM |
| POST | `/app/processos/radar/{id}/alternar` | pausar/reativar |
| DELETE | `/app/processos/radar/{id}` | excluir (apaga os achados em cascata) |

Rota nova exigiu `php artisan route:cache` em `app-1` (feito em 19/10/2026).

### Tabelas

- `radares_distribuicao`: `user_id`, `nome`, `tribunal` (`8.26`), `classes` jsonb (obrigatório),
  `assuntos` jsonb, `localidades` jsonb (nulo = estado todo), `orgao_contem`, `graus` jsonb, `ativo`,
  `desde` (criação; só avisa o distribuído depois), `ultima_varredura_em`.
- `radar_distribuicao_achados`: `radar_id`, `eproc_distribuicao_id`, `achado_em`, `notificado_em`;
  unique `(radar_id, eproc_distribuicao_id)`.

## Fluxos

1. **Cadastro** (`store`): nome + classes obrigatórios; assuntos, localidades, "órgão contém" e grau
   opcionais (grau padrão 1º). Valor fora das opções do índice é recusado — nunca casaria e o radar
   ficaria mudo. `desde = now()`. Redireciona para a ficha, que já mostra a prévia.
2. **Prévia** (`previa()`): mesmo filtro sobre `dia_lista >= hoje − 30` (SP), até 100 linhas + total.
   Inclui processos anteriores à criação; serve para calibrar e **não gera aviso**. ~190 ms medido.
3. **Varredura** (`varrer()`): radares ativos de quem passa em `liberadoPara()`. Relê
   `dia_lista >= max(desde, ultima_varredura − 3 dias)` (a coleta refaz ontem e anteontem) e grava
   achado com `distribuido_em >= desde` (sem data: `dia_lista > dia de desde`). `insertOrIgnore` em
   lotes de 1000 — achado nunca duplica.
4. **Aviso** (`notificar()`): por radar, por varredura com novidade: um e-mail com até 50 linhas
   (número, classe, data, localidade, grau, partes ativo × passivo, link do radar) e um alerta na
   central (`dedup_extra = radar:{id}`, o mesmo alerta é atualizado a cada aviso). Marca
   `notificado_em` em todos os pendentes.
5. **Opções dos filtros** (`opcoes()`): distintos dos últimos 120 dias do índice (~5 s em 3 mi de
   linhas), cache de 1 dia, renovado no fim de cada coleta.

Horário das coletas (herdado do índice): **06:30** todo dia + **11h, 15h e 19h** em dia útil.
Atraso máximo de um processo distribuído em dia útil: ~4 h.

## Gaps / Plano de fases

- [x] Fase 1 — radar por tema e região, só admin, com prévia, e-mail, alerta, CSV, pausar/excluir (19/10/2026).
- [ ] Fase 2 — teste real com admin: criar radar, acompanhar uma coleta, conferir e-mail e alerta, medir ruído.
- [ ] Fase 3 — filtro para separar **ação originária de incidente** (ex.: "sem polo passivo"): em
  "Recuperação Judicial" ~1/3 são habilitações e classificações de crédito.
- [ ] Fase 4 — decidir preço/plano e liberar para cliente (`liberadoPara()` é o único gate).
- [ ] WhatsApp como canal do aviso (padrão `WhatsappChannel` das outras notificações).
- [ ] Ampliar cobertura: e-SAJ do TJSP e outros tribunais — ver [viabilidade.md](viabilidade.md).
- [ ] Inicial e anexos — depende de acesso documental ao eproc; ver [viabilidade.md](viabilidade.md).

## Testes

`docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Monitoramento/RadarDistribuicaoTest.php'`
— 13 testes: tema/região/antes da criação; sem duplicar nem reavisar; um aviso com N processos + alerta
`baixa`; assunto/órgão/grau; não-admin não varre; pausado não varre; prévia de 30 dias; tela 404
para não-admin; cadastro com classe obrigatória; ficha só do dono; CSV; pausar/excluir; e-mail
renderiza com partes e link. Junto rodaram verdes `IndiceDistribuicaoTjspTest`,
`ConferenciaParteDistribuicaoTest`, `AlertasVerticaisTest`, `VerticalDoEmailTest`,
`SidebarSaldoTest` e `ProcessosTelaTest`. `SidebarTest` tinha 6 falhas **anteriores** (item Tarefas
na sidebar sem o teste atualizado), sem relação com o radar.

**Validação visual (19/10/2026):** índice, ficha e e-mail em claro/escuro, desktop 1366 e celular
390, sem rolagem horizontal da página. Receita: render interno como admin dentro de transação
desfeita (nada gravado em prod) + Chrome headless da imagem RPA. No celular a tabela vira blocos
com rótulo (`data-rotulo`).

**Roteiro manual (Fase 2):** entrar como admin → Processos → Radar → criar radar (ex.: classe
"Recuperação Judicial", região vazia) → conferir a prévia → depois da próxima coleta, ver
"Processos novos", o e-mail e o sino → exportar CSV → pausar e reativar.

## Decisões já tomadas

- **2026-10-19 — Só admin no teste.** Gate único `RadarDistribuicaoService::liberadoPara()` (`is_admin`
  do ator) na tela (404 para os demais), na aba e na varredura. Sem config/env: abrir é mudar o método.
- **2026-10-19 — Só o novo vira aviso.** `distribuido_em >= desde`; o passado aparece só na prévia
  (mesma lógica da vigilância de não transformar histórico em "processo novo").
- **2026-10-19 — R$ 0.** Leitura no nosso banco, sem chamada à origem; preço fica para a liberação.
- **2026-10-19 — Alerta com severidade `baixa`.** O e-mail próprio já leva a lista; com média/alta a
  central mandaria um segundo e-mail genérico do mesmo achado.
- **2026-10-19 — Um aviso por radar por coleta**, não um por processo: radar amplo acha centenas por dia.
- **2026-10-19 — Diretório próprio em `produtos/`** (pedido do Felipe): é produto vendável, não
  sub-tema do monitoramento.

## Decisões em aberto

- Preço e em qual plano entra (cota? add-on?).
- Quando e para quem liberar (o cliente do pedido primeiro?).
- Se o filtro de incidente vira padrão para classes de procedimento especial.
- Se vale perseguir inicial/anexos (credencial de advogado do cliente) — ver [viabilidade.md](viabilidade.md).

## Log de progresso

- 2026-10-19 — Doc promovido a diretório próprio `produtos/radar-distribuicao/` com `viabilidade.md`.
- 2026-10-19 — Radar no ar só para admin (commit `09c36a31`): tabelas em prod, aba Radar, varredura após cada coleta, e-mail + alerta, prévia de 30 dias e CSV; 13 testes; tela conferida em claro/escuro, desktop/celular.

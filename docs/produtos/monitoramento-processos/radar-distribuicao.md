---
status: em-andamento
atualizado: 2026-10-19
owner: Felipe
tags: [produtos, monitoramento-processos, eproc, tjsp, distribuicao, radar, captacao]
---

# Radar de distribuição — processo novo por tema e região

> Pedido de cliente (19/10/2026): "captar novos processos distribuídos por tema e em uma região" —
> o exemplo foi recuperação judicial em SP, mas o produto é genérico. Decisão do Felipe: montar o
> alerta por tema e região e testar **só com admin** antes de liberar.

Diferente da [vigilância](../../verticais/advocacia/feats/vigilancia-da-parte.md), não há parte
conhecida: o alvo é a **classe/assunto** e a **localidade/órgão**. A fonte é o índice da Lista de
Distribuição pública do eproc do TJSP ([eproc-distribuicao-tjsp](eproc-distribuicao-tjsp.md)),
~11 mil processos/dia no 1º grau e ~2,7 mil no 2º, com 112 classes, 775 assuntos e 343 localidades
desde 2025.

## Como funciona

- **Tela:** `/app/processos/radar` (aba **Radar** em Processos, só admin). Cadastro com nome,
  classes (obrigatório), assuntos, localidades (vazio = estado todo), "órgão contém" e grau. A ficha
  `/app/processos/radar/{id}` mostra os achados desde a criação, a **prévia dos últimos 30 dias**
  (calibra o filtro, não gera aviso), CSV, pausar e excluir.
- **Varredura:** `RadarDistribuicaoService::varrer()` roda no fim de cada `eproc:distribuicao-coletar`
  (06:30 + 11/15/19h em dia útil), depois da vigilância. Leitura no nosso banco: R$ 0, sem chamada à
  origem. Relê os últimos 3 dias da lista (a coleta refaz ontem e anteontem) e o unique
  `(radar_id, eproc_distribuicao_id)` impede achado repetido.
- **Só o novo:** avisa processo com `distribuido_em >= desde` (criação do radar). O histórico entra
  só na prévia.
- **Aviso:** um e-mail por radar por varredura com novidade (`RadarDistribuicaoNotification`, até 50
  linhas + link) e um alerta `radar_distribuicao` na central, severidade `baixa` de propósito — com
  média/alta a central mandaria um segundo e-mail genérico do mesmo achado.
- **Opções dos filtros:** valores distintos dos últimos 120 dias do índice (~5 s em 3 mi de linhas),
  em cache de 1 dia, renovado no fim de cada coleta.
- **Gate:** `RadarDistribuicaoService::liberadoPara()` = `is_admin` do ator, usado na tela (404 para
  os demais), na aba e na varredura. Abrir para cliente é mudar esse método (e decidir preço).

| peça | onde |
|---|---|
| tabelas | `radares_distribuicao`, `radar_distribuicao_achados` (método `prepararRadarDistribuicao()` da migration `2026_07_31_000003_create_processos_tables.php`; aplicado em prod à mão em 19/10/2026) |
| serviço | `App\Services\Monitoramento\RadarDistribuicaoService` |
| tela | `RadarDistribuicaoController`, `autenticado/processos/radar*.blade.php`, `public/css/radar-distribuicao.css` |
| testes | `tests/Feature/Monitoramento/RadarDistribuicaoTest.php` |

## Limites declarados

- Só **eproc do TJSP**. O e-SAJ ainda recebe parte da distribuição e não tem lista pública
  equivalente; esse pedaço fica fora. Outros estados: nada.
- Partes **só pelo nome** (a lista não traz CPF/CNPJ).
- **Sem petição inicial nem anexos:** documentos do eproc exigem login de advogado; ver o plano na
  [ficha TJSP](../../provedores/tjsp/README.md).
- A classe inclui incidentes: em "Recuperação Judicial" ~1/3 dos processos tem polo passivo
  (habilitação, classificação de créditos). Medido em 19/10/2026: 341 processos desde out/2025, 226
  sem réu (~19/mês de pedidos). O filtro por assunto ajuda a separar; filtro "sem polo passivo" fica
  como próximo passo se o teste pedir.

## Pendente

- [x] Radar por tema e região, só admin, com prévia, e-mail, alerta e CSV (19/10/2026).
- [ ] Teste real com admin: criar radar, acompanhar uma coleta e conferir o e-mail.
- [ ] Decidir preço e liberação para cliente.
- [ ] Filtro para separar ação originária de incidente (sem polo passivo).
- [ ] WhatsApp como canal do aviso.

## Log

- 2026-10-19 — Radar no ar só para admin: tabelas em prod, aba Radar, varredura após cada coleta, e-mail + alerta, prévia de 30 dias e CSV; 13 testes; tela conferida em claro/escuro, desktop/celular.

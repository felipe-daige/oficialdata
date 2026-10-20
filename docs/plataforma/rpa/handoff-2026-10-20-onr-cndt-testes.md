---
status: pendente
atualizado: 2026-10-20
owner: Felipe
tags: [handoff, rpa, onr, cndt, testes, monitoramento]
---

# Handoff — ONR, CNDT e testes vermelhos do RPA (20/10/2026)

> Handoff com validade: quando as frentes abaixo fecharem, o conteúdo útil vai para
> `provedores/onr/README.md`, `provedores/tst/` e `sessoes-logadas.md`, e este arquivo é apagado.
> Contexto da sessão anterior: [`sessoes-logadas.md`](sessoes-logadas.md) (painel, religador, vigia).

## Estado verificado em 20/10/2026 ~02:05 SP (só leitura)

| Item | Estado | Observação |
|---|---|---|
| CNDT (`cndt`) | `operacional` (auto, 16/10 16:35, "Saída residencial voltou a responder") | Provider `rpa_cndt`. Canário `rpa:canario --alvo=cndt` agendado a cada 10 min (forma 1×/h). **É vigiada por canário**, não pelo painel de sessões: não tem sessão logada, por isso não aparece em `/app/admin/sessoes` |
| `pge_sp_cndt` | `operacional` (16/10 16:35) | — |
| ONR — sessão | `VIVO` (último relato 20/10 02:00) | `rpa:sessao-manter` de hora em hora; canário diário 07:20 + repescagens |
| `pesquisa_previa_bens` | **`degradado` desde 09/10 02:37 UTC** (o "15/10" era o `updated_at`) | **Estado preso, não falha** — ver abaixo |
| Mapas ONR (8 chaves `onr_mapa_*`) | `manutencao` por env desde 17/10 16:25 | Gate fechado de propósito: `ONR_MAPA_ATIVO` ausente (default `false`), commit `57d13f6c` de 17/10 ("gate fechado, sem rota, emissão ou gasto"). `onr_mapa_registro` não depende dele |

## Testes vermelhos (fora da frente de sessões)

✅ **Resolvido em 20/10 — 391/391 verdes** (`./vendor/bin/pest -c tests/phpunit-rpa.xml`, banco
`oficialdata_test_rpa`). Não era o ONR de 13/10: **43** vinham do `.env` de produção montado no
app-test (`RPA_ONR_BASE_URL=http://rpa-onr:3000`). Os testes falseiam só `rpa:3000/*`, então toda
rota `/onr/*` ia ao **`rpa-onr` de produção** e tomava `401` (token de teste). Correção: baseline
`rpa.onr.base_url = ''` em `tests/Pest.php`. O **44º** (`PesquisaPreviaEntregaTardiaTest`, webhook)
estava desatualizado pela decisão de 16/10 que desliga o webhook inclusive em teste; agora espiona o
ponto de disparo. Tabela original, para registro:

| Arquivo | Falhas | Na linha de base? |
|---|---|---|
| `RpaClientTest` | 14 | 1 citação em `tests/linha-de-base.txt` |
| `PesquisaPrevia*` (Service, Job, Vazao, PagamentoAmbiguo, EntregaFila, EntregaTardia) | 19 | não |
| `CanarioRetryDiarioTest` | 6 | não |
| `CanarioDisjuntorFormaTest` | 3 | não |
| `CndtCanarioComandoTest` | 1 | sim |

Suspeita a confirmar: mudanças do ONR desde 13/10 (`a0d7f400`, `176a6b8d`, `ac12744e` — inteiro teor
próprio e VM). Exemplo: `RpaClientTest:58` espera `exige_humano` em `abrirSessao()` e recebe `false`;
`CanarioRetryDiarioTest:68` espera exit 0 do `rpa:canario --alvo=onr` e recebe 1.

## O painel de sessões cobre só parte das fontes próprias

`/app/admin/sessoes` mostra o que depende de **login ou sessão**: Chromes logados, sessões mantidas
por keep-alive (eproc certidões, ONR), atendentes e o certificado A1. As fontes próprias por **HTTP
direto ou base local, sem login** (SPU, SIAM, DataGEO/CETESB, GeoSampa, CGU, DataJud, TRF1, INPI,
SIARE, bases RFB/PGFN e as demais de `provedores/origens.md`) são vigiadas por outros meios:
`rpa:canario-publico` (alvos `http_*`, mesmo vigia), `consulta:canario-tribunal`, canário da CNDT e
do ONR, e o observador/disjuntor de cada fonte (`FonteSaudeService`). Elas aparecem em
"Catálogo e saúde" (`/app/admin/fontes`), não no painel de sessões.

- [x] **Decidido em 20/10: bloco "canários e fontes sem sessão" no painel de sessões**
  (`/app/admin/sessoes`), não quadro novo. Ampliado no mesmo dia para TODAS as fontes próprias:
  desenho em [`monitor-fontes-proprias.md`](../camada-consultas/monitor-fontes-proprias.md). Opções que estavam na mesa: um quadro único de saúde de TODAS as fontes próprias (sessão, canário,
  disjuntor e última chamada boa, por fonte), ou um bloco "canários e fontes sem sessão" no painel
  de sessões. Ponto de partida: `origens.md` § "Sessão, manutenção, monitor e alerta" já classifica
  cada fonte (N0, C1, T1, T2, A1/O, A1/B, B1, B2) e cada monitor (H, HP, P, G, F, ON, EC, A, CN, ES, D).

## O que fazer, em ordem

- [x] **Testes:** rodar os 44 em banco próprio (o `oficialdata_test` é disputado por outras sessões;
  receita: `CREATE DATABASE oficialdata_test_<assunto>` + config copiada do `phpunit-api.xml`) e
  classificar cada um: teste desatualizado pela mudança do ONR × regressão real. Regressão real
  vira correção com TDD; desatualizado vira teste corrigido com o motivo no commit.
- [x] **`pesquisa_previa_bens` degradado:** estado preso. O `consultar()` só enfileira e devolve
  `retry`/`202`, que votava como queda (as 27 falhas da fonte em `fonte_saude_eventos`, de 20/08 a
  16/10, são TODAS `202` — nenhuma falha real); a
  entrega não passa pelo observador, então nada reabria — o pedido #29 (16/10) foi respondido em
  2 min com a fonte degradada. Corrigido: `202` é neutro no `FonteSaudeService` (TDD,
  `FonteSaudeServiceTest`). Workers precisam de restart para pegar o código.
- [x] **Baseline sem regressão fora do RPA:** A/B dos 73 arquivos que falham em `Feature/Advocacia`,
  `Feature/Api`, `Unit/Advocacia` e `Unit/Consultas` deu as MESMAS 193 falhas com e sem o baseline.
  São de outras frentes (302 do reaceite de termos, catálogo, SIGEF, TJRJ, `RegistradoresSemReteste`).
- [ ] **Fora do escopo, achado de passagem:** `tests/Unit/Advocacia/ExpandirPaginasJobTest.php:64`
  dá erro FATAL de compilação (classe anônima com a assinatura antiga de
  `ProviderResolver::resolver`, que ganhou `$contextoTecnico` em `57d13f6c`) e aborta qualquer
  corrida que inclua `tests/Unit/Advocacia`.
- [x] **Reabrir `pesquisa_previa_bens`** em produção: OK do Felipe em 20/10; reaberta às 09:21 SP
  por `IntegracaoStatusEditor::automatizar()` em nome dele (evento 2693, votos zerados). Workers
  reciclados com o código novo (PIDs conferidos).
- [x] **CNDT:** conferir as últimas corridas do canário (log do scheduler e marcador
  `rpa:canario:forma-hora:`), e se o `CndtDisponibilidade` reflete o canário. Decidir com o Felipe se
  o painel de sessões ganha um bloco "canários sem sessão" (CNDT, ONR, tribunais) para ficar tudo
  num lugar só. **20/10 07:16:** canário `--alvo=cndt` com `DONE` a cada 10 min no scheduler,
  `forma-hora:cndt` = `2026-10-20-07`, `forma-aferida:cndt` = hoje, `CndtDisponibilidade` sem
  `rpa:cndt:degradada` nem streak, `cndt` e `pge_sp_cndt` `operacional`. Bloco no painel segue na
  decisão de cima.
- [x] **Mapas ONR em manutenção:** motivo provado no código (gate `ONR_MAPA_ATIVO`), registrado
  no Log de `provedores/onr/README.md`. Liberar é decisão de produto, não correção.

## Regras

- Chamada paga (2Captcha da CNDT, emolumento do ONR, InfoSimples) só com OK do Felipe, por chamada.
- Não reiniciar nem recriar `rpa-1` ou `rpa-onr`; conferir o painel `/app/admin/sessoes` depois de
  qualquer restart (regras do incidente em `sessoes-logadas.md`).
- Working tree = produção: commit só dos próprios caminhos; nunca criar migration.

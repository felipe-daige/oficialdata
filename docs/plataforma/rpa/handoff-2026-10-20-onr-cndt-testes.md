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
| `pesquisa_previa_bens` | **`degradado` desde 15/10 19:30** | Motivo: "3 falhas consecutivas sem nenhum sucesso em 60 min". 5 dias sem mudar: falha real ou estado preso |
| Mapas ONR (8 chaves `onr_mapa_*`) | `manutencao` por env desde 17/10 16:25 | `onr_mapa_registro` segue `operacional`. Confirmar com o Felipe se é decisão vigente |

## Testes vermelhos (fora da frente de sessões)

44 falhas em `tests/Feature/Rpa`, nenhuma passa pelo código das sessões:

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

- [ ] **Decidir com o Felipe:** um quadro único de saúde de TODAS as fontes próprias (sessão, canário,
  disjuntor e última chamada boa, por fonte), ou um bloco "canários e fontes sem sessão" no painel
  de sessões. Ponto de partida: `origens.md` § "Sessão, manutenção, monitor e alerta" já classifica
  cada fonte (N0, C1, T1, T2, A1/O, A1/B, B1, B2) e cada monitor (H, HP, P, G, F, ON, EC, A, CN, ES, D).

## O que fazer, em ordem

- [ ] **Testes:** rodar os 44 em banco próprio (o `oficialdata_test` é disputado por outras sessões;
  receita: `CREATE DATABASE oficialdata_test_<assunto>` + config copiada do `phpunit-api.xml`) e
  classificar cada um: teste desatualizado pela mudança do ONR × regressão real. Regressão real
  vira correção com TDD; desatualizado vira teste corrigido com o motivo no commit.
- [ ] **`pesquisa_previa_bens` degradado:** ler `fonte_saude_eventos` e `fonte_chamadas` desde 15/10.
  Houve sucesso depois? Se sim e o estado não reabriu, é estado preso no `FonteSaudeService`
  (corrigir a reabertura). Se não houve chamada, é falta de tráfego: decidir se o canário do ONR
  deve medir a pesquisa prévia.
- [ ] **CNDT:** conferir as últimas corridas do canário (log do scheduler e marcador
  `rpa:canario:forma-hora:`), e se o `CndtDisponibilidade` reflete o canário. Decidir com o Felipe se
  o painel de sessões ganha um bloco "canários sem sessão" (CNDT, ONR, tribunais) para ficar tudo
  num lugar só.
- [ ] **Mapas ONR em manutenção:** confirmar o motivo com o Felipe e registrar na ficha do ONR.

## Regras

- Chamada paga (2Captcha da CNDT, emolumento do ONR, InfoSimples) só com OK do Felipe, por chamada.
- Não reiniciar nem recriar `rpa-1` ou `rpa-onr`; conferir o painel `/app/admin/sessoes` depois de
  qualquer restart (regras do incidente em `sessoes-logadas.md`).
- Working tree = produção: commit só dos próprios caminhos; nunca criar migration.

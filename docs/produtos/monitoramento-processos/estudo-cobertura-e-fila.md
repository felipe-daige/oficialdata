---
status: concluido
atualizado: 2026-10-01
owner: Felipe
tags: [produtos, monitoramento-processos, cobertura, fila, estudo, esaj, eproc, pje, projudi, trt, datajud, djen]
---

> **Leitura por tribunal (07/10/2026):** este documento preserva medições e decisões datadas. Retome pelo [índice por estado](../../provedores/tribunais/estados.md); fontes/config atuais estão nas fichas dos tribunais. Contagens e pendências antigas abaixo não são o catálogo vigente.

# Estudo de cobertura e fila do monitoramento — 2026-10-01

> Medição feita em 2026-10-01, só leitura e sondas, **sem código de produção**. Cada número tem
> método reproduzível no §Método. Onde não medi, está escrito. Ponto de partida conferido contra o
> código (Fase 1): `mapa-sistemas-tribunais.md` e `lacunas-cobertura.md` estão **atrasados** — falam
> em "13 tribunais, 20 pares" e "TRTs a construir"; o registry de produção tem **34 tribunais e 67
> destinos tribunal+grau vendáveis** (abaixo).

## 🔴 Achados que não esperam o resto

1. **TJSP e-SAJ parou de entregar movimentações (entre 30/09 07:48 UTC e 01/10).** A origem passou a
   carregar a trilha sob demanda: a ficha `show.do` vem com o botão "Exibir movimentações" e um
   `containerMovimentacoes` vazio; a lista mora em
   `GET /cpopg/carregarMovimentacoesAjax.do?processo.codigo={codigo}` (mesma sessão, com
   `tabelaPrimeiraPaginaMovimentacoes` + paginação keyset "Mais", conforme `show-2.8.33-0.js`). Nosso
   parser marca `movimentacoes_nao_servidas` e grava zero. **2 de 2 processos TJSP sem trilha hoje;**
   a última movimentação TJSP e-SAJ gravada no banco é de 30/09 07:48 UTC. TJAL, TJCE e TJAC
   conferidos no mesmo minuto: seguem servindo a trilha inline. Os 11 processos TJSP monitorados
   pagam a verificação e não recebem nada. ✅ **Corrigido em 2026-10-01** (aval do Felipe):
   [esaj-direto.md §trilha sob demanda](esaj-direto.md).
2. **Processo do e-SAJ migra para o eproc com o MESMO número, e a trilha e-SAJ congela.** Medido em
   `1003480-75.2024.8.26.0115`: último ato no e-SAJ "passará a tramitar eletronicamente no Sistema
   Eproc … sob o número 10034807520248260115" (abr/2026). O TJCE faz o mesmo para o PJe
   (`0010343-31.2020.8.06.0028`: "Migrado para o PJe", jul/2025). Monitorar pelo e-SAJ um processo
   migrado é cobrar por uma trilha parada que parece "sem novidade".
3. **TJPR (Projudi) está vendável para monitoramento e não entrega movimentação nenhuma.** A busca
   pública devolve só a RELAÇÃO (17 + 15 processos no acervo, **0 movimentações**); a ficha não é
   completada (`docs/provedores/tjpr/scmpp.md` §limite). E 78% das chamadas de 30 dias falham
   no reCAPTCHA por score.
4. **DJEN roda de madrugada, não em "horário comercial".** `oab:varrer-djen` usa `cron('15 7-21/2 * * *')`
   sem `->timezone()`; o scheduler avalia em UTC (`config/app.php`) → roda 04:15–18:15 SP. A
   comunicação do dia já estava lá às 04:15, então não há perda — mas o comentário de
   `routes/console.php` está errado e a última rodada (18:15 SP) perde o fim da tarde.

## O que está no ar (registry de produção, 2026-10-01)

Inventário tirado de `FonteRegistry` + `TribunalRouter::fontesVendaveis()` dentro do `app-1`.

| família | destinos vendáveis (tribunal · graus) | busca por CPF/CNPJ | busca por OAB |
|---|---|---|---|
| **e-SAJ** | TJSP 1·2 (+ porta eproc `consulta_unificada`), TJAL 1·2, TJCE 1·2, TJAC 1·2, TJAM 1·2, TJMS 1·2 | ✅ todos | ✅ TJSP/TJCE/TJAC/TJAL · ⚠️ TJMS (captcha) · ❌ TJAM (vazio falso) |
| **eproc** | TJMG 1·2, TJRJ 1·2, TJSC 1·2, TRF6 1 | ✅ todos | ✅ TJMG/TJSC/TJRJ 1º (`txtStrOAB`, zero até 6 dígitos) |
| **PJe 2.x (estadual)** | TJDFT 1·2 | ✅ | ❌ (`OAB` aceito, sempre 0; `nomeAdvogado` funciona, homônimos) |
| **PJe-JT (`pje-consulta-api`)** | 22 TRTs × 2 graus (1, 2, 4–22, 24; TRT12 desde 13/11/2026) | ❌ `consultaterceiros` exige login | ❌ idem |
| **Projudi** | TJPR 1·2 · TJGO 1+2 | ✅ | TJPR exige comarca (1 reCAPTCHA por comarca) · TJGO não medido |
| **InfoSimples (revenda)** | TJSP 1·2 (`tjsp_primeiro/segundo_grau`), TRT unificada | — | — |
| **Fora** | TJRS (403 Cloudflare), TRT3 (CAPTCHA AWS WAF), TRT23 (pronta, fora de venda), TRF1/3/5, TJMA, TJPE, TJBA, TJES, TJMT… | | |

## Sistema por sistema

Qualidade medida no acervo real (`processos` × `processo_movimentacoes`, 6.574 processos) e
frescor medido com processo que publicou no DJEN **hoje** (01/10) e consultado ao vivo pelo
`esaj:smoke` (mesma pilha da varredura, sem cobrar saldo).

| sistema | movs/processo (méd · p50) | valor da causa | juiz | partes | prazo extraído | latência p50 (p90) | frescor (ato de hoje aparece?) |
|---|---|---|---|---|---|---|---|
| e-SAJ TJSP 1º | 69 · 61 | 97% | 98% | 100% | 204 | 0,25 s (14 s) | 🔴 trilha não servida desde 01/10 (§achado 1) |
| e-SAJ AL/CE/AC 1º | 33–42 | 80–100% | 90–100% | 90–100% | 22–107 | 0,3–2,4 s | ✅ (TJAC: ato de 11/09 já lá) |
| e-SAJ 2º graus | 16–45 | 20–100% | 88–100% | 100% | ~0 | 0,3–4 s | não medido hoje |
| e-SAJ TJMS | 150 · 74 (1º) | 67% | 67% | 67% | 36 | 6,5 s (captcha) | — |
| eproc TJMG 1º | 92 · 83 | 48% | 48% | 100% | 9.444 | 6 s (18 s) | ⚠️ 2 de 2 sondas deram `retry` (captcha incorreto / formato) |
| eproc TJMG 2º | 30 · 26 | 93% | 93% | 100% | 3.202 | 6 s | idem |
| eproc TJRJ 1º · 2º | 43 · 39 | 99–100% | 99–100% | 100% | 8.346 | 4,7 s | — |
| eproc TJSC 1º · 2º | 74 · 122 | 100% | 100% | 100% | 1.493 | 7,5 s | — |
| eproc TJSP (porta unificada) | **10 (muro)** | ✅ | ✅ | ✅ | — | 17 s | ✅ ato de 01/10 já lá |
| PJe 2.x TJDFT | 50 · 40 | **0%** | 100% | 100% | 0 | 0,4 s | ⚠️ intimação publicada hoje ainda não virou movimento (último 18/09; certidão 30/09 nos documentos) |
| PJe-JT (TRT2, TRT15) | **342 · 76** (sondas) | ✅ | ❌ | ✅ **com CPF/CNPJ e advogado** | `expedientes[].ciencia_em` + `fechado` (gravado, não lido) | **18 s** | ✅ **"Disponibilizado … DJE do dia 01/10" já na trilha** |
| Projudi TJGO | 191 · 127 | 100% | 50% | 100% | 0 (vocabulário não reconhecido) | ~20 s | — |
| Projudi TJPR | **0** (só relação) | 0% | 0% | 100% | — | 21 s | 🔴 não serve monitoramento |
| DataJud | ver abaixo | ❌ | ❌ | **❌ sem partes** | ❌ | ~15 s, 30% timeout, `429` | 🔴 dias a meses |
| DJEN | 4 · 3 (só publicações) | ❌ | ❌ | só destinatários | texto da intimação (teor) | 3–7 s | ✅ disponível 04:15 SP do próprio dia |

### Confirma ou derruba a percepção do Felipe

| percepção | veredito medido |
|---|---|
| "e-SAJ é confiável" | ✅ dado rico (valor, juiz, partes, prazo) e grátis — **mas está frágil**: TJSP mudou o HTML ontem e zerou a trilha, e processo migrado congela. Confiável com vigilância de parser e detecção de migração. |
| "eproc é confiável" | ✅ melhor fonte de prazo (TJMG: 9.444 prazos datados) e trilha completa — **exceto** a porta do TJSP (10 eventos) e o captcha do TJMG (24% de falha em 30 dias). |
| "PJe é impreciso, velho, limitado" | **Meio certo.** O PJe 1.x saiu do produto (cortava em 15/30). O 2.x do TJDFT é bom em trilha (50 movs) e grátis, mas **sem valor da causa** e com o ato do DJEN chegando depois. |
| "Projudi é impreciso, velho, limitado" | ✅ **Confirmado no TJPR** (sem trilha, 78% falha). **Derrubado no TJGO** (191 movs/processo, 100% valor da causa). |
| "Nunca lidou com TRT" | **O TRT é a melhor ficha do produto:** trilha integral (342 movs), partes com CPF/CNPJ e advogado, valor da causa, documentos, **expedientes com data de ciência e prazo aberto/fechado**, ato do dia na trilha no mesmo dia. Limite: só por NÚMERO (descoberta por CPF/CNPJ/OAB exige login). |

### DataJud — não serve para monitoramento (confirma o docblock da `DataJudHistoricoFonte`)

Amostra de 37 processos com movimento ao vivo ≥ 10/09, comparando a última data no DataJud contra a
nossa última data ao vivo:

| tribunal | n | atraso medido | ausentes / erro |
|---|---|---|---|
| TJMG 1º | 8 | **72 a 388 dias** | 0 |
| TJMG 2º | 6 | 0, 54, 106 dias | 3 ausentes (processos 2026), 1 timeout |
| TJRJ 1º · 2º | 12 | 0 a 31 dias | 4 `429`, 5 timeout, 2 ausentes |
| TJSC | 4 | 0 dias | 2 timeout |
| TJGO | 6 | 14 a 36 dias | 2 timeout |
| TJMS | 3 | 269 dias | 1 timeout, 1 ausente |
| TJDFT | 3 | — | 2 ausentes, 1 timeout |

Sem partes, sem CPF/CNPJ, sem OAB. Serve para **histórico de processo antigo** e nada mais.

### DJEN — o alerta nacional por OAB

Já medido em `djen-monitoramento-por-oab.md` §Acervo por OAB e conferido hoje: publicação de
01/10 disponível às 04:15 SP; `count` satura em 10.000; filtro por tribunal funciona em TRT2,
TRT15, TJSP, TJMG, TJPR, TJDFT e TRF3. Pega **78–82%** da carteira TJSP conhecida de uma OAB e
**nada** de processo parado; não busca por CPF/CNPJ.

## Busca: o que cada eixo alcança

| eixo | onde funciona hoje | onde não funciona | caminho |
|---|---|---|---|
| **número CNJ** | todos os 67 destinos | TJPR monitora sem trilha; TJSP e-SAJ sem trilha desde 01/10 | — |
| **CPF/CNPJ** | e-SAJ (6), eproc (TJMG/RJ/SC/TRF6), TJDFT, Projudi (PR/GO) | **TRTs** (login), DataJud, DJEN | Justiça do Trabalho: só pelo DJEN (por OAB) ou pelo número |
| **OAB** | DJEN (nacional, intimações), e-SAJ SP/CE/AC/AL, eproc MG/SC/RJ 1º | TJAM, TJDFT, TRTs, TJPR (exige comarca), TJGO (não medido) | DJEN para alerta; tribunal para inventário de parados |

## Bloqueio, captcha e custo por verificação

| sistema | saída | captcha / defesa | custo por verificação | falha 30 d |
|---|---|---|---|---|
| e-SAJ (exceto TJMS) | IP de produção | nenhum | R$ 0,00 | baixa |
| e-SAJ TJMS | produção | imagem (CapSolver) | R$ 0,01 | 3% |
| eproc TJMG | produção | `txtInfraCaptcha` (2Captcha) | R$ 0,015 | **24%** |
| eproc TJRJ / TJSC | produção + residencial no 2º grau RJ | Turnstile / imagem | R$ 0,01 | 0–4% |
| eproc TJSP (porta unificada) | residencial | — | R$ 0,01 | — |
| PJe 2.x TJDFT | produção | nenhum | R$ 0,00 | baixa |
| PJe-JT (TRTs) | **residencial obrigatório** (CloudFront por ASN) | imagem 6 chars (2Captcha) | R$ 0,015 captcha + ~0,1 MB residencial (≈ R$ 0,004) ≈ **R$ 0,02** | 0/2 hoje; residencial perde ~1 em 3 conexões (provider troca de nó) |
| Projudi TJPR | residencial obrigatório | reCAPTCHA Enterprise por score | R$ 0,03 | **78%** |
| Projudi TJGO | residencial | Turnstile (CapSolver) | R$ 0,03 | 0% (n=6) |
| InfoSimples TJSP | — | — | **R$ 0,20** | 1º: 100% `nao_encontrado` (n=4); 2º: 50% falha (n=8) |
| DataJud | produção | APIKey pública | R$ 0,00 | ~30% timeout + `429` |
| DJEN | produção | `x-ratelimit-limit: 20` | R$ 0,00 | — |

🔴 **Teto escondido: franquia do residencial = 1 GB/mês** (`config/provedores.php`,
`iproyal_residencial.franquia_mb`). A ficha TRT gasta ~0,1 MB (medido em `egresso:consumo`:
`pje.trt2` 11 req / 0,33 MB) → **~10 mil verificações TRT/mês** — e a CNDT já come 31 MB do mesmo
balde. A 1 verificação/dia isso é ~330 processos TRT; a cada 4 dias, ~1.300. Acima disso o proxy
devolve `402` e as 42 fontes TRT caem juntas.

## Veredito por sistema

| sistema | busca por OAB | busca por CPF/CNPJ | monitoramento | pipeline |
|---|---|---|---|---|
| e-SAJ | ✅ (menos TJAM/TJMS) | ✅ | ✅ **após corrigir o TJSP** + detectar migração | a mesma |
| eproc | ✅ MG/SC/RJ | ✅ | ✅ (TJSP: só os 10 últimos sem a chave) | a mesma; captcha do TJMG pede retry dentro do job |
| PJe 2.x (TJDFT) | ❌ | ✅ | ✅ com aviso "sem valor da causa" | a mesma |
| PJe-JT (TRTs) | ❌ (DJEN cobre) | ❌ | ✅ **o melhor dado de prazo** (`expedientes`) | a mesma, com **limite de concorrência e de GB** próprios |
| Projudi TJGO | não medido | ✅ | ✅ (falta vocabulário de prazo) | a mesma |
| Projudi TJPR | ❌ (por comarca) | ✅ descoberta | 🔴 **tirar do monitoramento** até completar a ficha | — |
| DataJud | ❌ | ❌ | ❌ histórico só | separada (sob demanda) |
| DJEN | ✅ **nacional** | ❌ | ✅ alerta de intimação, não trilha | **separada** (já é: `oab:varrer-djen`) |

## A fila

### Como roda hoje (lido do código)

- `monitoramento:varrer-processos` **hourly**, `withoutOverlapping(90)`, `--limite=200`, dentro do
  `scheduler-1`, **síncrono** e **sequencial** (um processo PHP, um grupo por vez).
- Toda `proxima_varredura_em` cai às **06:00 UTC = 03:00 SP** (`startOfDay()->addHours(6)` em UTC).
  O dia inteiro vence no mesmo tick.
- Agrupa por `(usuário, parte, tribunal)`: grupo com documento = 1 chamada para até 25 processos;
  sem documento (todo TRT, todo avulso) = 1 chamada por processo.
- Throttle só na InfoSimples (1 rps). Robôs próprios: só a trava por portal do e-SAJ.
- Saída do comando vai para `/dev/null` (`docker logs scheduler-1`): **não existe registro de
  vazão nem de atraso**. A primeira varredura da ativação vai para a fila (`VarrerProcessosJob`).
- 3 workers consomem `rpa,telegram,default,expansao` — a varredura nunca usa os workers.

### Medido

| | valor |
|---|---|
| processos monitorados | **29** em 5 contas (1 pausado por saldo) |
| cadência | 27 em 4 dias, 2 em 2 dias |
| rodada das 06:00 UTC de 01/10 | 17 s; demais ticks < 2 s (nada vencido) |
| 28/09 | 20 processos verificados no tick das 06h |
| atraso entre `proxima_varredura_em` e a verificação | ~0 (tudo no 1º tick) — **hoje a fila é ociosa** |
| atraso entre ato e detecção (julgado pelo `detectada_em`) | p50 1,3 d (TJMG), 5,1 d (TJSP e-SAJ); dominado pela cadência de 4 dias, não pela fila |

### Capacidade (modelo a partir das latências medidas)

Vencidos por dia `D = N / f` (N processos, f dias). Teto atual = 200 por tick → 4.800/dia, e o
último processo do dia espera `D / 200` horas.

| N monitorados (f = 4) | D/dia | último verificado | observação |
|---|---|---|---|
| 1.000 | 250 | 04:00 SP | folga |
| 4.000 | 1.000 | 08:00 SP | intimação das 4h só vista de manhã |
| 10.000 | 2.500 | 15:30 SP | metade do dia de atraso |
| 20.000 | 5.000 | **nunca drena** | acumula |

Duração de um tick de 200 chamadas: e-SAJ ~1 min; eproc ~20 min; **TRT 200 × 18 s = 60 min** —
encosta no `withoutOverlapping(90)` e o tick seguinte é pulado. Sequencial, um TRT lento segura o
e-SAJ inteiro atrás dele.

### Prioridade por plano: não agora — os dados não pedem

Com 29 processos e fila ociosa, ordenar por plano não muda nada. E quando houver fila, quem perde
com a ordem é quem tem **prazo correndo**, não quem paga menos. Proposta: prioridade por
**urgência**, com o plano só como desempate.

### Desenho recomendado (não implementado)

1. **Despachante + jobs por origem.** O comando só seleciona vencidos e despacha `VarrerLoteJob`
   por `(provider, portal)` com até ~20 chamadas por job, numa fila própria `monitoramento`
   (antes de `expansao`). Job curto não prende worker de certidão.
2. **Concorrência por origem**, por lock de cache com a chave da origem: e-SAJ 1 por portal (já
   existe), eproc 1 por instalação, TRT 2 (sessões residenciais), Projudi 1, TJDFT 2. Entre origens,
   paralelo — os 3 workers passam a trabalhar.
3. **Espalhar o vencimento:** `proxima_varredura_em` = 03:00 SP + jitter estável por `id` numa
   janela de 3 h, em vez de todo mundo às 06:00 UTC. Fim do pico único.
4. **Prioridade:** (a) processo com prazo aberto — movimentação com `prazo_inicio_em` recente ou
   expediente TRT `fechado = false` — entra diário e na frente (é o item 2.2 da fila de
   construção); (b) atraso acumulado; (c) plano, só como desempate.
5. **Medidor de atraso:** gravar por rodada `vencidos, cobrados, chamadas, duração, atraso p50/p95/
   máx` (hoje vai para `/dev/null`) e alertar quando p95 > 2 h ou quando uma origem passar de 30% de
   `retry`. Sem isto não há como saber quando a fila virou gargalo.
6. **Orçamento de GB do residencial** visível na fila: TRT para antes de estourar a franquia, com
   aviso, em vez de cair em `402` para todos.
7. **Detecção de migração:** movimento "Migrado para o PJe" / "passará a tramitar … Eproc" marca o
   processo e re-roteia (TJSP para a porta eproc; TJCE sem destino = avisar o cliente).

## Método (reproduzir antes de mexer)

- Inventário: `FonteRegistry::todas()` filtrando `FonteProcessual` + `TribunalRouter::fontesVendaveis()` via `tinker` no `app-1`.
- Qualidade: agregação SQL `processos` × `processo_movimentacoes` por `fonte_chave` (6.574 processos).
- Frescor: 7 números com publicação no DJEN em 01/10 (`comunicaapi.pje.jus.br/api/v1/comunicacao?siglaTribunal=…&dataDisponibilizacaoInicio=2026-09-30`) → `php artisan esaj:smoke {numero} --grau=N --json --permitir-paga`.
- TJSP: `curl` de `cpopg/search.do` → `show.do` → `carregarMovimentacoesAjax.do`; leitura de `/cpopg/jsp/show-2.8.33-0.js`.
- DataJud: `api_publica_{tribunal}/_search` por `numeroProcesso`, amostra aleatória de processos com movimento ao vivo ≥ 10/09.
- Falha/custo: `provedor_custos` (30 dias) e `fonte_chamadas` (desde 26/09); consumo de proxy: `php artisan egresso:consumo`.
- Fila: `routes/console.php`, `VarrerProcessosMonitoradosCommand`, `VarreduraProcessos`, `docker logs oficialdata-scheduler-1`, `processos.ultima_verificacao_em`.

### Ledger das chamadas pagas deste estudo (01/10, horário SP)

| hora | fonte | número | desfecho | custo |
|---|---|---|---|---|
| 11:41 | trt2_pje_consulta_api_primeiro_grau | 0000045-83.2016.5.02.0059 | sucesso, 342 movs | R$ 0,015 |
| 11:41 | trt15_pje_consulta_api_primeiro_grau | 0010480-49.2025.5.15.0121 | sucesso, 76 movs | R$ 0,015 |
| 11:42 | tjpr_projudi_primeiro_grau | 0005115-31.2024.8.16.0069 | sucesso sem ficha | R$ 0,03 |
| 11:42 | tjmg_eproc_segundo_grau | 0780481-61.2026.8.13.0000 | retry (formato) | R$ 0,015 |
| 11:42 | tjsp_esaj_primeiro_grau (porta eproc) | 4000657-42.2025.8.26.0471 | sucesso, 10 de 64 eventos | R$ 0,01 |
| 11:43 | tjmg_eproc_segundo_grau | 0780481-61.2026.8.13.0000 | retry (formato) | R$ 0,015 |
| 11:43 | tjmg_eproc_primeiro_grau | 1001588-76.2025.8.13.0433 | retry (captcha incorreto) | R$ 0,015 |
| | | | **total** | **R$ 0,115** |

## O que este estudo NÃO mediu

- OAB no TJGO, nos 2º graus restantes e no TRF6; TJMS eproc (formulário destravado, sem fonte).
- Frescor do eproc TJRJ/TJSC e dos 2º graus e-SAJ com ato do dia.
- Acervo por tribunal dos nossos clientes (demanda) — a fila acima é por capacidade, não por venda.
- Desde quando o TJSP serve a trilha só por AJAX em todos os foros (2 processos, dois foros).

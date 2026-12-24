---
status: concluido
atualizado: 2026-12-24
owner: Felipe / Claude
tags: [consultas, planos, cota, franquia, preco, cartorio]
---

# Cota diária de consultas

## Grátis com limite: 15 por dia para quem não assina

Decisão do Felipe em 24/12/2026. Quem está no Plano Gratuito, com ou sem depósito, tem **15 consultas
grátis por dia**. O dia é o de São Paulo: a janela começa em `FranquiaCota::inicioDoDia()` (meia-noite
de São Paulo convertida para UTC, 03:00 UTC), nunca no `now()` do banco. Os membros somam na conta do
dono. Assinante, acordo vigente, teste e administrador não têm limite. A chave é
`trial.limite_gratuitas_dia` (15); a antiga `trial.limite_consultas_gratuito` (5 na vida, até a primeira
compra) saiu, e a linha `TRIAL_LIMITE_GRATUITO` do `.env` fica sem uso.

- O que conta: o que `ConsultaLote::scopeGratuitos` conta (lote sem custo, por alvo), que já cobre
  **Empresa e Sócios** (`participacao_societaria`) e **Situação Cadastral e Regime Tributário**
  (`cadastro`) pelo executor comum. Desde 24/12/2026 o lote misto também conta: cada alvo que leva ao
  menos uma fonte grátis (R$ 0 na tabela, fora da cota e da ficha já paga no modal) conta 1, e a fonte
  paga segue cobrada pelo saldo. `ExecutarLoteAvulsoService` confere o limite antes do débito e grava o
  número em `resultado_resumo.gratis_no_dia` (preservado no fechamento), que `ConsultaLote::ALVOS_GRATIS`
  soma. Sem migration. Só pedido grátis passa a marca `cap_gratuito_verificado` às UFs da CND
  multi-UF; no pago, o cadastro em `outras` conta no executor. Busca nacional e KYC têm preço fechado e
  não têm fonte grátis. A cotação (`POST consulta/nova/fontes/calcular-custo`) devolve `cap_gratuito`
  também no lote misto, contando os alvos pela mesma regra (`ExecutarLoteAvulsoService::temFonteGratis`):
  a revisão da Nova Consulta mostra o selo "Grátis 14/15 Hoje, Depois Desta Consulta" e, se passar do
  limite, o aviso âmbar com Ver Planos e o envio travado; o Estúdio já lia o mesmo campo.
- A prévia da gaveta Adicionar do Estúdio (`POST estudio/alvos/previa`) lê a ficha pública do CNPJ fora
  de `ConsultaLote`. Ela conta 1 por CNPJ buscado na origem, por conta e por dia; a resposta do cache de
  12 h não conta. Criar a ficha (`ComplementarCnpjEstudio`) lê o mesmo cache e não conta de novo. Sem
  cache, criar busca na origem e conta 1, uma vez por CNPJ no dia. O contador fica no cache
  (`gratuitas:estudio:{dono}:{dia}`), com validade até a meia-noite de São Paulo, sem migration.
- Esgotou: a consulta grátis é recusada antes de qualquer débito, com
  "As 15 Consultas Grátis de Hoje Acabaram. Voltam Amanhã, ou Assine para Ilimitado." (402 na tela,
  título próprio na API). Na gaveta Adicionar a prévia não busca e a ficha entra pelo documento digitado,
  sem nome. O cartório não entra nas 15.
- Telas: `PricingCatalogService::gratuitoCapStatus` devolve `limite`, `usados`, `restantes`, `sobram`
  (já com o que está escolhido) e `ilimitado`. O Estúdio lê o mesmo número na barra lateral
  (`data-gratis-livres` e `data-gratis-limite` em `.studioPlan`, renovado por `?modo=consumo`).

## Selo de consumo com contador (24/12/2026)

O [selo de consumo](../design-system/README.md#selo-de-cota-por-fonte) é o mesmo em toda tela
(`<x-selo-consumo>` e `window.seloConsumo`). Cada linha leva a cota do próprio eixo: usadas sobre o total.

| Estado | Selo |
| --- | --- |
| Grátis com limite (Gratuito) | anel, Grátis, 3/15 |
| Grátis ilimitado (assinante) | infinito, Grátis, Ilimitado |
| Na Cota | anel, Na Cota, 18/75 |
| Cartório na cota (Escritório, Comercial) | anel, Cartório, 1/3, ao lado do preço quando a cotação é exata |
| A partir de 80% usado | o mesmo, em âmbar |
| Acabou | cinza com relógio, Cota do Dia Acabou ou Grátis Volta Amanhã, e o preço ao lado |
| Fora da cota ou pago | contorno, moeda, preço (A Partir de R$ X antes de saber o cartório) |

Nas gavetas do Estúdio a faixa do topo saiu. No rodapé, acima de Consultas e Gasto Agora, uma barra
fina mostra a cota principal da escolha depois do pedido: "Consultas Depois Desta, 19 de 75 Usadas"
(no Gratuito, "Grátis Depois Desta, 4 de 15 Usadas"), âmbar a partir de 80% (`consumoDepoisEstudio` e
`barraConsumoEstudio`). A cota é a da cotação do servidor; sem ela, a de Consultas da barra lateral.
Cartório escolhido: o rodapé mantém "O Valor Inclui o que o Cartório Cobra". A palavra taxa não aparece.

Linha compacta no desktop e no celular: caixa de marcar, nome e subtítulo, selo à direita, sem o
quadrado do ícone. No celular o subtítulo encurta (duas primeiras fontes, "Cartório de Campinas"),
o selo par mostra só o preço e o nome longo leva o selo para a linha de baixo.

## Consumo nas telas

- [x] No Estúdio, `ContadorCota::relogioEstudio` fornece três instantes Unix em segundos. O servidor informa a hora atual, a próxima meia-noite de São Paulo e o fim do ciclo ou teste usado por `volta_em`. `estudio-relogio-cota.js` desconta o tempo decorrido com `performance.now()`. O horário do computador não entra no cálculo. A contagem diária muda a cada segundo, ou a cada minuto com movimento reduzido. Mês e teste mostram os dias restantes e a data em São Paulo. Retirar o elemento da gaveta cancela a atualização.

- [x] O [selo por fonte](../design-system/README.md#selo-de-cota-por-fonte) usa os dados de `ContadorCota`. Com vaga, preserva o peso por alvo e a indicação **Só emolumentos** para o ato sem taxa. Se a cota for insuficiente para a fonte, o preço fica visível. Ao atingir o teto financeiro das especiais, **Limite do teste** substitui o contador.

- [x] Os cartões de Consultas, do Estúdio e de Investigação mostram as unidades **usadas** pela conta titular, o limite e o período. O Topo e as linhas da barra do Estúdio também mostram usadas sobre o total desde 24/12/2026; só o resumo da barra (anel e Livres no Plano) mostra as **disponíveis**. Exemplo do Comercial após 12 consultas, 3 atos e 27 especiais no ciclo em curso.

| Cota | Usadas | Disponíveis | Renovação |
| --- | --- | --- | --- |
| Consultas e certidões elegíveis | 12/175 | 163 | Meia-noite em São Paulo |
| Atos de cartório sem taxa | 3/8 | 5 | Meia-noite em São Paulo |
| Especiais | 27/150 | 123 | Próximo ciclo da assinatura |

`ContadorCota` lê `FranquiaCota`. Os limites vêm da conta e respeitam o período do teste, o teto de uso e os acordos. Um plano sem a cota não recebe contador zero. `cota_cartorio` separa a dispensa da taxa dos emolumentos que permanecem no orçamento.

`consulta-cota.js` estima a seleção em centavos. Todas as fichas compartilham o saldo. Os blocos de tribunais reiniciam por documento. `calcular-custo` decide o total e informa `franquia_por_eixo` em unidades, `franquia_por_fonte` em alvos atendidos e `franquia_unidades` como soma dos pesos e blocos. Em combinação com a Busca Nacional, `total_lote_reais` identifica a parte executada pelo lote comum. A Busca Nacional continua fora da franquia diária.

## Regra de consumo

Decisão do Felipe em 08/12/2026: a escada troca a cota mensal de fontes "ordinárias" por uma cota de
consultas **por dia**, com excedente fixo. No ar desde 08/12/2026. Nasceu atrás da flag
`planos.cota_diaria.ativa` (env `PLANOS_COTA_DIARIA`); a flag e os textos mensais da escada saíram
do código no mesmo dia (PR da fase 2), então não há mais como "desligar": o plano é diário quando
traz `consultas_inclusas_dia`.

## Grade

| Plano | Preço | Consultas por dia | Cartório sem taxa por dia | Taxa de cartório fora da cota (prévia / matrícula / inteiro teor) |
|---|---|---|---|---|
| Essencial | R$ 49 | 10 | 0 | 6 / 8 / 10 |
| Profissional | R$ 109 | 25 | 0 | 4 / 5 / 7 |
| Escritório | R$ 297 | 75 | 3 | 2,90 / 3,90 / 4,90 |
| Comercial (`corporativo`) | **R$ 599** (era 899) | 175 | 8 | 1,90 / 1,90 / 2,90 (cadeia 4,90) |

Gratuito sem cota (avulso de sempre). Empresarial sai da tabela: card "Sob consulta", acordo de cota
**mensal** acima do Comercial (Felipe, 09/12/2026). Acordo personalizado segue na cota **mensal** do
acordo, a não ser que grave a cota diária (`beneficios.consultas_inclusas_dia`, campo "Cota diária" do
formulário). **Parceiro Brasil Salomão** (09/12/2026) = o Comercial diário com 15% de desconto, R$ 509:
a oferta (`ofertas.parceiro_brasil_salomao.plano`) grava no acordo as condições do Comercial, cota
diária incluída (`AcordoComercial::condicoesDaOferta`). Trial manual empresta o Escritório desde 09/12/2026: 75 por dia e 3 atos de cartório sem taxa (até então, o Comercial e seus 175).

### Investigação (08/12/2026, fase 2)

| Plano (`codigo`) | Preço | Localizações | Crédito | Consultas fora da cota (exceto ONR) | Relatórios |
|---|---|---|---|---|---|
| Investigação 5 (`investigacao_50`) | R$ 49 | 5 por dia (era 50 por mês) | 10 por mês | 30% | 15% |
| Investigação 15 (`investigacao_100`) | R$ 99 | 15 por dia (era 100 por mês) | 30 por mês | 50% | 30% |
| Investigação 50 (`investigacao_ilimitado`) | R$ 199 | 50 por dia | 60 por mês | 70% | 50% |

`localizacao_inclusas_dia` no seeder (`planos.investigativos.*.localizacao_dia`). A cota renova à
meia-noite de São Paulo. Após 5, 15 ou 50 localizações no dia, a prévia por estado segue a tabela do
Gratuito e as outras fontes de localização seguem o desconto de consultas. No Investigação 50, a consulta investigativa de CPF sai a R$ 5,97 (30% de R$ 19,90, preço de 18/12/2026) e o cadastro Quod, a R$ 2,97 (30% de R$ 9,90).
O código `investigacao_ilimitado` foi preservado. A cota de crédito é mensal e inclui o cadastro Quod para
buscar o endereço mais recente disponível. A R$ 0,89 por consulta (custo máximo, pelo score),
usar toda a cota custa até R$ 8,90, R$ 26,70 e R$ 53,40, frente às mensalidades de R$ 49, R$ 99
e R$ 199.

Desde 16/12/2026, a pesquisa prévia avulsa na tela (`pesquisa_previa_bens`) usa uma unidade de
LOCALIZAÇÃO e cobra somente o emolumento. A lista `planos.cartorio_na_localizacao` é própria dos
investigativos. No excedente, a prévia cobra o emolumento mais a taxa do Gratuito. O estorno devolve a
unidade usada e o valor debitado, inclusive na devolução tardia. A cota cobre apenas a prévia por estado
avulsa na tela. A API, a Prévia Nacional e o relatório Busca de bens não consomem essa cota.

O seeder grava `desconto_consultas` (30/50/70) como `margem_avulsa`. As consultas avulsas
respeitam os pisos de custo e de fonte sensível. O cadastro Quod avulso no Investigação 50 sai a
R$ 1,00, o piso para dados pessoais de terceiros vigente desde 10/09/2026. A chave `desconto`
continua definindo os percentuais dos relatórios (15/30/50).

Desde 17/12/2026, `PrecoOnr` usa a tabela do Gratuito nos três investigativos. A Prévia Nacional
usa a taxa da prévia por estado uma vez por pedido. A pesquisa qualificada usa essa mesma taxa, as
certidões por tipo e o Monitor Registral usam a do inteiro teor, e o e-Protocolo usa a da cadeia
dominial. Na API segue a faixa de volume do Gratuito.

| Taxa na tela, sem emolumento | Gratuito e Investigação 5, 15 e 50 |
|---|---:|
| Pesquisa prévia por estado fora da cota | R$ 29,90 |
| Visualização de matrícula | R$ 29,90 |
| Certidão de inteiro teor | R$ 39,90 |
| Cadeia dominial | R$ 59,90 |

O deploy da taxa lê `planos.onr.taxas` e dispensa seeder. Para mudanças de nome ou cota, o seeder
seletivo atualiza os três registros do catálogo no banco.

```bash
docker exec -u www-data oficialdata-app-1 php artisan planos:semear investigacao_50 investigacao_100 investigacao_ilimitado
```

## Contrato

- **Capabilities** (seeder): `consultas_inclusas_dia`, `cartorio_inclusos_dia`,
  `excedente_cota` (0,50). `margem_avulsa` continua gravada: relatórios e Ficha a leem; a consulta a
  ignora. Fonte: `config('planos.cota_diaria')` e `EscadaPlanos::oferta()`.
- **Janela**: o dia de São Paulo (`FranquiaCota::inicioDoDia()`, meia-noite SP em UTC). Eixo
  `consultas` usa o dia quando há `consultas_inclusas_dia`, e `localizacao` quando há
  `localizacao_inclusas_dia`; eixo novo `cartorio`
  (`EixoFranquia::CARTORIO`) cobre prévia, matrícula e inteiro teor, nunca a cadeia dominial.
- **Fora da cota** (`CatalogoFontesAvulsas`, modo de regra `cota_diaria`): consulta da cota sai a
  R$ 0,50 na tela, nunca acima do preço do Gratuito da fonte; fonte sensível guarda o piso de R$ 1;
  busca processual de preço único conta 1 consulta a cada 5 tribunais do mesmo alvo
  (`planos.cota_diaria.tribunais_por_consulta`; até 16/12/2026 era a busca inteira), e cada bloco
  além da cota custa `max(0,50, piso de custo do bloco)`. Revenda e o resto saem pelo preço do
  Gratuito, sem desconto de plano. Pela API vale o canal de sempre.
- **Quem entra na cota do dia** (16/12/2026): `EscadaPlanos::ordinaria()` decide pelo CUSTO, não por
  lista. Entra a fonte do registro com custo até `planos.reserva_ordinaria` (R$ 0,05), fora repasse
  de cartório, produto de tela própria (`FonteDaTelaPropria`, robô ONR que gasta emolumento) e fonte
  sensível; `planos.ordinarias` segue valendo para as que já estavam nela. Tirar uma fonte barata da
  cota é uma linha em `planos.fora_da_cota_do_dia`. Entraram 45 que cobravam à parte de quem paga o
  plano (PJe, PDPJ, listas públicas, certidões TJES). Efeito: as perguntas prontas do catálogo
  (`CatalogoPerguntas::padrao`) marcam mais fontes, para todo plano.
- **Cota especial por mês** (16/12/2026, eixo `EixoFranquia::ESPECIAIS`): fonte fora da cota do dia
  que custa dinheiro, mas pouco (custo conhecido até R$ 2,00, `planos.cota_diaria.especial_custo_maximo`),
  ou listada (`especiais_listadas`: as 5 de localização e o PJe do TJBA), ou de provedor em
  `provedores_especiais` (Skynet: toda consulta dela é especial, Felipe 16/12/2026; só custa a mensalidade). Nunca cartório nem tela
  própria (`EscadaPlanos::especial`). Cota 10/25/75/150 por mês (`especiais_mes`, pelo código do plano;
  capability `especiais_inclusas_mes` vence), ciclo da assinatura; trial manual: a mesma do plano do
  teste (75 no Escritório, Felipe 16/12/2026), contada desde o início dele. Teto de custo nosso no trial: ao somar
  R$ 30 (`teto_custo_especiais_trial`, unidades × custo da fonte no ledger) as especiais travam e o
  card mostra "Limite do teste • R$ X" (`FranquiaCota::verbaEspeciaisTrial`); localização custa 0. Coberta sai a R$ 0; depois, preço do Gratuito. A localização
  saiu da regra "fora da cota diária" e entrou aqui. Sem seeder: a tabela é lida pelo código.
  Fica para depois: medidor da Assinatura/topbar, vitrine, landing, PDF, `llms.txt`, campo do acordo,
  Parceiro (100), ordem "mais cara primeiro" e protesto/crédito sem depósito enquanto houver especial.
- **Contador no card** (20/12/2026). A fonte elegível mostra `12/75 hoje` ou o período do acordo.
  Com a cota cheia, o preço aparece ao lado de `75/75 hoje`. O catálogo entrega os dados de
  `App\Support\Consultas\ContadorCota` em `cota` ou `cota_cartorio`. A Clara e o catálogo usam o
  [mesmo selo](../design-system/README.md#selo-de-cota-por-fonte). A fonte sem cota aplicável
  mantém a indicação de preço, gratuidade, inclusão ou orçamento. Em pesquisa processual por
  bloco, o valor cobre o bloco de tribunais.
- **Kit, selo e soma da tela seguem a cota** (18/12/2026): o card do kit mostra o preço de quem vê
  (`CatalogoFontesAvulsas::kitParaComprador`: desconto do plano + regra do kit) e a cota alocada como
  na revisão (`FranquiaCota::alocar`, um alvo): "Na cota do plano" quando cabe inteiro, "R$ X/alvo +
  N na cota" quando cabe em parte. O selo informa a cobertura disponível e muda para "Excedente"
  quando a próxima consulta não cabe. O rodapé da etapa 1
  e a faixa da etapa 2 alocam a cota no navegador com `data-cota-eixo/restante/peso` do card. A
  revisão continua sendo o número que vale.
- **Localização** fica fora da cota diária de consultas. Conforme a fonte e o plano, usa especiais
  do ciclo ou a cota própria de localização dos investigativos. Sem cobertura, vale a oferta avulsa.
- **Cartório**: dentro da cota diária de cartório, `PrecoOnr::taxaNaCota()` = 0 (só o emolumento);
  fora dela, a taxa do degrau (`EscadaPlanos::taxasPorDegrau()`, que acrescenta o degrau do
  Comercial). A faixa de volume do cartório vale só pela API: na tela o desconto é o plano.
- **Medidor**. `FranquiaConsumo::paraUsuario()` inclui as consultas, os atos e as especiais
  quando o plano oferece cada cota. A leitura dos seis eixos da franquia usa uma soma por eixo em
  uma única consulta à conta titular. Cada eixo mantém a janela do seu plano, a partir da
  meia-noite em São Paulo ou do início do ciclo. Os estornos ficam de fora e as especiais
  continuam com a sua própria medição.
- **Contas de mês** (economia do plano, valor da unidade): `EscadaPlanos::cotaMensalEquivalente()` =
  dia × 30, um teto. Por isso a economia anunciada é a de quem usa a cota todo dia, e a unidade
  vale pouco: na busca nacional pela cota, R$ 49 ÷ 300 não cobre a reserva de R$ 0,95 dos outros
  tribunais e o TJBA PJe ficava sem orçamento (`OrcamentoCustoConsulta`).
- **Busca nacional fora da cota diária** (09/12/2026): `FranquiaCota::buscaUsaCota()` é falso na
  cota diária, então a busca sai pelo preço dela (R$ 3,90 avulso, `api.busca_nacional`), na tela e
  na API. Acordo de cota mensal continua gastando 1 unidade.
- **Vitrine**: `MatrizPlanos` (card, matriz, resumo), `HomeAoVivo`, páginas de preço, dúvidas, llms,
  tela de planos, catálogo ("Na cota" / "À parte"), modal de processos e proposta em PDF. Nenhum
  texto da escada ao cliente fala em "ordinária" ou "extraordinária"; o medidor mensal de acordo
  ainda fala.
- **Vigia**: `planos:vigiar-cota-diaria`, 23:50 SP. Avisa o admin (e-mail e Telegram) quando a conta
  passa de 50 consultas em fontes pagas (custo > R$ 0,01) no dia, ou bate a cota cheia 5 dias
  seguidos (`planos.cota_diaria.alarme`). Só avisa.

## Deploy de mudança na grade

1. `scripts/deploy/puxar`.
2. `config:cache` como `www-data` em app, worker e scheduler, e logo depois `queue:restart` com
   conferência de PID nos workers (inclusive `worker-api` e `worker-assistente-*`).
3. `php artisan db:seed --class=SubscriptionPlanSeeder --force`: grava as capabilities e os preços.
4. Conferir `/precos`, a home e `/app/planos` em claro e escuro.
5. A linha `PLANOS_COTA_DIARIA` do `.env` não é mais lida: apagar (no lugar, sem trocar o inode).

Assinante do Comercial a R$ 899 continua pagando o que contratou até alguém migrar a assinatura no
Asaas; o seeder muda o preço da tabela, não a cobrança recorrente. Na virada (08/12/2026) não havia
nenhum: só o Escritório da conta 542 e o Comercial da conta 1, os dois fora do Asaas.

## Pendências

- [x] Ligar a flag (08/12/2026, pedido do Felipe).
- [x] Seção Brasil Salomão da proposta em PDF: uma opção só, Parceiro x Comercial; o "Escritório
      Especial" saiu (09/12/2026).
- [x] Parceiro: Comercial diário com 15% de desconto, R$ 509. Empresarial fica "Sob consulta", acordo
      de cota mensal (Felipe, 09/12/2026).
- [x] Planos Investigação na mesma lógica (fase 2, 08/12/2026).
- [x] Crédito mensal em 10/30/60 (16/12/2026).
- [x] Cartório pela tabela do Gratuito, com prévia por estado coberta pagando só o emolumento (17/12/2026).
- [x] Investigação 50 com cota diária e preço avulso após a 50ª localização (decisão de 16/12/2026).
- [x] Flag e textos mensais da escada removidos (fase 2, 08/12/2026).
- [x] Busca nacional fora da cota diária, pelo preço dela (09/12/2026, decisão delegada pelo
      Felipe).

## Log

- 24/12/2026 | Selo de consumo com contador usadas/total em toda a plataforma, barra da cota no rodapé das gavetas e linha compacta no Estúdio.
- 24/12/2026 | Grátis com limite de 15 por dia para quem não assina, contando a prévia do CNPJ no Estúdio, e selo de consumo canônico no Estúdio.
- 22/12/2026 | Relógio do Estúdio com testes da meia-noite local, ciclo, teste e mudança do relógio do navegador.

- [x] 20/12/2026 — Conferidos os totais agrupados de `FranquiaCota::usadosPorEixo` para contas distintas, ciclos, janelas diárias e estornos. As reservas e a autorização continuam nas rotinas de cobrança.

- 20/12/2026 — Unificada a apresentação do uso por fonte, inclusive nas mensagens da Clara com dados resumidos. A seleção continua separada do consumo efetivo.

- 20/12/2026 — Conferidos consumo por eixo, blocos, estorno, última unidade e excedente nas telas. O CPF por nome usa a mesma reserva quando o plano cobre a busca.

- 08/12/2026: implementado atrás da flag (PR #295), desligado.
- 08/12/2026: merge, deploy e flag ligada; seeder gravou 10/25/75/175 e o Comercial a R$ 599.
  Vigia `planos:vigiar-cota-diaria` agendado às 23:50. Backup do `.env` e dos planos em `/root`.
- 08/12/2026: fase 2: flag e ramos mensais da escada fora do código; Investigação 5/15 por dia
  e manteve o teto de uso justo no plano de R$ 199 à época. Os testes passaram a cobrir a grade diária.
- 09/12/2026: Parceiro = Comercial diário a R$ 509 (acordo grava a cota diária; formulário do acordo
  ganhou "Cota diária"); PDF Brasil Salomão reescrito; busca nacional fora da cota diária.
- 09/12/2026: trial manual passa do Comercial para o Escritório (75 por dia, 3 atos de cartório).
- 16/12/2026: cota do dia decidida pelo custo (45 fontes entram), 1 consulta a cada 5 tribunais e
  contador da cota no card e na Clara (parte 1); cota especial por mês, trial com a cota do plano (parte 2,
  enxuta: motor, card e Clara). Pedido urgente do Felipe para o trial da conta 194.
- 16/12/2026: ampliada a cota de crédito dos investigativos e alinhado o desconto das taxas de cartório da tela ao das consultas.
- 17/12/2026: Investigação 50 usa a mesma regra de excedente dos outros dois planos.
- 17/12/2026: taxas ONR dos investigativos voltam à tabela do Gratuito. A prévia por estado mantém a cobertura de localização.
- 18/12/2026: kit, selo do card e soma da tela passam a mostrar a cota (Investigação 15 via R$ 12,89 no kit "Endereço atualizado", R$ 6,45 no rodapé e R$ 0,00 na revisão).
- 24/12/2026: a cotação avisa o limite das grátis antes do envio também no lote misto (selo e aviso na revisão da Nova Consulta).

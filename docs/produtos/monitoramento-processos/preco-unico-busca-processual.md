---
status: em-andamento
atualizado: 2026-12-16
owner: Felipe
tags: [produtos, monitoramento-processos, preco, cota, relatorios, api]
---

# Preço único da busca processual — catálogo, busca, relatório, vigilância e API

Decisão do Felipe em 10/11/2026. A mesma consulta a um tribunal por CPF/CNPJ é vendida em quatro
portas: o catálogo (`/app/consulta/nova`), a busca de `/app/processos`, o relatório judicial
(`DossieJudicial`, hoje só admin) e a vigilância da parte. **Nenhuma porta pode sair mais vantajosa
que outra para o mesmo tribunal e o mesmo documento**, mesmo que isso baixe o preço.

## Por quê

Medido em 10/11/2026, só leitura:

| | Gratuito | Escritório |
|---|---|---|
| Busca nos 39 tribunais (hoje) | R$ 152,10 (39 × R$ 3,90) | R$ 76,05 fora da cota; **38 unidades** dentro dela |
| Relatório PJ, 34 tribunais (hoje) | R$ 152,50 (R$ 19,90 + 34 × R$ 3,90) | R$ 86,20, **sem usar a cota** |
| Mercado, busca nacional | R$ 1,50 a R$ 10 por busca; Jusbrasil e Escavador grátis para buscar | |

Custo real, todos robôs nossos: captcha por tribunal ≈ **R$ 0,06** nos 30 com 2Captcha
(`advocacia.custo_medido_captcha`, fatura de 06/10), R$ 0,01 no SAJ, TJBA de R$ 0,04 a R$ 1,60
(`advocacia.custo_maximo`). Busca completa ≈ **R$ 2,30**. Servidor e proxy são custo fixo e não
estão rateados.

## Regra

**Busca processual** = o conjunto das fontes da categoria `processos`
(`CatalogoFontesAvulsas::categoriaDePreco`) para **um alvo dentro de uma cobrança** (um lote, um
pedido de relatório ou uma verificação de vigilância).

1. **Preço por tribunal**: Gratuito **R$ 0,25** (antes R$ 3,90). Planos pagos aplicam o desconto
   da escada que já existe (15/30/50/80%).
2. **O piso de R$ 1,00 de quem não assina deixa de ser por tribunal e passa a ser por busca.**
   Hoje `AcordoComercial::piso` aplica R$ 1,00 em cada fonte, o que daria R$ 39 nos 39 tribunais.
3. **Piso de custo da busca**: `EscadaPlanos::comImpostos(C + 0,10)`, com C = soma, por tribunal,
   de `custo_maximo` ?? `custo_medido_captcha` ?? `CustoFonte` (o maior conhecido). Vale para
   todo plano, inclusive o topo. Nos 39 tribunais: C ≈ R$ 3,48 → piso ≈ **R$ 4,21**.
4. **Topo (modo `ordinarias`, Empresarial/Parceiro)**: a margem de R$ 0,10 é **uma por busca**,
   não uma por tribunal. O total da busca é o piso do item 3.
5. **1 da cota a cada 5 tribunais** (era 1 busca = 1 da cota até 16/12/2026), nas três portas da
   tela: as células processuais ordinárias do mesmo alvo formam blocos de 5, na ordem do pedido, e
   cada bloco pede uma unidade; o bloco inteiro cabe ou fica de fora. No estorno, os tribunais
   entregues ficam com 1 unidade a cada 5, nunca mais do que já tinham. Além da cota, cada bloco
   custa `max(R$ 0,50, piso de custo do bloco)`. Marcar os 47 da cota gastava 1 consulta e custava
   ~R$ 0,56 de origem; agora gasta 10.
6. **Relatório judicial sem taxa de montagem** nas três classes (certidões, varredura e
   aprofundado): o relatório é a soma das fontes pelo preço do catálogo, **com** a cota do plano.
   A busca já entrega PDF de graça (`app.processos.relatorio-lote`); a taxa deixava o relatório pior
   que a busca.
7. **Vigilância da parte**: cada verificação é uma busca de um tribunal, então segue a mesma
   regra. No Gratuito, R$ 3,90 vira R$ 1,00 (piso por busca).
8. **Fora da regra**: acordo personalizado com cortesia, preço fixo ou custo por fonte (vale o
   acordo); fonte de cartório; canal API (tem a faixa própria, ver Fase B).

Tabela-alvo, 39 tribunais, fora da cota:

| Gratuito | Essencial | Profissional | Escritório | Comercial | Topo |
|---|---|---|---|---|---|
| R$ 9,75 | R$ 8,29 | R$ 6,83 | R$ 4,88 | R$ 4,21 (piso) | R$ 4,21 |

Um tribunal no Gratuito: R$ 1,00 (antes R$ 3,90). Relatório PF com 24 tribunais no Gratuito:
R$ 6,00 (antes R$ 113,50).

## Como, decidido

- **Atrás de uma flag**, `advocacia.busca_processual.preco_unico` (default `false`), porque a
  working tree é a produção. O preço novo, o piso por busca, a cota agrupada e o relatório sem taxa
  só valem com a flag ligada. Ligar = 1 edição de config + `config:cache` em app/worker/scheduler +
  `queue:restart` conferido por `docker top`.
- **O preço do tribunal é um número só**: `advocacia.busca_processual.preco_tribunal` (0,25), lido
  por `precoGratuitoDe()` quando a flag está ligada. O catálogo, a busca, o relatório e a vigilância
  já leem o preço por ali.
- **O piso por busca mora em `precificar()`**, num passo único depois do piso por fonte e antes de
  `comPisoDaApi`, fora do canal API. O ajuste é rateado entre as fontes do grupo proporcionalmente
  ao preço, com o resto de centavos na mais cara (mesmo contrato de `ratearFixo`), para o estorno
  por fonte continuar devolvendo o que foi cobrado daquela fonte.
- **`precoDe()` de uma fonte processual não recebe mais o piso de R$ 1,00**: a linha da busca e o
  card do catálogo mostram R$ 0,25. Quem cobra uma fonte sozinha (vigilância, abatimento) passa a
  chamar `precificar([$chave])`, que aplica o piso da busca de um tribunal.
- **Cota agrupada em `FranquiaCota::alocar()` e `reservar()`**: a primeira célula do grupo grava
  `unidades = 1` e as demais `unidades = 0`, uma linha por fonte como hoje (a trilha não muda).
- **Estorno da cota sabe do grupo**: um método só, `FranquiaCota::estornarFontes($lote, $alvo,
  $fontes)`, substitui as queries diretas de `FecharLoteService` (estorno por fonte) e
  `PendenciaService`. Se a linha que carrega a unidade é estornada e ainda há linha viva do grupo,
  a unidade passa para a viva. Estorno do lote inteiro continua como está.
- **Tela da cota**: `franquia_celulas_cobertas` passa a contar unidades; a busca diz "1 da cota"
  em vez de "38 fontes cobertas pela cota".
- **Relatório**: `DossieJudicial::compor()` usa `precificar()` uma vez com todas as fontes do
  pedido e o documento como alvo, depois `aplicarFranquia()`. `PedidoDossieJudicial::contratar()`
  reserva a cota na mesma transação do débito e guarda os ids do ledger em `composicao`; o estorno
  de fonte sem entrega devolve também a unidade, pela mesma regra de grupo.

## Medição antes/depois — 11/11/2026

Tinker em produção, só leitura (0 linhas de cota gravadas), flag ligada só na sessão. Busca =
os 39 tribunais da cotação do evento de uso #1000; dossiê = varredura estadual + federal em 27 UFs.
"Depois" do dossiê já aplica a cota do plano; a coluna da busca é **antes** da cota.

| Conta | Busca 39 antes → depois | 1 tribunal | Dossiê PF (24) | Dossiê PJ (34) |
|---|---|---|---|---|
| Gratuito (662) | R$ 152,10 → **R$ 9,90** | R$ 3,90 → R$ 1,00 | R$ 113,50 → R$ 6,15 | R$ 152,50 → R$ 8,65 |
| Escritório (628) | R$ 76,05 → R$ 6,86 (fora da cota) | R$ 1,95 → R$ 0,19 | R$ 66,70 → R$ 1,92 | R$ 86,20 → R$ 1,92 |
| Comercial (1) | R$ 31,56 → R$ 4,22 | R$ 0,78 → R$ 0,19 | R$ 39,76 → R$ 2,22 | R$ 47,56 → R$ 1,95 |
| Personalizado (546) | R$ 6,66 → R$ 4,22 | R$ 0,12 → R$ 0,19 | R$ 24,76 → R$ 1,45 | R$ 25,96 → R$ 1,23 |

- O Gratuito sai R$ 9,90, não os R$ 9,75 da tabela-alvo: o TJBA PJe custa R$ 0,40 (`custo_proprio`)
  e o preço nunca fica abaixo do custo.
- Os R$ 1,92 que sobram no Escritório com a cota são o TJBA PJe, que é extraordinário (fora da
  cota) e tem custo máximo de R$ 1,60 por consulta.
- Um tribunal no topo **subiu** de R$ 0,12 para R$ 0,19: é o piso de custo real da busca
  (R$ 0,06 de captcha + R$ 0,10, com impostos), que antes não existia.

## Ligada — 11/11/2026

OK do Felipe. `BUSCA_PROCESSUAL_PRECO_UNICO=true` anexado ao `.env` (mesmo inode, `root:www-data
640`), `config:cache` em `app`, nos 5 workers e no `scheduler`, `queue:restart` com PID novo nos 5
workers. Conferido ao vivo, só leitura: 39 tribunais no Gratuito R$ 9,90, 1 tribunal R$ 1,00, card
R$ 0,25, `tjsp_primeiro_grau` (InfoSimples) R$ 3,90.

- 🔴 O `app-test` lê o `.env` de produção: a flag é neutralizada no `environment` dele
  (`BUSCA_PROCESSUAL_PRECO_UNICO: "false"`), como os outros toggles operacionais. Teste que quer a
  regra nova liga por `config()`.
- Visual (Chrome headless, HTML renderizado como admin, 1440 e 390 px, claro e escuro, sem overflow):
  rodapé da busca de `/app/processos` com "Usa 1 da cota do plano… Inclui o valor mínimo por busca
  de processos." e seletor do relatório judicial com "Preço do catálogo, com a cota do plano".
  ⚠️ **Não validado no navegador:** a nota da revisão do catálogo (`#fontes-resumo-piso-busca`) — a
  requisição interna de `/app/consultas` redireciona para a vitrine pública. Ela usa as mesmas
  classes da nota vizinha `#fontes-resumo-estimado`.

## Fase B — API, busca nacional

Desenho aprovado e **implementado em 11/11/2026, no ar só para admin** (`somenteAdmin`): [busca-processual-nacional.md](../../plataforma/api/busca-processual-nacional.md).
Falta a medição (CPU e custo real, com OK do Felipe a cada busca) para fixar preço e abrir.

Endpoint novo de busca por CPF/CNPJ em todos os tribunais com prova de busca por documento,
assíncrono, com webhook.

- **R$ 3,90 avulso / R$ 2,90 assinante** fora da cota; assinante com cota usa 1 unidade.
- Repetir o mesmo documento na mesma conta em 24 h devolve o resultado guardado por **R$ 0,30**
  (piso da API), sem rodar robô.
- Tribunal que falha não é cobrado: estorno proporcional, R$ total ÷ tribunais.
- Endpoints por tribunal continuam (R$ 0,33 / R$ 0,19).
- **Antes de abrir**: medir quantas buscas por hora a VPS aguenta (39 robôs por busca, teto de
  40% de CPU). Cada busca de medição custa ≈ R$ 2,30 de captcha, então cada uma precisa do OK do
  Felipe, no alvo próprio (CNPJ 63112970000107). Nasce com `integravel() = false`.
- A arquitetura de hoje tem uma fonte por especificação (`chaveFonte()`), e o executor e a
  projeção de resposta assumem isso. A busca nacional é a primeira especificação com várias
  fontes; o desenho dela sai depois da Fase A.

## Não é objetivo

- Mudar a seleção padrão da busca (todos marcados na primeira vez). A lista de tribunais dos dois
  já sai da mesma fonte (`ComposicaoVarreduraJudicial`); com preço igual por tribunal, cobertura
  menor sai mais barata.
- Teto nos endpoints por tribunal da API somando chamadas do mesmo documento: exige contar chamadas
  entre requisições. Fica para depois da Fase B.
- Tornar `custo_medido_captcha` custo oficial do catálogo: aqui ele só entra no piso da busca.

## Pronto quando

- Testes com a flag ligada: preço de 1, 2 e 39 tribunais no Gratuito, num plano com desconto e no
  topo; cota de uma busca de 39 tribunais = 1 unidade; estorno de um tribunal do grupo não devolve
  a unidade enquanto houver tribunal entregue; estorno de todos devolve; relatório e busca com o
  mesmo conjunto de tribunais dão o mesmo total; vigilância no Gratuito = R$ 1,00.
- Tabela antes/depois medida por tinker, só leitura, em contas reais de cada plano.
- Validação visual da busca e do relatório em claro/escuro, desktop e celular.
- `busca-por-documento.md` corrigido (a seção de preço ainda diz R$ 1,00 por tribunal).

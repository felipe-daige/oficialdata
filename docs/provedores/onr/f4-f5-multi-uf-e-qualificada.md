---
status: pendente
atualizado: 2026-12-04
owner: OficialData
tags: [rpa, onr, pesquisa-previa, busca-de-bens, multi-uf, pesquisa-qualificada]
---

# F4 (multi-UF) e F5 (Pesquisa Qualificada) — handoff

> **Para quem chega frio.** Este doc existe para uma sessão começar sem reler a conversa anterior.
> Ele diz **onde o produto está**, **o que exatamente falta**, e **as armadilhas que custam
> dinheiro**. Contexto de arquitetura: [`README.md`](../../plataforma/rpa/README.md). Contrato medido do portal:
> [`onr-ridigital.md`](onr-ridigital.md). Estado do produto que consome isto:
> [`../../produtos/busca-de-bens/estado-atual.md`](../../produtos/busca-de-bens/estado-atual.md).

## 0. A regra que governa tudo aqui

🔴 **Emolumento não estorna.** Todo pedido no ONR debita o saldo pré-pago no ato, e nem o portal nem
nós desfazemos. Consequência prática, e vale para as duas fases deste doc:

- **cobrar antes de protocolar**, nunca depois;
- **fan-out automático é proibido** — cada seta do encadeamento é clique do usuário, com preço à
  vista;
- **reconciliar antes de criar pedido novo** (isto virou código na F3: `DUPLICATA_NA_ORIGEM`);
- meio-construído é pior que não construído: um multi-UF que erre a chave de idempotência paga N
  vezes o mesmo pedido.

## 1. Onde o produto está (29–30/08/2026)

### Entregue e no ar

| Fase | Estado |
|---|---|
| F1 Fundação · F2 Pesquisa Prévia · **F3 Reconciliação** | ✅ entregues |
| F4 Multi-UF | ❌ **este doc, §3** |
| F5 Pesquisa Qualificada | ❌ **este doc, §4** |
| F6 Avulsas/monitoramento · F7 Web Service | ❌ depois |

A F3 fechou em 2026-08-29 (`App\Services\Rpa\ReconciliacaoPesquisaPrevia`,
`rpa:reconciliar --listagem [--aplicar]`, agendada 06:40) e **a primeira varredura real achou 4
pedidos pagos e R$ 30,48 sem linha nossa** — a prova de que a fase era pré-requisito, não zelo.
Junto entrou a **trava anti-duplicata** em `PesquisaPreviaService::podeProtocolar()`.

### O que o cliente consegue hoje

`CPF/CNPJ + 1 UF` → matrículas em que o documento aparece → visualização (`registradores_matricula`)
ou certidão de inteiro teor (`registradores_certidao`). 26 UFs vendáveis de 27 mapeadas (MA vem com
emolumento `0,00` na origem, e **zero é desconhecido, não grátis**).

### Os números que enquadram as duas fases

```
emolumento por UF:  R$ 7,62 (SP)  →  R$ 122,39 (RJ)      # 16x de dispersão
cobertura:          3.567 cartórios, 85 indisponíveis    # medido 2026-08-19
varredura nacional: 26 pedidos, ~R$ 900                  # é o que a F4 vai deixar pedir num clique
confirmar 1 imóvel: ~R$ 60 (matrícula)                   # é o que a F5 vai baratear
```

⚠️ **A prévia NUNCA confirma titularidade.** Toda linha nasce `INDICIO`/`INDETERMINADO`: o alvo pode
ser dono, ex-dono, credor, usufrutuário, locador ou cônjuge. Quem confirma é a matrícula (cara, uma
por imóvel) ou a Pesquisa Qualificada (a F5). Um alvo com 18 matrículas custa R$ 1.080 para saber
quais são dele — é essa conta que a F5 ataca.

---

## 2. Mapa dos arquivos (os dois trabalhos passam por aqui)

| Camada | Arquivo | Papel |
|---|---|---|
| Fonte | `app/Services/Consultas/Fontes/Advocacia/PesquisaPreviaBensFonte.php` | `FontePrecoDinamico`; `precoPara()` por UF, `precosPorUf()` em uma passada, `aplicavelPara()` exige UF com preço |
| Serviço | `app/Services/Rpa/PesquisaPreviaService.php` | `enfileirar` → `criar` → `pagar` → `buscarResultado` → `conferir`; `podeProtocolar()` é o portão |
| Reconciliação | `app/Services/Rpa/ReconciliacaoPesquisaPrevia.php` | `varrer()` e `duplicataNaOrigem()` (F3) |
| Model | `app/Models/PesquisaPreviaPedido.php` | estados + `chaveIdempotencia(user, documento, **uf**, refTipo, refId)` |
| Cliente | `app/Services/Rpa/RpaClient.php` | única porta para o container |
| Container | `docker/rpa/src/onr/pnb.js` + `servidor.js` | **imagem BUILDADA, não bind-mount** — mexer lá exige rebuild |
| Config | `config/rpa.php` → `onr` | tetos, cobertura por UF, `janela_duplicata_dias` |
| Tela | `resources/views/autenticado/bens/_recomendacoes.blade.php` | o `<select id="bensPreviaUf">` e o `bensRecalcular()` |
| Painel de cobertura | `resources/views/autenticado/partials/cobertura-previa-onr.blade.php` | UF, cartórios, emolumento; autossuficiente |
| Execução/cobrança | `ConsultaController::executarFontes` | 🔴 **o ÚNICO caminho de cobrança** |

---

## 3. F4 — Multi-UF

### O problema, exato

Hoje a tela deixa escolher **uma** UF (`<select id="bensPreviaUf">`), com o emolumento de cada
estado à vista. Quem quer varrer o Brasil precisa repetir a operação 26 vezes, à mão. A fase pede:
**várias UFs numa escolha, com orçamento somado explícito antes do disparo, e uma cobrança por
estado.**

### 🔴 O nó técnico: `dados_pf` é UMA entrada por alvo

`ConsultaController::executarFontes` recebe `participante_ids` / `cliente_ids` e um `dados_pf`
indexado por `{tipo, id}`. **O escopo (`uf`) é um campo do ALVO, não da fonte.** Logo, "o mesmo
participante em 3 UFs" não tem como ser expresso no contrato atual: a segunda entrada do mesmo
`{tipo, id}` colide com a primeira.

É por isso que a F4 não é trabalho de tela. Três desenhos possíveis, do mais barato ao mais correto:

| Desenho | Como | Custo/risco |
|---|---|---|
| **A. Fila no cliente** | o painel dispara N execuções sequenciais, uma por UF, cada uma pelo caminho single-UF de hoje | não toca no executor; mas o "lote" vira N lotes, e o acompanhamento/estorno fica espalhado em N telas |
| **B. Escopo por par (fonte, alvo)** | `dados_pf` ganha um eixo de escopo repetível: a mesma fonte aparece N vezes para o mesmo alvo, com `uf` diferente | é o desenho certo e o mais invasivo: mexe em lote, dedup intra-lote, progresso SSE e estorno |
| **C. Fonte parametrizada por lista** | `pesquisa_previa_bens` aceita `ufs: []` e o job fan-out internamente | 🔴 **descartado**: viola "fan-out automático é proibido" e esconde N cobranças atrás de uma linha de lote |

**Recomendação: B**, e há um precedente a estudar antes de desenhar —
[[project-aplicabilidade-matriz-fonte-alvo]] já trata a decisão como **par (fonte, alvo)**. Se a
matriz de aplicabilidade já pensa por par, o escopo também pode.

### O que já está pronto e não precisa ser refeito

- ✅ **Preço por UF numa passada**: `PesquisaPreviaBensFonte::precosPorUf($alvo)`. Existe justamente
  por causa disto — chamar `precoPara()` 27 vezes custou **156 queries e 166 ms** no dossiê
  (medido 2026-08-25), porque `MargemOnrResolver::paraAlvo()` resolve o tier com `User::find` +
  assinatura a cada chamada.
- ✅ **Idempotência já é por UF**: `PesquisaPreviaPedido::chaveIdempotencia()` inclui a UF, então
  três UFs do mesmo alvo/referência já coexistem sem colidir. Nada a mudar aqui.
- ✅ **Trava anti-duplicata contra a origem** (F3). É o pré-requisito: sem ela, N estados de uma vez
  multiplicam por N o risco de pagar duas vezes.
- ✅ **Painel de cobertura** com UF, cartórios, indisponíveis e emolumento, autossuficiente.

### Construída em 03/12/2026: tela própria, portão fechado

Decisão do Felipe: tela nova própria (não o Relatório de Bens). Desenho: **A feito no servidor**, um pedido
nacional que abre um lote a R$ 0 por estado (`ConsultaLote::ORIGEM_PREVIA_NACIONAL`) pelo motor da prévia de
um estado, com o débito e a devolução no pedido de cima, como o relatório de bens já fazia.

- `App\Services\Consultas\Cartorio\PesquisaNacional`: linha em `certidao_pedidos` com `tipo`
  `pesquisa_previa_nacional` e estados `nac_processando`/`nac_concluida` (fora da varredura de certidões).
  Preço = taxa da prévia **uma vez** (família, Felipe 02/12) + o emolumento de cada estado (com o acréscimo do
  plano sobre ele). Débito **discriminado**: uma linha da taxa e uma por estado, antes de qualquer pedido.
  Duplo clique: a `chave` da tela devolve o mesmo pedido. Recusa sem cobrar: preço mudou (`versao`), estado sem
  emolumento medido, nenhum estado, documento inválido, sem saldo próprio para o emolumento, caixa do ONR
  (`CaixaOnr`) sem a soma dos emolumentos, primeiro depósito (`ExigeDeposito`).
- Devolução por estado só com prova de que nada foi pago (`PreviaDoLote::semPagamento`, a mesma regra que o
  relatório de bens passou a usar); a taxa volta só se nenhum estado foi pesquisado. Estado sem lote: a
  conferência abre; passados 30 min, devolve. `onr:conferir-nacionais` a cada 5 min (ignora o portão).
- Tela `/app/consultas/pesquisa-nacional`: estados por nome com o valor de cada um, "Marcar todos" e
  "Desmarcar todos", total (taxa + cartórios) no botão, aceite obrigatório e andamento por estado com o link
  do resultado. Sem e-mail por estado (`AvisoConsultaConcluidaService`).
- Portão: `CONSULTAS_REGISTRADORES_PREVIA_NACIONAL_HABILITADO` (padrão `false`, tela 404) e `..._SOMENTE_ADMIN`
  (padrão `true`). O card do catálogo segue "Em breve": ao abrir, ligar o card à tela (como as certidões por tipo).
- Testes: `tests/Feature/Advocacia/PesquisaNacionalTest.php` (14). Nenhum ato pago para construir.
- **API pública (05/12/2026):** `EspecificacaoPesquisaPreviaNacional` (rotas próprias, abre com a tela) e
  `Api\V1\PesquisaNacionalApiController`. `POST /v1/orcamento/pesquisa-previa-nacional` (`ufs` opcional; sem ele,
  todos com valor) devolve taxa, valor por estado, total e `versao`, R$ 0. `POST /v1/consultas/pesquisa-previa-nacional`
  (`cpf_cnpj`, `nome` obrigatório para CPF, `ufs`, `versao`) chama `confirmar(..., canal api)`: preço do canal API
  (`precos($dono, 'api')`), marca `correlacao.canal`, chave nova por chamada (o retry fica com `api.idempotencia`).
  Saldo curto `402`, versão velha ou estado sem valor `409`. `GET /v1/consultas/pesquisa-previa-nacional/{pedido}`
  (`202` processando, `200` concluída) lista cada estado com `situacao`, `protocolo` (o lote) e `consultar_em`; o
  resultado do estado sai pelo GET comum da prévia. Pedido da tela não aparece na API. Sem webhook (os lotes são
  `previa_nacional`). Testes: `tests/Feature/Api/PesquisaNacionalApiTest.php` (9).

### Invariantes da F4

1. **O orçamento aparece ANTES do clique, somado e discriminado.** "26 estados · R$ 903,17 · 26
   cobranças separadas" — nunca só o total, e nunca só o unitário. A dispersão de 16x é o dado
   comercial: quem marca RJ sem ver R$ 122,39 vai reclamar, com razão.
2. **UF sem preço não é vendida.** MA fica fora do seletor (não some da tela: aparece com a
   ressalva). Zero é desconhecido, não grátis.
3. **Nenhum atalho "selecionar todos os estados" sem confirmação de valor.** Um clique que gasta
   ~R$ 900 pede o mesmo cerimonial de um checkout, não um checkbox de cabeçalho.
4. **O estorno continua por fonte fatal**, e agora por (fonte, UF): uma UF que falha não pode
   devolver o valor das outras 25.
5. **Cobrar antes de protocolar**, como hoje.

### Como validar sem gastar

`RPA_ONR_PERMITIR_PROTOCOLO=false` no ambiente de teste e o adapter recusa antes de clicar; o
container recusa de novo do outro lado. Todo o desenho de tela, orçamento e contrato se desenvolve
com a trava fechada.

---

## 4. F5 — Pesquisa Qualificada

### O que ela é, e por que vale a pena

| | Pesquisa **Prévia** (`/PO/`) | Pesquisa **Qualificada** (`/CE/`) |
|---|---|---|
| Papel | descobre | **confirma** |
| Entrada | CPF/CNPJ + UF | CPF/CNPJ + UF + cidade + **cartórios escolhidos** |
| Saída | número da matrícula | **direitos ativos e ônus, detalhados** |
| Prazo | ~1 min | **imediato se nada consta; até 5 dias úteis com ocorrência** |
| Preço | emolumento por UF | **tabela de custas de cada estado** (varia por UF) |
| Valor legal | conferência, **não é certidão** | conferência, **não é certidão** |

Ela é o passo que hoje só a matrícula (~R$ 60/imóvel) entrega. Num alvo com 18 matrículas, é a
diferença entre R$ 1.080 e um pedido só.

### 🔴 Os três fatos que mudam o desenho

1. **É assíncrona de DIAS.** Não cabe em job síncrono nem em SSE. É o padrão de **pedido represado +
   notificação**, que o produto já tem rodando nas certidões de 2 etapas
   ([[project-certidoes-2-etapas-email]]).
2. **"Matrícula não informada" ou registro desatualizado na prévia OBRIGA a qualificada** — que
   cobra emolumento novo. **O funil tem 3 cobranças, não 1**, e a tela precisa dizer isso antes.
3. **O container não fala `/CE/` ainda.** `docker/rpa-onr/src/onr/pnb.js` (era `docker/rpa/`; conferido em 01/12/2026) implementa `pesquisa`
   (`/PO/`), `listagem`, `cobertura`, `saldo`, `resultado`, `cobranca`, `pagar`. Não há rota de
   qualificada — e `docker/rpa-onr` é **imagem buildada**, então a F5 exige rebuild e deploy do
   container, ao contrário de tudo que se faz só no `app/`.

### Como o formulário cobra (medido em 01/12/2026, R$ 0, sem login)

Lido no HTML e no JavaScript públicos de `ridigital.org.br/CE/NewPesquisaPreviaCE.aspx?UF=SP`
(responde `200` sem sessão; só os passos com dado pedem login). Nenhum formulário foi enviado.

| Passo | Tela | Cobra? |
|---|---|---|
| 1 | Estado + "Li, e estou ciente" (postback `aceiteTermo`) | não |
| 2 | Cidade(s) | não |
| 3 | Cartório(s), cada um com valor + ISS; total na tela (`calculaValorTotal`: soma `intValorPesquisa + data-iss` de cada `chkCartorio` marcado) | não |
| 4 | CPF/CNPJ + nome (reCAPTCHA v2, sitekey `6Lf36p0l…`) e "Finalizar" (`btnProsseguirCPFCNPJ`) | **sim, sem tela de confirmação** |
| 5 | Resultado por cartório, na hora | já cobrado |
| 6 | Botão "Protocolo" (`gerarProtocoloCE`): só abre `impProtocoloPesquisaCE.aspx` para imprimir | não |

- 🔴 **O ato pago é o botão do passo 4 (`btnProsseguirCPFCNPJ`, rótulo "Finalizar").** Ele busca cada cartório marcado
  (`BuscarDadosWsCentralSAEC`) e, ao terminar, o próprio navegador chama
  `WS_CadastraPesquisaCartorio.aspx` (`actionType: 0`, com `cartorios` e `ocorrencias`), que
  **registra e debita** (`registrado = debitado = true`; a resposta `OK;<saldo>` atualiza os créditos).
  Não existe "confirmar" depois. Falha de busca chama `actionType: -1`.
- **Fechar a aba no meio é perigoso:** o `onbeforeunload` avisa "O sistema ainda não concluiu esta
  pesquisa" enquanto não registrou. O robô tem de esperar o `OK;`.
- **"Nada consta" vem na hora**, cartório a cartório. Só o cartório **com ocorrência** recebe pedido
  de confirmação, com resposta em até 5 dias úteis, lida depois em `ListagemPesquisasCE.aspx`.
- **Preço = por cartório marcado** (valor do estado + ISS do cartório). Não dá para saber pelo
  código se o cartório sem ocorrência também é debitado: só o 1º ato pago (F3) responde.
- Em SP, marcar 2 cartórios ou mais abre aviso sugerindo a Pesquisa Prévia (`hdnShowMessagePO`).
- **Medido LOGADO em 01/12/2026 (R$ 0, saldo R$ 222,40 igual antes e depois, listagem de pesquisas com
  0 itens), São Paulo e Campo Grande, até a tela do CPF sem enviar nada:**
  - Cidades: checkbox `GridCidades__ctlN_chkCidade` com o nome na célula ao lado; a capital vem como
    "SÃO PAULO - CAPITAL". Aceite: `#chkHabilitar` libera `#btnProsseguirCidades`. O aviso inicial
    (`#chkModalAlerta`) não aparece para a conta já logada.
  - Cartórios: `gridCartorios__ctlN_chkCartorio` dentro de `<span data-iss="0.0900">`, e as células
    cidade, "01º Cartório", "R$ 7,53", "ISS: R$ 0,09". 🔴 **Não há CNS nem código**: a identidade é
    cidade + ordinal. `intValorPesquisa` (script) é o valor unitário; `#btnProsseguirCartorios` segue.
  - **Total por cartório = valor + ISS, e é o número da `TabelaPublicaOnr`:** SP 7,53 + 0,09 = **7,62**;
    MS 16,90 + 0,57 = **17,47**; dois em SP = 15,24 (`hdValorTotalPesquisa`). Nada se soma depois.
  - Tela do CPF: `txtCPFCNPJ`, `btnOkCPF` ("CARREGAR NOME", postback que ENVIA o CPF), `txtNome`,
    `dpdFinalidade` (1 a 4; a 2 é a que declaramos), `rblImoveisDireitos` (1 = só onde é titular, 2 =
    também os transferidos desde `txtDataTransf`), `g-recaptcha-response` e `btnProsseguirCPFCNPJ`, cujo
    rótulo é **" Finalizar "**: é o botão que cobra. `GetNomePessoa` (AjaxPro) existe no JS mas, logado, o
    nome vem do postback `btnOkCPF`.
  - SP com 2 cartórios põe `hdnShowMessagePO` = `true`, mas não travou o avanço: chegou à tela do CPF.
  - `hdID` é o código da conta (igual em toda tela), não um pedido.
- **Rotas do robô (01/12/2026, `docker/rpa-onr/src/onr/ridigital/ce-*.js`, imagem `rpa-20261201-onr-a-amd64`):**
  - `POST /onr/ce/medir` `{uf, passos}`: anda a tela com passos do corpo; nenhum passo envia CPF e a rede
    aborta o que cobra.
  - `POST /onr/ce/preparar` `{uf, municipio, cartorios: ["1", …]}`: cotação R$ 0 (`cartorios[].valor/iss/total`,
    `total`, `saldo`, `pedido_permitido`). Cartório por ordinal da cidade; total conferido contra a tela.
    Ao vivo em 01/12: SP 1+2 R$ 15,24 em 14,7 s; Campo Grande 1 R$ 17,47 em 12,5 s.
  - `POST /onr/ce/pedido` `{chave_idempotencia, uf, municipio, cartorios, documento, finalidade, total_autorizado,
    captcha_token}`: portão `RPA_ONR_CE_PERMITIR` e `atoAutorizado` (rota `ce-pedido`). Estados:
    `PEDIDO_INVALIDO`, `PROTOCOLO_DESLIGADO`, `NAO_AUTORIZADO`, `CHAVE_DIVERGENTE`, `COTACAO_DIVERGENTE`,
    `ACIMA_DO_TETO`, `SALDO_INSUFICIENTE`, `NAO_ENVIADO` (antes do clique, nada cobrado), `AMBIGUO` (depois do
    clique, nunca reenvia), `PROTOCOLADO` / `JA_EXISTE`. Intenção em `/estado/onr/ce/pedidos`; evidência em
    `rpa/ridigital/ce/pedido-<chave>.html`, salva também em falha depois do clique.
  - Revisão de 01/12: o estado guardado responde ANTES do portão e da autorização (`POST /onr/ce/estado` é a
    leitura; nunca re-postar o pedido para conferir); a autorização tem de trazer `valor_maximo` e o limite é o
    menor entre ele e `total_autorizado`; autorização e abandono são conferidos de novo dentro da fila; o
    documento que a tela devolve depois do "Carregar nome" tem de ser o pedido; o protocolo (`hdIDPesquisa`)
    é gravado na intenção assim que a tela pós-Finalizar chega, antes de esperar o WS.
  - 🔴 Falta medir com dinheiro: a tela depois do "Finalizar", a resposta do `WS_CadastraPesquisaCartorio` e a
    leitura das respostas em `ListagemPesquisasCE.aspx` (vazia em 01/12: a conta nunca pediu).
- Consequência para o robô: tudo até o passo 3 é R$ 0 e lê o total exato; o passo 4 só com
  autorização de ato pago (`AutorizacaoAtoPago`) e captcha resolvido.

### Sistema (F2, 01/12/2026): tela própria, portão fechado

NO AR desde 01/12/2026 13:55 (PR #90, `9e85cb65`), com `CONSULTAS_REGISTRADORES_QUALIFICADA_HABILITADO`
desligado. Prova R$ 0 depois do deploy, pelo `RpaClient` do worker: cotação SP 1+2 = R$ 15,24 (18,7 s),
Sorocaba 1 = R$ 7,62, saldo do ONR intacto; `riCePedido` = `PROTOCOLO_DESLIGADO`; `riCeEstado` = `AUSENTE`.
`onr:conferir-qualificadas` no `schedule:list` e rodando sem erro.

Fluxo próprio no molde da cadeia dominial, não o motor genérico: a entrada é uma lista de cartórios com
preço e a saída não é PDF com validador. Código: `PesquisaQualificada` (estados e dinheiro),
`PesquisaQualificadaRobo` (cotar, enviar, reconciliar), `AndarPesquisaQualificadaJob` (fila `rpa`,
`$tries = 1`), os comandos `onr:conferir-qualificadas` e `onr:resolver-qualificada`, `PesquisaQualificadaController` e a tela `/app/consultas/pesquisa-qualificada`.

- **Portões** (`consultas.registradores.qualificada`): `CONSULTAS_REGISTRADORES_QUALIFICADA_HABILITADO`
  (padrão `false`: tela e rotas 404), `..._SOMENTE_ADMIN` (padrão `true`), `..._LIMITE` (padrão 10 envios pagos
  ainda sem protocolo; o protocolado, que espera os cartórios, não conta; −1 sem limite; 04/12/2026, a mesma regra
  das certidões por tipo). O robô segue com `RPA_ONR_CE_PERMITIR`. Exige 1º depósito.
- **Card do catálogo** (04/12/2026): `RegistradoresPesquisaQualificadaFonte` é só a porta da vitrine
  (`aplicavelPara()` = false). Fechada ou só de admin, "Em breve"; aberta para quem pode, o card leva à tela, com
  a taxa e "cartório à parte".
- **Estados** em `certidao_pedidos` (tipo `registradores_pesquisa_qualificada`), todos fora do sweep:
  `qualif_cotando` → `qualif_cotada` (preço com versão, vale 60 min) → `qualif_enviando` →
  `qualif_aguarda` (protocolo; cartórios em até 5 dias úteis). Saídas sem cobrança: `qualif_cancelada` e
  `falhou` (cotação sem resposta, ou recusa antes do ato com o valor devolvido).
- **Preço:** total cotado ao vivo pelo `/onr/ce/preparar` (a `TabelaPublicaOnr` é amostra) mais a taxa da
  pesquisa prévia por pedido (`PrecoOnr::detalhar('pesquisa_previa_bens', …)`): Gratuito, 1 cartório em SP,
  7,62 + 29,90 = **37,52**. Débito único no confirmar, lote já `concluido` (o `consultas:expirar-travados`
  não o alcança); o emolumento não sai de crédito de campanha.
- **Teto:** acima de `rpa.onr.teto_emolumento` (R$ 150, o mesmo do nó) a cotação recusa com "escolha menos
  cartórios"; sem isso o cliente só saberia depois do débito (no Rio, 3 cartórios já passam).
- **Envio:** novo preparo igual ao cotado em centavos, `pedido_permitido`, saldo do ONR e captcha (2Captcha e
  CapSolver em corrida); a fase `envio` é gravada sob trava junto com `reconciliar_em`, só então sai a
  `AutorizacaoAtoPago('ce-pedido', chave, lote, total)` e o único POST pago. `PROTOCOLADO`/`JA_EXISTE` (ou
  `AMBIGUO` com o `hdIDPesquisa` gravado cedo) grava o protocolo e o custo (`provedor_custos`, `estimado`).
  Protocolo que não dá para gravar (repetido, ou depois do estorno) fica em `qualif_protocolo_observado` e vai
  para a equipe.
- **Estorno:** em `preparacao`, qualquer recusa; em `envio`, só com prova (`PEDIDO_INVALIDO`,
  `PROTOCOLO_DESLIGADO`, `NAO_AUTORIZADO`, `ABANDONADO`, `NAO_ENVIADO`, `COTACAO_DIVERGENTE`, `ACIMA_DO_TETO`,
  `SALDO_INSUFICIENTE`, ou `AUSENTE` no `/onr/ce/estado` 35 min depois do envio: a autorização vence em 30). A
  fase é conferida dentro da trava do estorno.
- **Varredura `onr:conferir-qualificadas`** (a cada 2 min, também com o portão fechado): retoma o envio em
  dúvida (2 min nas 5 primeiras leituras, depois 30), devolve o envio que não começou em 30 min e encerra a
  cotação sem resposta em 10. Nunca pede. Na 24ª leitura sem prova, conferência humana. O job não usa
  `WithoutOverlapping`: com `$tries = 1`, o job liberado pela trava morre sem rodar.
- **Conferência humana:** olhar o RI Digital e rodar `php artisan onr:resolver-qualificada <pedido>
  --protocolo=N` (achou) ou `--sem-ato` (nada foi enviado, devolve o valor). A equipe recebe e-mail e Telegram
  de cada tentativa, protocolo, recusa e dúvida.
- **Rotas `/onr/ce/*` fora do disjuntor da pesquisa prévia** (`ROTAS_ONR_FORA_DO_DISJUNTOR`).
- **Runbook:** não trocar `rpa.onr.base_url` nem recriar o `rpa-onr` com pedido em `qualif_enviando` (o
  `AUSENTE` viria do nó errado). `qualif_aguarda` ainda não tem saída automática: a leitura das respostas por
  cartório (`ListagemPesquisasCE`) nunca foi medida, e nos primeiros pedidos a equipe lê no portal e entrega à mão
  (decisão de 01/12/2026: o cliente é o teste).
- **Abertura a todos (Felipe, 04/12/2026: "pode abrir a porta da pesquisa qualificada"):** depois do deploy,
  `CONSULTAS_REGISTRADORES_QUALIFICADA_HABILITADO=true` e `..._SOMENTE_ADMIN=false` no `.env` (com `config:cache`
  e `queue:restart` conferindo o PID), e `RPA_ONR_CE_PERMITIR=true` no `.env` com o `rpa-onr` recriado sem pedido
  em voo. A API e o card "Em breve" da API seguem fechados.
- **Ficha do Imóvel (F4 da Ficha, 04/12/2026):** vendida pela loja da Ficha, pela API de documentos do parceiro isento
  (`pedirCotacaoParceiro`, `confirmarParceiro`; docs/plataforma/api/relatorios.md). Sem débito na conta parceira e
  sem crédito no estorno; o pedido protocolado fica `processando` até existir a leitura das respostas.
- **Menores anotados na revisão:** ordem de trava `pedirCotacao` (usuário, pedido) x `confirmar` (pedido,
  usuário); conta ONR não congelada no pedido; `SESSAO_EXPIRADA` e `RPA_NAO_CONFIGURADO` no pedido vão pela
  dúvida em vez de estorno na hora; na tela, uma falha de leitura encerra o acompanhamento, e uma cotação
  antiga pode pintar por cima da nova (o painel não diz de qual pedido é).
- **Falta (F3 em diante):** o 1º pedido real com OK do Felipe (abrir `HABILITADO` com `SOMENTE_ADMIN`, e
  `RPA_ONR_CE_PERMITIR=true` no nó só para ele); depois medir `ListagemPesquisasCE` e construir a leitura das
  respostas por cartório; a API e o card da vitrine (hoje "Em breve") vêm na abertura (F4).

### Acompanhamento depois do envio (07/12/2026)

Medido a R$ 0 com a sessão própria e nenhuma pesquisa paga nossa: `CE/DefaultCE.aspx` cai na "Listagem de pedidos Pesquisa
Qualificada" (`CE/ListagemPesquisasCE.aspx`), tabela `Grid` com Visualizar Resposta, Protocolo, Data, CPF/CNPJ, Nome, Status, Valor
Total e Documentos Fiscais; filtro pelo número em `txtNumero` + `btnFiltrar2`. Situações (ajuda da própria tela): Não enviado,
Processando, Sem ocorrências, Com respostas (parte dos cartórios respondeu) e Disponível (todos responderam). Pelo manual público
(`Downloads/SAEC_PesquisaQualificada.pdf`), os cartórios têm até 5 dias úteis e a resposta de cada um abre em "Visualizar Resposta".

Robô `ce-listagem.js` (`listarCE`, `POST /onr/ce/listagem`, imagem `rpa-20261207-onr-j-amd64`, provado ao vivo com protocolo
inexistente). Sistema: `onr:conferir-qualificadas` lê a situação 1 h depois do envio e a cada 3 h
(`PesquisaQualificada::ACOMPANHAR_A_CADA_HORAS`); `atualizarStatus` grava a situação, troca o rótulo da tela e avisa a equipe a cada
mudança; "Disponível" e "Sem ocorrências" encerram. Ler a resposta de cada cartório segue com a equipe até o primeiro pedido real
mostrar a tela de "Visualizar Resposta".

### API pública (08/12/2026)

Aberta junto com a tela (`consultas.registradores.qualificada.habilitado` e não `somente_admin`): `POST /v1/orcamento/pesquisa-qualificada`
(`cpf_cnpj`, `imovel_uf`, `imovel_municipio`, `cartorios`), `POST /v1/consultas/pesquisa-qualificada` (`pedido` + `versao`) e
`GET /v1/consultas/pesquisa-qualificada/{pedido}`. A cotação nasce `correlacao.canal = api`, com preço do canal API e o canal no
`qualif_escopo` (a cotação da tela não volta ao orçamento da API); o lote do pedido é `api`. Status: `cotando`, `cotada`, `vencida`,
`enviando`, `aguardando` (situação da listagem) e `respondida` (`disponivel` ou `sem_ocorrencias`). A resposta de cada cartório
continua com a equipe, como na tela.

### O maquinário que já existe para copiar (não reinventar)

| Peça | Onde | O que resolve |
|---|---|---|
| `FonteDuasEtapas` | `app/Services/Consultas/Contracts/FonteDuasEtapas.php` | contrato de fonte que protocola agora e colhe depois |
| `FonteEtapa2Processando` | `app/Services/Consultas/Contracts/` | o estado "protocolado, aguardando" |
| `CertidaoPedido` + `CertidaoPedidoService` | `app/Models/`, `app/Services/Consultas/` | máquina de estados do pedido represado |
| `certidoes:verificar-pedidos` | comando agendado | o sweep da etapa 2 |
| `PesquisaPreviaPedido` | `app/Models/` | máquina de estados **desta** camada, com `DIVERGENTE` |
| Referências vivas | `TjrjPedidoFonte`, `TjscPedidoCertidaoFonte`, `TjspDistribuicaoFonteBase` | três fontes de 2 etapas já em produção |

**Decisão de desenho a tomar na hora:** a qualificada reusa `CertidaoPedido` (a trilha genérica de
pedido represado) ou ganha estados novos em `PesquisaPreviaPedido` (que já entende saldo, cobrança e
divergência do ONR)? A segunda parece mais próxima — o dinheiro e a conciliação já moram lá —, mas
**medir antes**: se `CertidaoPedido` já entrega notificação e sweep prontos, duplicá-los é o erro.

### Invariantes da F5

1. **Cliente cobrado só depois do parse do resultado**, nunca no protocolo. É a regra que
   `PesquisaPreviaService` inteiro protege, e a origem já mostrou tirar dinheiro e não entregar.
2. **Pedido nunca nasce órfão.** Foi o defeito que custou dois protocolos perdidos no TJSP/TJSC:
   ato praticado na origem sem linha nossa é dinheiro que ninguém colhe. Gravar antes, sempre.
3. **Retry cego é proibido.** `620`/duplicidade é **billable** em várias origens; a trava
   anti-duplicata da F3 vale aqui inteira.
4. **"Nada consta" é resposta legítima**, e resposta rápida. Não tratar como falha.
5. **Escolher cartório é escolher preço.** A qualificada entra por cartório: a tela precisa do rol
   (existe: `CoberturaOnr::cartoriosDados()` e `GET /app/bens/cartorios/{uf}`).

---

## 5. Ordem sugerida

1. **F4 primeiro.** É menor, o pré-requisito (F3) já entrou, e ela multiplica o valor da descoberta
   que já funciona.
2. **F5 depois**, porque exige rebuild do container e uma decisão de arquitetura (§4) que fica mais
   fácil com a F4 tendo esclarecido como o escopo por UF viaja.

⚠️ **Não fazer:** desenho C da §3 (fan-out interno da fonte), nem "selecionar todos os estados" sem
cerimonial de valor, nem reimplementar pedido represado do zero.

---

## 6. Pendências fora do código (não são tarefa de dev)

| Item | Estado |
|---|---|
| **4 pedidos órfãos, R$ 30,48** | achados pela F3 em 29/08, todos no CPF `44227304873` nas datas dos smokes (19–20/08). Decisão do Felipe: baixar como custo de desenvolvimento ou abrir chamado pelo `Cancelado` que foi cobrado. 🔴 **Não reprotocolar nenhum.** |
| **Conta ONR PJ + certificado** | decidida para a virada do saldo. 🔴 No **mesmo deploy**: conta corporativa **não expõe créditos no `info-conta`**, então `SaldoOnr` fica cego e a trava de saldo passaria a recusar TODO pedido. Resolver a leitura junto |
| **Sessão forte** | protocolar exige login gov.br/certificado importado à mão (`rpa:sessao-importar`); `rpa:sessao-manter` empurra a janela de hora em hora sem gastar login. Conferir com `rpa:sessao` antes de vender |
| **Gate da tela** | `BUSCA_BENS_PUBLICA=true` + `config:cache` em app, 3 workers e scheduler. ⚠️ Editar `.env` por ferramenta quebra a permissão do `www-data` e o save atômico troca o inode do bind-mount — editar no host e conferir com `grep` DENTRO do container |
| **Zona dos imóveis: 0 de 722** | o mecanismo entrou em 29/08 (declaração do usuário + cruzamento com o INCRA), mas nenhum imóvel tem zona ainda. Não é bug: é falta de alimentação |
| **Commit** | 🔴 o working tree tem **371 arquivos modificados**, dos quais ~34 são do trabalho de 29–30/08 e **8 já estavam sujos antes**. Nada foi commitado por decisão do Felipe. Lista em `scratchpad/meus-arquivos.txt` da sessão anterior; se ela sumiu, `git status` + este doc reconstroem |

---

## 7. Comandos úteis

```bash
# Estado da sessão do portal (leitura pura, R$ 0)
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan rpa:sessao

# Reconciliação: nossas linhas → origem (agendada 9h e 16h)
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan rpa:reconciliar

# F3: origem → nós, atrás de pedido pago sem linha nossa. ENSAIO sem --aplicar
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan rpa:reconciliar --listagem

# ⚠️ ATENÇÃO — são DUAS coberturas diferentes, e o comando cobre só uma delas.
#
# (a) MATRÍCULA/CERTIDÃO, por MUNICÍPIO (o que o autocomplete do cartório usa). Tem comando,
#     é grátis (página pública de taxas), e demora ~7 min: 108 requisições com pausa.
#
#     🔴 ARMADILHA MEDIDA EM 2026-08-30: o comando varreu o portal inteiro e morreu na ÚLTIMA
#     linha com `Permission denied` ao gravar
#     `app/Services/Consultas/Cartorio/dados/cobertura-onr.php`. O arquivo estava `claude:claude`
#     porque uma sessão anterior o gravou com a tool Write. `chgrp www-data` + `chmod 664` NÃO
#     bastou — o diretório tem ACL, e `group::r-x` com `mask::rw-` deixava o grupo só com leitura.
#     O que resolveu foi `chown www-data:www-data` (o irmão que funcionava, `cartorios-onr.php`,
#     já estava assim). Conferir ANTES de gastar os 7 minutos:
#         stat -c '%U:%G %a' app/Services/Consultas/Cartorio/dados/cobertura-onr.php
#     Esperado: www-data:www-data 664. Ver [[project-env-permissoes-www-data]].
#
#     ⚠️ Medição PARCIAL (`--uf=`) não avança o `medido_em` do snapshot, de propósito: só a
#     varredura completa pode datar a cobertura.
#
#     ✅ Rodada completa em 2026-08-30 (`medido_em` avançou de 14/08). 27 UFs nos dois serviços:
#     matrícula 3.100 municípios, certidão 3.352, 252 só-certidão, 17 UFs divergentes entre os
#     dois. Achado da rodada: o portal vazou DOIS registros do ambiente de teste dele
#     (`ZX TESTE GO`, `ZX_BOLETO MUP`), que entrariam no autocomplete como comarca de verdade —
#     o comando passou a filtrá-los por `MARCAS_DE_TESTE` e a AVISAR o que descartou.
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan onr:medir-cobertura
#
# (b) PESQUISA PRÉVIA, por UF (cartórios + indisponíveis + EMOLUMENTO) — é esta que a F4 precisa,
#     e ela NÃO TEM COMANDO. Vive à mão em `config/rpa.php` → `onr.cobertura_por_uf`, medida em
#     2026-08-19 via `RpaClient::cobertura()` (que chama `GET /v1/pnb/pesquisa_previa/estados/
#     servicos/2` no container). Também é grátis.
#
#     🔴 Tarefa pequena que vale a pena fazer JUNTO com a F4: transformar isto em comando
#     (`onr:medir-cobertura-previa`), que regrave o config e IMPRIMA O DIFF. Enquanto for manual,
#     o preço da vitrine envelhece em silêncio — e o preço aqui varia 16x entre UFs, então
#     emolumento defasado é margem negativa, não detalhe. Regravar exige atualizar também
#     `cobertura_medida_em`, que é o que a tela exibe: cobertura sem data é promessa sem lastro.
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan tinker \
  --execute='print_r(app(App\Services\Rpa\RpaClient::class)->cobertura());'

# Canário: valida a FORMA do portal. Não loga, não protocola, R$ 0
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan rpa:canario

# Container do RPA não sobe no `up -d` normal (profile)
docker compose --profile rpa up -d rpa

# Testes
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pest tests/Feature/Rpa tests/Feature/Advocacia --compact'
docker exec oficialdata-app-test-1 sh -c './vendor/bin/pint <arquivos>'
```

⚠️ **Depois de mexer em rota, config ou fonte nova:** `route:cache` **e** `config:cache` (app, 3
workers, scheduler) **e** `queue:restart` — o worker é processo longo e carrega o container de
serviços na memória ao subir. Sem reciclar, o `FonteRegistry` dele é o de antes do deploy e o lote
**cobra sem entregar** (foi o lote #423).

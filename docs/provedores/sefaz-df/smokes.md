---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, sefaz-df, cnd-estadual, descoberta]
---

# DF — ledger de descoberta e homologação

## 02/11/2026,22h — GET/Chromium,sem emissão

Entrada:`https://ww1.receita.fazenda.df.gov.br/cidadao/certidoes/Certidao` respondeu200/TLS estrito.
Chromium153 real descartável no nóCJF levou4726ms,incluindo espera deliberada3,5s;
não é tempo de emissão. Contrato parcial no[README](README.md). Zero alvo/login/solver/
documento;requisições nãoGET bloqueadas. Gasto externo realR$0. Provas privadas:
`assets-privados/sefaz-estaduais-cinco-api-20261102/restantes-chromium/df.json` e`.png`.
Primeira rodada do coletor falhou por código próprio antes degravaro contrato; segunda
concluiu. Não contar isso como falha doórgão.

SPA: GET200,shell3480bytes seminputs; Chromium153 real carregou13controles,
`#documento`,rádiosAngular,`cf-turnstile-response` e validação separada em
`#validacao-numero`/`#validacao-documento`. Valores dos campos não foram lidos.
Doisforms GET na mesma rota não definem oHTTP da emissão. O coletor bloqueou8requisições
nãoGET,incluindoGetMenuPSV e verificaçõesCloudflare/analytics. A tela mostrou “Serviço
indisponível,tente mais tarde” nessa instrumentação: **não prova indisponibilidade da origem**.
O coletorHTTP resolveu caminhos incorretos dosbundles e recebeuHTML200,sem contratoJS;
oChrome é a evidência do formulário. Não inferir login obrigatório oucaptcha insolúvel.

Emissão/identidade/escopo/equivalência/fila/isolamento/dedup/recuperação/monitoramento
funcional não medidos. Nenhumgate ou fallbackpago novo.


## 03/11/2026,00:26–00:38 — bundle correto e menu público

GET TLS estrito do bundle exato `main-es2015.e935fda7f45dab51a98a.js`: HTTP200,
application/javascript,9.635.275bytes,SHA256
`4a5cdc75af51e767ee85c473ac3a798f907c4b54b8084e0b017aef3bd73dc1e0`.
Sem credenciais, alvo, solver ou POST emissor. Leitura pública identificou:

- BaseWPI, POST `psv/api/emissao/certidaoCloudflare/debito`; método legado separado
  `psv/api/emissao/certidao/debito` não é prova de que se possa omitir desafio.
- Payload montado nativamente: TipoCertidao, FinalidadeCertidao(2dígitos), Identificador,
  ArgumentoPesquisa, EmiteCertidao=N, AreaDeSolicitacao=P, TurnstileToken. O flagN não prova
  ausência de efeito emissor: handler segue para relatório.
- TiposC“Certidão de Débitos” eD“Dívida Ativa”, finalidade padrão21“Junto ao GDF”;
  não presumir equivalência C/D ou finalidade com o slug vendido sem original.
- Campos de resposta usados pelo cliente incluem RetornoPesquisa, TipoCertidaoGerada,
  NumeroCertidao, DataEmissao, HoraEmissao e DataValidadeCertificado; valores não medidos.
- Relatório Jasper `CertidaoDoUsuario_PF_PJ.pdf` para identificadores1/2 e outros modelos
  para3/4. Caminho de relatório é ato potencial, não foi solicitado.

Chromium153 real no nóCJF com perfil descartável, bootstrapGetMenuPSV POST200 permitido
por allowlist exata; demais nãoGET bloqueados, inclusive desafiosCloudflare e analytics.
Menu/formulário apareceram sem mensagem de indisponibilidade na captura; esse contraste
com sonda anterior é compatível com bloqueio do bootstrap, sem concluir causa universal.
Abrir painel expôs rádiosPF1/PJ2/Imóvel3/Veículo4. Sonda inicialmente procurava rótuloCNPJ
inexistente; corrigida paraPessoaJurídica, clique enviado, mas captura imediata aindaPF.
Não afirmar seleção efetiva ou inferir tipo apenas do click. Nenhum alvo/captcha/submit.
Browser próprio fechado ao final, sem tocar perfis humanos. R$0 externo, zero documentos.
Contrato emissor/PDF/identidade/equivalência continuam abertos. Provas privadas da rodada.


## 03/11/2026,02:51–03:10 — dois atos planejados, PDF e API privada

Preparações sem alvo: seleção PJ confirmada pelo rádio2. Turnstile falhou no
puppeteer.launch, inclusive com janela, mas o motor existente comChromeHonesto concluiu
verificação nativa sem solver. Navegação auxiliar permitiu somente bootstrap/desafio;
analytics bloqueado. Browser de cada sondagem foi fechado, sem tocar perfis humanos.

Ato01 de descoberta, CNPJ63.112.970/0001-07, um GerarPDF e um relatório, custo externoR$0:
controle321200823012026, emissão03/11/2026 03:00:53, validade01/02/2027, SHA256
`95cd629211cb82c204b9be15cb03e6def17750aaa92cd18d4914126549398436`, cerca de21,026s.
PDF conferido visual/texto/identidade: tributos distritais inclusive dívida ativa, finalidade
Junto ao GDF, CNPJ não cadastrado, cobrança futura ressalvada. JSON de prévia trouxe número
vazio/emissão0001-01-01; original é a autoridade. Duas observações de resposta do relatório
no coletor não são dois atos; guarda CDP registrou um request de relatório e um POST emissor.

Provider, parser, fonte, resolver/API e atendente isolado foram preparados/testados antes
 do segundo ato de integração. A primeira regressão encontrou ordem das colunas intercalada
no extrator nativo; corrigida contra esse PDF, sem nova emissão para diagnosticar.

Ato02, mesma própria, expressamente apresentado como nova intenção para cadeia API:
protocolo privado9700000000001, conta comum semadmin/banco exclusivo, orçamento200/aceite202,
fila database/worker → RPA3020 → um POST emissor e um relatório → original arquivado →
download200. Controle321200823022026, emissão03/11/2026 03:09:36, validade01/02/2027,
5283bytes,SHA256`4da9935d32572fda765139fc0fdfdc6f09de326a3125cedd2fc559b26a37b6ad`.
Identidade conferida.17,933s na cadeia privada; provider17,003s. Outra conta recebeu404
no protocolo/download; replay202 mesmo protocolo/conflito422 não acionaram origem/fila.
Tokens0/jobs0 após conclusão. DébitoR$0,30 é fictício no banco privado, sem financeiro real.
OrigemR$0, zero solver/proxy pagos. Não foi keep-alive, retry ou lote real de capacidade.

ServiçoDF3020/releaseb61ed1786bb4de45 implantado noCJF, GETestado200/sem token401,
URL produção vazia/gatefalse; mesmoPID/início dos Chromes PE1943430/SP2193895. Sem restart
3018/3019/container. A checagem inicial que incluía POSTs vazios em rotas de outras UFs foi
recusada pelo auto-review e não executada; substituída por GETstatus. Isolamento404 medido
somente em testes locais. Lote local12, dois alvos alternados, pico1, replay/conflito bloqueados.

Equivalência: página pública do slug confirma mesma entrada, parâmetros e campos de datas.
Acervo local tinha3eventos200/lotes845,938,1004, mas os PDFs são recibos normalizados,
`conseguiu_emitir_certidao_negativa=false`, sem controle/data/documento oficial. Não provam
negativa nem diferença de cobertura; confronto com original histórico continua pendente.
Demais alvos/desfechos/tipos/finalidades/volume/SLA não homologados. Gate fechado/conjunto.
Provas: `assets-privados/sefaz-estaduais-rodada0300-20261103/`.


## 03/11,03:53 — saúde operacional integrada, sem emissão

Timer existente `oficialdata-sefaz-monitor-passivo.timer` continua a cada5min; atualização
somente do seu snapshot, sem restart3018/3019/DF3020, Chrome ou perfil humano. Release
`/estado/sefaz-estaduais/monitor-releases/7945e68d98480887`, manifestoSHA256
`7945e68d98480887b3bdc02112b11de1d9197eb846a088b12525c918a0e8f316`.
Primeiras duas amostras03:53:12 e03:58:20BRT: GETDF eGETMA200, atendenteDF respondeu;
nenhuma tarefaOCR, login, navegação de navegador ou emissão. TLS estrito, com o mesmo
intermediário públicoMA usado pelo provider, sem `verify=false`.

Dimensões independentes no `estado.json` eJSONL privado:
- processo: DF3020 respondeu aoGETestado autenticado; MA é providerHTTP sem daemon próprio;
- origem: status/latência deGETpúblico fixo, sem cookies, body persistido ou redirects;
- funcional: referência datada/hash à última entrega **de homologação privada**, idade
  observada e disponibilidade atual explicitamenteNAO_MEDIDA, sem canário emissor.

`avisos_origens` sinaliza atendenteDF semresposta ouGETsem2xx; falha técnica não apaga prova
histórica e sucesso doGET não homologa formulário/emissão. Não há alarme externo independente
para silêncio do próprio timer: conferir batimento/exitstatus, e atraso>15min será percebido
pela próxima leitura. Não abrir gates por esses sinais. OrigemGETR$0, nenhum novo gastoOCR.
Provas, manifesto e batimentos: `assets-privados/sefaz-estaduais-sequencia0347-20261103/`.

- 09/12/2026, ~08h — Emissão pelo caminho completo (provider, CNPJ da casa) logo após a abertura (#308),
  release `16d4fcf8b59bb709`: negativa em 21 s, válida até 09/03/2027. R$ 0. A unit não tinha `ExecStop`
  e o atendente antigo (PPID 0) segurava a porta 3020: encerrado com SIGTERM e `ExecStop` acrescentado.

## 21/12/2026 · Releitura local da negativa de 16/12

Na investigação do lote 1592, o texto do original arquivado tinha “NAO CADASTRADO” em
outros campos e omitia a ressalva específica do CNPJ. Com o CNPJ da casa substituindo o
alvo no texto, o leitor aceitou a negativa até 16/03/2027, sem aviso cadastral, e recusou
outro alvo. O teste usa texto anonimizado. Sem nova emissão, alteração do lote ou custo externo.

## 21/12/2026 · Pedido sem marcador em 16/12

No lote 1592, `b1dbd591` durou 37,833 s no robô, das 19h58min42s às 19h59min19s de
São Paulo. O diretório do ato ficou vazio. A guarda exige `post-iniciado.json` antes de
liberar o POST. A release `16d4fcf8-b59bb7095212` persistia `CONFERIR_RESULTADO` sem
código, o journal só tinha início e fim e o provider devolveu `retry` com código 0.
Não há como distinguir falha no formulário, na verificação nativa ou na guarda.

Às 19h59min04s o kernel matou um processo Chrome no limite de 2 GiB do `rpa-cjf`.
Havia outras operações no mesmo contêiner e falta o vínculo entre o processo e a aba do DF.
O original da releitura acima pertence ao pedido seguinte, `ba78e67f`. Diagnóstico sem
Chrome, emissão, liberação de reserva ou gasto adicional.

## 21/12/2026 · Publicação do registro de falhas

No CJF, `oficialdata-sefaz-df` passou de `16d4fcf8-b59bb7095212` para
`90e7e043-d7759f755325` (PR #677). Manifesto de 410 arquivos conferido e 11 testes
locais aprovados. GET autenticado de `/estado` na porta 3020 devolveu HTTP 200 e a
nova revisão. PID renovado, início confirmado no journal sem erro ou reinício automático.
A unidade instalada preservou o `ExecStop` de 09/12, agora também no modelo versionado.
Onze pastas de atos antes e depois.
Sem abrir navegador, emitir ou alterar reservas.

## 21/12/2026 · Publicação do PR #680 no CJF

`oficialdata-sefaz-df` passou de `90e7e043-d7759f755325` para `66c4caff-07ef12f60c34`.
Conferidos os 413 arquivos do manifesto e aprovados 11 testes locais do DF no CJF.
A troca ocorreu com a porta livre. O journal confirmou a parada do atendente anterior
e a partida às 15h21min45s de São Paulo, sem erro. O systemd carregou o `ExecStop`
do modelo versionado, apontando para `parar.mjs` da nova revisão. GET autenticado de
`/estado` na porta 3020 com HTTP 200 e a nova revisão. PID renovado, zero reinícios
automáticos e 11 pastas de atos antes e depois. Sem Chrome ou emissão.

## 21/12/2026 · Reserva e recusa HTTP em testes locais

O journal do CJF em `66c4caff-07ef12f60c34` registrou `VERIFICACAO_NATIVA_NAO_CONCLUIDA`
com zero POSTs e `ORIGEM_DF_RECUSOU_PEDIDO` com um POST. A revisão não registrava o status
exato nem o corpo. Não há evidência para atribuir a segunda falha a um motivo específico.

Na rota HTTP local com CDP simulado, a verificação sem envio liberou a pasta vazia e o
UUID. O mesmo pedido recebeu uma recusa 403 após um POST. O marcador e a reserva em
`CONFERIR_RESULTADO` permaneceram e a terceira chamada foi bloqueada antes do navegador.
Testes adicionais cobrem POST tardio, encerramento incerto, pasta não vazia, JSON,
HTML, texto, base64, corpo ilegível e omissão de dados privados. O Laravel distinguiu
zero envios confirmados de resposta antiga, incompleta ou contraditória.

As regressões falharam antes da correção e passaram depois. Sem navegador real, emissão
do DF, gasto externo, alteração de reservas existentes ou publicação.

## 21/12/2026 · Publicação do PR #686 no CJF

Às 16h43min12s de São Paulo, `oficialdata-sefaz-df` passou de `66c4caff-07ef12f60c34`
para `58380bf6-e692b997f086`, gerada do merge `58380bf63`. Os 414 arquivos do manifesto
`e692b997f086ae21ff8d8939ebb6353b01e6ba1296faa94590b436561a42cf8a` conferiram antes
e depois da troca. Os 34 testes locais do DF e da reserva estadual passaram no CJF.

Porta 3020 sem requisições na troca. `ExecStop` aponta para o `parar.mjs` da nova pasta.
O PID do atendente mudou de 1635903 para 1640266. GET autenticado de `/estado` com
HTTP 200 e a revisão esperada. O journal confirmou a parada e uma partida sem erro.
Zero reinícios automáticos. As 13 pastas de atos permaneceram inalteradas. Sem Chrome,
emissão ou reinício do contêiner.

## 21/12/2026 · Prova única sem envio

Um pedido autorizado por Felipe via provider Laravel na revisão `58380bf6-e692b997f086`,
das 17h15min37s às 17h16min14s de São Paulo. Carga de um minuto em 4,07, porta 3020
livre e nenhum Chrome de prova. Apenas o navegador fixo do servidor estava ativo e ocioso.

O journal registrou a etapa `VERIFICACAO_NATIVA` e o código
`VERIFICACAO_NATIVA_NAO_CONCLUIDA`, com zero POSTs emissores e zero relatórios.
Sem recusa HTTP ou trecho de resposta. O robô retornou `DF_NADA_ENVIADO`. O Laravel
devolveu `retry` com `semRetentativa=false` e custo zero. Reserva liberada, 13 pastas
de atos inalteradas. Sem certidão, veredito fiscal ou segunda tentativa.

## 21/12/2026 · Turnstile no CJF sem emissão

Uma sondagem às 17h26 de São Paulo com `comChromeHonesto` e `prepararDf` da revisão
`58380bf6-e692b997f086`. Carga de um minuto em 6,96, navegador fixo ocioso e nenhum
Chrome de prova. A sonda bloqueou emissão e relatório antes da navegação. Entrada HTTP 200.
O iframe apareceu 3,75 s após o início da navegação e ficou visível com 300 × 65 px.
O robô conferiu o formulário preenchido aos 9,13 s. A sonda completou os 90 s de espera
na mesma página, incluindo os 20 s do robô. Nenhum token ou pedido de clique observado.
O widget registrou `600010`. Houve uma requisição do widget com falha de transporte,
sem causa determinada. As respostas HTTP observadas do widget foram 19 de status 200 e uma 302.

Sem clique em Gerar PDF, tentativa de emissão, POST emissor, relatório ou solver. Custo
R$ 0. Um único print salvo em `/estado` com modo `0600`, lido e apagado. Após a saída,
confirmadas a ausência do arquivo e do Chrome de prova e as mesmas 13 reservas e 13 pastas de atos.

### Comparação com 10/12

| Item | 10/12 | 21/12 |
|---|---|---|
| Revisão conferida pelo manifesto | `16d4fcf8-b59bb7095212` | `58380bf6-e692b997f086` |
| Chrome | 153.0.8010.36 pelo binário instalado | 153.0.8010.36 medido no navegador |
| Inicialização | Janela 1920 × 1040, pt-BR, display `:99`, sem headless | Mesmas flags efetivas e mesmo modo |
| Imagem do CJF | `rpa-20260929-cjf-j-amd64` | Mesma imagem e mesmo contêiner desde 09/11 em São Paulo |
| Egresso | Direto, sem proxy do DF | Direto, sem proxy do DF |

Os arquivos do navegador e do DF nas duas releases conferem com os commits. O novo
parâmetro opcional do navegador manteve o padrão usado pelo DF. O binário do Chrome
é anterior às duas datas. O IPv4 do controle direto de hoje coincide com o configurado
no host e com o [controle de novembro](../../plataforma/egresso-e-proxies.md). Falta uma
medição do IP público da sessão de 10/12.

O Laravel registrou quatro sucessos em 10/12 e nenhum posterior até a sondagem.
Em 16/12 às 19h59 o pedido seguinte ao que ficou sem marcador teve um POST e um
relatório HTTP 200, com hash do PDF conferido. O provider retornou `retry` na época
da [exigência da ressalva cadastral](#21122026--releitura-local-da-negativa-de-1612).

A [Cloudflare](https://developers.cloudflare.com/turnstile/troubleshooting/client-side-errors/error-codes/)
associa a família `600*` à detecção de automação. A sondagem não identifica bloqueio do IP
nem sustenta aumentar a espera. A alteração proposta mantém 20 s e acrescenta
[sinais internos da falha](certidao-debitos.md#diagnóstico-de-falhas). Os 24 testes do DF
passaram também na imagem do CJF, sem rede externa ou navegador.

## 21/12/2026 · Publicação do PR #689 no CJF

Às 18h11min49s de São Paulo, a unidade `oficialdata-sefaz-df` passou de
`58380bf6-e692b997f086` para `ce8fa0e7-69e11f3e4d7a`, gerada do merge `ce8fa0e7d`.
Os 414 arquivos do manifesto
`69e11f3e4d7ac4b9404cb6bae64d02958c8de15e78d55ecfa13177e3902d5ac6`
conferiram antes e depois da troca. Os 38 testes offline do DF e da reserva estadual
passaram na nova pasta do CJF.

Porta 3020 sem requisições em andamento na troca. `ExecStop` conferido na nova pasta.
O PID do atendente mudou de 1640266 para 1644576. GET `/estado` retornou HTTP 200
com a revisão esperada e HTTP 401 sem credencial. O journal confirmou a parada e
uma partida sem erros. Zero reinícios automáticos. Mantidos os 13 registros de pedidos
e as 13 pastas de atos. Sem abrir Chrome, reiniciar o contêiner ou emitir. Custo zero.

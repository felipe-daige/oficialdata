---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [sigef, incra, imovel-rural, recon, govbr, f5-tspd, caminho-proprio]
---

# INCRA/SIGEF — Parcelas por detentor (caminho próprio de `sigef_parcelas`)

## Estado operacional em 2026-10-07

- [x] Aviso próprio de duração parametrizado por fonte/provider: parcelas9–16s sem imagens; ficha~2s com pesquisa recente ou30–89s com pesquisa/captcha. Captcha/fila podem aumentar; amostras e condições no [contrato](sigef.md). HTTP180s/broker170s preservados.

- [x] Lote842: resposta nova das duas fontes no alvo positivo e PDFs arquivados,
  sem tarefa paga de captcha; card completo e admin mostram custo separado do preço.
  Oferta de expansão informa10 parcelas por página, sem mudar limites/cobrança.

Ambas são fontes próprias OficialData. Preço público padrão R$2,99 por fonte,
base comercial ao custo R$0; captcha é custo operacional variável (referência
USD0.006/tarefa concluída, até4 por tentativa). Custo total em reais não homologado;
ver [catálogo](sigef-catalogo.md) e ledger, não custo legado
InfoSimples. Admin → Fontes mostra provider, medição e preço separadamente.

`sigef_parcelas` está selecionada para o provider próprio `rpa_sigef_parcelas`,
com gate habilitado em app e workers. Não há fallback InfoSimples.
`sigef_detalhes_parcela` seleciona `rpa_sigef_detalhes`, com gate independente
habilitado após job/PDF/patrimônio reais. Exige `parcela_codigo` ou
`codigo_parcela`, ambos UUID. Próprio instalado: `RpaSigefDetalhesProvider`,
`SigefDetalhesResultadoV1`, parser `detalhes.mjs` e
`POST /sigef/parcelas/detalhes {codigo_parcela}`. Mesma sessão/fila/lock, sem
concorrência com parcelas; DTO, PDF e job real homologados na ficha nova.
Contrato e evidências em [INCRA/SIGEF](sigef.md).

- [x] 2026-10-07 — Detalhes ativados após e2e; config conferido no app, três workers
  e scheduler, filas recarregadas. Parcelas e envelope documento/pagina preservados.

- [x] Relação positiva própria: 94 parcelas totais, 10 páginas; páginas 1 e 2
  lidas com 10 parcelas distintas cada, fixtures reais sanitizadas.
- [x] Negativa própria pelo provider Laravel, com PDF compartilhado e DTO validado.
- [x] Atendente instalado, serializado, heartbeat e cancelamento por deadline.
- [x] Testes: 32 PHP (140 assertions), 14 Node e Pint.

Rota no nó dedicado `oficialdata-rpa-sigef-1`, imagem delta
`felipedaige/oficialdata:rpa-sigef-20261007-detalhes` sobre CJF-j. O atendente usa CDP do
Chrome existente no rpa-1, sem recriar container ou fechar Chrome. Reutiliza SSO
já autorizado; não houve necessidade de VNC ou nova autorização humana.

### Como testar

Após lote841, jobs Laravel que incluem fonte própria SIGEF compartilham
`WithoutOverlapping` na sessão, voltam à fila após30s e têm deadline fixo pela
janela do lote. Espera não conta como execução na origem nem como exceção.
Broker permanece serial e recusa chamadas diretas concorrentes com409;
nenhum novo processo Chrome/atendente foi criado. Testes em
`tests/Feature/Advocacia/SigefDetalhesPropriosTest.php`.

Após lote841, jobs Laravel que incluem fonte própria SIGEF compartilham
`WithoutOverlapping` na sessão, voltam à fila após30s e têm deadline fixo pela
janela do lote. Espera não conta como execução na origem nem como exceção.
Broker permanece serial e recusa chamadas diretas concorrentes com409;
nenhum novo processo Chrome/atendente foi criado. Testes em
`tests/Feature/Advocacia/SigefDetalhesPropriosTest.php`.

No catálogo, escolher **Parcelas por titular** (`sigef_parcelas`) e informar
**CPF ou CNPJ do detentor**. Página inicial padrão 1; expansão sob demanda até 5,
uma página por chamada própria. Não informar UUID de parcela nem login do alvo.
Negativa conhecida: CNPJ 26.427.482/0001-54. Positiva medida: CNPJ
14.972.350/0001-24 (94 parcelas em 2026-10-06; a origem pode mudar).
Conferir resultado, PDF e auditoria com provider `rpa_sigef_parcelas`.
Falha de captcha/F5/timeout é indisponibilidade sem cobrança, nunca negativa.
Para testar as duas fontes no mesmo alvo, usar o CNPJ positivo e UUID de parcela
dele. Testar o CNPJ negativo somente em `sigef_parcelas`; detalhes não faz busca
por titular nem vincula automaticamente o UUID informado ao CNPJ.
Para testar as duas fontes no mesmo alvo, usar o CNPJ positivo e UUID de parcela
dele. Testar o CNPJ negativo somente em `sigef_parcelas`; detalhes não faz busca
por titular nem vincula automaticamente o UUID informado ao CNPJ.

### Operação e custo

`bash docker/rpa/ferramentas/sigef-atendente.sh status` verifica heartbeat;
`... iniciar` instala/inicia apenas o atendente se ausente;
`... atualizar` espera ociosidade e recarrega só esse processo. Após reinício do nó
Chrome, conferir a sessão e iniciar atendente; não reiniciar o Chrome para isso.
Grade com imagem de referência usa TwoCaptcha GridTask; clique/seleção em canvas
(“Clique”, “Selecione”, “Select”, “Toque”, “Encontre”, “Find”) usa CoordinatesTask; arrastar, desenhar
e girar não são suportados. Uma rejeição F5 ao abrir o formulário admite uma
única reabertura gratuita antes do captcha, dentro do deadline original. Máximo quatro tarefas por chamada,
sem retry automático pago. **Estabilidade parcial:** o reteste do lote834 esgotou
as quatro tarefas; uma negativa pelo provider passou antes. Não anunciar sucesso
garantido nem considerar todos os formatos de hCaptcha homologados. Ledger operacional em `rpa/sigef/fila/smokes.jsonl`.
A validação oficial bem-sucedida é HTTP200 com corpo vazio; manter o submit F5
original. `Resultados: 94` é total global, não quantidade de linhas da página.

Sem custo de revenda. Captcha tem custo em USD (ver ledger), portanto não afirmar
custo operacional zero. Custo próprio completo em reais ainda não homologado;
o provider informa billable=false/price=0, sem repassar uma compra InfoSimples.

## Histórico anterior à entrega

Na Fase 0 a fonte era 100% revenda (`incra/sigef/parcelas`, R$0,25,
60–96s). As observações datadas abaixo registram esse percurso; pendências
antigas não substituem o estado operacional acima.

## O que se mediu

- `sigef.incra.gov.br/consultar/parcelas/` fica atrás de **F5 TSPD** (desafio JS `bobcmn`): `curl`
  nu leva "Request Rejected"; com cabeçalhos de navegador leva a página do desafio (6,8 kB), nunca
  o formulário. A home (`/`) abre. Mesmo padrão dos portais da Prodam em [`geosampa.md`](../prefeitura-sp/geosampa.md),
  onde o Chrome honesto passa o desafio mas **o cookie não transfere para cliente HTTP**.
- Login é **gov.br OIDC** (`client_id=sigef.incra.gov.br`, escopo `govbr_confiabilidades`).
- **Consulta terceiro:** sim. A revenda manda o `cpf`/`cnpj` do ALVO com o `login_cpf`/`login_senha`
  do SOLICITANTE (credencial de sistema, `consultas.govbr.*`), e o `620` de 1ª vez se resolve
  autorizando o app no gov.br da conta de login — não do alvo.
- **Dados abertos não servem:** o Acervo Fundiário (`certificacao.incra.gov.br/csv_shp/`) também
  passou a exigir gov.br, e o shapefile de parcelas, pelo layout conhecido, traz parcela, RT,
  matrícula e situação, **não o CPF/CNPJ do detentor** — não resolve busca por titular. (Layout não
  reconferido hoje; conferir se alguém quiser reabrir.)

## O que isso exige

1. Sessão gov.br válida (SSO existente recuperou o acesso em 2026-10-05 sem intervenção humana) (VNC, [`playbook-rpa-novo.md` §1.1](../../plataforma/rpa/playbook-rpa-novo.md)), encadeada
   para o SIGEF, com **keep-alive próprio da aplicação** — o gov.br sozinho morre em ~90 min (§1.1.3).
   Custo operacional recorrente: alguém reloga quando cair.
2. Chrome honesto para o TSPD, e a consulta **dentro da aba** (o cookie não sai do navegador).
3. Rota nova no RPA = imagem delta em nó próprio (como o `rpa-cjf` e o `rpa-crf`), nunca rebuild
   nem recreate do `rpa-1` — a imagem dele diverge da working tree e recriar derruba as sessões.
4. Resposta lenta da própria origem (a revenda leva ~60–96 s) — o timeout é da origem, não dela.

## Antes de construir, o teste barato (§1.1 do playbook)

Com uma sessão gov.br viva do encadeamento, abrir `/consultar/parcelas/` no Chrome honesto e ver:
(a) o formulário aceita CPF/CNPJ de terceiro sem certificado digital? (b) o TSPD passa? (c) quanto
dura a sessão do SIGEF com toque periódico? Se (a) falhar, parar aqui.

## Teste barato feito (2026-10-02)

Feito no Chrome honesto do login humano (`rpa-1`, rótulo `tjsp-eproc-processos`), R$ 0:

- ✅ **TSPD passa** no Chrome honesto: `consultar/parcelas/` abre o formulário.
- ✅ **Em 2026-10-02, a consulta abriu na sessão do Chrome existente** (o Felipe confirmou no VNC). A conclusão de que não exigia login **não se reproduziu em 2026-10-05**; não tratar como acesso anônimo comprovado. Logado pelo gov.br, o SIGEF só
  avisa que as funções "do perfil" pedem certificado — a consulta não é uma delas.
- ✅ A **pesquisa avançada aceita "CPF/CNPJ do(a) Detentor(a)"** de terceiro (campo de nome
  embaralhado pelo F5 — localizar pelo RÓTULO, nunca pelo `name`), além de nome, CNS, matrícula,
  código da parcela, SNCR, credenciado e vértice.
- 🔴 **O envio tem hCaptcha** (`modulo_recaptcha.js` → `js.hcaptcha.com/1/api.js?render=explicit`).
  Sem resolver, o "Pesquisar" não dispara (medido por automação: nenhuma navegação).

Próximo passo para construir: resolver o hCaptcha dentro da aba (o `TwoCaptcha` tem o modo de grade
`grade-hcaptcha`; o hCaptcha da Receita só passou com o Chrome honesto amd64 — memória de
`cnd_federal`) e ler a relação. Sem isso, a fonte continua na revenda.

## Alternativa que não é caminho próprio

O defeito que motivou o pedido (worker caindo no recibo do `612`, fonte paga 3×) é do **nosso**
lado — comprovante/job — e existe com qualquer provider. Consertá-lo independe desta frente.


## Revalidação de 2026-10-05 — bloqueio antes do captcha

- [x] Verificar artefatos: `SigefParcelasFonte` continua herdando
  `FonteGovBrInfoSimples`; não há rota SIGEF no RPA nem provider próprio.
- [x] Recon gratuito em **duas sessões novas** de Google Chrome amd64 honesto,
  em containers descartáveis da imagem `rpa-20260929-cjf-j-amd64`, rede
  `postgres-internal`, Xvfb 1920×1080. Nenhuma alteração de `rpa-1`.
- [x] O TSPD entrega inicialmente `200`; depois a navegação para
  `/consultar/parcelas/` recebe **302 para `/`**. A home escreve:
  “Para realizar consultas no SIGEF o usuário deve estar logado no Gov Br em conta
  nível prata ou ouro.” Sem formulário, sem labels, sem iframe hCaptcha.
- [x] Comparação com o Chrome preservado `tjsp-eproc-processos`: a aba SIGEF já
  estava na home; uma **nova aba temporária** em `/consultar/parcelas` também
  terminou na home. Fechada somente a aba criada pela sonda; Chrome e abas
  originais preservados, CDP desconectado sem `browser.close()`.
- [x] JS público `static/js/modulo_recaptcha.js` lido, HTTP 200, gratuitamente.
- [x] Formulário recuperado pelo botão oficial Entrar/SSO existente; hCaptcha resolvido na própria aba.
- [ ] GET da relação aceito pelo F5 depois da validação hCaptcha HTTP200.
- [ ] Relação positiva real, paginação e comprovante; fixture da consulta própria.
- [ ] Provider na mesma chave, nó delta próprio, testes e ativação sem fallback pago.

**Contrato adicional medido no JS:** sitekey
`9954f5b6-4250-4e52-aaee-5628161a5776`; o widget é renderizado em `captcha` e
seu id fica em `window.recaptchaWidgetId`. `onSubmitPesquisar` impede o submit,
lê `hcaptcha.getResponse(window.recaptchaWidgetId)` e faz POST a
`/recaptcha/validacao`, enviando `h-captcha-response` e header `X-CSRFToken`
extraído do cookie `csrftoken`. **Somente o callback de sucesso chama
`form.submit()`**. Não basta preencher um textarea ou submeter diretamente:
preservar o handler da origem e confirmar a validação antes de interpretar a relação.

**Avaliação dos solucionadores, sem gastar:** o caminho existente
`TwoCaptcha::classificarGrade` (`grade-hcaptcha` é o rótulo interno do projeto)
usa `GridTask`, `body`, `rows`, `columns`, `comment`, `imgInstructions` e recebe
`solution.click` 1-based. A [documentação oficial de GridTask](https://2captcha.com/api-docs/grid)
confirma esse contrato. As primitivas de DOM já existem em
`docker/rpa/src/jucer/desafio.js`, e o checkbox visível é usado em
`docker/rpa/src/cadastro-pf/desafio.js`. Reusar a classificação e clicar **na
própria aba**; não importar token de outra sessão.
A [lista atual de suporte do CapSolver](https://docs.capsolver.com/en/guide/api-support/)
não lista hCaptcha: o método legado `CapSolver::resolverHCaptcha` do projeto
não comprova suporte comercial atual. Não foi feita chamada paga para tentar
uma tarefa não documentada. Não há comparação de taxa de sucesso no SIGEF ainda.

**Revalidação posterior na mesma sessão (2026-10-05):** o botão oficial Entrar
reutilizou o SSO encadeado sem VNC nem novo login humano. O aviso e-CNPJ limita o
perfil, mas a consulta abriu. A conclusão anterior de bloqueio por sessão estava
incompleta: foi corrigida com o teste do handshake oficial.

Quatro execuções produziram token hCaptcha na própria aba, com custo conhecido acumulado **USD 0.084**,
registrado no [ledger](sigef-smokes.md). A segunda observou
POST `/recaptcha/validacao` HTTP200 seguido de GET rejeitado pelo F5. Esse GET
levava o campo do alvo vazio: a rolagem antes do clique de teclado estava errada.
O terceiro smoke verificou o CPF por valor exato e continuou rejeitado. O quinto
enviou a referência `imgInstructions` que faltava no desafio, produziu token e
validou HTTP200; o GET sem textareas de captcha e sem barra final também foi
rejeitado. Nenhuma dessas mudanças isoladamente resolveu o F5. Uma tarefa
CoordinatesTask retornou errorId12 sem informar custo; não inferir custo/reembolso.
Não foi lida relação própria; F5 continua falha, nunca negativa.

**Artefatos em homologação, sem ativação:** `config/sigef.php`,
`RpaSigefParcelasProvider`, `SigefParcelasResultadoV1` e classificador de imagem
`docker/rpa/src/sigef/classificador.mjs`. A mesma fonte e o resolver aceitam seleção explícita
`CONSULTAS_SIGEF_PARCELAS_PROVIDER=rpa_sigef_parcelas`, mas o padrão continua
`infosimples`. `RPA_SIGEF_HABILITADO=false` mantém o ramo próprio indisponível;
não há fallback. O ramo próprio não lê nem envia credenciais gov.br. O DTO exige alvo, página,
contagens coerentes, UUIDs únicos e caminho de comprovante antes de aceitar dados.
Testes cobrem falha sem cobrança e bloqueio de gasto sem ledger/deadline.
`Dockerfile.sigef` prepara delta sobre a imagem CJF-j; o servidor próprio
`src/sigef/servidor.mjs` autentica e troca arquivos no volume compartilhado com
um atendente, sem receber cookies nem perfil. Cancela pedidos vencidos/desconectados
e recusa atendente sem heartbeat. **Não implantado:** atendente e leitura real
ainda faltam; a fixture sanitizada é comprovante histórico da revenda, não do
robô. Testes PHP próprios e regressão de paginação: 27 passaram (118 asserções).
Dez testes Node22 passaram; Pint passou.

Sonda reproduzível: `ferramentas/sigef-smoke.mjs`, copiando também `cdp-cru.mjs`
para um diretório de homologação no nó existente. Usa só aba SIGEF já aberta,
verifica CPF sintético, nunca fecha navegador. `SIGEF_CAPTURE_ONLY=1` não gasta;
execução paga exige ledger preparado e `SIGEF_SMOKE_REGISTRADO=1`, teto quatro
tarefas. Só grade nove imagens homologada; imagem única é recusada antes de gasto.
A sonda de GET curto é experimento, não entrega da relação.

## Log de progresso

- 2026-10-07 — Aviso de tempo medido por provider no progresso; referência da revenda não acompanha migração. Config aplicado e workers recarregados, sem consulta paga.

- 2026-10-05 — Recon gratuito: TSPD passa, mas consulta redireciona para home exigindo gov.br prata/ouro em duas sessões novas e na sessão preservada; contrato do POST de validação hCaptcha medido; implementação/homologação aguardam formulário acessível. R$ 0,00.

- 2026-10-05 — SSO existente recuperou formulário sem humano; hCaptcha resolvido duas vezes (USD 0.042), validação HTTP200 medida, GET ainda rejeitado; provider/DTO e classificador em homologação, sem ativação.

- 2026-10-05 — Seleção própria, DTO, cliente por rota, servidor/delta e sonda implementados sem ativação. 6 testes PHP/10 Node22; hCaptcha validado HTTP200, GET F5 persiste mesmo sem captcha no GET e sem barra. Custo conhecido USD 0.084; relação/atendente/deploy pendentes.

- 2026-10-06 — Por pedido explícito, parcelas selecionada para teste no provider próprio; nó delta implantado isoladamente. Smoke gratuito retornou ATENDENTE_INDISPONIVEL sem cobrança; detalhes segue InfoSimples. Entrega/atendente/F5 continuam pendentes.

## Auditoria do lote 833 — correção da troca nos workers

Em 2026-10-06, lote833 (10:45:08–10:45:55 BRT) **ainda usou InfoSimples**:
ledger fonte_chamadas confirma `infosimples/incra/sigef/parcelas`, code612,
42.331 ms; resultado1776 Negativa com comprovante da revenda. Lote registra
R$0,00 cobrado ao cliente; ledger de provedor registra custo R$0,30, billable true.
Não foi teste do caminho próprio.

Causa verificada: app estava sem cache e provider próprio, mas os três workers
tinham **config cache local** com infosimples/gatefalse. `queue:restart` isolado
não remove cache. Correção: em CADA worker, `php artisan config:clear` seguido
de `php artisan queue:restart`. Bootstrap novo dos três verificou
provider rpa_sigef_parcelas, gate true, cached false. Não reconsultar o lote833
nem substituir sua proveniência; próxima execução deve usar o provider próprio,
que ainda devolve ATENDENTE_INDISPONIVEL, sem relação homologada.

- 2026-10-06 — Auditoria833 encontrou troca parcial por cache local nos workers;
  caches dos três limpos e processos sinalizados para recarga após jobs. Lote833
  permanece revenda (R$0,30 fornecedor/R$0 cliente); não é prova do robô próprio.

- 2026-10-06 — Lote834 confirmou três tentativas rpa_sigef_parcelas/retry,
  sem chamada InfoSimples, sem custo de fornecedor e R$0 cliente. Sem relação
  entregue (resultado1777 com mensagem de erro). Provider agora encerra
  ATENDENTE_INDISPONIVEL como fatal estornável, com mensagem explícita, sem
  três repetições. 7 testes PHP/35 asserções e Pint passaram. Ainda falta atendente.

## Log de correção — 2026-10-06

Atendente, leitura e comprovante entregues. Lote834/result1777 agora negativa
própria, sem error_message/_fontes_erro, PDF no disco privado confirmado.
Reaproveitada evidência própria das11:36 após captcha falhar no reteste; não
confundir com nova chamada bem-sucedida. Nenhuma cobrança ao cliente.

### Entrega na execução atual (2026-10-06)

O provider aguarda o atendente e retorna relação/PDF ou falha terminal dentro
da execução atual (limite180s). Não devolve protocolo para entrega posterior.
Falhas próprias são `fatal`, estornáveis e não penduráveis; sem reteste automático.
O catálogo continua usando sua fila interna/SSE habitual para mostrar progresso:
isso não significa agendar uma nova consulta para horas depois.
O e-mail apontado no lote834 corresponde à pendência70, criada11:07 e entregue
11:13 ainda na revenda, antes do reparo próprio. Avisos gerais de conclusão do
catálogo também existem para consultas entregues na hora; não indicam pendência.

Preço conferido em runtime: `CustoFonte::de("sigef_parcelas") = 0.0`; a regra
ao custo do Corporativo assinado usa o custo próprio zero hoje configurado,
não os R$0,30 históricos da revenda. Captcha continua sendo despesa operacional
nossa, ainda sem valor em reais homologado para repasse.

- 2026-10-06 — Correção após lote 835: filtro de canvas aceitava somente “clique/click” e recusava “Selecione…”. Detecção centralizada/testada, logs distinguem DOM não carregado e formato recusado; F5 pré-captcha tem uma reabertura gratuita limitada. 17 testes passaram no Node 22; retestes e custos no ledger do provedor.

- 2026-10-06 — Recon mediu deslocamento de 24,34 px do popup causado por `captureBeyondViewport=true`: recorte e cliques usavam posição anterior. Captura agora sem expansão, com verificação de estabilidade e limite de viewport; todo clique relê posição atual. Cobertura total: 19 testes Node 22.

- 2026-10-06 — Referência opcional invisível não é capturada; aba SIGEF volta ao primeiro plano a cada captura/clique porque outras automações compartilham Chrome. Widget que não abriu pode ser reaberto uma única vez antes da primeira classificação paga. 20 testes Node 22 passaram; validações e custos no ledger do provedor.

- 2026-10-06 — Última validação após as correções encerrou em ERROR_CAPTCHA_UNSOLVABLE do solucionador. Entrega completa ainda não revalidada; lote 835 inalterado e sem cobrança. Conhecido nesta rodada: USD 0.066; duas tarefas recusadas sem custo informado. Detalhes no ledger append-only.

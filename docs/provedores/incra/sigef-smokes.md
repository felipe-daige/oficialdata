---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [incra, sigef, smoke, captcha]
---

# Ledger — INCRA/SIGEF próprio

Append-only. Origem gratuita; registrar também cada tarefa paga de classificação.
Não incluir tokens, cookies, credenciais ou imagens do desafio no git.

## 2026-10-05 — preparação do primeiro smoke próprio

Alvo negativo de teste: CPF sintético `52998224725`, já presente na fixture histórica
capturada da origem (revenda). Google Chrome amd64 do rótulo preservado
`tjsp-eproc-processos`, sessão existente, sem novo login humano. Handshake SSO oficial
abriu o formulário apesar do aviso de perfil e-CNPJ. Grade nove imagens só abre
quando o checkbox é rolado até o viewport.

Classificação escolhida: 2Captcha API v2 `GridTask` (rótulo interno `grade-hcaptcha`),
teto inicial de três rodadas. `cost` da resposta será registrado na moeda USD da API;
não converter a reais sem cotação medida. Clique e token na própria aba.
A preparação não representa entrega nem gasto consumado; resultados abaixo.

### Complemento de preparação — desafios de imagem única

Antes de qualquer `createTask`, três sondas encerraram sem tarefa: desafio expirado,
recorte legado incorreto e formato diferente de grade. A inspeção visual confirmou
imagem única “Clique no reflexo virado incorretamente no espelho”. Para esse formato
usar `CoordinatesTask`, conforme [contrato oficial](https://2captcha.com/api-docs/coordinates),
nunca `GridTask`. Mesmo teto de três rodadas; registrar `solution.coordinates` e custo.
Nenhum captcha será classificado pelo assistente; o classificador de produção é o 2Captcha.

### Tarefa criada — rodada 1

- `taskId=84042456506`, `GridTask`, captura validada de 223.534 bytes, `errorId=0`.
- Ainda sem resultado/custo informado neste ponto; consultar a mesma tarefa, não recriar.

### Resultado das rodadas 1 e 2

| Rodada | Task ID | Tipo | Resposta | Custo USD | Efeito |
|---|---|---|---|---|---|
| 1 | 84042456506 | GridTask | `click=[7,8]`, ready | 0.006 | desafio avançou; token ainda ausente |
| 2 | 84042460341 | GridTask | `click=[1,2,6]`, ready | 0.006 | resposta recebida, aplicação em curso |

Custo conhecido acumulado: USD 0.012, sem conversão estimada a R$.

### Rodada 3 e desfecho do primeiro smoke

- `taskId=84042462095`, GridTask, ready, `click=[1,4,7]`, custo USD 0.006.
- **Token hCaptcha nasceu na própria aba após três rodadas**, sem login humano.
- Total das três tarefas: **USD 0.018**. Origem: R$ 0; nenhuma chamada InfoSimples.
- Depois do clique “Pesquisar”, a página final foi **Request Rejected do F5**,
  support ID `15507292473295555369`. Não houve relação lida; não é negativa.
- O próximo smoke precisa observar o XHR `/recaptcha/validacao` e a navegação do
  formulário separadamente, além de preencher o campo com eventos de teclado reais.

## 2026-10-05 — preparação do segundo smoke

Mesmo CPF sintético, preenchido com eventos de teclado CDP reais e localizado pelo
rótulo. Instrumentar Network sem imprimir cookies, tokens ou valores de query:
observar separadamente `/recaptcha/validacao` e GET do formulário. Teto de quatro
rodadas de classificação; registrar tarefas e custo efetivo. Primeiro smoke teve
token mas nenhum resultado, portanto não autoriza ativação comercial.

### Sonda antes da cobrança do segundo smoke

A primeira execução parou antes de `createTask` por avaliação DOM sem retorno.
Corrigida para propagar exceções CDP, a sonda `CAPTURE_ONLY` encontrou o campo,
preencheu com teclado real e capturou grade de 200.687 bytes. Nenhum gasto novo.
Retomada do segundo smoke mantém o teto de quatro tarefas registrado acima.

### Resultado do segundo smoke

| Rodada | Task ID | Tipo | Custo USD | Token após aplicar |
|---|---|---|---|---|
| 1 | 84042500247 | GridTask | 0.006 | não |
| 2 | 84042505314 | GridTask | 0.006 | não |
| 3 | 84042508675 | GridTask | 0.006 | não |
| 4 | 84042511222 | GridTask | 0.006 | sim |

Total desta rodada USD 0.024; acumulado USD 0.042. Validação hCaptcha POST
`/recaptcha/validacao` HTTP200; GET posterior Request Rejected, HTTP200,
support ID `15507292473173653526`. A inspeção só de tamanhos revelou alvo
VAZIO: a rolagem do checkbox tirou o campo da tela antes do clique de teclado.
Portanto não foi uma consulta ao CPF pretendido e **não comprova ausência**.
Retirar apenas parâmetros de captcha do GET já validado continuou no F5
(support ID `15507292473145305048`); não resolve a causa.

## Preparação do terceiro smoke — alvo verificado antes de gastar

Corrigir ordem de rolagem: campo visível, clique, teclado, **comparar valor exato**,
só então rolar checkbox. Sonda gratuita obrigatória antes de classificação.
Teto de quatro tarefas; mesmo CPF sintético. Nenhuma consulta InfoSimples.

### Resultado do terceiro smoke

Alvo conferido `true` antes do captcha, preenchido com teclado real.

| Rodada | Task ID | Tipo | Custo USD | Token |
|---|---|---|---|---|
| 1 | 84042653234 | GridTask | 0.006 | não |
| 2 | 84042655036 | GridTask | 0.006 | não |
| 3 | 84042659784 | GridTask | 0.006 | sim |

Custo USD 0.018, acumulado USD 0.060. POST validação HTTP200, GET ainda rejeitado
pelo F5, support ID `12116869801304080428`. Nenhuma relação própria.

## Preparação do quarto smoke — tamanho do GET

Hipótese a testar, não conclusão: dois textareas de captcha somam quase 6 KB ao
GET do formulário. Depois da validação da origem, desabilitar somente esses dois
campos para o GET, mantendo callback, submit original e nomes embaralhados do F5.
Não altera o POST de validação. Teto de quatro tarefas, mesmo CPF sintético
conferido antes de gastar. Não usar negativa nem ativar provider sem relação lida.

### Sonda gratuita anterior ao quarto smoke

Duas tentativas com navegação direta `/consultar/parcelas/` pararam antes de
classificação. Home → botão Entrar oficial (espera 18 s) → link oficial Parcelas
(sem barra final: `/consultar/parcelas`) recuperou o formulário. O próximo smoke
reusa esse formulário já aberto, sem nova navegação direta. Não é prova ainda da
causa F5; o efeito da barra e do Referer precisa ser distinguido.

### Quarto smoke — primeira tentativa de imagem única

- `84042686495`, CoordinatesTask, ready, USD 0.006; clique aplicado, token ausente.
- `84042687747`, CoordinatesTask, `errorId=12` (não resolvido), custo não informado.
- Total conhecido acumulado USD 0.066; custo da tarefa recusada **não inferido**.
- Não chegou ao GET; a hipótese do tamanho ainda não foi testada.
- Retomada limitada às **duas tarefas restantes** do teto de quatro, agora somente
  grade nove imagens. Novo reset do widget na mesma aba e seleção do valor antes
  do teclado; conferir CPF antes de gastar. Formato de imagem única fica sem homologação.

Retomada gratuita: campo conferido, nenhum desafio reconhecido após reset;
nenhuma tarefa criada. Aguardar 2,5 s de re-render do widget antes de novo clique.
O teto restante continua duas tarefas, não quatro novas.

### Quarto smoke — teto encerrado

- `84042701539` e `84042703582`, GridTask, ready, USD 0.006 cada; sem token.
- Total conhecido acumulado **USD 0.078**; `84042687747` continua sem custo informado.
- Não chegou ao GET; não se conclui nada sobre retirada dos textareas.

## Preparação do quinto smoke — referência do desafio

Inspeção estrutural (sem classificar imagens pelo assistente): instrução
“Identifique as ferramentas para colher o material”, nove tiles e **imagem de
referência presente**. A sonda anterior mandava só grade e texto: faltava
`imgInstructions`, previsto no contrato GridTask. Capturar e enviar também essa
referência; reusar desafio já aberto, sem reset. Teto três tarefas GridTask,
CPF já conferido. A hipótese do GET permanece em teste apenas se nascer token.

### Quinto smoke — resultado

- Referência capturada: 13.329 bytes; grade: 221.444 bytes.
- `84042709774`, GridTask com `imgInstructions`, ready, `click=[2,9]`, USD 0.006.
- Token nasceu após essa rodada, reutilizando desafio com duas grades já respondidas.
  Não comprova taxa de sucesso de primeira rodada de um desafio novo.
- POST `/recaptcha/validacao` HTTP200; GET `/consultar/parcelas` **sem campos de
  captcha** também Request Rejected: support ID `15507292473303696553`.
- **Acumulado conhecido USD 0.084**. Tarefa `84042687747` recusada não informou custo;
  não assumir custo nem reembolso. Origem gratuita; zero chamadas InfoSimples nesta sessão.
- Hipóteses “só tamanho do GET” e “só barra final” não resolvem o bloqueio medido.
  Relação própria, positiva e negativa, ainda não homologadas. Não ativar fonte própria.

## 2026-10-06 — implantação e smoke gratuito do encaminhamento

Autorização explícita do usuário para trocar parcelas ao nosso provider. Delta
CJF-j construído como `rpa-sigef-20261006-a`; `compose up --no-deps rpa-sigef`,
nenhum recreate de rpa-1. Provider efetivo rpa_sigef_parcelas, gate true; detalhes
segue infosimples. Chamada própria com CPF sintético 52998224725/página1 retornou
ATENDENTE_INDISPONIVEL, retry, billable false, price0, origemRespondeu false.
Sem consulta à origem, sem tarefa captcha, sem InfoSimples; gasto desta etapa zero.
Este smoke valida encaminhamento e falha honesta, não a entrega de parcelas.

## 2026-10-06 — auditoria833 não é smoke do robô próprio

Consulta do usuário passou na InfoSimples por config cache local antigo dos
workers: code612, 42.331ms, comprovante da revenda. Custo de provedor R$0,30
registrado no ProvedorCusto, billable true; lote creditos_cobrados0. Sem nova
chamada nesta auditoria. Caches dos três workers limpos e fila sinalizada para
recarga; configuração fresca dos três confirmou rpa_sigef_parcelas/gate true.
Não somar custo dessa revenda ao ledger USD de captcha da homologação.

## 2026-10-06 — preparação da correção e2e após lote834

Sonda gratuita no botão oficial, sem captcha: POST /recaptcha/validacao retornou
HTTP400, corpo vazio, sem F5. O próximo smoke usa o CNPJ já consultado nos lotes
833/834 (26427482000154), no Chrome preservado, teto quatro tarefas GridTask,
com imagem de referência quando existir. Não alterar form.submit nem omitir
campos: medir corpo real da validação antes de classificar HTTP200 como sucesso.
Capturar resultado para fixture sanitizada apenas se a relação vier da origem.

### Resultado da primeira correção gratuita

Checkbox gerou token sem createTask. POST validação HTTP200, corpo **vazio**,
sem F5; submit original preservado trouxe Resultados0, ausência explícita,
Total0 e input do alvo 26427482000154. Primeira relação própria negativa lida.
O campo após preparação F5 tem name vazio e data-biai: aguardar o adaptador
antes de digitar e não sobrescrever form.submit. Hipótese de corrida do adaptador
agora será retestada pelo driver, sem afirmar que explica toda rejeição antiga.

### Preparação dos testes do atendente

Mesma negativa do lote834 e positivo histórico da mesma conta, CNPJ14972350000124
(resultado1346, 94 parcelas/10 páginas pela revenda). Até quatro tarefas GridTask
por execução; custos no journal protegido do atendente e resumo neste ledger.
Testar primeira página positiva e, depois de ler os links reais, uma página
adicional. Nunca consultar InfoSimples como fallback nem reutilizar relação antiga.

### Positiva própria e página2 medidas

Tasks 84047938927 e 84047942874, GridTask com referência, ready, USD0.006 cada.
Total da etapa USD0.012; acumulado conhecido de captcha USD0.096 (permanece uma
tarefa antiga sem custo informado). Resultado próprio: 94 totais, 10 páginas,
10 linhas na primeira. Link oficial page=2 trouxe outras 10 linhas, total94,
sem novo captcha. Fixtures sanitizadas positiva-pagina1/2 e negativa-propria.
A hipótese de esperar data-biai antes do foco foi descartada: o F5 muda campos
no foco/submit; o driver espera retorno SSO em documento novo, usa rótulo e
preserva form.submit. Corpo vazio HTTP200 da validação foi confirmado.

### Preparação do smoke pela API própria e pelo job

Subir atendente no nó do Chrome sem restart; negativa conhecida26427482000154,
primeiro via RpaSigefParcelasProvider e depois reconsulta só da fonte falhada
no lote834, preservando auditoria de chamadas. Teto4 tarefas por execução,
sem InfoSimples. Confirmar PDF compartilhado, DTO e persistência do resultado.

### Primeira chamada via atendente

Falhou sem gasto em DESAFIO_NAO_SUPORTADO (imagem única); sem PDF nem cobrança.
Estender somente formato de clique em canvas, contrato CoordinatesTask já
conhecido: enviar referência quando houver, validar coordenadas dentro do
recorte. Drag/slide continuam recusados. Nova tentativa mesma negativa, teto4
GridTask/CoordinatesTask, sem repetir automaticamente uma falha com captcha.

### Provider próprio confirmado — 2026-10-06 11:36 BRT

Pedido `25e9ba05-0835-4b38-affb-b203169d60c4`: sucesso, negativa oficial,
PDF legível pelo Laravel em storage/app/rpa/sigef, billable=false, price=0.
Tasks 84048013559, 84048015818 e 84048017917: USD0.006 cada; etapa USD0.018,
acumulado conhecido USD0.114. A verificação via disco local retornou falso
porque sua raiz é app/private; o arquivador lê corretamente app/rpa.
Próximo smoke já preparado acima: job de reparo do lote834, somente sigef_parcelas,
cliente572, preço explícito zero, teto4 tarefas e nenhum fallback InfoSimples.

### Reteste do job e reaproveitamento da evidência própria

Pedido acecbde3-44c0-48a4-a753-923788b6b24e atingiu limite4 sem resolver o
captcha. Tasks 84048102147, 84048105649 (GridTask), 84048108749 e 84048112354
(CoordinatesTask), USD0.006 cada; etapa USD0.024, acumulado conhecido USD0.138.
Sem InfoSimples e sem cobrança ao cliente.
O lote834 já continha negativa InfoSimples anterior (11:13 BRT), preservada em
backup privado antes do reparo. Para evitar novo gasto, a resposta exata observada
no provider às11:36 e seu PDF foram reaproveitados pelo cache dedup do job, com
mesmo CNPJ/página/provider e custo0. Isso não é nova chamada bem-sucedida: é
reprocessamento de evidência própria já obtida, não prova de estabilidade do captcha.

Reparo confirmado às11:49: result1777 sem erro, negativa própria e comprovante
privado existente. Pendência70 era anterior: criada11:07 e entregue11:13 pela
revenda; não foi criada pelo reparo próprio. Provider atual não pendura falhas.

### Correção do lote 835 — preparação de validação (2026-10-06)

Recon gratuito reproduziu canvas com instrução “Selecione o veículo que poderia ser rebocado por este”; filtro anterior exigia “clique/click”. Validar pelo provider Laravel após corrigir reconhecimento, mesmo alvo/página do lote 835, sem alterar o histórico. Teto de quatro tarefas na execução, sem fallback InfoSimples e sem cobrança ao cliente. Registrar resultado e custo medido abaixo.

Primeira validação `4308877b-3996-48cd-a1dd-bedd6b61239c`: reconheceu GridTask e o canvas “Selecione…”. Tasks 84051032878 e 84051036329: USD 0.006 cada; 84051038345 recusada com ERROR_CAPTCHA_UNSOLVABLE, custo não informado. Sem resultado nem cobrança ao cliente. Preparada segunda validação independente pelo provider, mesmo alvo/página, teto quatro tarefas; não é retry automático nem uso de evidência antiga.

Segunda validação `deed1734-8451-4f11-9aea-7ac72c599160`: FORMULARIO_NAO_PRONTO, DOM confirmou rejeição F5 no GET inicial; nenhuma tarefa paga. Adicionada uma única reabertura gratuita antes do captcha, coberta por testes. Preparada terceira validação, mesmo alvo/página e teto quatro tarefas; nenhum retry pago automático.

Terceira validação `64faa67f-d186-4091-a847-9221af7c45a7`: CAPTCHA_NAO_RESOLVIDO após quatro tarefas (84051076959, 84051080308, 84051084473, 84051087427), USD 0.006 cada, subtotal USD 0.024. Recon gratuito posterior comprovou que captureBeyondViewport=true deslocava popup de y=15.859375 para -8.484375 durante captura e corrompia recorte/coordenadas. Corrigida captura sem expansão, verificação de estabilidade e posição atual a cada clique; reconhece também “Encontre…”. Preparada validação após essa correção, mesmo alvo/página, teto quatro tarefas, sem fallback ou cobrança ao cliente.

Validação `3b39e74e-3220-4aa9-80a6-a0a493e810cf`: avançou de seleção para novo desafio, mas referência invisível causou erro de screenshot com largura zero. Tasks 84051180163 e 84051170592: USD 0.006 cada, subtotal USD 0.012. Corrigida referência opcional invisível e incluída regressão (20 testes passaram). Preparada nova execução após essa correção, mesmo alvo/página, máximo quatro tarefas, sem cobrança ao cliente/fallback.

Validação `2fba652f-1a34-4626-94b9-82e66d3fe995`: DESAFIO_NAO_CARREGOU antes de gastar; DOM confirmou iframe challenge oculto e checkbox sem desafio. Acrescentada uma reabertura gratuita do widget somente antes da primeira tarefa paga. Preparada validação dessa versão, mesmo alvo/página, máximo quatro tarefas, sem cobrança ao cliente/fallback.

Validação `3b61a4a1-6e04-4c2f-abe2-9d6bc960e473`: três tarefas prontas (84051206758, 84051213667, 84051219647), USD 0.006 cada; na quarta etapa a captura excedeu 15s antes de criar tarefa. Recon gratuito encontrou visibilityState=hidden embora hasFocus=true; screenshot em 4952ms, após bringToFront em 222ms. Driver passa a trazer aba à frente antes de cada captura/clique. Preparada validação após correção, mesmo alvo/página e teto quatro tarefas, sem cobrança/fallback.

Validação final `25c90266-c6e5-45a8-811b-44020afe0abb`: reconheceu “Encontre…” e capturou sem erro; task 84051239204 devolveu ERROR_CAPTCHA_UNSOLVABLE, custo não informado. Nenhuma entrega nem cobrança ao cliente. Total conhecido desta rodada de correção: USD 0.066 (11 tarefas prontas de USD 0.006); duas tarefas recusadas sem custo informado (84051038345 e 84051239204), sem inferir cobrança/reembolso. Lote 835/result1778 preservado; nenhum resultado antigo reaproveitado. Não considerar estabilidade ponta a ponta homologada.

## 2026-10-07 — preparação da homologação própria de detalhes

UUID `dca4a53a-236c-439e-aaa6-d2bb66a5e179`, obtido do link oficial da fixture positiva de parcelas.
Recon gratuito encontrou formulário sem relação recente; consulta por Código da
Parcela, via label/htmlFor, preservando validação e submit originais. Mesma aba,
sessão SSO e lock serial do atendente. Teto **quatro tarefas** GridTask/CoordinatesTask
nesta execução, deadline 170 s, journal protegido antes de createTask. Origem
gratuita; zero InfoSimples, matrícula ou outras fontes. Capturar ficha real e PDF
somente se o link do UUID exato vier da nova pesquisa. Nenhuma evidência antiga
será usada como consulta nova. Custo medido será acrescentado abaixo.

### Resultado da homologação inicial de detalhes

Tasks 84054700131 (GridTask), 84054703562 e 84054705763 (CoordinatesTask),
ready, USD 0.006 cada: **USD 0.018** nesta execução. Token nasceu; pesquisa
retornou **Resultados: 1 / Total: 1** para o UUID exato. O monitor retornou
VALIDACAO_RECUSADA em uma corrida de leitura do corpo CDP; inspeção gratuita
imediata confirmou a relação nova. Abrir seu link na mesma aba trouxe a ficha
`/geo/parcela/detalhe/dca4a53a-236c-439e-aaa6-d2bb66a5e179/` sem captcha adicional.
Ficha e PDF reais em `assets-privados/referencias/sigef/detalhes-20261007/`.
Matrícula4528, CNS06.354-5, Itiquira/MT, registroNão confirmado,
SNCR0000357789400, documento detentor mascarado pela origem. Nenhuma revenda
ou compra de matrícula. A corrida do monitor será corrigida/testada antes do e2e.

## 2026-10-07 — preparação e2e pelo provider próprio de detalhes

Mesmo UUID homologado, **nova pesquisa** pelo atendente instalado e broker
`POST /sigef/parcelas/detalhes`, seleção/gate apenas no processo de homologação.
Teto quatro tarefas, deadline170s. Validar corpo oficial, DTO, normalização,
PDF compartilhado e legibilidade antes da ativação global. Imagem delta
`rpa-sigef-20261007-detalhes`; Chrome preservado. Sem fallback InfoSimples,
sem cache de evidência anterior, compra de matrícula ou outras fontes.

### Primeira e2e do provider próprio

Pedido `d090ed8d-d6a8-4cd5-b26d-db24f4cd4b86`: tasks84054797689 e84054800683
ready USD0.006 cada (**USD0.012**); task84054803645 recusada
ERROR_CAPTCHA_UNSOLVABLE sem custo informado. Providerfatal/billablefalse/price0,
sem resultado/PDF e sem cobrança. Nenhum fallback ou repetição automática.
Preparada **segunda execução independente**, mesmo UUID, teto quatro tarefas,
nova pesquisa/validação oficial, sem evidência antiga. Manter ativação global
desligada até sucesso do provider e PDF.

### Segunda e2e do provider próprio

Pedido6214b7b0-4d47-42a4-ab77-a1ba4a013c40 esgotou quatro tarefas sem token:
84054809430,84054813158,84054816158,84054817957, CoordinatesTask,
ready USD0.006 cada (**USD0.024**). Providerfatal/CAPTCHA_NAO_RESOLVIDO,
sem resultado nem cobrança. Conhecido em detalhes nesta sessão: **USD0.054**,
mais uma tarefa recusada sem custo informado; sem estimar cobrança/reembolso.
O parser foi homologado na ficha nova inicial; estabilidade do solver permanece
a pendência, não evidência de falha de contrato ou negativa da parcela.

### Preparação da terceira execução — job real isolado

Última tentativa desta rodada: mesmo UUID, nova pesquisa, máximo **quatro tarefas**
e deadline170s. Job real no banco `oficialdata_test`, com transação de teste e
somente `sigef_detalhes_parcela` a R$0; nenhuma resposta HTTP simulada. Validar
DTO, PDF novo arquivado e patrimônio. Não alterar dados de clientes de produção,
não comprar matrícula nem executar outra fonte. Gate global permanece desligado.
Se o captcha falhar, encerrar esta rodada e registrar a ativação como pendente.

### Terceira execução — consulta nova entregue, runner sem volume

Pedido `2316742e-9e45-4a67-b459-c3da8a701412`: tasks84054857406 e84054859149,
CoordinatesTask, ready USD0.006 cada (**USD0.012**). Captcha resolvido,
validação oficial HTTP200/corpo vazio; brokerSUCESSO, DTO e normalização passaram.
PDF novo405387bytes existe no volume compartilhado e é legível pelo app.
O runner `app-test` não monta esse volume: job não conseguiu adotar o PDF e o
teste também esperava `status_consulta` em vez do `status` legado. Não declarar
e2e completo. Subtotal conhecido da sessão **USD0.066**, uma recusa sem custo.

### Preparação — job real com volume correto

Runner temporário derivado de app-test, banco `oficialdata_test`, mesma transação,
volume RPA em leitura apenas no subdiretório `app/rpa`, storage privado isolado.
Nova consulta ao mesmo UUID pelo broker/atendente reais, sem resposta simulada,
teto quatro tarefas/deadline170s; PDF arquivado exportado antes de remover runner.
Nenhum cliente de produção alterado; outras fontes e InfoSimples proibidos.
Gate global desligado até conferir este job e PDF.

Pedido `59887955-1055-4e9a-aa2e-429ca35ac186`: GridTask84054877532 ready
USD0.006, validação oficial200/vazio, SUCESSO, job adotou PDF405634bytes em
`comprovantes/{user}/...`, exportado para evidência privada. Subtotal **USD0.072**.
Seis assertions passaram (identidade, registro e PDF). O teste omitiu fechamento
do lote, etapa que persiste patrimônio; corrigida a sequência do smoke.

Preparada execução final do teste corrigido: runner temporário/volume só leitura,
banco de testes, nova pesquisa, teto quatro tarefas/deadline170s, somente detalhes
a R$0. Incluir fechamento do lote e verificar bem persistido. Sem evidência antiga
ou novas fontes; manter gate global desligado até todos os asserts e PDF passarem.

### Homologação final e ativação — 2026-10-07

Pedido novo `ac3a8b35-bc0b-409c-a6ed-51ab81802ee2`: CoordinatesTask84054886548
e84054888146 ready USD0.006 cada (**USD0.012**). Token resolvido, validação oficial
HTTP200/vazio, UUID exato e ficha completa; **job real passou9 assertions**,
PDF novo405634bytes arquivado, fechamento do lote persistiu patrimônio como
DETENTOR/REGISTRO_OFICIAL e registro_confirmado=false. Evidências em
`assets-privados/referencias/sigef/detalhes-20261007/job-real.json`/`job-real.pdf`.
PDF quatro páginas/A4, texto extraído e revisão visual de cartório, CNS, matrícula,
UF e documentos mascarados. Banco/arquivamento privados de teste, transação
revertida e runner temporário removido; sem dados de cliente em produção.

Total conhecido de detalhes nesta sessão: **USD0.084** (14 tarefas ready);
task84054803645 recusada sem custo informado, sem inferir reembolso/cobrança.
Zero InfoSimples, matrícula ou outras fontes; testes a R$0. Duas tentativas
iniciais falharam no captcha, portanto resolução permanece intermitente.

Após aprovação do smoke, seleção global `rpa_sigef_detalhes`/gate true conferida
no app, três workers e scheduler (pronta=true/custo de revenda0); config limpo,
queue:restart e processos novos dos três workers conferidos. Parcelas permanece
`rpa_sigef_parcelas`/gate true. Chrome/rpa-1 preservados. Validação final sem gasto:
51 PHP/260 assertions, 28 Node e Pint; smoke real separado9 assertions.

### Execução do usuário — lote841 (2026-10-07, 06:29–06:33 UTC)

Auditoria posterior ao teste iniciado pelo usuário na tela, sem nova chamada paga
do agente. Dois CNPJs com parcelas e detalhes; mesmo UUID positivo informado para
os dois alvos. Cobrança do lote R$0, nenhum custo de InfoSimples registrado.

- Parcelas do alvo positivo: pedido `a8521843-3f13-427e-adf3-0ba3cc17ec3f`,
  CoordinatesTask84055249849/84055256034/84055258103/84055259786, ready USD0.006
  cada, total **USD0.024**. Sem token após quatro tarefas:
  `CAPTCHA_NAO_RESOLVIDO`, sem validação oficial ou PDF.
- Detalhes: pedido `f3353fa1-3a5c-49b9-b8af-42403bfc64fe`, CoordinatesTask84055266146
  ready USD0.006; task84055267365 `ERROR_CAPTCHA_UNSOLVABLE`, custo não informado.
  `CLASSIFICADOR_RECUSOU`, sem validação oficial ou PDF.
- Segundo alvo: duas chamadas em5/4ms na mesma janela, sem pedidos no atendente.
  Broker ocupado pela consulta anterior; não medir ausência pelo erro de concorrência.

Subtotal conhecido do lote **USD0.030**, mais uma recusa de custo desconhecido.
Não inferir reembolso, preço público ou custo operacional total em reais.
Correção de espera na fila validada sem repetir o lote ou comprar outros serviços;
histórico do lote preservado, Chrome/SSO e gates das duas fontes mantidos.


## 2026-10-07 — auditoria somente leitura do lote 842 (execução nova do usuário)

Lote842 criado06:50:04UTC e concluído06:50:46UTC, dois alvos, sem erros,
cobrançaR$0 conforme regra da conta. Nenhuma chamada paga adicional nesta auditoria.

- Positivo: resultado1786, CNPJ14.972.350/0001-24. Parcelas pedido
  `8bb4ceac-31b1-40e6-8ad8-5a91ae11e329`:06:50:06→06:50:21UTC,
  token imediato e validação oficial200/vazio, SUCESSO;94 parcelas/10 páginas,
  página1 com10 itens. PDF arquivado415201bytes.
- Detalhes: pedido `16edc82f-54d5-4374-beb4-76fbdfaeb2f8`:
  06:50:21→06:50:23UTC, evento `ficha-aberta-pesquisa-recente`; UUID exato
  `dca4a53a-236c-439e-aaa6-d2bb66a5e179`, SUCESSO; PDF arquivado405634bytes.
- Negativa de parcelas: resultado1787, CNPJ26.427.482/0001-54, pedido
  `a206366d-f60b-47ee-9a7f-ffd4dd6954ec`:06:50:36→06:50:45UTC,
  validação oficial200/vazio, VAZIO explícito. O UUID positivo informado também
  nesse alvo reutilizou os detalhes dentro do lote: não confirma vínculo com esse
  CNPJ. A melhoria de apresentação usa somente dados salvos, sem nova consulta.

Nenhum dos três pedidos novos criou tarefa2Captcha: **USD0 de custo novo de
classificação medido neste lote**, nenhuma revenda InfoSimples. Não generalizar
para todas as consultas: referência anteriorUSD0.006/tarefa concluída, até quatro
por tentativa; falhas consomem tarefas. Não usar evidência antiga como consulta nova.
Arquivos seguem privados em `comprovantes/1/2026/10/`; existência e tamanho
conferidos no armazenamento real, sem reemitir PDFs. Revisão da apresentação em
`assets-privados/referencias/sigef/apresentacao-20261007/` (acesso privado).


## 2026-10-07 — medição retrospectiva de duração (sem chamada nova)

Auditados timestamps `consulta-iniciada`→`consulta-encerrada` no ledger existente
para ajustar o aviso próprio, sem nova tarefa/custo. Lote842: parcelas positiva
8bb4ceac…15,151s e negativa a206366d…9,419s; ficha16edc82f…1,786s com pesquisa
recente. Detalhes com pesquisa/captcha:2316742e…88,513s,59887955…30,320s,
ac3a8b35…55,372s. IDs completos e PDFs já registrados acima. Não são chamadas novas.
Duração do atendente inclui captura do PDF, exclui espera na fila e arquivamento
no job. Duas/uma/três amostras por condição, sem p50/p95; falhas não são estimativa
de sucesso. Corrigida referência aproximada17s para15,151s do positivo842.

## 2026-10-15 — reparo do lote 943 após o relogin gov.br

Autorizado pelo dono (1 execução). Causa da falha original: `SESSAO_EXPIRADA` com o keep-alive
gov.br parado (ver log em [sigef](sigef.md)). Antes, sonda gratuita só do passo SSO: 11 s, logado.
Job de reparo via `RetryConsultaService::montarJob` só com `sigef_parcelas`, `precosVenda` zero
(o cliente já tinha sido estornado em R$ 2,99 e não foi cobrado de novo). Backup do resultado
1886 antes do reparo no scratchpad da sessão (efêmero).

- Pedido `891a2abe-961a-42b2-812f-4051208077b0`: 05:15:13→05:15:50 UTC (37 s). Formulário pronto
  em 8 s; GridTask 84134442802 resolvida (USD 0.006, uma tarefa); validação oficial 200/vazio.
- Resultado: VAZIO explícito — "Nenhuma parcela certificada encontrada para este detentor"
  (CPF do alvo PF), PDF arquivado em `comprovantes/628/2026/10/`. `_fontes_erro` limpo,
  nenhuma transação nova na conta.
- Custo novo: USD 0.006 de captcha. Sem InfoSimples. Um sucesso não prova estabilidade do captcha.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/referencias/sigef` → `storage/app/arquivo-assets-20261015/historico-referencia/referencias/sigef`.

## 2026-10-27 — recuperação de infraestrutura, sem consulta

Às22:31BRT, Xvfb92/Chrome recuperados no perfil original
`/tmp/login-humano-tjsp-eproc-processos/perfil`, após backup fechado privado no volume
de estado. Núcleo central confirmou processo vivo/CDP ok; supervisor existente adotou92.
Atendente793738 iniciou com fila vazia e atendidos0; vigia recebeu batimento22:34:27.
GET da rota `/consultar/parcelas` levou à raiz; clique somente no botão oficial Entrar
levou a `sso.acesso.gov.br/login`, exigindo autenticação humana. Não foram submetidos
documento, desafio, pesquisa ou emissão. Uma tentativa inicial de caminho inexistente
`/geo/parcela/pesquisar/` não foi tratada como prova de autenticação.

Fontes `sigef_parcelas` e `sigef_detalhes_parcela` já estavam fora/auto; mantidas fora,
agora com retenção manual, antes de restaurar batimentos. Motivo: regra vigente do vigia
poderia reabrir pelo processo, sem validar sessão/consulta. Custo novoR$0; solver não
acionado. Login e smoke funcional ainda pendentes; não declarar homologação recuperada.


## 2026-10-30 — continuidade de infraestrutura, sem consulta

Às02:01BRT, mesmo Chrome92 PID793455 e atendente793738, heartbeat atual, atendidos0.
Vigia sigef_atendente VIVO indica somente processo; fontes sigef_parcelas e
sigef_detalhes_parcela fora/manual confirmadas no banco. Nenhuma autenticação ou consulta
nova, custoR$0. Preservado perfil original; prova funcional continua pendente.

## 2026-12-15: prova funcional depois do relogin sob demanda (OK do Felipe, teto R$ 0,30)

Consulta `sigef_parcelas` no CNPJ da casa pelo provider de produção.

| Hora (UTC) | Resultado |
|---|---|
| 20:12:54 | Navegador conectado; `SESSAO_EXPIRADA` às 20:13:28. O atendente relogou pelo certificado (livro `sigef`: aceito às 20:14:30, R$ 0,04 líquido), mas o prazo do pedido acabou 2 s depois e a consulta não foi refeita. Nada cobrado. |
| 20:17:37 | Sessão viva, desafio reconhecido, 1 tarefa no 2Captcha: `ERROR_CAPTCHA_UNSOLVABLE`. A consulta terminou `CLASSIFICADOR_RECUSOU` na 1ª de 4 rodadas. Nada cobrado. |

| 20:21:54 | Com o PR #456 no ar (atendente atualizado): sessão viva, 4 rodadas, as 4 classificações vieram prontas (US$ 0,006 cada) e o hCaptcha não liberou o token (`CAPTCHA_NAO_RESOLVIDO`). Desafios: "objetos com peso superior ao da amostra" (grade) e 3 vezes "item ou animal normalmente encontrado em casa" (coordenadas). Nada cobrado. |

Gasto do dia: cerca de R$ 0,21 de R$ 0,30 autorizados. Histórico do atendente: 16 de 39 consultas
terminaram bem (11 vazias, 5 com parcelas). Em dezembro o ledger tinha 10 classificações prontas e 2 sem solução. Correção: "sem solução"
vira `CLASSIFICADOR_SEM_SOLUCAO` e o navegador pede outro desafio dentro do mesmo teto de rodadas.
Instalação conferida por hash: os 7 arquivos do relogin e `src/sigef` iguais ao repositório (só o
`cdp-browser-ws.mjs` difere, com o parâmetro `endpoint` compatível do robô de SP).

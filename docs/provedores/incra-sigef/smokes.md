---
status: em-andamento
atualizado: 2026-10-05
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

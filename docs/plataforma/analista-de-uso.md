---
status: concluido
atualizado: 2026-11-05
owner: Felipe / Claude
tags: [plataforma, telemetria, marketing, credito, classificador]
---

# Analista de uso

> **Desenho aprovado em 04/11/2026, ENTREGUE E NO AR em 05/11/2026.** Este documento nasceu como
> desenho para planejar e construir, e as seções de desenho foram mantidas como estavam: elas
> explicam POR QUE cada peça é como é. O que divergiu na construção está corrigido no corpo e
> registrado no Log de progresso, que é a autoridade sobre o que existe. Toda contagem citada foi
> medida na produção em 04/11/2026 — é afirmação datada, remeça antes de usar como argumento.

## O que isto é, em uma frase

Saber o que cada usuário faz no sistema, e ter uma IA que lê esse rastro e **te procura no WhatsApp
com uma recomendação ou duas**. A campanha de crédito é **complemento**: uma das ações que a
recomendação pode propor, não o objetivo.

## Contexto — por que isto existe

O pedido começou como campanha de crédito para quem já pagou e está sem saldo, e para quem nunca
pagou. A medição derrubou a primeira metade, mudou o alvo da segunda, e mostrou que o que falta não
é canal nem dinheiro: é **leitura do uso**.

**O que a base diz (04/11/2026, 103 usuários `perfil = cliente`, fora admin):**

| Fato medido | Número |
|---|---|
| Já pagaram alguma vez (`credit_transactions.type = purchase`) | 12 |
| Pagaram **e** estão sem saldo | **1** — e é a conta interna `demo.video@` |
| Nunca pagaram | 88 |
| Nunca executaram um lote | 67 |
| Rodaram 1 lote e nunca voltaram | 11 |
| Assinaturas ativas | 8 |
| Saldo comprado e **não gasto** entre os pagantes | **R$ 1.894** |
| Concentração | 5 usuários = 549 dos 681 lotes (80%) |
| Rodaram algo nos últimos 7 dias | 4 |

O segmento "pagou e zerou" é vazio. O problema real é o inverso: **pagou e não gastou**.
`accounts@n-sights.ai` comprou R$ 1.000 e tem R$ 960,67 parados há 27 dias;
`henriquelavratti0981@gmail.com` comprou R$ 100 e **nunca executou um lote**.

Existe um segundo grupo, pior: quem parou **logo depois de uma falha nossa**. O estorno é o recibo
datado de uma entrega que não aconteceu, e cruzar "último estorno" com "voltou depois" acha a
assinatura da perda. `gabriel.prata@brasilsalomao.com.br`, advogado do escritório parceiro, levou
**34 estornos** monitorando processos em cinco tribunais (TJMT, TJBA, TJGO, TJRJ, TJMG), o último em
03/11, e nunca pagou.

Nada disso aparece hoje, porque o rastro é ilegível: há 162.427 requisições a `/app/` desde 04/09, e
**toda linha sai `"user":null`** (ver Restrições). A jornada só foi reconstruída para 65 dos 103
usuários, por IP, e 15 contas dividem o IP do próprio Felipe.

## Objetivos, na ordem

1. **Atribuir id e e-mail** a cada requisição, encerrando a dependência de IP.
2. **Instrumentar** os momentos que hoje evaporam — com destaque para **custo calculado e não
   executado**, o sinal de intenção mais puro da base.
3. **Dossiê por usuário**: o que fez, o que consumiu, onde parou, o que desistiu de consumir.
4. **Estado por regra determinística** (SQL), com data de entrada — é a transição que gera trabalho.
5. **IA analista que procura o Felipe**: recomendação curta, no WhatsApp, com link para a ficha.
6. **Ação aprovada por ele**, num ato: creditar quando for o caso, abrir a conversa, registrar.
7. **Medir**: quanto do crédito foi gasto em 14 dias, quem voltou a pagar.
8. **Agregar por fonte**: se muita gente desiste na mesma fonte, o problema é o preço dela.

## Não-objetivos

- Não é tela de cliente. É interna, **só admin** (ver Decisões).
- Não substitui a fila de leads nem o funil de `/app/marketing`
  ([`perfil-marketing.md`](perfil-marketing.md)) — alimenta aquela fila.
- Não dispara mensagem ao cliente sozinho. Nunca.
- Não faz A/B de preço, não escolhe plano, não altera cobrança.

## Anti-objetivos — o que torna isto um fracasso mesmo funcionando

- **Crédito que vira emolumento.** Saldo paga qualquer coisa, inclusive repasse a cartório; se a
  cortesia pagar emolumento, o dinheiro sai da conta PJ para terceiro e não volta.
- **Virar relatório que ninguém abre.** Se o Felipe tem de lembrar de visitar a tela, morreu. Por
  isso o produto é a mensagem que chega, não o painel.
- **Mensagem demais.** Três recomendações por dia é limite, não meta. Aviso que vira rotina é aviso
  que ninguém lê.
- **Oferecer duas vezes à mesma pessoa.** Parecer sem memória do que já foi feito queima a lista.
- **Log que vira passivo.** Atribuir usuário a cada linha transforma um arquivo de 880 MB sem
  expiração em registro de dado pessoal com dono identificado.
- **Dar crédito a quem parou por falha nossa.** Trata o cliente como se o problema fosse ele.

## Decisões do Felipe (04/11/2026)

| Decisão | Valor |
|---|---|
| O principal | Dado rico + IA que recomenda **pra ele**. Campanha é complemento |
| Entrega do crédito | Junto com a mensagem — a pessoa abre e o saldo já está lá |
| Valor e validade | **R$ 20,00 por 30 dias** |
| Fontes permitidas | **Só ordinárias.** Emolumento, nunca |
| Cortesia × emolumento | A cobrança **pula a fatia de cortesia** e cobra o dinheiro próprio da pessoa. Não bloquear a operação |
| Aprovar | Credita e **abre a conversa** com o texto pronto; o Felipe envia. Sem disparo automático |
| Público da campanha | Os **67 que nunca rodaram nada** |
| Pagante com saldo parado (5) | **Sem crédito.** Conversa |
| Parou depois de falha (~6) | **Estado separado.** Consertar a fonte antes de falar |
| Rodou 1 vez e sumiu (11) | **Estado separado**, estudar antes de decidir |
| Identidade de sessão | Não pode depender de IP |

## Restrições técnicas verificadas em 04/11/2026

- 🔴 **`LogHttpRequests` está no stack GLOBAL** (`bootstrap/app.php:43`), antes da sessão existir. É
  por isso, e só por isso, que `$request->user()` é nulo. O middleware **já captura** id e e-mail
  quando há usuário (`LogHttpRequests.php:194`).
- 🔴 **O SPA invalida contagem de requisição como medida de navegação.** `/app/*` troca só o `#app` e
  emite `spa:navegou` (`resources/js/spa.js`). "Tela vista" e "tempo em tela" nascem no cliente.
- 🔴 **O log grava o corpo do POST**, e `$sensitiveFields` cobre senha e token, **não documento**. Com
  usuário atribuído, cada linha liga nome e e-mail a CPF/CNPJ consultado.
- 🔴 **Existe UM balde promocional só**, `users.trial_credits_granted/remaining` com um único
  `users.bonus_expira_em`, e `SaldoService::debitar()` o consome **antes** do dinheiro pago, em todo
  débito. `concederBonusQualificacao` empurra a validade do balde inteiro para hoje+30 a cada
  concessão (`SaldoService.php:412`).
- 🔴 **O caminho de bônus está fechado de propósito:** `concederBonusQualificacao` e `grantTrial`
  lançam exceção quando `config('trial.aprovacao_manual')` é verdadeiro — e **é o valor vivo**
  (conferido no contêiner). O `CLAUDE.md` registra a regra: "não criar novos grants".
- ❌ **Restrição de fonte por origem do saldo não existe.** As fontes de emolumento são enumeráveis:
  implementam `FontePrecoDinamico`.
- 🔴 **`SaldoService::debitar()`/`deduct()` nunca recebe a chave da fonte**, e é chamado de mais de 25
  lugares.
- ✅ **O canal para falar com o Felipe já está no ar:** `resumo:operacao diario --enviar` manda para o
  WhatsApp do admin (`config('resumo.whatsapp')` = 5567999844366) às 08:00 SP, e o semanal na segunda
  às 08:05 (`routes/console.php:63`). **Sem `--enviar` o comando só imprime** — é como conferir o
  texto antes.
- 🔴 **`busca_processual_abatida` tem natureza `estorno` e NÃO é falha nossa** — é desconto
  (`App\Support\Financeiro\TipoSaldo`). Classificar por natureza jogaria gente com desconto na fila
  de conserto.
- 🔴 **A projeção do painel de marketing é fechada e testada:** `MarketingClientesService::COLUNAS`
  exclui `credits`, `cpf` e `cnpj`, com dois testes provando.
- 🔴 **O painel de marketing não envia nada hoje** — abre `wa.me` ou o cliente de e-mail da própria
  pessoa. Envio automático existe só no WhatsApp via `IniciarConversaService`/Evolution.
- 🔴 **Nunca criar migration nova** — editar as existentes e aplicar o delta na produção por `ALTER`.
- 🔴 **Working tree é produção.** Job ou binding novo exige `queue:restart`; `config/*.php` novo exige
  `config:cache` em app, worker e scheduler, com `queue:restart` imediato.
- Infra de IA paga **já existe**: `LeituraMatricula` usa OpenAI e Gemini, com preço por modelo,
  contagem de tokens e conversão a real (`config/cartorio.php`). `gpt-6-luna` custa US$ 0,10/US$ 0,50
  por milhão; um parecer de ~8 mil tokens de entrada sai por **R$ 0,007**.

## Modelo de dados

Quatro conceitos novos. Tabelas por **edição de migration existente + `ALTER` na produção**, cada uma
registrada em [`schema.md`](schema.md) **no mesmo commit**.

**`eventos_uso`** — o rastro. Append-only.
`user_id` (nulo antes do cadastro), `visitante_id`, `sessao_id`, `tipo`, `tela`, `duracao_ms`,
`contexto` jsonb, `criado_em`. Índices `(user_id, criado_em)` e `(visitante_id, criado_em)`. O volume
é o único risco real de infraestrutura desta feature.

**`usuario_estados`** — a classificação. Uma linha **por entrada em estado**, não um campo que
sobrescreve: a transição é o que gera trabalho. `user_id`, `estado`, `entrou_em`, `saiu_em`, `motivo`
jsonb, `prioridade`.

**`pareceres_uso`** — o parecer e seu desfecho. `user_id`, `estado`, `modelo`, `tokens_entrada`,
`tokens_saida`, `custo_brl`, `texto`, `acao_proposta`, `valor_proposto`, `mensagem_proposta`,
`decisao` (`pendente` · `aprovado` · `recusado` · `editado`), `decidido_por`, `decidido_em`,
`creditado_em`, `gasto_em_14d`, `avisado_em`. A medição mora aqui.

**Crédito de campanha em balde próprio.** Colunas novas em `users`
(`credito_campanha_restante`, `credito_campanha_expira_em`) e tipo próprio em `credit_transactions`.
Razão em Decisões.

## Fluxos

### 1. Atribuição (o conserto de 10 minutos)

Registrar `LogHttpRequests` no grupo `web`, depois da sessão, **mantendo** o registro global para
`/api/*` — senão os webhooks do Asaas perdem o log. Acrescentar documento à sanitização e definir
retenção do `laravel.log`.

**Teste:** requisição autenticada grava `user.id`; a mesma deslogada grava `null`; POST com CPF no
corpo grava mascarado; webhook em `/api/*` continua logado.

### 2. Instrumentação

Evento do cliente em `spa:navegou` e na saída da aba, com tela e duração, respeitando
`window._cleanupFunctions` ([`spa.md`](spa.md)). Eventos de servidor nos pontos de decisão:

| Evento | Onde nasce | Por que importa |
|---|---|---|
| `custo_calculado` | `POST /app/consulta/nova/fontes/calcular-custo` | Intenção com preço na tela. Grava **as fontes marcadas e o valor exibido** |
| `custo_calculado_sem_executar` | derivado, por **sessão** | A desistência no preço |
| `fonte_marcada` / `fonte_desmarcada` | seleção de fontes | O que a pessoa queria antes de desistir |
| `tela_vista` | cliente, `spa:navegou` | Jornada real sob SPA |
| `sugestao_vista`, `sugestao_tocada`, `sugestao_dispensada`, `sugestao_convertida` | cliente, `estudio-proximo-passo.js` | Quais sugestões do Estúdio viram consulta. O contexto traz `sugestao` e `alvo` (`p:` id da ficha, `r:` id do resultado), nunca documento. A dispensada também esconde a sugestão por 30 dias |
| `visitante_colado` | cadastro | Liga a visita deslogada à pessoa |

A Alice de 04/11 é o caso de aceitação: hoje sabemos que ela calculou o custo às 14:41 e saiu, e
**não** sabemos quais fontes estavam marcadas nem que valor ela viu.

### 3. Classificador

SQL puro, custo zero, no scheduler. Estados exclusivos, nesta precedência:

| Ordem | Estado | Regra | Ação |
|---|---|---|---|
| 1 | `ativo` | lote nos últimos 7 dias | Não mexer |
| 2 | `parou_pos_falha` | último estorno **da lista explícita** sem lote posterior | Fila de conserto. **Sem crédito** |
| 3 | `pagou_saldo_parado` | tem `purchase`, saldo > 0, **14 dias** sem lote | Conversa. **Sem crédito** |
| 4 | `uma_vez_e_sumiu` | exatamente 1 lote, sem falha nele, **14 dias** desde ele | Estudar primeiro |
| 5 | `nunca_rodou` | nenhum lote e conta com **3 dias ou mais** | **Campanha de crédito** |

`ativo` vem primeiro de propósito: sem isso, quem se cadastrou e rodou o primeiro lote hoje seria
classificado como "sumiu". E `nunca_rodou` exige 3 dias de conta porque recém-chegado já tem fila
própria em `/app/marketing` ("Clientes novos").

**Lista explícita de falha nossa:** `consulta_refund`, `consulta_retry_refund`, `relatorio_refund`,
`leitura_matricula_refund`, `clearance_refund`, `monitoramento_processo_refund`, `refund`.
**Fora:** `busca_processual_abatida` (desconto) e `purchase_refund` (ajuste financeiro).

Prioridade = **valor em jogo × frescor do sinal**. Quem desistiu no preço hoje vem antes de quem
sumiu há 65 dias; quem já pagou vem antes de quem nunca pagou.

### 4. O analista (o coração da feature)

Roda só sobre quem a regra apontou. Entrada: o dossiê daquela pessoa — extrato, lotes e fontes
escolhidas, pedidos, pendências, eventos de uso, origem do cadastro, **e o histórico de contato e de
crédito já concedido**. Saída: texto curto, ação proposta, valor, mensagem sugerida.

**Como chega ao Felipe:**

- **Bloco novo no resumo diário** (`ResumoOperacao`, 08:00 SP, canal já no ar): no máximo **duas**
  recomendações, as de maior prioridade, cada uma com uma linha e o link da ficha.
- **Aviso imediato** só para a classe quente e caíssima de perder: desistência no preço nas últimas
  horas, e pagante que acabou de parar. Teto de **um aviso imediato por hora** e **três
  recomendações por dia** somando tudo.
- Sem `--enviar` o comando imprime, o que serve para o Felipe ler o texto antes de qualquer envio.

Redação de todo texto que pode chegar ao cliente: **sem emoji**, tom direto, e o Felipe vê antes de
enviar. **"Sem crédito" é ação válida** e é a ação correta para dois dos cinco estados.

### 5. Ação aprovada

Aprovar executa num ato: credita R$ 20 no balde de campanha com validade de 30 dias, **abre a
conversa** com o texto pronto (o envio é do Felipe), grava em `contatos_marketing` e marca o parecer.

**O crédito não paga emolumento.** O débito passa a conhecer a fonte: quando a fonte implementa
`FontePrecoDinamico`, a cobrança **pula a fatia de campanha** e cobra o saldo próprio da pessoa. A
operação **não** é bloqueada — um cliente pagante não pode perder o inteiro teor por 30 dias por
causa de R$ 20 de cortesia. Se não houver saldo próprio suficiente, a recusa diz exatamente isso.

Freios: um crédito por pessoa por campanha, teto de **R$ 1.400**, máximo **20 aprovações por dia**.

### 6. Medição e agregado

Por parecer: quanto do crédito foi gasto em 14 dias (mensurável porque o balde é próprio) e se a
pessoa voltou a comprar. Por fonte: quantas desistências no preço cada uma acumula — se vinte pessoas
desistem na mesma fonte, o problema é o preço dela, e essa decisão vale mais que a campanha inteira.

**O que `gasto_em_14d` significa, exatamente:** débitos de campanha menos os estornos que caíram
DENTRO da janela, e não "líquido de todo estorno daquele gasto". Estorno carimba a data em que
acontece, então um lote gasto no dia 2 e estornado no dia 20 fica contado como gasto para sempre —
recalcular não desfaz. Aceito de propósito: atribuir o estorno à data do débito de origem é mudança
maior do que este número merece, e a rota lenta (certidão, emolumento) não consome crédito de
campanha. A janela medida é a dos 14 primeiros dias enquanto o crédito vale 30, então quem gasta no
dia 20 aparece como quem não gastou; a tela diz isso em uma oração, para a leitura não inverter.

**O concedido sai do extrato, nunca de `valor_proposto`.** O valor que o modelo propõe é limitado a
[0, `credito_valor`] e não precisa ser positivo para a aprovação creditar, então somá-lo como
dinheiro imprimia razão acima de 100% e contradizia o próprio cabeçalho da tela. O placar lê
`credit_transactions` com `source_type = ParecerUso`, que é o dinheiro que de fato saiu — e sobrevive
a mudar `ANALISTA_CREDITO_VALOR`, que multiplicar a config pelo número de pareceres reescreveria em
silêncio.

**Adiado, com dono:** a metade "quem voltou a comprar" desta seção NÃO foi implementada — a Task 13
só pediu `gasto_em_14d` e o agregado por fonte. Fica registrado aqui para não se perder: exige
comparar compras (`credit_transactions.type = 'purchase'`) antes e depois da concessão, e só faz
sentido depois que houver concessões reais para medir.

## Decisões de desenho (minhas, para o Felipe vetar se quiser)

- **Balde próprio para o crédito de campanha.** Usar o balde promocional atual faria a restrição de
  emolumento valer para o saldo de trial legado, empurraria a validade do balde inteiro a cada
  concessão, e tornaria `gasto_em_14d` inapurável para quem tem os dois dinheiros misturados.
- **Método de concessão próprio**, sem relaxar `trial.aprovacao_manual`. Aquela guarda foi instalada
  de propósito; afrouxá-la reabriria bônus automático na plataforma inteira.
- **Tela só admin** (`EnsureAdmin`). O parecer contém saldo e documento, exatamente o que a projeção
  do painel de marketing tem teste provando que esconde. Marketing não lê parecer.
- **O produto é a mensagem, não o painel.** Painel que depende de alguém lembrar de abrir não muda
  decisão nenhuma.
- **`visitante_id` é cookie opcional**, atrás do banner que já existe
  (`landing_page/partials/cookie-consent.blade.php`, mesmo gate do Pixel e do GA4). Logo, a jornada
  pré-cadastro é parcial por construção — vale pelo que custa, e não é pré-requisito de nada.
- **LGPD (entregue em 05/11/2026): `LimpezaLgpdAnalista` é o único lar.** Chamada pelos DOIS caminhos
  de anonimização (`AdminAcaoService::anonimizarUsuario` e o lote `lgpd:processar-exclusoes --force`)
  e pela exportação do titular (`analise_de_uso`). Anonimizar APAGA `eventos_uso`, `pareceres_uso` e
  `usuario_estados` (esta última é perfilamento comportamental com métricas de gasto em `motivo`, sem
  valor fiscal: entra na exportação e na anonimização), ANULA `contatos_marketing.anotacao` (UPDATE:
  a linha, que prova que a pessoa já foi abordada, fica) e EXPIRA o crédito de campanha que o titular
  segura (`SaldoService::expirarCreditoCampanha($user, forcar: true)`, só quando ele é o dono da
  conta). O lançamento financeiro nunca é apagado. O parecer é prosa escrita por IA **sobre uma
  pessoa nomeada**: escrever assumindo que o titular pode lê-la.
  **Assimetria deliberada:** linhas de visitante (sem `user_id`, mesmo `visitante_id`) são APAGADAS
  mas não EXPORTADAS, porque rastro de navegador compartilhado pode ser de terceiro: exporta-se com
  cautela, apaga-se com generosidade. A exportação é completa, sem janela nem teto.
- **`marketing_opt_in` não filtra a campanha**, porque não há disparo automático: quem envia é o
  Felipe, pelo canal dele. Se um dia o disparo automático entrar, o opt-in passa a ser filtro
  obrigatório — está escrito aqui para não se perder.
- **A desistência conta por sessão, não por evento.** `calcular-custo` é chamado a cada recálculo (há
  limite de 60/min), então uma sessão hesitante emitiria uma dúzia; sem colapsar por sessão o
  agregado por fonte viraria contagem de cliques em checkbox. Janela de 30 minutos sem lote.
- **O log atribuído é ponte, não destino.** A fonte de análise é `eventos_uso`; enriquecer um arquivo
  de 880 MB sem expiração com dado pessoal identificado é passivo, não ativo.

## Gaps conhecidos

Reescritos em 05/11/2026 depois da revisão final do ramo, que mediu cada um contra o código.

**Fechados na entrega:**

- ~~Volume e retenção de `eventos_uso`~~ — decidido: **180 dias**, podados por `analista:podar-eventos`
  às 03:20 (`analista.eventos_retencao_dias`). Ninguém lê além disso: o classificador olha 30 dias, a
  derivação de desistência 7, o agregado por fonte 30. Navegação de pessoa nomeada guardada além da
  utilidade é passivo, não ativo.
- ~~Cartório ONR dentro da cota não é alcançado pelo gate de cortesia~~ — **era falso**. A cota
  mantém o preço da célula ONR (emolumento + taxa do degrau) e as fontes ONR implementam
  `FontePrecoDinamico`, então `ParcelaSemCortesia` as inclui. O gate alcança, sim.
- ~~`CertidaoPedidoService` cobra em momento diferente da seleção~~ — o gate entrou nos caminhos de
  cliente que cobravam fonte de repasse sem ele: `RetryConsultaService` (a reconsulta re-cobra a
  fonte que falhou, e ela pode ser de repasse) e `OrcamentoCertidao` do TJGO (o total embute custas
  judiciais). Ambos passam por `ParcelaSemCortesia`, que descobre repasse pelo registry.

**Abertos, com o que cada um custa:**

- **Retenção do `laravel.log`.** A atribuição de usuário embarcou e grava id + e-mail em toda
  requisição; a retenção não. O arquivo passou de 1 GB sem rotação — exatamente o "log que vira
  passivo" que este desenho listou como anti-objetivo. Depende de `/etc/logrotate.d` no host, fora do
  alcance do agente. **É o item aberto mais caro.**
- **Estorno de certidão de 2 etapas não repõe o balde de campanha** (medido na revisão final): o
  débito do lote é amarrado a `ConsultaLote` e `CertidaoPedidoService` estorna com `CertidaoPedido`,
  então `fatiaCampanhaDoEstorno` não acha o débito de origem e devolve 0. A cortesia gasta volta como
  saldo próprio, irrestrito e sem validade, e `gasto_em_14d` conta como gasto o que não foi. Só morde
  certidão de preço ESTÁTICO de 2 etapas; ~R$ 1 por caso; a identidade contábil segue fechando.
- **Estorno depois de expiração forçada por anonimização** re-credita o balde de quem foi anonimizado,
  porque `expirarCreditoCampanha` não limpa `credito_campanha_expira_em`. Dinheiro não gastável (a
  conta está bloqueada) e recolhido na data original, mas derrota a intenção do `forcar: true`.
- **"Quem voltou a comprar"** — a outra metade da §6, não implementada (ver a nota naquela seção).
- **Jornada retroativa** (04/09 → hoje) existe só por IP, para 65 dos 103. Vale um aproveitamento
  único, declarado como estimativa e nunca misturado com evento instrumentado.
- **`sessao_id` tem dois vocabulários:** `analista-eventos.js` gera `aba-xxxx` para `tela_vista`, e o
  `custo_calculado` grava o `tab_id` do SPA. Hoje ninguém cruza os dois, então não há bug — mas um
  join futuro entre jornada de tela e desistência no preço devolveria vazio em silêncio.
- **`fonte_marcada`/`fonte_desmarcada`** estão prometidos na tabela de instrumentação e nunca foram
  emitidos (a constante existe no model). Adiado: o `custo_calculado` já carrega as fontes da
  tentativa, que é o sinal que importa.
- Falta decidir se a recomendação vai também por e-mail, ou só WhatsApp.

## Testes

- Atribuição: autenticada, deslogada, POST com documento, webhook `/api/*` ainda logado.
- Classificador: um caso por estado, com os dados reais do Contexto como gabarito
  (`gabriel.prata@` em `parou_pos_falha`, `accounts@n-sights.ai` em `pagou_saldo_parado`,
  `bruno_rafachini@` em `uma_vez_e_sumiu`, `alicedias32025@` em `nunca_rodou`, `carneirobg@` em
  `ativo`). Precedência tem caso próprio, e `busca_processual_abatida` **não** classifica como falha.
- Crédito: validade de 30 dias expira; teto e limite diário recusam; **fonte de emolumento não
  consome a fatia de campanha e cobra o saldo próprio** — o teste que não pode faltar; sem saldo
  próprio, recusa explicando.
- Idempotência: aprovar duas vezes credita uma vez.
- Aviso: tetos de um por hora e três por dia; sem `--enviar` não envia.
- Parecer: sem chamada paga de IA na suíte.
- LGPD: anonimizar apaga evento e parecer; exportação inclui os dois.
- UI: claro e escuro, desktop e celular, conforme a preferência permanente de validação visual.

## Log de progresso

- 04/11/2026 — Desenho aprovado. Medição da base (103 usuários, R$ 1.894 de saldo parado, 80% do
  volume em 5 pessoas), cinco estados com precedência, termos do crédito (R$ 20 / 30 dias / só
  ordinárias / balde próprio) e o canal de aviso ao admin reaproveitado do `ResumoOperacao`. Revisão
  de engenharia aplicada: balde próprio, débito consciente de fonte sem bloquear operação, tela só
  admin, lista explícita de falha nossa, desistência por sessão. Nada implementado.
- 05/11/2026 — Tela de aprovação: `/app/admin/analista` (fila por estado, sem `ativo`, ordem por prioridade dentro do estado), ficha `/app/admin/analista/{user}` e `POST .../{parecer}/decidir` (aprovar, aprovar editado, recusar). Credita R$ 20/30 dias só em `nunca_rodou` e `uma_vez_e_sumiu` com ação `credito`; teto de 20 aprovações/dia (SP) e R$ 1.400 de crédito em aberto; idempotente pela decisão gravada. Nunca envia mensagem. Item "Analista de uso" no grupo Comercial do `AdminNav`.
- 05/11/2026 — LGPD: anonimização (admin e lote) e exportação cobrem eventos, estados, pareceres e anotações de contato via `LimpezaLgpdAnalista`; crédito de campanha expirado à força; ledger preservado.
- 05/11/2026 — Medição: `pareceres_uso.gasto_em_14d` preenchido por `analista:medir` (07:40 SP, janela em PHP, congela após 17 dias), agregado de desistência no preço por fonte em 30 dias (uma por sessão) e bloco "Resultado da campanha" na tela. O concedido do placar vem do extrato por `source_type = ParecerUso`, não de `valor_proposto`; o gasto é lido no extrato do DONO da conta, que é onde todo lançamento nasce.

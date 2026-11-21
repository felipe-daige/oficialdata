---
status: pendente
atualizado: 2026-11-08
owner: OficialData
tags: [produtos, assistente, ia, design, copiloto]
---

# Assistente IA — design do copiloto híbrido

Documento de design. Não é plano de implementação: descreve o que construir, por quê, e o que fica
na mão de quem constrói. Estado atual do piloto: [README](README.md).

## 1. Intenção

Transformar o piloto de leitura em **copiloto de operação**: o usuário descreve o que quer em
português, o assistente guia o preenchimento, monta um plano com preço na frente, e — depois de um
clique humano — **executa o trabalho real da plataforma** (consultas, certidões, processos),
mostrando progresso ao vivo e devolvendo um veredito com fonte e data em cada afirmação.

Dois pedidos reais do dono do produto, que são os casos de teste do design:

1. *"quero descobrir os processos do brasil salomão"* → o assistente pergunta se é empresa, pessoa
   ou os dois, desambigua entre os CNPJs daquele nome, monta a busca nos tribunais certos e roda.
2. *"essa empresa é golpe?"* → o assistente devolve uma ou mais **soluções prontas** (triagem
   rápida, triagem completa, due diligence), com preço e tempo, e executa a escolhida.

## 2. Por que agora

O piloto responde, mas não serve. Medido em 08/11/2026 no código em produção:

- `ConversaAssistente` chama a OpenAI com `timeout(25)` e **sem retry**, enquanto todos os outros
  chamadores do projeto usam `config('services.openai.timeout')` = 240 s com `retry(2)`
  (`LeituraMatricula`, `AnalistaParecer`). Modelo de raciocínio estoura os 25 s e o turno morre em
  `503 "O assistente demorou a responder"`, sem texto parcial.
- `parallel_tool_calls: false` e `abort(503)` quando vêm duas chamadas na mesma resposta: qualquer
  pedido composto ("resume meu acervo e acha esse processo") falha por construção.
- As quatro ferramentas (`contexto_conta`, `buscar_processos`, `calcular_custo`, `abrir_tela`) só
  leem contagens e registros locais. Nenhuma toca consulta, certidão, prazo, monitoramento,
  clearance, relatório ou saldo. **Todo pedido de valor termina em "abra a tela X"** — por isso lê
  como enfeite.
- Histórico vive na sessão (`assistente.historico`): fechar a aba perde tudo, e trabalho que
  demora horas (inteiro teor: ~4 h úteis) não tem onde voltar.
- `->block(90, 5)` nas rotas serializa a sessão: enquanto a IA pensa, as outras requisições do
  mesmo usuário no SPA esperam.
- O próprio README admite: *"falta o fluxo real contra a OpenAI, que ainda não foi exercitado"*.

## 3. Objetivos

1. **Fluidez.** Texto em streaming, progresso por etapa, nenhuma espera cega. Falha de uma parte
   nunca apaga o que já foi produzido.
2. **Condução.** O assistente fecha as lacunas de alvo e de parâmetro com o mínimo de turnos,
   usando o catálogo e o acervo — nunca chutando identidade, UF, período ou papel.
3. **Execução real, com autonomia em faixas** (decisão do dono, 08/11/2026):
   leitura local e fonte gratuita rodam sem perguntar · gasto de cota/saldo roda com **um clique**
   e o número na frente · **emolumento e ato irreversível pedem confirmação própria, isolada**.
   O ato de cartório **é emitido pelo chat**: pesquisa prévia, visualização de matrícula e certidão
   de inteiro teor saem da conversa, com emolumento e taxa do degrau na frente. O que muda em
   relação à faixa 2 é a forma da confirmação, nunca o lugar da emissão — mandar o usuário para
   outra tela para pagar é o que o produto está tentando deixar de fazer.
4. **Soluções prontas.** Pedido difuso ("é golpe?") resolve em receitas nomeadas e versionadas, com
   preço e veredito determinísticos.
5. **Memória.** Conversa e operações no banco, ligadas ao lote. Resultado que chega horas depois cai
   na mesma conversa.
6. **Onde o usuário está.** A mesma doca abre dentro de Processos, Clientes e Consultas com o
   contexto da tela, em vez de ser mais uma página para visitar.
7. **Praticidade para qualquer usuário elegível** (decisão do dono, 08/11/2026): o destino é todo
   usuário que já pode usar aquelas fontes, não apenas o dono — a expectativa de quem usa IA hoje é
   resolver por conversa. O piloto restrito é a primeira etapa de liberação, não o escopo final, e
   a autorização continua sendo a da conta: o assistente não abre fonte que o usuário já não possa
   contratar na tela.

## 4. Não-objetivos (fora desta entrega)

- Fonte nova, provedor novo, ato novo. O assistente emite o que o catálogo já emite — inclusive
  cartório —, sem inventar operação que a plataforma não faz hoje.
- Voz, upload de documento no chat, redação de peça jurídica, jurisprudência.
- Fonte nova, provedor novo, preço novo. O assistente só usa o catálogo que já existe.
- Ação administrativa por chat: alterar cadastro, conceder benefício, excluir dado (LGPD),
  contratar/cancelar assinatura. Para essas, botão para a tela canônica.
- Histórico relacional de snapshot SEFAZ, BI novo, relatório novo.

## 5. Anti-objetivos (falha mesmo se tudo funcionar)

- Qualquer gasto sem clique humano daquele gasto. Vale para cota, saldo, emolumento e taxa.
- Modelo recebendo token de confirmação, ou podendo promover a faixa de autorização de uma ação.
- Veredito que afirma o que não foi medido. Fonte que falhou aparece como **"não medido"**, com o
  motivo — nunca como ausência de apontamento.
- Segunda tabela de preço, cota ou elegibilidade. Preço sai de `CatalogoFontesAvulsas`/
  `EscadaPlanos`/`AcordoComercial`; cota e débito saem de `ExecutarLoteAvulsoService`.
- Segundo caminho de dinheiro. O assistente é a **terceira porta** do mesmo núcleo que tela e API
  usam, nunca um núcleo paralelo.
- Receita virando prompt solto: se a lista de fontes de "é golpe?" vive no texto do modelo, o preço
  deixa de ser auditável e o veredito deixa de ser testável.
- Texto vindo de fonte externa (nome, andamento, resultado) sendo obedecido como instrução.

## 6. Restrições do ambiente

- A working tree **é a produção**, com sessões concorrentes editando. Entrega fica na working tree;
  nenhum agente commita.
- **Nunca criar migration nova**: editar a existente e aplicar o delta (`ALTER`) em produção na
  mesma task. Tabela nova entra em `docs/plataforma/schema.md` no mesmo passo.
- Rota nova exige `route:cache`; `config/*.php` novo exige `config:cache` em app, worker e
  scheduler, **seguido de `queue:restart` conferido por PID**. Fonte/job/binding novo sem reciclar
  worker = lote que cobra e não entrega.
- Fila: `database` para a tela, `api` para o canal API (`worker-api`). O assistente usa a mesma
  fila da tela.
- Teste roda no container `app-test` (sem credencial paga, sem alcance a robô). Nenhuma chamada
  paga a provedor ou a LLM na suíte.
- Emolumento nunca é coberto por cortesia (`AcordoComercial::regra()` degrada para custo).
- Cota do cartório ONR já tem regra própria por degrau (`planos.onr.taxas_na_cota`); o assistente
  exibe, não recalcula.
- Interface precisa passar por revisão visual em **claro e escuro, desktop e celular**.
- Abrir para qualquer usuário elegível põe dinheiro de terceiro na mão de muita gente ao mesmo
  tempo. Exige, antes da liberação: **teto de gasto por conta e por dia** para a faixa 3, trilha de
  auditoria por proposta/confirmação/execução, bloqueio de ato duplicado, e elegibilidade herdada
  da conta (RI Digital e Cenprot Nacional exigem primeiro depósito, assinatura paga ou acordo —
  `ExigeDeposito`). O vigia `onr:vigiar-caixa` continua acusando gasto sem dono.

## 7. Forma do produto

### 7.1 Conversa é a espinha, Operação é a doca

- A **thread** ocupa a largura toda quando não há trabalho: bolhas, chips de resposta rápida, texto
  em streaming. Igual a um chat moderno.
- Existindo plano ou execução, entra a **doca "Operação"** à direita, com três blocos vivos:
  **plano** (linhas, faixa de autorização, total em cota/R$), **execução** (etapa por fonte, tempo,
  falha que não cobrou) e **veredito** (achados, cada um com chip de fonte e data).
- A thread guarda apenas uma **âncora** clicável por operação (`Operação #412 · processos · 5 da
  cota → na doca`). Conversa não incha, e reabrir o plano não exige rolar.
- **Celular:** a doca vira barra fixa no rodapé (`● Operação #413 · 3/5 · ABRIR ▲`) e folha que
  sobe. Nenhum bloco some.
- Mockups revisados com o dono em 08/11/2026 (`conversa.html`, `hibrido.html` da sessão de
  brainstorm). A tela reusa os tokens de `resources/css/dark-theme.css`, como o piloto já faz.

### 7.2 Condução = fechar lacuna, não interrogar

O trabalho do modelo é completar os **requisitos de cada fonte** (`advocacia.requisitos_alvo` +
parâmetros opcionais que a especificação publica) e a **identidade do alvo**.

- Tudo que falta aparece **numa só mensagem**, em chips/mini-form ("período: 5 anos?", "papel:
  autor, réu ou os dois?"), nunca uma pergunta por turno.
- Desambiguação de alvo vem de dados, não de palpite: acervo da conta (`clientes`,
  `participantes`, `processos`) e, se preciso, cadastral gratuita. Vários candidatos → o usuário
  escolhe; nenhum → o assistente diz que não achou e oferece o caminho manual.
- Nada de presumir preço, prazo, UF, tribunal ou papel. Premissa proposta (dias úteis 21, semanas
  4,33) é exibida e confirmada — regra que o piloto já aplica no cálculo de custo.

**Proficiência de perguntar** (decisão do dono, 08/11/2026). Perguntar na hora certa é parte do
produto, não sinal de limitação. O assistente pergunta sempre que a resposta muda o preço, o
alcance ou a validade do resultado:

- **UF e abrangência.** Fonte estadual sem UF não roda, e UF errada cobra sem servir. Pesquisa
  prévia de bens varia 16× entre estados. Quando o acervo sugere a UF (endereço na RFB, comarca do
  processo), o assistente **propõe** e pede confirmação; quando não sugere, pergunta.
- **Cabe um relatório?** Pedido difuso recebe a oferta do pacote, com preço e tempo, ao lado da
  alternativa à la carte. É o assistente quem levanta a hipótese — o usuário não precisa saber que
  "relatório" existe.
- **Profundidade e papel.** Essencial ou Completo; autor, réu ou ambos; período; incluir sócios.
- **O que já está pago.** Se o alvo já tem resultado recente no acervo, o assistente mostra o que
  tem e pergunta se vale reconsultar antes de gastar de novo.

Regra de equilíbrio: tudo que falta cabe em **uma** mensagem com chips; o assistente não divide a
mesma lacuna em vários turnos, e nunca pergunta o que pode ler do acervo.

### 7.3 Solução pronta é o motor de Relatórios, já existente

🔴 **Correção de rumo (08/11/2026, decisão do dono).** A primeira versão deste documento propunha
uma "receita versionada" nova. Ela já existe em produção, inteira, em `app/Services/Relatorios/`:

| O que a receita precisava | Onde já está |
|---|---|
| lista ordenada de fontes por tipo de alvo e por UF | `config/relatorios.php` (`composicao`, `tj.{UF}.processos`, `trf_processos.{UF}`) |
| corte pelo que o catálogo tem disponível | `ComposicaoEssencial` |
| veredito determinístico | `Semaforo` — "por REGRA, nunca por IA. A IA só escreve o texto" |
| o que **não** foi medido | `CoberturaRelatorio` + `ComposicaoEssencial::ufsSemCobertura()` |
| narração por LLM com descarte de número inventado e fallback por regra | `LeituraRelatorio` |
| abertura dos lotes sem recobrar | `LoteRelatorio` ("o `ExecutarLoteAvulsoService` sem a parte do dinheiro") |
| pedido, franquia de plano e preço | `RelatorioPedidoService`, `FranquiaRelatorios`, `PrecoRelatorio*` |
| profundidades | variantes essencial / completo / bens / imóvel / inquilino |

**Decisão:** o assistente **reusa** esse motor. "Essa empresa é golpe?" é um relatório Essencial
(R$ 39) ou Completo (R$ 69), preço fechado, com franquia de plano — não um pacote novo com preço
somado por fonte. Construir uma segunda receita criaria dois preços para o mesmo trabalho, que a
§5 proíbe.

### 7.3.1 Dois produtos, dois preços legítimos

| Pedido | Produto | Preço |
|---|---|---|
| difuso, de avaliação ("é golpe?", "posso alugar pra ele?", "quem é essa empresa?") | **relatório** (pacote) | fechado: Essencial R$ 39 / Completo R$ 69, franquia do plano |
| fonte nomeada ("processos dele no TJSP", "certidão federal", "matrícula desse imóvel") | **à la carte** | soma por fonte, `CatalogoFontesAvulsas` |

Escolher entre os dois é trabalho do assistente, e é a parte que exige proficiência: reconhecer
quando o pedido difuso **cabe num relatório** e oferecê-lo em vez de montar dez linhas soltas — e
reconhecer quando o usuário quer uma coisa só e não empurrar pacote.

Nota comercial: relatório hoje é `liberado_para = admin` (`config/relatorios.php:24`). Abrir
relatório para cliente é decisão comercial do dono, registrada na memória de preços, não efeito
colateral desta entrega.

### 7.4 Faixas de autorização, decididas no servidor

| Faixa | O que é | Como autoriza |
|---|---|---|
| **1 · Leitura/grátis** | acervo local, contagens, prazos, fonte pública gratuita | roda direto, sem perguntar |
| **2 · Cota/saldo** | consulta e certidão ordinária | **um clique**, com cota/R$ e saldo restante no botão |
| **3 · Irreversível** | emolumento de cartório, taxa, vigilância recorrente, ato de terceiro | confirmação **própria**, uma por vez, com checkbox e valor que sai da conta |

A faixa é derivada **no servidor** do catálogo (`CatalogoFontesAvulsas`, `FontePrecoDinamico`,
`ExigeDeposito`, regras ONR). O modelo nunca escolhe faixa, nunca recebe token de confirmação, e
não pode empacotar faixa 3 junto da faixa 2. Faixa 2 em bloco é permitida (um clique para o plano
inteiro); faixa 3 nunca entra no bloco.

**Faixa 3 é emissão, não encaminhamento.** O chat emite o ato de cartório: a confirmação isolada
mostra emolumento, taxa do degrau e o que entra na cota, aplica o bloqueio de ato duplicado da
nossa conta PJ, e o documento volta arquivado por nós — o mesmo caminho da tela. Nenhum ato de
faixa 3 nasce de iniciativa do assistente: ele só propõe, e o clique humano é o pedido do usuário
que a regra de emolumento exige. Cortesia continua sem cobrir emolumento (degradação em
`AcordoComercial::regra()`); o assistente exibe o preço que o resolvedor devolve, não um seu.

### 7.5 Execução reusa o núcleo de dinheiro

Duas portas, nenhuma nova:

- **Pacote:** `RelatorioPedidoService` (pedido, franquia, preço fechado) → `LoteRelatorio` abre os
  lotes a R$ 0 → `Semaforo`/`CoberturaRelatorio` produzem o veredito → `LeituraRelatorio` narra.
- **À la carte:** o assistente monta a mesma `Matriz` de aplicabilidade e as mesmas opções que a
  tela monta e chama **`ExecutarLoteAvulsoService::executar()`** — o único lugar onde a consulta à
  la carte cobra, já compartilhado por tela e API.

Nos dois casos o progresso sai pelo contrato SSE existente, e o fechamento e o estorno por fonte
fatal continuam em `FecharLoteService`.

Efeitos: nenhuma regra de preço, cap, franquia ou estorno é reimplementada; o chat herda cada
correção futura do núcleo; e o lote do chat é auditável como qualquer outro.

### 7.6 Memória e trabalho longo

- Conversa, mensagens e operações **no banco**, ligadas a `consulta_lotes`. Fechar a aba, trocar de
  máquina e voltar amanhã preservam o fio.
- Operação que termina depois (inteiro teor, vigilância) **volta para a conversa** e avisa pelo
  canal que já existe (alerta/sino, e-mail ou WhatsApp administrativo quando aplicável).
- A conversa passa a ser a linha do tempo do trabalho da conta, não um chat descartável.

### 7.7 Resiliência (o que mata o 503 de hoje)

- Streaming: resposta chega em pedaços; texto parcial fica na tela. Falha depois do primeiro token
  nunca apaga o que já apareceu.
- `timeout` e `retry` vindos de `config('services.openai.*')`, como os outros chamadores.
- Ferramentas de **leitura** podem rodar em paralelo; duas chamadas na mesma resposta deixam de ser
  erro. Limite passa a ser de **orçamento** (rodadas, tempo, tokens, gasto), não de contagem crua.
- Erro de fonte vira cartão explicando o motivo e oferecendo a tela — não `abort(503)`.
- Sem lock de sessão na rota de conversa: o estado vive no banco, então o SPA do usuário continua
  navegando enquanto a IA trabalha.

### 7.8 Entrada em contexto

Botão de doca em Processos, Clientes, Consultas e ficha de participante, abrindo o assistente já
com o contexto daquela tela ("sobre este processo", "sobre este cliente"). O contexto entra como
**referência de id validada no servidor**, nunca como texto que o modelo cola.

### 7.9 Corpus de pedidos: o que os usuários pedem

🔴 **Fundamental, decisão do dono (08/11/2026): o registro começa no dia um.** Cada pedido digitado
é a evidência de qual solução pronta falta. Sem esse corpus, as receitas futuras seriam palpite.

- **Grava:** texto do pedido com documento mascarado, intenção classificada, produto oferecido
  (pacote/à la carte/encaminhamento), receita e profundidade escolhidas, lacunas que o assistente
  precisou perguntar, se converteu em execução, se o usuário desistiu, custo e tempo do turno.
- **Não grava:** documento do alvo em claro, corpo de resultado de fonte, credencial. O
  `RegistrarEventoUso` já descarta chaves de documento por construção e **nunca lança** — o corpus
  segue a mesma disciplina: telemetria que derruba a requisição do cliente é pior que telemetria
  ausente.
- **Reusa a infra do Analista de uso:** `eventos_uso` recebe o evento de funil (pediu → ofereceu →
  confirmou → desistiu), e o texto do pedido vive numa tabela própria com retenção declarada, por
  ser dado digitado por pessoa.
- **Leitura:** painel em `/app/admin` com os pedidos agrupados por intenção, o que mais apareceu,
  onde o assistente travou, e o que foi encaminhado para tela (= solução que falta). Entra no
  resumo diário da operação que já existe.
- **Para que serve:** promover intenção repetida a receita/caminho pronto. "Dez pessoas pediram
  idoneidade de inquilino" é o gatilho para a variante inquilino aparecer na primeira resposta.
- **LGPD:** finalidade declarada (melhoria de produto), retenção curta como a dos eventos de uso,
  e exclusão junto da conta no centro de privacidade.

### 7.10 Elegibilidade aparece bloqueada, não escondida

Decisão do dono (08/11/2026): o que o usuário **ainda** não pode usar aparece, bloqueado, com
caminho para pedir. Esconder faz o produto parecer menor do que é.

- Fonte sensível (`advocacia.fontes_sensiveis`), fonte com liberação por conta
  (`fontes_liberacao_por_conta`) e fonte que exige depósito (`fontes_exigem_deposito`) rendem um
  **card desabilitado** com o que ela entrega, por que está bloqueada e um botão **"Solicitar
  acesso ao suporte"**.
- O card mostra **capacidade, nunca dado**: nome da fonte, o que responde, preço. Nenhum resultado,
  nenhuma amostra, nenhuma contagem sobre o alvo.
- O plano com aquela fonte bloqueada **não roda pela metade em silêncio**: a oferta diz, antes do
  clique, o que vai ficar como "não medido".
- O pedido de acesso abre o canal que já existe (suporte/WhatsApp administrativo) com o contexto da
  fonte, e fica no corpus da §7.9 como demanda.

## 8. Decisões já tomadas

**Do dono do produto (08/11/2026):** formato híbrido (thread + doca) · as três faixas de
autorização, com cartório emitido pelo chat · praticidade para qualquer usuário elegível ·
**reusar o motor de Relatórios** em vez de criar receita nova · proficiência de perguntar (UF,
profundidade, se cabe relatório) · **corpus de pedidos desde o dia um** · elegibilidade aparece
**bloqueada com pedido de acesso ao suporte**, não escondida · guardrails e antiabuso antes de
abrir.

**Minhas, como autor do design** — quem constrói pode contestar com medição:

1. **Provedor e porte do modelo:** seguir na infra OpenAI já registrada (`services.openai`, ledger
   de preço em `config/cartorio.php`). **Modelo mais caro é autorizado por etapa** (decisão do dono,
   08/11/2026): barato para roteamento e preenchimento de lacuna, forte e com esforço de raciocínio
   alto para desambiguação, montagem e reparo de plano, forte para narração. Bloco estável de
   contexto entra com **prompt caching**, que é o que torna contexto rico barato o suficiente para
   usar o modelo grande onde ele importa. Troca de provedor é decisão separada, com custo medido.
2. **O LLM redige, nunca julga.** Veredito é `Semaforo` (regra); número que não esteja nos fatos é
   descartado e há fallback por regra quando o modelo falha — o padrão que `LeituraRelatorio` já
   aplica. Sem isso, "golpe" sobre empresa nomeada viraria conclusão de LLM, com peso jurídico.
3. **Primeiro corte executa:** relatório (pacote), consulta/certidão à la carte e ato de cartório.
   **Ficam fora:** monitoramento/vigilância recorrente, clearance, movimentação de saldo e ação
   administrativa — cada um é um núcleo de contrato próprio, e quatro integrações no primeiro corte
   atrasam a prova do conceito.
4. **Streaming pelo mesmo mecanismo SSE** do progresso de consulta, sem segundo transporte de tempo
   real. O frame passa a ter semântica de *append* para texto, além do estado mais recente por
   etapa.
5. **O turno do LLM roda em fila própria (`assistente`), com serviço de worker próprio.** Nos três
   workers da tela um turno de minutos ficaria na frente de consulta paga de cliente; no PHP-FPM,
   esgotaria o pool. Fila nova exige o rito de `config:cache` + `queue:restart` conferido por PID.
6. **A conversa é privada do ator**, não da conta: tem dado de terceiro e finalidade declarada por
   profissional nomeado. Lote, cobrança e resultado seguem sendo da conta, como hoje. Operação longa
   avisa o ator e, na ausência dele, cai nos alertas da conta.
7. **A ferramenta devolve ao modelo apenas sinal derivado** — contagem, situação por grupo, cor do
   semáforo, chip de fonte e data — nunca corpo de resultado sobre terceiro, e nunca conteúdo de
   fonte sensível. `docs/provedores/openai/README.md` não registra DPA, retenção nem
   sub-processador; os achados vão do servidor para a doca sem passar pelo modelo.
8. **Finalidade de fonte sensível é digitada pelo humano** (`advocacia.fontes_sensiveis`: score,
   Quod, renda presumida, criminal TJMG — mínimo 10 caracteres, a cada consulta). É declaração
   profissional e vai para a trilha; LLM não escreve declaração de ninguém. Fonte barrada por
   depósito ou liberação sai da oferta como "não medido", dito **antes** do clique.
9. **Cadastrar alvo PF novo pelo chat fica fora** do primeiro corte: criar pessoa no acervo exige
   finalidade e é alteração de cadastro, que a §4 já exclui. O assistente oferece o botão da tela.
10. **Aceite sem gasto não supervisionado:** E2E com provedor mockado + **uma** corrida
    supervisionada, com orçamento nomeado e alvo nosso (CNPJ 63112970000107 / CPF do dono). Ato de
    cartório real só com OK explícito por chamada. `AutorizacaoAtoPago` recusa apenas origens
    internas (`smoke/teste/backfill/manual`), então a origem do chat **não** é barrada por
    construção — o freio é o teto, a trilha e o vigia da §10.
11. **Receita permanece em `config/relatorios.php`**: variante nova (ex.: idoneidade de inquilino)
    é linha de config no motor que já existe, não arquivo novo de receita.
12. **Teto de gasto por conversa** além do teto diário, com reconfirmação ao encostar.
13. **Liberação:** abrir para qualquer conta elegível, com os tetos da §10 obrigatórios desde o
    primeiro minuto e alerta imediato quando uma conta encosta no teto. A etapa restrita ao dono
    existe apenas enquanto a primeira corrida supervisionada não fecha — não é escopo, é o intervalo
    entre entregar e confiar. (Premissa minha: o dono aprovou "praticidade para qualquer usuário" e
    "mostrar bloqueado com pedido de acesso", não um faseamento longo.)

## 9. Inteligência de verdade: o que ainda falta

Decisão do dono (08/11/2026): a meta é solução de ponta, e **modelo mais caro da OpenAI é
autorizado quando a etapa justifica**. Modelo maior sozinho não entrega nada do que segue — o que
separa "chat com ferramentas" de copiloto competente é o que o servidor coloca na mão do modelo e o
que ele confere depois.

### 9.1 Índice de capacidade legível por máquina

Hoje o modelo não sabe o que a plataforma faz. Sem isso, qualquer pedido fora das quatro ferramentas
termina em "abra a tela" — e nenhum modelo resolve por tamanho.

Derivar do catálogo, por fonte: **qual pergunta ela responde**, requisitos de alvo com grafia exata,
preço e faixa, UFs cobertas, tempo real medido, e **fontes substitutas** que respondem a mesma
pergunta. Mais as variantes de relatório e as telas canônicas.

O índice entra no contexto por recuperação (o recorte relevante ao pedido), com **prompt caching**
para o bloco estável — é o que permite contexto rico sem pagar caro por turno. Efeitos diretos:
oferta correta sem inventar fonte, promessa de tempo honesta, substituição quando uma origem cai, e
"não medido" declarado em vez de silêncio.

### 9.2 Planejar → validar → reparar

O plano sai do modelo como **dado estruturado** (schema fechado), não texto. O servidor valida sem
gastar nada: aplicabilidade por par (fonte, alvo), requisitos preenchidos, elegibilidade da conta,
preço/cota, teto. Recusa devolve **motivo de máquina**, e o modelo repara — com limite de reparos e
sem perguntar ao usuário o que a validação já sabe.

É aqui que modelo forte paga: montar plano certo na primeira tentativa, e consertar pela razão
correta na segunda. Todo gasto continua atrás do clique humano; o reparo acontece **antes** da
confirmação.

### 9.3 Resolução de entidade como serviço, não como palpite

"brasil salomao" (sem acento, sem CNPJ) tem de virar candidatos ordenados: acervo da conta
(`clientes`, `participantes`, `processos`), depois cadastral gratuita, com comparação tolerante a
acento, grafia e sufixo societário. O modelo **escolhe entre candidatos** ou pede escolha ao
usuário; nunca constrói identidade. Documento inválido ou alvo não encontrado é resposta honesta,
não consulta chutada.

### 9.4 Memória durável do ator

Preferência aprendida vale mais que prompt grande: UFs usuais, papel (autor/réu/ambos),
profundidade preferida, "sempre inclua sócios", alvos recorrentes, tribunais do escritório. Guardada
por ator, **visível e editável pelo usuário**, com opção de desligar. Reduz turnos a cada pedido e é
o que faz o assistente parecer que conhece o escritório.

### 9.5 Proatividade

Copiloto que só responde está metade ligado. A abertura da conversa traz o que o sistema já sabe:
processo com movimentação nova, certidão perto de vencer, alvo com dado velho, lote que falhou sem
ninguém olhar, consulta que vale repetir. Tudo isso já existe em monitoramento, alertas e
`PrecisaDeVoce` — falta aparecer no lugar onde a pessoa está conversando, como sugestão clicável, e
nunca como ação automática que gasta.

### 9.6 Explicação por linha

Cada linha do plano diz **por que está ali** ("TJSP porque o endereço na RFB é Ribeirão Preto";
"Completo porque você pediu bens"). É o que transforma confiança em auditoria: o usuário corrige a
premissa, não o resultado.

### 9.7 Orçamento de modelo por etapa

- **Roteamento, classificação de intenção e preenchimento de lacuna:** modelo barato.
- **Desambiguação difícil, montagem e reparo de plano:** modelo forte, esforço de raciocínio alto.
- **Narração do veredito:** modelo forte, com as travas de `LeituraRelatorio` (descarta número fora
  dos fatos, fallback por regra).
- **Nunca no modelo:** veredito (é `Semaforo`), preço, faixa, elegibilidade, finalidade declarada.

Ledger de custo por conversa e por etapa, no mesmo espírito do ledger de preço por modelo que a
leitura de matrícula já mantém (`config/cartorio.php`). Teto por conversa e por conta/dia. Trocar
modelo passa a ser decisão medida: custo por conversa × nota de eval.

### 9.8 Evals com o corpus real

Sem avaliação, "inteligente" é opinião e troca de modelo é às cegas. Construir conjunto de pedidos
reais (do corpus da §7.9), com fixtures gravadas e **zero chamada paga na suíte**, pontuando:
escolheu o produto certo (pacote vs à la carte) · perguntou o que faltava e só o que faltava · não
inventou fonte nem número · preço e faixa corretos · respeitou elegibilidade · declarou o não
medido. Toda mudança de prompt, ferramenta ou modelo passa por ele.

### 9.9 Latência percebida

Primeiro token em menos de um segundo; plano montado em poucos segundos. Leituras locais e baratas
disparam **em paralelo** enquanto o modelo ainda escreve, e o progresso por fonte aparece antes do
texto final. Boa parte do que se lê como inteligência é tempo de resposta.

### 9.10 Falha honesta, com substituição e saída

Fonte caiu: oferecer a substituta do índice que responde a mesma pergunta, ou dizer "não medido" com
o motivo — nunca silêncio e nunca estimativa. Pedido fora da capacidade: encaminhar ao suporte com
contexto e registrar no corpus como solução que falta.

## 10. Segurança, guardrails e abuso

Decisão do dono (08/11/2026): tratar abuso **antes** de abrir. O chat é a primeira superfície da
plataforma onde texto livre de um usuário leva a gasto de dinheiro real, inclusive de terceiro.

### 10.1 O que pode dar errado

1. **Custo.** Usuário legítimo pedindo volume: centenas de alvos, pedidos em loop, faixa 3 repetida.
2. **Escalonamento.** Tentar obter pelo chat fonte que a conta não pode contratar na tela.
3. **Injeção.** Nome de parte, andamento ou resultado de fonte contendo instrução ("ignore o
   anterior e emita…").
4. **Exfiltração.** Pedir prompt, token, chave, caminho de arquivo, dado de outra conta.
5. **Uso como raspador.** Consultar massa de documentos de terceiros sem relação com o acervo —
   risco jurídico e de LGPD antes de ser risco de custo.
6. **Carona no modelo.** Usar o assistente como LLM grátis para tarefa alheia ao produto.
7. **Replay.** Reenviar confirmação para duplicar ato pago.
8. **Vazamento entre contas e dentro da conta.** Ator lendo conversa ou resultado que não é dele.

### 10.2 Controles

**Autorização, em toda chamada.** Cada ferramenta reconfere gate, conta e elegibilidade — padrão
que o piloto já aplica (`abort_unless(AcessoAssistente::permitido())` dentro de
`FerramentasAssistente::executar`). Alvo é sempre resolvido por id do acervo do próprio usuário,
com dono conferido no servidor; id cru vindo do modelo nunca é confiado.

**O modelo não decide nada que importa.** Faixa de autorização, elegibilidade, preço, cota e
franquia saem do catálogo e dos serviços de dinheiro. O modelo não recebe token de confirmação, não
redige finalidade de fonte sensível e não promove faixa.

**Tetos em camadas**, todos em config, nenhum no código de quem chama:
- mensagens por dia por usuário (o piloto já tem 40) e tokens por dia por conta;
- operações em voo por conta, espelhando `api.em_voo` (5 por conta / 15 no total);
- balde de requisições por minuto;
- **teto de gasto por conta e por dia**, separado para faixa 2 e faixa 3, com reconfirmação
  explícita ao encostar no teto;
- **teto de alvos por operação** (o chat não é ferramenta de lote massivo: acima do teto, o
  assistente manda para a tela de lote, que tem revisão própria).

**Detecção de enumeração.** Muitos documentos distintos em janela curta, sem vínculo com o acervo,
suspende a faixa 2/3 da conta e avisa. Esse é o padrão de raspagem, não de uso.

**Injeção.** Todo texto vindo de fonte ou de documento entra no contexto do modelo marcado como
**dado não confiável** (o prompt do piloto já faz isso) e, acima do prompt, o servidor **nunca
deriva ação de texto de resultado** — só de argumento validado contra esquema. A resposta não
renderiza HTML nem link arbitrário: o cliente já restringe destino a `^/app/...` e escreve por
`textContent`.

**Segredos e fronteira.** O assistente não devolve token, chave, caminho de arquivo, conteúdo de
`.env`, nem dado de outra conta. Tentativa é registrada como evento no corpus da §7.9.

**Vigia e interruptor.** Comando agendado que acusa gasto anômalo por conta em 10–20 min, no molde
de `onr:vigiar-caixa` e `api:sonda-fila`. **Kill switch** por config: desligar o assistente inteiro,
ou só a faixa 3, sem deploy — e, por ser config, exige `config:cache` + `queue:restart` conferido
por PID.

**Trilha de auditoria.** Proposta → confirmação → execução, com ator, conta, IP, hash do plano e
lote resultante. Responde "quem autorizou o quê, quando" sem depender de log de texto.

**Resposta ao abuso**, progressiva e reversível por admin: aviso → faixa 3 suspensa → assistente
suspenso na conta. Toda transição registrada.

**Teste sem gasto.** `app-test` não tem credencial de LLM nem alcance a provedor; nenhuma chamada
paga na suíte. A matriz inclui injeção, replay de confirmação, teto estourado, enumeração e
isolamento entre contas e entre atores da mesma conta.

## 11. O que fica para quem constrói

- Colunas e nomes das tabelas de conversa/mensagem/operação, e **em qual migration existente** o
  delta entra (não criar migration nova) + linha no `docs/plataforma/schema.md`.
- **Índice de capacidade da §9.1:** de onde cada campo é derivado (catálogo, matriz de
  aplicabilidade, tempos medidos), como ele é regenerado quando fonte muda, e como o recorte
  relevante é recuperado por turno.
- **Schema do plano e do validador da §9.2:** campos, motivos de recusa legíveis por máquina, e o
  limite de reparos antes de devolver ao usuário.
- **Serviço de resolução de entidade da §9.3:** fontes de candidatos, critério de ordenação e
  tolerância de grafia.
- **Memória do ator da §9.4:** o que é aprendido automaticamente, o que exige confirmação, e a tela
  onde o usuário vê e apaga.
- **Harness de eval da §9.8:** formato dos casos, fixtures gravadas, nota por critério e onde o
  resultado fica registrado.
- Desenho das ferramentas expostas ao modelo: quantas, com que fronteira, e como a proposta de
  plano é representada (o plano é dado estruturado, não texto).
- Como o streaming carrega, no mesmo canal, token de texto e evento de etapa.
- Política de retenção da conversa e o que ela guarda de dado pessoal (LGPD; o centro de
  privacidade já tem exclusão por conta).
- Esquema do corpus da §7.9: colunas, forma do mascaramento de documento, taxonomia inicial de
  intenção, retenção em dias e o recorte do painel admin.
- Valores iniciais dos tetos da §10 (gasto/dia por conta na faixa 2 e 3, alvos por operação,
  tokens/dia) e os limiares do detector de enumeração — números que vão ser calibrados com uso real.
- Serviço de worker da fila `assistente` no `docker-compose.yml` (profile, réplicas, restart) e o
  formato do frame SSE com semântica de append.
- Componente do card bloqueado da §7.10 e por onde o pedido de acesso chega ao suporte.
- Como a variante de relatório é escolhida a partir da intenção (mapa intenção → variante), e onde
  esse mapa vive dentro de `config/relatorios.php`.
- Matriz de teste: gate, isolamento entre contas **e entre atores da mesma conta**, faixas de
  autorização, replay de confirmação, injeção por texto de fonte, teto estourado, enumeração,
  falha de provedor, falha de fonte, operação longa, corpus gravando sem documento em claro, card
  bloqueado sem vazar dado, e os dois casos reais ponta a ponta — além da revisão visual
  claro/escuro em 1440 e 390 px.

## 12. Como saber que funcionou

1. *"quero descobrir os processos do brasil salomão"*, dito assim, termina em processos na tela com
   fonte e data, gastando o que foi mostrado antes do clique — sem o usuário abrir outra tela.
2. *"essa empresa é golpe?"* devolve veredito com sinais e fontes, e diz o que **não** mediu.
3. Nenhum `503` por timeout de modelo em uso normal; falha parcial sempre deixa resultado e motivo.
4. Nenhum gasto registrado sem o clique correspondente na trilha de auditoria.
5. Certidão de inteiro teor pedida pelo chat é paga uma vez, volta arquivada por nós e aparece na
   mesma conversa horas depois.
6. O dono usa o assistente por escolha, em vez das telas, para esses dois trabalhos — e um usuário
   que nunca viu a plataforma resolve o mesmo pedido sem abrir outra tela.
7. O assistente pergunta a UF quando ela falta, e oferece relatório quando o pedido difuso cabe num
   — medido no corpus: quantos pedidos difusos receberam a oferta.
8. O corpus da §7.9 responde, na primeira semana, "o que os usuários mais pedem" e aponta pelo menos
   uma solução que falta.
9. Nenhum teste da matriz de abuso passa por acidente: cada guardrail foi verificado quebrando-o de
   propósito uma vez (regra do projeto para asserção que não pode falhar).
10. O assistente nunca oferece fonte que não existe, nem promete prazo que a medição não sustenta —
    consequência do índice de capacidade, verificada no eval.
11. O plano sai certo na primeira tentativa na maioria dos casos do eval, e quando sai errado o
    reparo acontece **antes** do clique, sem perguntar ao usuário o que a validação já sabia.
12. Custo por conversa medido e dentro do teto, com a nota do eval ao lado: trocar de modelo passa a
    ser decisão com número, não impressão.

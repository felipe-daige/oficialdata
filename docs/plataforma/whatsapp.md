---
status: em-andamento
atualizado: 2026-12-17
owner: felipe
tags: [whatsapp, evolution, chat, comercial, suporte]
---

## Navegação compartilhada de Comunicação — 19/10/2026

- [x] Inbox usa o mesmo cabeçalho, abas e superfícies de Clientes novos/Funil/Novidades (`x-comunicacao.pagina`). Altura acompanha o cabeçalho real, inclusive no celular. `initWhatsapp` volta a ligar o nó restaurado pelo SPA com guarda por elemento; cleanup encerra SSE/observers e invalida respostas pendentes de lista/conversa. Rascunho por ator/conversa preservado apenas na memória da aba.

Log: 19/10/2026 — [Estrutura e navegação SPA de Comunicação](perfil-marketing.md#estrutura-compartilhada-de-comunicação--19102026), sem envio a contatos reais nesta revisão.

## Navegação compartilhada de Comunicação — 19/10/2026

- [x] Inbox usa o mesmo cabeçalho, abas e superfícies de Clientes novos/Funil/Novidades (`x-comunicacao.pagina`). Altura acompanha o cabeçalho real, inclusive no celular. `initWhatsapp` volta a ligar o nó restaurado pelo SPA com guarda por elemento; cleanup encerra SSE/observers e invalida respostas pendentes de lista/conversa. Rascunho por ator/conversa preservado apenas na memória da aba.

Log: 19/10/2026 — [Estrutura e navegação SPA de Comunicação](perfil-marketing.md#estrutura-compartilhada-de-comunicação--19102026), sem envio a contatos reais nesta revisão.

## CADDI (Alexandre) — negociação em 27–28/10/2026

- [x] Software house contábil (lead 639, `alexandre@caddi.com.br`, pedido de teste em 22/10, sem conta).
  Conversa64. Quer, no sistema próprio, Situação Fiscal RFB (PDF do e-CAC), CND RFB e PDF da IE.
  Situação Fiscal recusada: indicado o Integra Contador do SERPRO, com o Termo de Autorização
  (procuração fica com a contabilidade) como hipótese a confirmar com eles
  ([catálogo SERPRO](../provedores/serpro/catalogo.md)). Objeção de preço (100 clientes).
  Proposta enviada (mensagem1004, lida): 7 dias de CND RFB + IE grátis e 100 consultas das demais
  certidões; depois R$ 0,99 por CND/IE sem mensalidade (~R$ 198/mês para 100 clientes). Custo médio
  em 60 dias: `cnd_federal` R$ 0,29, `sintegra` R$ 0,22. ⚠️ CND e IE ainda não estão na API
  (prometidas sem custo de desenvolvimento) e R$ 0,99 sem mensalidade exige acordo personalizado.
- [x] 28/10/2026 — Sem resposta desde 27/10, enviado texto aprovado pelo responsável: retorno sobre o
  material, 15 min na quinta (10h ou 15h) ou sexta, e cadastro em `/cadastro` para liberar o teste.
  Mensagem1104, ator1, `delivery_ack` às 15:42 UTC. Aguardando resposta e criação da conta.
- [x] 28/10/2026 — Ele aceitou quinta 29/10 às 15h e levantou o custo: um cliente deles tem 300
  empresas e um lote "estouraria o limite mensal". Resposta aprovada: reunião confirmada (link a
  enviar), R$ 0,99 sem teto mensal, lote de 300 = 600 consultas, CND federal vale 180 dias
  (`config/certidoes.php`) e pedido de estimativa de volume para preço por faixa. Mensagem1124,
  ator1, 22:19 UTC. Para a reunião: `cnd_federal` em 30 dias teve 611 (sem emissão online) em ~1
  de cada 6 alvos; API limita 5 consultas em voo por conta (`api.em_voo`).

Log: 2026-10-28 — CADDI: proposta CND/IE a R$ 0,99 enviada em 27/10; retomada para marcar reunião.
Log: 2026-10-28 — CADDI: reunião marcada para 29/10 às 15h; respondida a dúvida de custo por volume.

## Djalma Garcia — resposta em 20/10/2026

- [x] Lead sem conta vinculada perguntou sobre pesquisas de CAR de produtores rurais. Resposta aprovada pelo responsável, sem repetir o nome: `car_imovel` e `car_demonstrativo`, ambas exigem o número do CAR (CPF sozinho não localiza), e pedido de volume. Sem preço, porque o valor exibido não foi medido. Envio por `WhatsappController::enviar`, ator1, conversa54, mensagem800, com `delivery_ack` em 20/10 às 16:17:46 UTC, sem leitura confirmada; sem reenvio ou anexo.

- [x] Depois da pergunta sobre custo (801) e da mensagem do responsável oferecendo catálogo (803), enviada a resposta de preço aprovada: R$ 2,99 por consulta CAR sem assinatura; nos planos, CAR dentro da cota mensal (15/35/100/320), sem custo adicional. Mensagem804, `delivery_ack` em 20/10 às 16:21:55 UTC. ⚠️ Promessa comercial ainda sem suporte no sistema: `EscadaPlanos::ordinaria()` exclui CAR (custo R$ 0,20/0,24 > `planos.reserva_ordinaria` R$ 0,05), então um assinante pagaria o preço com desconto. Ajustar antes de ele assinar. → 20/10: `car_imovel` migrou para o WFS próprio (R$ 0) e entrou em `planos.ordinarias` (commit 8303d71d); `car_demonstrativo` segue fora da cota até sair da revenda.

- [x] 21/10/2026 — Com as duas APIs do CAR provadas, enviados com aprovação do responsável: texto dos planos (cota mensal valendo na plataforma e na API, um plano por linha), portfólio `GERAL__SEM-FONTES-PRIVADAS__Portfolio-OficialData__2026-10-21.pdf` (seção de API corrigida) e o texto com os links das docs `car-imovel`/`car-demonstrativo` e o caminho cadastro → liberação → token → saldo, sem recarga mínima. Mensagens840/841/842 com `delivery_ack` às 05:10 UTC. Aguardando o e-mail do cadastro para liberar a API.
  Conferido em 27/10: `entregue_em` gravado nas três (05:10 UTC). O `server_ack` que a coluna
  `status_entrega` mostra é regressão do webhook (ack atrasado sobrescreve entrega/leitura), não falha.

- [x] 27/10/2026 — Sem resposta nem cadastro desde 21/10, enviada retomada aprovada pelo responsável:
  links das duas APIs do CAR, R$ 2,99 sem plano e, nos planos, CAR dentro da cota sem débito de saldo,
  inclusive pela API (conferido em `ExecutarLoteAvulsoService`: a cota vale no canal API desde 16/10),
  mais a lista dos quatro planos e o caminho cadastro → liberação → token. Mensagem956, enviada como
  ator1 por `WhatsappController::enviar`, `delivery_ack` às 10:16 UTC. Aguardando resposta.

Log: 2026-10-20 — Respondida a dúvida de Djalma sobre consultas do CAR e enviado o preço (avulso R$ 2,99; plano = dentro da cota).
Log: 2026-10-27 — Retomado o contato com Djalma sobre o CAR; destacado que nos planos a consulta sai de graça dentro da cota.

## Alessandro Luis Ferres — resposta em 19/10/2026

- [x] Resposta expressamente autorizada pelo responsável: informado que não temos informações sobre o telefone da Construtora Ubiratan nem o contato deles. Envio por `WhatsappController::enviar`, ator1, conversa53, mensagem781, em19/10 às15:28:10UTC, com ID confirmado pela Evolution; sem reenvio ou anexo.

Log: 2026-10-19 — Respondida a pergunta de Alessandro sobre o contato da Construtora Ubiratan.

## Germano — retorno em 19/10/2026

- [x] Histórico conferido: proposta e PDFs757–761 constavam lidos em18/10 às22:42:40UTC, sem nova resposta. Responsável aprovou dois textos separados: “Bom dia!” e retorno sobre os comparativos, condição R$109/mês para três CPFs e três CNPJs semanais e convite para esclarecer cobertura/funcionamento. Envio por `WhatsappController::enviar`, ator1, conversa46, mensagens775/776 com `delivery_ack` em19/10 às13:50:50UTC, sem leitura confirmada nessa conferência. Sem novos anexos, reenvio ou ativação de plano. Recibo privado `assets-privados/comercial/propostas-historicas/germano/GERMANO__WhatsApp-retorno-2026-10-19.json`.

- [x] 27/10/2026 — Sem resposta desde 19/10. Último toque aprovado pelo responsável: pergunta se avaliou o
  monitoramento dos três CPFs e três CNPJs, oferta de deixar configurado (busca inicial + verificação
  semanal) e abertura para ajustar cobertura ou valor. Mensagem957, ator1, conversa46, `delivery_ack`
  confirmado minutos depois. Sem anexo, sem oferta grátis.

- [x] 28/10/2026 — Ele respondeu (mensagem1100, 13:23 UTC): "Bom dia, tudo bem? Consegue melhorar esses
  valores?". Primeira resposta desde 17/10. Antes de dar número, o responsável aprovou perguntar o USO:
  se o aviso de ação nova vai ser guardado/apresentado a alguém ou é decisão interna dele. A resposta
  decide o mecanismo — certidão oficial (documento com fé pública) ou acompanhamento no sistema do
  tribunal —, e os dois foram oferecidos no texto sem pedir que ele escolha a implementação.
  Mensagem1102, ator1, conversa46, enviada às 14:59 UTC por `WhatsappController::enviar`, ID
  `3EB03800E0D076D81ED191` confirmado pela Evolution. Sem saudação (pedido do responsável), sem anexo,
  sem número e sem desconto prometido.

  Custo medido antes de responder, contra o ledger `provedor_custos` (60 dias), não contra
  `advocacia.custo_medido_captcha` — a tabela de referência carimba R$ 0,06 em todo robô com captcha e
  superestima: a média real é R$ 0,0100 no e-SAJ, R$ 0,0151 no eproc e R$ 0,0100 na certidão SAJ. No
  mesmo sistema, **certidão e consulta custam igual**; a certidão TJSP fecha o ciclo a R$ 0,01 pelo
  caminho próprio (`protocolo_direto` = true nos dois provedores, provado em
  `certidao_tjsp_civel_direta`: 4 chamadas, R$ 0,04). Para os 6 documentos, varredura semanal nacional:
  R$ 71,55/mês no pacote inteiro, dos quais **R$ 55,77 (78%) são as 9 processuais ainda na InfoSimples**
  — TSE, TRF2, TRF5, MP-SP inquérito civil, CARF, COMPROT, CADE, CVM e CNJ SEEU, todas de nicho e
  nenhuma tribunal estadual. Sem elas: R$ 15,77/mês pela consulta, R$ 8,05/mês pela certidão. A R$ 109
  a oferta atual rende +10%, abaixo do piso de 20% (`margem_minima_pct`); com o recorte, +83%.
  Pendências levantadas e não executadas: tirar as 9 de nicho da varredura periódica, apurar por que a
  revenda ainda é escolhida nas 11 certidões que já têm gêmea própria (`certidao_tjsp_falencias` rodou
  10× a R$ 0,24 contra 3× a R$ 0,01 da direta), desligar os 3 restos fora da vitrine
  (`tjsp_primeiro_grau`, `tjsp_segundo_grau`, `tjrj_eproc_processos`, R$ 8,44 em 60 dias) e conferir a
  matriz PF/PJ das certidões (ele tem 3 CPF e 3 CNPJ). Vigilância por certidão **não existe**:
  `VigilanciaPartes` é travada em `FonteProcessual` em 7 pontos.

Log: 2026-10-19 — Enviadas ao Germano a saudação e a mensagem de retorno aprovadas, em duas mensagens e com entrega confirmada.
Log: 2026-10-27 — Último toque ao Germano sobre o monitoramento de partes (mensagem957).
- [x] 28/10/2026 — Ele respondeu (mensagem1105, 16:02 UTC): "Eu preciso do que for mais rápido. Se
  identificar a distribuição do processo, eu preciso saber o número e tribunal para ação interna minha".
  Isso descarta a certidão como produto: ele não quer o documento, quer velocidade e o número para agir.
  Fica a consulta processual, que já entrega número + tribunal + grau — **sem obra nova**. Proposta
  enviada com aprovação do responsável em três faixas, para os 6 documentos (3 CPFs e 3 CNPJs),
  mensalidade fixa: **R$ 89** semanal em tudo · **R$ 99** TJSP todo dia útil e semanal nos demais ·
  **R$ 189** a cada 3 dias em tudo. Mensagem1110, ator1, conversa46, 16:49 UTC, ID
  `3EB07C85844AF0F55754A3`. Sem anexo e sem fidelidade. O texto também abre o ecossistema
  (movimentações, prazos e audiências, cálculos, organização por cliente/pasta, publicações por OAB em
  forma condicional) sem citar preço de plano, para não competir com a decisão de ritmo.

  **Ele nunca falou de cadência** — a semanal foi nossa, na 758/759. Daí as três faixas em vez de uma
  oferta: a pergunta do ritmo virou escolha comercial. 🔴 **Escada completa NÃO foi oferecida de
  propósito:** publicar 39/49/69 (15, 30 e 60 dias) entregaria a quem acabou de pedir desconto um corte
  de R$ 38/mês que ele não pediu — o custo quase não cai com a cadência lenta, então o ganho cai com o
  preço. A faixa é estreita e a mais barata é R$ 89.

  Três correções de custo medidas nesta sessão, todas contra `provedor_custos` (60 dias):
  (1) a **diária conta dias ÚTEIS (~21)**, não 30 — `verificacoesNoMes()` usa
  `CalendarioForense::diasUteisNoMes()`, e com isso "tudo diário" custa R$ 76,48/mês e não R$ 110,79;
  (2) o **TJBA saiu do pacote** — 8 sistemas, R$ 0,140 por documento, os mais caros da carteira própria,
  e ele nunca citou a BA; sem ele o pacote é de 38 fontes e 18 tribunais (15 estaduais, incluindo o DF,
  mais TRF1/TRF4/TRF6), a R$ 0,468 por documento por varredura;
  (3) margem de 70% é **piso, nunca teto** — com imposto+gateway de 15% o teto absoluto é 85%, então
  exigir 70% equivale a custo ≤ 15% do preço. Nas cadências lentas a margem passa de 70% sozinha, e
  baixar preço para "bater 70%" destruiria receita (60 dias a 70% = R$ 12 de preço e R$ 8 de ganho,
  contra R$ 82 de ganho a R$ 99). Onde 70% não cabe: 3 dias exige R$ 189 e diária exige R$ 510.
  Resultado das faixas enviadas: R$ 63,49 (71,3%) · **R$ 69,99 (70,7%)** · R$ 132,18 (69,9%).

  Mercado conferido no mesmo dia: a **Judit** faz o mesmo produto (monitoramento de novas ações por
  CPF/CNPJ/OAB/termo) a R$ 6–7 por documento/mês, **mas só dentro de plano Enterprise de R$ 500 ou
  R$ 1.000/mês**; o "ilimitado" da **Jusfy** (R$ 47/117/227) é por OAB do próprio advogado, não por
  parte de terceiro; o **Escavador** (R$ 2,50–3,30/processo/mês) exige o número do processo, que é
  justamente o que ele quer descobrir. Ninguém vende descoberta por parte no varejo nesse volume — as
  faixas de R$ 89–189 não são caras, são a única porta de entrada.

  Cadências suportadas: **1, 3, 7 e 30 dias** (`VigilanciaPartes::precos()`, config
  `monitoramento_processos.vigilancia_parte.precos`). 15 e 60 dias foram pedidos pelo responsável e
  **não foram implementados**: 15 é config puro (a chave do array é a cadência, a validação segue por
  `Rule::in`, `verificacoesNoMes(15)` já devolve 2); 60 exige código, porque
  `max(1, (int) floor(30/$dias))` devolve **1** para 60 e trataria dois meses como um mês — preço igual
  ao mensal e tela prometendo varredura que não acontece. Conserto é float no retorno, os três pontos
  que multiplicam por ele e o rótulo. Decisão de preço e de escopo ainda pendente com o responsável.

- [x] 28/10/2026 — Escopo real declarado por ele (mensagens1112/1117/1118/1119): **TJSP, TRT2 e TRT15**
  com pesquisa de processos novos todo dia útil e semanal nos outros; **movimentações dos processos
  localizados**; cíveis e reclamações trabalhistas; e a pergunta se dá para monitorar Procon, SUSEP e
  CEJUSC. Proposta final aprovada pelo responsável em três ritmos, 6 documentos, 25 processos de
  acompanhamento inclusos: **R$ 139** (SP todo dia útil, outros semanal) · **R$ 99** (tudo semanal) ·
  **R$ 69** (tudo a cada 15 dias). Mensagem1121, ator1, conversa46, 17:44 UTC, ID
  `3EB02FCEEA0FF568FC1B9F`. Margens 70,9% · 70,3% · 75,2% (ganho de R$ 98,59 · R$ 69,59 · R$ 51,92).
  A quinzenal subiu de R$ 49 para R$ 69 por decisão do responsável: a R$ 49 o custo cai só R$ 8 contra
  R$ 50 de preço, então o piso barato financiava desconto com dinheiro nosso e era o número que um
  pedido de desconto tende a escolher.

  🔴 **Descoberta trabalhista por CPF/CNPJ não existe por consulta processual.** Medido: as 44 fontes
  `trt*_pje_consulta_api` e a `trt_processos` (InfoSimples) têm `aceitaBuscaPorDocumento() = false`, e
  por isso `VigilanciaPartes` não as escolhe (`cobreDestinoPorDocumento` filtra pela mesma pergunta). O
  endpoint `/processos/consultaterceiros` do PJe-JT **aceita** `cpfParte`/`cnpjParte`/`nomeParte`, mas
  devolve `400 SJT-004` sem login e a rota do SPA tem `canActivate` — é gate de autenticação, não
  ausência de índice. O caminho vendido é a **CEAT** (`ceat_trt_direta`, robô próprio, R$ 0,015), que
  lista as ações em andamento por documento. ⚠️ A CEAT resolve por REGIÃO: SP tem dois TRTs (TRT2 = 46
  municípios da Grande SP e Baixada; TRT15 = os outros 599), a fonte recusa chutar e por isso as duas
  regiões são duas chamadas — foi o que o texto prometeu.

  🔴 **DJEN por nome foi avaliado e REJEITADO para este caso**, apesar de ser grátis e nacional: ele
  traz publicação, não distribuição (ação nova pode só aparecer semanas depois, ou nunca sem
  intimação), casa por nome e não por documento (nome comum e variação de razão social erram para mais
  e para menos), o item não traz CPF/CNPJ para confirmar identidade, e volume alto viraria ruído para o
  cliente e custo de confirmação para nós. Fica como aposta separada e sinal extra, nunca como base. O
  `DjenClient` hoje só manda `numeroOab`; o filtro por parte não foi medido.

  **Procon, SUSEP e CEJUSC: nenhuma fonte** (busca no registry por procon, susep, cejusc, consumidor,
  bacen, anatel, aneel e ans devolveu zero). O texto diz que estamos **estudando a viabilidade**, sem
  prazo — compromisso assumido com o cliente, registrado no backlog.

  Custos por varredura dos 6 documentos (ledger 60d): TJSP e-SAJ dois graus R$ 0,120 · CEAT TRT2+TRT15
  R$ 0,180 · outros 16 tribunais R$ 2,688 · movimentações de 25 processos R$ 0,375.

  🔴 **Duas obras ficam devendo se ele fechar:** a **CEAT recorrente** (o motor de vigilância só aceita
  `FonteProcessual`, então certidão não roda em ciclo — ou programa, ou alguém roda a varredura
  trabalhista à mão) e a **cadência de 15 dias**, que ainda não existe em
  `monitoramento_processos.vigilancia_parte.precos`.

Log: 2026-10-28 — Germano pediu desconto; perguntado o uso do alerta antes de dar valor (mensagem1102), com o custo real das fontes medido no ledger.
Log: 2026-10-28 — Germano escolheu velocidade e número do processo; proposta de R$ 89/99/189 por ritmo enviada (mensagem1110), com TJBA fora do pacote e 70% de margem como piso.
- [x] 28/10/2026 — Ele perguntou se as certidões de TRT2 e TRT15 são diárias (mensagem1122, 18:43 UTC).
  Confirmado que sim no plano de R$ 139 (todo dia útil, junto com o TJSP), e que nos outros dois elas
  acompanham o ritmo do plano; oferecida também a mistura (trabalhista diário, resto semanal), que
  custa R$ 17,04 e renderia R$ 101,11 a R$ 139 (72,7%). Mensagem1123, ator1, conversa46, 19:07 UTC, ID
  `3EB09A32394E68ACE4186B`. A CEAT diária já estava no custo da faixa: 2 regiões × 6 documentos ×
  R$ 0,015 × 21 dias úteis = R$ 3,78/mês.

Log: 2026-10-28 — Escopo fechado (TJSP/TRT2/TRT15 + movimentações, cível e trabalhista); proposta de R$ 139/99/69 enviada (mensagem1121), trabalhista pela CEAT porque nenhum TRT busca por documento.
Log: 2026-10-28 — Confirmado a ele que TRT2/TRT15 são diários na faixa de R$ 139 (mensagem1123); spec da CEAT recorrente escrita em `docs/superpowers/specs/2026-10-28-vigilancia-por-certidao-ceat-design.md` (local).

## Nelson Assouf — retomada em 27/10/2026

- [x] Lead de matrícula por endereço na região de Campinas (16/10: prometido piloto do mapa ONR). Conta
  630 já criada, API liberada e token `consultas:todas` gerado em 16/10, usado uma vez, zero consultas,
  saldo R$ 0. Texto aprovado pelo responsável: pesquisa prévia, visualização e inteiro teor prontos na
  plataforma e na API (conferido em `CatalogoApisProprias::abertaPara` para a conta 88), busca por
  endereço em desenvolvimento, lembrete de que as consultas de cartório pedem saldo e oferta de ajuda na
  integração. Mensagem958, ator1, conversa44, `delivery_ack` às 10:36 UTC.

Log: 2026-10-27 — Atualizado o Nelson sobre as APIs do registro de imóveis e oferecida ajuda na integração.

## Diego Simas — decisão em 27/10/2026

- [x] Não retomar. Ele pede certidão estadual de TJ pela API a R$ 0,20–0,30; a InfoSimples custa
  R$ 0,24–0,28 por chamada (TJSP sai por ela), então o preço não fecha. Decisão do responsável.

Log: 2026-10-27 — Diego descartado: preço-alvo abaixo do custo da revenda.

## Henrique Fernandes — retomada em 27/10/2026

- [x] App de avaliação imobiliária, 50+ corretores, quer API de cartório; respondeu "Fechou" aos planos
  em 22/10. Conta 99 sem API liberada e sem consultas. Texto aprovado: pergunta sobre os planos, oferta
  de liberar a API hoje para testar pesquisa prévia, visualização e inteiro teor, e pergunta de como
  o app chega ao imóvel (endereço, matrícula ou CPF) — inteiro teor/visualização pedem matrícula e
  cartório, e a busca por endereço não existe ainda. Mensagem959, ator1, conversa61.

Log: 2026-10-27 — Retomado o Henrique com oferta de liberar a API.

## Jonatas Soares — retomada em 27/10/2026

- [x] Advogado que usava Assertiva; recebeu em 13/10 planos personalizados de investigação e oferta da
  semana do Comercial. As 5 fontes de localização já estavam liberadas na conta 81 desde 13/10, zero
  consultas. Texto aprovado: pergunta sobre a conversa com os sócios e oferta de **uma semana do
  Investigação 50 sem custo** (o Comercial não cobre investigação na cota). Se aceitar: assinatura
  `investigacao_50` a R$ 0 com fim em 7 dias pela ficha admin. Mensagem960, ator1, conversa37, lida.

Log: 2026-10-27 — Oferecida ao Jonatas uma semana do Investigação 50 sem custo.

## Marvin (n-sights) — em espera desde 27/10/2026

- [ ] Depositou R$ 1.000 no cartão em 08/10 e usou só R$ 40 (6 lotes pela tela, no mesmo dia). API
  liberada em 08/10, mas nenhum token gerado. Lembrete adiado pelo responsável até o crédito do cartão
  liberar para depósito na ONR. Texto pronto: visualização e inteiro teor agora na API + token ainda
  não gerado (`/app/apis/tokens`) + oferta de ajuda.

## Status de entrega só avança — 27/10/2026

- [x] 🔴 A Evolution entrega os acks de `messages.update` fora de ordem, e
  `WhatsappWebhookController::tratarAtualizacaoStatus` gravava o último que chegava: um `SERVER_ACK`
  atrasado devolvia ao "um tique" mensagem já entregue ou lida. Medido em 27/10: 91 de 92 mensagens em
  `server_ack` tinham `entregue_em`, e a leitura da conversa do Djalma concluiu errado que 840–842 não
  chegaram. Agora `ORDEM_STATUS` (`enviada` < `server_ack` < `delivery_ack` < `read` < `played`) só
  deixa avançar; status fora da lista grava como antes. `entregue_em`/`lida_em` sempre foram
  confiáveis — para auditar entrega, ler as colunas de data, não a do status.
- [x] Dados corrigidos pelas próprias datas: 46 mensagens → `read` (tinham `lida_em`), 83 →
  `delivery_ack` (tinham `entregue_em`); zero `server_ack` restantes. Lista anterior guardada fora do
  repositório. Teste: `tests/Feature/Whatsapp/StatusEntregaTest.php`.

Log: 2026-10-27 — Status de entrega do inbox deixou de andar para trás; 129 mensagens corrigidas.

## Oferta "15 consultas grátis por 14 dias" — 27/10/2026

- [x] Aprovada pelo responsável para os 23 leads com conta que nunca responderam à boas-vindas.
  Dois textos: "ainda não teve a chance de testar" (quem nunca consultou ou é de outubro) e "desde que
  você usou a plataforma em setembro" (quem consultou em setembro). Mensagens961–983, ator1, uma a
  cada 35–70 s, 10:56–11:15 UTC. Entregues 21; sem entrega na conferência: Artur (conv56) e Giovani
  (conv15). Excluídos: parceiros com acordo (Cecilia/Brasil Salomão, Rodrigo/UTAM), conta de teste
  (conv55), contato de 26/10 (conv64) e conversas pessoais/família.
- [ ] Ativar **só para quem responder**: acordo personalizado na ficha admin, mensalidade R$ 0,
  `termina_em` = +14 dias, benefícios `escada_ordinarias: true` + `consultas_inclusas_mes: 15`, rótulo
  próprio. `assinatura:expirar-personalizados` encerra no prazo. O acordo parte das capabilities do
  Comercial — conferir na 1ª ativação que cota, desconto acima dela e cartório (fora da cota) saem
  como prometido.

Log: 2026-10-27 — Oferta de 15 consultas grátis enviada a 23 leads parados (961–983).

## Victoria Suica — envio em 19/10/2026

- [x] Responsável autorizou liberação das cinco fontes privadas para user564/conta45 e envio de três textos aprovados, seguido do catálogo sem preços de19/10 e portfólio geral com fontes privadas de15/10. `AdminAcaoService::definirFontesSensiveis`, ator1, auditoria125; cinco acessos relidos e confirmados, sem alterar preço, saldo ou assinatura.
- [x] Tentativa inicial interrompida antes da reconexão: a primeira mensagem foi recusada com HTTP500 `Connection Closed`; GET `connectionState` confirmou `close`. Nenhuma conversa vinculada ao lead foi criada, nenhum ID de mensagem confirmado e nenhum PDF enviado. Histórico conferido novamente na retomada abaixo, para evitar duplicação. Textos aprovados nesta sessão; arquivos em `assets-privados/comercial/catalogo-consultas-20261019-sem-preco.pdf` e `assets-privados/comercial/portfolio-atual/GERAL__COM-FONTES-PRIVADAS__Portfolio-OficialData__2026-10-15.pdf`.

- [x] Após o responsável reconectar, `connectionState=open` e ausência de conversa confirmadas. Enviadas as três mensagens na divisão aprovada, seguidas dos dois PDFs, uma única vez, pelos serviços existentes, ator1, conversa52, mensagens770–774 às13:42:37–42UTC. Cinco mensagens com `delivery_ack` às13:42:39–43UTC, sem leitura confirmada. Liberação anterior preservada (auditoria125), sem novo ajuste de acesso. Abordagem registrada automaticamente no marketing. Sem reenvio da tentativa recusada; temporários removidos após envio.

Log: 2026-10-19 — Cinco fontes privadas liberadas à Victoria; após reconexão, três textos e dois PDFs enviados na conversa52 (770–774).

## Atualização vigente — 09/10/2026

- [x] 19/10/2026 — Retorno do incidente de falhas autorizado pelo responsável a Gabriel (conversa48), por `WhatsappController::enviar`, ator1: dois textos aprovados (MTE de 5 CNPJs e CND PI corrigidos; MG/RS restritas ao contribuinte; PE pendente pela pausa da InfoSimples; CND Federal 611 em dois CNPJs) e seis PDFs (5 MTE + CND PI). Mensagens787–794 às 23:32–23:33UTC; PDFs com `delivery_ack`, textos em `server_ack` na conferência. Complemento aprovado em seguida (histórico atualizado), mensagem795 com `delivery_ack`. Sem reenvio. [Incidente](../provedores/sefaz-estaduais/README.md#incidente-gabriel--pe-mg-e-rs--19102026).

- [x] 18/10/2026 — Resposta expressamente autorizada a Gabriel Felipe Mees (conversa48), por `WhatsappController::enviar`, ator1: seleção de UFs disponível a todos, inclusive no cadastro novo; solicitado e-mail da conta anterior antes da exclusão. Mensagem763 com `delivery_ack`, entregue às22:35:37UTC, sem leitura confirmada. Sem reenvio, anexo ou exclusão de conta.

- [x] 18/10/2026 — Envio expressamente autorizado a Germano (conversa46), por `WhatsappController::enviar`, ator1: três textos aprovados e dois PDFs comerciais SP/cobertura ampliada, com lista dos 18 tribunais/34 combinações de vigilância e preços personalizados de R$49/109/179 para 3/6/10 documentos semanais. Mensagem inicial destaca muitas certidões judiciais e foco de expansão para todos os tribunais/graus/esferas, sem afirmar cobertura integral atual. IDs757–761 com `delivery_ack` às21:58:56–58UTC, sem leitura confirmada, reenvio ou ativação de acordo. Recibo privado `assets-privados/comercial/propostas-historicas/germano/GERMANO__WhatsApp-envio-2026-10-18.json`.

- [x]18/10/2026 — Resposta expressamente autorizada a Gabriel Felipe Mees (user632/conversa48) por `WhatsappController::enviar`, ator1: opção de CND Estadual fora da sede liberada, com passos alvo→fonte→UFs→conferir/confirmar. Mensagem756 com `delivery_ack`, entregue em18/10/2026 20:31:45UTC; sem confirmação de leitura, sem reenvio ou anexo. Verificação prévia do histórico não encontrou resposta duplicada. [Implementação](../produtos/consulta-cnpj/fluxo-por-alvo.md#acompanhamento-multi-uf-em-cards--18102026).

- [x] 16/10/2026 — Envio manual autorizado ao Nelson (user630/conta88/conversa44) por `WhatsappController::enviar`, ator1: liberação da Pesquisa Prévia CPF/CNPJ e Visualização, passos de termos/token/saldo e melhoria do PDF. Mensagem716 com `delivery_ack`, sem reenvio ou anexo com dados de terceiros. Trava de primeiro depósito dispensada só nessas duas fontes, auditoria109. [Escopo e recibo](../provedores/onr/smokes.md#2026-10-16--nelson-dispensa-do-primeiro-depósito-e-aviso).

- [x] 13/10/2026 — Envio manual autorizado ao lead Jonatas (user623, conversa37), em resposta a "sistema igual Assertiva": comparativo em texto + catálogo sem preço (`catalogo:pdf --sem-preco`) como documento, pelo mesmo fluxo de `WhatsappController::enviar` com `enviada_por=1`. IDs337/338 com `delivery_ack`, sem reenvio; lead respondeu "bom" (339) e a terceira mensagem (fora do catálogo sob pedido + reunião para dúvidas) saiu revisada como 340. Depois do pedido de preços/pacotes, proposta enxuta de 2 páginas (planos + preço acima da cota por plano, medido pela fórmula de cobrança) saiu como 366/367; ressalva sobre Empresarial/plano personalizado como 368; após "vou falar com meus sócios", oferta de uma semana de teste do Comercial R$ 899 como 371; planos de investigação personalizados (R$ 99/R$ 149, só no PDF, sem plano criado no sistema) + condição de parceiro como 372/373. Recibo `assets-privados/comercial/propostas-historicas/jonatas/JONATAS__Jonatas-WhatsApp-envio-2026-10-13.json`.

- [x] 10/10/2026 — Envio manual explicitamente autorizado do PDF comercial/API a Marvin (conta79, user620, conversa33) via `AvisoWhatsappService` e `EvolutionWhatsappService`, com mensagem separada sobre token/primeiro uso/60req-min. Dois IDs confirmados333/334 e `delivery_ack`, sem reenvio. Recibo privado `assets-privados/comercial/propostas-historicas/marvin/MARVIN__Marvin-WhatsApp-envio-2026-10-10.json`; cópias temporárias no container removidas após envio.

- [x] Pedidos de trial disparam `AvisarPedidoTrialAdminJob` após commit para 5567999844366. Mensagem administrativa de novo pedido com link à fila; somente após ID confirmado grava`_aviso_admin_em`. Job único, três tentativas com backoff; usuário/deleção ou confirmação existente não reenviam. Sem mensagem automática ao solicitante e sem teste real nesta entrega.


# WhatsApp (Evolution)

## Caixa de mensagem expansível — 18/10/2026

- [x] O campo de resposta cresce com a digitação, colagem e quebras de linha, desde 64px até
  30% da altura visível (teto de260px). Acima do limite, o próprio campo rola; ao apagar o texto
  ou confirmar o envio, a altura diminui. Botão Enviar permanece na base, com área de44px.
- [x] Rascunho restaurado e resposta rápida recalculam a altura. Alterações de largura e da
  janela visível também recalculam; observer e listeners são removidos ao sair pelo SPA.
- [x] Chromium desktop/celular claro/escuro com aplicação real e PostgreSQL isolado: digitação,
  texto longo, redução, troca de conversa/rascunho e envio com falha/recuperação. Transporte
  Evolution simulado; nenhum envio a contatos reais. Runner `tests/Browser/Admin/whatsapp-composer.mjs`;
  evidências em `assets-privados/whatsapp-composer-20261018/`.

Log 18/10/2026 — Caixa de resposta passa a acompanhar o tamanho da mensagem, com limite adaptado
à janela; revisão visual e regressões de envio/layout móvel no ambiente isolado.

## Identidade do contato e envio — 18/10/2026

- [x] `pushName` de mensagem `fromMe=true` identifica o operador; nunca substitui
  `nome_perfil` do interlocutor. Criação por saída ignora esse nome e consulta o perfil do destinatário.
  Apelido salvo continua soberano em `rotulo()`. Importação de histórico aplica a mesma regra.
- [x] `whatsapp:importar-historico --somente-nomes` audita agenda e mensagens recebidas já
  persistidas; `--aplicar` corrige só `nome_perfil`, preservando apelidos e histórico. Executado
  em18/10: oito correções, segunda conferência zero; nenhum envio/importação de mensagens.
- [x] Texto permanece no composer quando o envio falha; só limpa após sucesso e se não foi
  editado durante a requisição. Rascunhos por ator/conversa ficam somente na memória da aba por
  30min, sem storage persistente. Seleção descarta respostas atrasadas e preserva rascunho.
- [x] Revisão de contraste, navegação e escrita do inbox concluída no aceite
  administrativo. Testes novos: `IdentidadeContatoTest`; E2E `E14` usa HTTP simulado na borda e
  gravação real em PostgreSQL isolado, incluindo erro/recuperação e anexo.

Log 18/10/2026 — Corrigida identidade indevidamente trocada pelo último remetente; recuperação
idempotente dos nomes e revisão do envio/rascunho no âmbito do redesign administrativo.

Canal de WhatsApp integrado ao painel — chat ao vivo (suporte/comercial) hoje; funis/disparos e
chatbot são fase 2, ainda não iniciada.

## Ligações dentro do painel — 15/10/2026

**Estado: não implementado.** O usuário confirmou que deseja ligar e atender no painel com
microfone/fone do computador, usando o número da empresa. Hoje utiliza somente WhatsApp Business
no celular conectado por QR Code; não possui integração Cloud API informada nesta sessão.
**Restrição confirmada:** o mesmo número deve continuar funcionando simultaneamente no aplicativo
oficial do telefone. Uma migração que retire esse uso não atende ao pedido.

- [x] Verificação somente de leitura na produção: `evolution-api` usa a imagem
  `evoapicloud/evolution-api:v2.3.7`, pacote 2.3.7 e Baileys `7.0.0-rc.9`.
  Na implementação Baileys de `offerCall()`, o método apenas retorna
  `{id: '123', jid, isVideo, callDuration}`. Não inicia ligação nem transporta áudio.
  O mesmo comportamento consta no [código da versão 2.3.7](https://github.com/EvolutionAPI/evolution-api/blob/2.3.7/src/api/integrations/channel/whatsapp/whatsapp.baileys.service.ts).
- [x] `artisan route:list --path=whatsapp --except-vendor` confirma 12 rotas, sem controle de
  ligações. O cliente Laravel não possui método de voz e o webhook só trata mensagens/acks.
  A configuração de ambiente consultada contém somente a integração Evolution; nenhum valor
  de credencial foi registrado nesta investigação. Nenhuma ligação ou mensagem foi efetuada.
- [ ] Definir e habilitar um provedor de voz que preserve o aplicativo do telefone. A Calling API oficial exige
  configuração do número e webhook próprios ([contrato publicado pelo Serpro](https://whatsapp.serpro.gov.br/api-docs/guia-rapido/como_configurar_chamadas_voz/)).
  A documentação vigente do [Gupshup sobre coexistência](https://partner-docs.gupshup.io/docs/co-existence-closed-beta-phase)
  informa que Calling API não é suportada nesse modo. Portanto, não presumir que adicionar
  Cloud API mantendo o aplicativo no mesmo número resolva as chamadas; verificar elegibilidade,
  impacto no atendimento e custos antes de alterar a conexão atual. Com a exigência de manter o
  aplicativo, esse caminho não está validado para o pedido.
- [x] Alternativa localizada: a [Wavoip](https://wavoip.com/) anuncia voz no navegador com vínculo
  por QR Code usando o número existente. A Evolution 2.3.7 possui um conector separado de
  `offerCall()`: `useVoiceCallsBaileys`, embutido no bundle, conecta a
  `https://devices.wavoip.com/baileys` quando `wavoipToken` está preenchido. Assim, a ausência de voz
  em `offerCall()` não significa ausência de toda possibilidade de integração na Evolution.
  `GET /settings/find/{instance}` em produção respondeu 200: `wavoipToken` vazio e `rejectCall=false`
  (somente presença/booleanos consultados; nenhum token exibido ou configuração alterada).
- [ ] Validar Wavoip com conta/token de teste, condições comerciais e áudio bidirecional mantendo
  o telefone conectado. O [conector público atual](https://github.com/wavoip/voice-calls-baileys)
  exige Baileys `7.0.0-rc13` e patch próprio, enquanto a imagem instalada usa `7.0.0-rc.9` com
  conector embutido de outra versão: não instalar o pacote atual nem presumir compatibilidade.
  O caminho QR Code é uma integração não oficial, mesmo mantendo o aplicativo oficial no celular;
  o provedor passa a participar do transporte de voz. Ainda não contratado, habilitado ou homologado.
- [ ] Após validar o contrato e o acesso ao provedor: implementar iniciar/atender/recusar/encerrar,
  áudio WebRTC no navegador, permissão de microfone, estado por chamada e exclusão entre agentes,
  eventos autenticados e autorização pelo acesso ao inbox. Segredos permanecem no servidor.
- [ ] Homologar chamadas reais de entrada/saída com alvo de teste definido, falhas de rede e
  reconexão; revisar desktop/celular nos temas claro/escuro. Teste simulado não prova áudio real.

**Dependência atual:** acesso e habilitação de uma integração com voz real no número da empresa.
Manter o aplicativo oficial no celular faz parte do escopo; a investigação da Wavoip permanece
pendente de acesso e teste real. Nenhuma funcionalidade de ligação foi publicada.

## Infra (fora do `docs/` versionado — fica no host)

Evolution API roda **fora** do compose do app, em `/root/evolution/docker-compose.yml`
(local ao host, não versionado):

| Serviço | Container | Nota |
|---|---|---|
| API | `evolution-api` | `evoapicloud/evolution-api:v2.3.7` (pinado). Domínio `evo.oficialdata.com.br`, rede `traefik-public` (compartilhada com `oficialdata-app-1`) |
| Redis (cache interno da Evolution) | `evolution-redis` | `redis:7-alpine` |
| ~~Manager~~ | ~~`evolution-manager`~~ | **Removido em 2026-09-22** — build community quebrado (4 patches manuais no `Dockerfile.manager`, `npm install -g evolution-manager` sem versão). O `v2.3.7` já traz manager embutido em `/manager`; `manager.oficialdata.com.br` agora é `redirectregex` (Traefik, label em `evolution-api`) pra `evo.oficialdata.com.br/manager/` |

**Instância ativa:** `OficialData WA Business` (Baileys — WhatsApp Web não-oficial, decisão
consciente de aceitar risco de ban; número já em uso antes de conectar, então herdou 113
mensagens/1.390 contatos históricos). Login do manager embutido: Server URL
`https://evo.oficialdata.com.br` + API Key (a mesma de `EVOLUTION_API_KEY`).

🔴 **Baileys convive com o app oficial do celular.** Se alguém responder pelo telefone em vez do
painel, o evento chega no webhook como `fromMe=true` — é esperado, não é bug.

**Quem responde pelo aparelho fica dono da conversa** (2026-09-22). O aparelho está com o Felipe, e
resposta dada por ele não passa pelo painel: `enviada_por` nasce vazio e a conversa ficava "sem
dono" mesmo tendo sido atendida. O webhook agora carimba `enviada_por` e, se a conversa ainda não
tiver `atribuido_a`, atribui a quem está com o telefone — `WHATSAPP_DONO_TELEFONE_EMAIL` no `.env`
(`services.evolution.dono_telefone_email`), hoje `felipedaige@gmail.com`. Conversa que JÁ tem dono
não é roubada: quem assumiu no painel continua responsável. Variável vazia = ninguém é atribuído,
que é o comportamento anterior. A separação entre "resposta pelo celular" e "eco da mensagem que o
painel acabou de gravar" é o `wasRecentlyCreated` do `updateOrCreate` — a do painel já tem autor.

🔴 **Conversa criada por mensagem NOSSA quebrava o webhook em 500** (achado e corrigido em
2026-09-22, ao cobrir o caso acima): `localizarOuCriarConversa` não passava `nao_lidas`, então o
objeto recém-criado ficava com o atributo `NULL` em memória e o `update` seguinte gravava `NULL`
numa coluna `NOT NULL` — **a mensagem se perdia**. Só aparecia quando a conversa nascia de um
`fromMe` (responder pelo celular a um número novo), porque com mensagem recebida o `+ 1` mascarava
o `NULL`. O `create` agora passa `'nao_lidas' => 0` explicitamente; não voltar a confiar no default
do banco para coluna que é lida logo depois.

## Contrato Laravel

- `config/services.php` → `evolution`: `base_url` (`http://evolution-api:8080`, rede interna —
  mais rápido que o domínio público pra chamada servidor→servidor), `api_key`, `instance`,
  `webhook_secret`, `webhook_base_url` (default `http://oficialdata-app-1` — ver 🔴 abaixo),
  `dono_telefone_email`. Vars no `.env`: `EVOLUTION_API_URL`,
  `EVOLUTION_API_KEY`, `EVOLUTION_INSTANCE`, `EVOLUTION_WEBHOOK_SECRET`,
  `EVOLUTION_WEBHOOK_BASE_URL` (opcional), `WHATSAPP_DONO_TELEFONE_EMAIL`.
  ⚠️ `.env` é bind-mount de ARQUIVO e `config/` é cacheado:
  mexer em qualquer uma exige `docker compose --profile worker up -d --force-recreate app worker
  scheduler` + `config:cache` nos cinco containers. **O recreate do `worker` derruba a escala para
  1** — subir de volta com `--scale worker=3`.
- `App\Services\Whatsapp\EvolutionWhatsappService` — cliente HTTP. `enviarTexto()`,
  `configurarWebhook()` (idempotente, roda de novo só reafirma), `buscarPerfil()`
  (`POST /chat/fetchProfile`) e `buscarPerfilComercial()` (`POST /chat/fetchBusinessProfile`) —
  ver seção "Modal de perfil" abaixo.
- `POST /api/whatsapp/webhook/{secret}` (`WhatsappWebhookController`) — segredo **no path**
  (token opaco, `hash_equals`), não em header: a Evolution não assina o corpo como o Mercado
  Pago assina. Eventos tratados: `messages.upsert` (mensagem nova, `fromMe` true ou false),
  `messages.update` (ack entrega/leitura). `connection.update` chega mas não é persistido ainda.
- Grupo (`@g.us`) e status/broadcast são descartados no webhook — fora de escopo do inbox 1:1.

🔴 **O webhook é registrado no endereço INTERNO do app, nunca no domínio público** (corrigido em
2026-09-22). O host tem `127.0.0.1 oficialdata.com.br` no `/etc/hosts` e o DNS do Docker repassa,
então DENTRO do contêiner da Evolution o domínio resolve pro loopback DELA: toda entrega morria em
`connect ECONNREFUSED 127.0.0.1:443`, 10 tentativas por mensagem, 173 falhas em 6 h e **nenhuma
entrega desde que o webhook existe**. Medido: `node dns.lookup('oficialdata.com.br')` dentro do
contêiner devolve `127.0.0.1`; `POST http://oficialdata-app-1/api/whatsapp/webhook/{secret}` da
rede `traefik-public` devolve `200`. É a mesma razão que já valia pro `base_url` — só faltava o
sentido de volta.

⚠️ **O sintoma engana: enviar pelo painel funcionava.** Envio é o Laravel chamando a Evolution
(sentido que sempre usou endereço interno); o que estava morto era só a volta — mensagem recebida,
ack de entrega e resposta dada pelo celular. Parecia "webhook só de envio", era webhook sem
entrega. Diagnóstico honesto começa em `docker logs evolution-api | grep sendData-Webhook`, não no
código do controller.

**Verificar o que está registrado hoje:** `GET /webhook/find/{instance}` na Evolution (apikey no
header) — devolve `url`, `enabled` e `events`. Reafirmar é `configurarWebhook()`, idempotente.

**Mensagem perdida por webhook fora do ar se recupera:** a Evolution guarda tudo no banco dela, e
`php artisan whatsapp:importar-historico` reconcilia por `remote_message_id` (idempotente). A
correção de 2026-09-22 recuperou assim 9 mensagens do dia.

## Anexos (imagem, áudio, vídeo, documento) — 2026-09-22

🔴 **O binário nunca é nosso. Nada é gravado no disco do servidor** (decisão do Felipe: "não quero
nada pesando o disco do servidor, não gaste espaço de armazenamento"). `GET
/app/whatsapp/{conversa}/midia/{mensagem}` (`WhatsappController::midia()`) é **proxy em
streaming**: pede os bytes à Evolution (`EvolutionWhatsappService::baixarMidia()` →
`POST /chat/getBase64FromMediaMessage`), decodifica em memória e repassa. Sem `Storage::put`, sem
coluna de caminho, sem job de limpeza. Não reintroduzir cache em disco sem decisão explícita — a
Evolution já guarda o arquivo, guardar de novo é pagar duas vezes pelo mesmo byte.

**Zero migration, zero coluna nova.** Nome, mimetype, tamanho, duração e miniatura saem do
`payload` jsonb que o webhook já grava — `ExtratorMensagem::midia()` os lê. Medido contra a
produção em 2026-09-22: áudio devolve `audio/ogg; codecs=opus` com `seconds`, documento devolve o
`fileName` real, e os bytes baixados batem exatamente o `fileLength` declarado (72.126 e 1.642.489).

**A miniatura é o que paga a feature.** O WhatsApp embute um `jpegThumbnail` de poucos kB dentro do
próprio `imageMessage`/`videoMessage`/`documentMessage`. A bolha desenha o preview a partir dele
(`data:` URI), então **abrir uma conversa com 26 áudios e 3 PDFs baixa ZERO bytes**. Por isso o
`<audio>` nasce sem `src` e o `<img>` nunca aponta pra rota: o binário só é buscado no clique.

| Tipo | Bolha | Clique |
|---|---|---|
| imagem / vídeo / sticker | miniatura embutida (ou caixa clicável, se o payload não trouxer) | abre o original em aba nova, `inline` |
| áudio | botão "Ouvir · m:ss" | o JS troca por `<audio controls>` com o `src` preenchido na hora |
| documento | nome + tamanho | baixa com `attachment` e o nome real |

⚠️ **Áudio do WhatsApp é ogg/opus: Safari não toca.** Chrome, Firefox e Edge tocam. Consertar
exigiria transcodificar com ffmpeg no servidor — fora do escopo e gasta CPU. O player avisa em
texto no `error` em vez de ficar mudo. ⚠️ **Cada abertura re-baixa** (é o preço de não guardar):
`Cache-Control: private, max-age=3600` deixa o cache do NAVEGADOR segurar dentro da sessão.

**Envio de anexo:** o mesmo `POST /{conversa}/enviar`, agora `multipart`. `corpo` e `arquivo` são
`required_without` um do outro — mandar só arquivo é o caso comum, e `required` no corpo recusaria
isso. 🔴 **Áudio sai por `POST /message/sendWhatsAppAudio`, nunca por `sendMedia`**: pelo segundo
ele chega como anexo de clipe, não como bolha de voz. Como esse endpoint não tem campo de legenda,
a legenda de um áudio vai numa mensagem de texto à parte em vez de sumir calada. `CatalogoMidia`
traduz MIME → `tipo` da bolha → `mediatype` da Evolution num lugar só. Teto de 64 MB
(`MAX_UPLOAD_KB`); arquivo de 0 byte é recusado com 422 antes de chamar a origem, porque a Evolution
aceita `media: ""` e entrega uma bolha quebrada no celular do cliente.

**Sem gravador de voz no navegador** (decisão de escopo, 2026-09-22): o `MediaRecorder` grava
webm/opus e o WhatsApp quer ogg/opus, então viraria anexo de arquivo ou exigiria ffmpeg. Anexar um
áudio já gravado funciona e cobre o caso.

🔴 **A bolha tem GÊMEO**: `partials/midia.blade.php` (primeiro load, servidor) e `renderMidia()` em
`public/js/whatsapp.js` (troca de conversa e chegada por SSE). Mesmo acordo da topbar — mudou a
marcação num lado, mude no outro. O play do áudio é **delegado** no `#wa-mensagens`, nunca por
botão: as bolhas são recriadas a cada evento do SSE e listener por botão vazaria.

⚠️ **A bolha recém-enviada ainda não tem metadados.** A resposta do envio não traz o `message` cru,
então `payload` nasce só com a chave; o eco do webhook chega logo depois e o `updateOrCreate` do
`WhatsappWebhookController` reescreve o payload COMPLETO na mesma linha (casa por
`remote_message_id`). É de lá que a miniatura e o nome aparecem.

## Dados

`whatsapp_conversas` + `whatsapp_mensagens` — ver
[`schema.md`](schema.md#whatsapp-evolution) pro contrato de colunas. `apelido` e `notas` entraram
em 2026-09-22 (editando a migration original, como manda o CLAUDE.md, + `ALTER TABLE ... ADD COLUMN
IF NOT EXISTS` manual na produção, porque a migration já tinha rodado). Vínculo com
`clientes`/`participantes` é **best-effort por telefone**, cruzando todos os tenants (é inbox
interno da OficialData, não uma feature por conta de cliente).

🔴 **`telefone_e164` é NULLABLE — contato com `@lid` não traz telefone no chat.** ⚠️ Desde
2026-09-22 ele pode ser RECUPERADO pelo gêmeo da agenda (ver "Telefone de um `@lid`" abaixo); o
parágrafo seguinte descreve por que o CHAT não tem o número, que segue valendo. Desde o
rollout de 2025 o WhatsApp esconde o número por trás de um "Linked ID" opaco
(`33286130807031@lid`, não `5511999999999@s.whatsapp.net`) até de quem já conversa com o contato —
e o REGISTRO `@lid` de `findContacts` também não traz o número (o gêmeo de jid clássico traz, mas é
outra linha da agenda, casada por foto/nome). Medido no backfill de 2026-09-22: **4 dos
5 chats da instância eram `@lid`**, só 1 tinha JID clássico. `EvolutionWhatsappService::jidTemTelefone()`
é o gate — trata o dígito antes do `@` de um `@lid` como telefone produziria um BR "válido" (14
dígitos, `TelefoneBr::canonico` devolve como veio) que não é ninguém, e o vínculo por sufixo em
`ResolvedorContato` combinaria por acaso com um cliente/participante real. Efeito em cascata:
`resolverContato`/`ResolvedorContato` pula (retorna `[null,null]`) e o envio (`WhatsappController::enviar`)
manda pelo `remote_jid` cru em vez do telefone canônico quando `telefone_e164` é null (não
testado com número real ainda).

**Nome do contato:** `findChats` só traz `pushName` quando a ÚLTIMA mensagem tem um (e vem "Você"
quando essa última foi nossa) — fonte fraca. A agenda sincronizada (`findContacts`,
`EvolutionWhatsappService::buscarContatos()`) tem nome sempre que existe e é a fonte preferida no
backfill. No webhook (mensagem nova, conversa ainda não existe), quando o `pushName` do payload
vem vazio, `WhatsappWebhookController::localizarOuCriarConversa` chama `buscarPerfil()` (fetchProfile,
best-effort — falha de rede loga e segue sem nome/foto, NUNCA perde a mensagem) e usa o `name` de
lá como fallback. Contato sem nome em nenhuma das fontes fica "Contato sem nome" na tela — testado
contra a instância real em 2026-09-22 (um `@lid` sem `pushName`, sem `findContacts` e sem `name` no
`fetchProfile`: dado não existe em lugar nenhum, não é bug). **Tela já cai pro telefone formatado
antes de "Contato sem nome"** quando `telefone_e164` existe (`lista.blade.php`/`thread.blade.php`) —
só falta telefone mesmo pra contato `@lid` (ver abaixo).

## Acesso

`/app/whatsapp` (rota confirmada em produção em 15/10/2026) é protegida por
`EnsureWhatsappAcesso` → `User::podeAcessarWhatsapp()`:

- **Padrão:** `is_admin` ou `perfil = marketing` já entra, sem nenhuma linha.
- **Override pessoa a pessoa:** `whatsapp_agentes` (`WhatsappAgente`). `ativo=false` revoga um
  admin/marketing específico; `ativo=true` libera alguém fora do padrão. Sem linha, vale só o
  padrão. O dono ajusta quem quiser, de qualquer perfil.

## Respostas rápidas

`whatsapp_respostas_rapidas` (`WhatsappRespostaRapida`) — `user_id` null = global (5 seeds em
`WhatsappRespostaRapidaSeeder`, idempotente por `atalho`), preenchido = pessoal do agente. Ainda
sem tela de gestão — hoje só existe via tinker/seeder.

**`{nome}` é trocado pelo primeiro nome de QUEM ESTÁ ATENDENDO** (o ator, nunca o dono da conta),
em `WhatsappController::respostasRapidasDoAgente()`. O texto é global e a assinatura é de cada um;
resolver no backend (e não no JS) mantém a regra num lugar só e faz o agente ler no dropdown
exatamente o que vai enviar. Cadastro sem nome cai em "a equipe" — `{nome}` cru nunca chega ao
cliente. É o único placeholder que existe: qualquer outro fica literal.

⚠️ **Tom das mensagens: sem emoji, frase de gente.** Os 5 textos foram reescritos em 2026-09-22 (os
originais tinham 🙂/🙌) e migrados em produção só onde o corpo ainda era exatamente o semeado —
corpo diferente significa que alguém editou à mão, e sobrescrever apagaria esse trabalho. O
placeholder vai SEM artigo ("aqui é {nome}", não "aqui é o {nome}"): a mesma resposta serve a
agentes de qualquer gênero.

## Testado em 2026-09-22

Webhook validado com payload sintético (`messages.upsert` → conversa + mensagem persistidas,
telefone canonizado certo, preview/`nao_lidas` atualizados) e removido depois. `configurarWebhook()`
rodado contra a instância real — Evolution confirmou o registro (`webhookByEvents=false`, 3
eventos). Envio de texto (`enviarTexto`) ainda **não testado** com número real.

## Modal de perfil (clique no nome/telefone da thread)

Clicar no cabeçalho da conversa (`#wa-thread-perfil-btn`) abre `<x-modal id="wa-modal-perfil">`
(design system padrão) com foto, nome, telefone, recado/status e badge de conta comercial —
`GET /app/whatsapp/{conversa}/perfil` (`WhatsappController::perfil`), que chama `buscarPerfil()`
AO VIVO (nunca cache — foto/recado podem ter mudado) e atualiza `foto_perfil_url` se a Evolution
devolver uma foto nova.

Conta comercial (`isBusiness`) ganha um segundo passo, `buscarPerfilComercial()`
(`POST /chat/fetchBusinessProfile`): categoria, descrição, endereço, site, e-mail e horário de
funcionamento — é o que o app do WhatsApp mostra de um número desconhecido, e é a informação mais
útil que existe sobre quem chega sem cadastro. Só roda quando `fetchProfile` marcou `isBusiness`:
conta pessoal devolve `{"isBusiness": false, "message": "Not is business profile"}` e a chamada só
atrasaria a abertura do modal. `business_config` vem um item por dia com os horários em MINUTOS
desde a meia-noite (540 = 09:00); dias consecutivos com a mesma faixa são agrupados numa linha
("Seg a Sex · 09:00 às 18:00") em `EvolutionWhatsappService::horariosLegiveis()`.

### Ficha escrita à mão: apelido, telefone e notas

`PATCH /app/whatsapp/{conversa}/ficha` (`salvarFicha`) grava `apelido`, `notas` e `telefone_e164`
nas colunas de mesmo nome. Existe porque há contato que **nenhuma API identifica**: `@lid` sem
`pushName` (o campo vem com o próprio dígito do lid), sem foto, sem perfil comercial e sem gêmeo na
agenda — provado nas seis portas abaixo. Quem está com o aparelho vê o número no app e o traz pra cá.

- **Só toca o campo que veio no corpo** (`$request->has()`): o modal pode salvar um campo só, e um
  `update` cego apagaria os outros dois. String vazia apaga de propósito (vira `null`).
- **Telefone informado refaz o vínculo** (`ResolvedorContato`), que é o ganho real de anotá-lo — mas
  só sobrescreve quando ENCONTRA algo: apagar um vínculo manual porque a busca não achou nada seria
  perder a classificação de quem veio antes.
- Validação no backend com a regra `App\Rules\TelefoneBr` (a mesma dos formulários), nunca só no JS.
- 🔴 **`WhatsappConversa::rotulo()` é a fonte ÚNICA do nome na tela** — apelido > `nome_perfil` >
  telefone formatado > "Contato sem nome". Lista, cabeçalho da thread, modal e o JSON de
  `mensagens()` bebem dela; a regra já esteve escrita de três jeitos e o apelido teria de ser somado
  nos três. A busca da lista procura em `apelido` junto de `nome_perfil`/`telefone_e164`, senão o
  contato anônimo — justamente quem ganha apelido — não seria encontrado.
- O modal é `x-modal-painel` (e não `x-modal`) porque passou a ter formulário e rodapé com ação:
  é o esqueleto que o design system exige para caixa que pede decisão.

### Telefone de um `@lid`: a agenda tem, o chat não

**O número real EXISTE — garimpado na agenda, não no chat** (`resolverTelefoneDeLid()`). Nenhuma
porta de API entrega o mapeamento direto: `fetchProfile` devolve `numberExists=true` (só confirma
que o lid é válido), `whatsappNumbers` devolve o próprio lid no campo `number`, e as 56 mensagens
recebidas persistidas têm no payload apenas `key.{id,fromMe,remoteJid}` — zero campo de telefone.

O que funciona é o **gêmeo na agenda**: a mesma pessoa costuma constar em `findContacts` num
SEGUNDO registro, com jid clássico. Medido em 2026-09-22: dos **1.391 contatos, 1.334 são
`@s.whatsapp.net` e só 57 são `@lid`**. O casamento é pelo ARQUIVO da foto de perfil
(`594392823_..._n.jpg` é o mesmo objeto no servidor do WhatsApp; só `oh`/`oe` da URL giram) e, como
reserva, pelo `pushName` exato — **match único obrigatório nos dois**, senão devolve `null`
(telefone errado vincularia o atendimento ao cadastro de outra pessoa).

Resolvido nos 3 chats `@lid` que tinham gêmeo, e o Felipe Daige vinculou sozinho ao `clientes#578`:

| Chat `@lid` | Telefone descoberto |
|---|---|
| `281251671978230@lid` | `67991234567` |
| `100296562876468@lid` | `19999515773` |
| `233526565810372@lid` | `75998942865` |
| `33286130807031@lid` | — (não está na agenda: desconhecido de verdade) |

Roda em dois pontos, e o resultado é **persistido** em `telefone_e164` com o vínculo
(`ResolvedorContato`) refeito na hora: no webhook, quando a conversa nasce (já nasce vinculada), e
no modal de perfil, para o que já estava no banco sem telefone. `findContacts` é a agenda inteira
(~1.400 registros), então `contatosBrutos()` cacheia por 5 min — `buscarContatos()` do backfill
bebe da mesma fonte.

Tudo isso funciona pra contato `@lid`: é o único jeito de conseguir foto, recado e ficha comercial
desses contatos, já que `findContacts`/`findChats` não trazem nada disso.

## Painel `/app/whatsapp`

- `WhatsappController` (`index`, `lista`, `mensagens`, `perfil`, `enviar`, `stream`) + view
  `autenticado/whatsapp/index.blade.php` (lista + thread, partials `lista`/`thread`/`bolha`) +
  `public/js/whatsapp.js`.
- Lista: **avatar é a foto de perfil** (`foto_perfil_url`) com as iniciais por baixo como reserva —
  a URL do WhatsApp expira (`oe=` na querystring), então a `<img>` leva `onerror="this.remove()"` e
  as iniciais reaparecem sozinhas, sem imagem quebrada e sem JS de página. O rótulo é
  `nome_perfil` → **telefone formatado** → "Contato sem nome", nessa ordem. A foto é gravada pelo
  webhook (conversa nova), pelo modal de perfil e pelo backfill (`buscarFotosContatos()`).
- Lista: filtros `todas` (Abertas) · `minhas` (Minhas) · `sem_dono` (**"Aguardando você"** — o
  rótulo diz o que se espera de quem lê, não o estado do registro) · `resolvidas`, busca por
  nome/apelido/telefone. **Cada aba mostra a contagem** (`contagensPorFiltro()`, uma passada só com
  `FILTER` do Postgres); zero fica `invisible` em vez de sair do DOM, pra o JS reexibir sem
  remontar o chip. ⚠️ Mudou um filtro em `listaConversas()`, mude a contagem junto — número que não
  bate com a lista que abre é pior que não ter número. Foi por isso que `minhas` passou a excluir
  `resolvida`: é fila de trabalho, e o contador crescia para sempre.
- 🔴 `GET /app/whatsapp/lista` devolve **JSON** (`{html, contagens}`), não HTML puro: as abas vivem
  FORA do `#wa-lista` (o campo de busca está entre elas e a lista, e recriá-lo apagaria o que está
  sendo digitado), então o contador precisa vir junto ou congela enquanto a lista atualiza sozinha.
  Troca de conversa é 100% via JS (`data-wa-abrir`, sem `data-link`) — fora do roteamento SPA de
  propósito, pra não perder a conexão SSE a cada clique.
- Envio (`enviar`) atribui a conversa a quem responde (`atribuido_a`) se ainda não tinha dono —
  claim implícito, sem botão "assumir" separado.
- Tempo real: SSE em `/app/whatsapp/stream`, cache `whatsapp:inbox:versao` bumped tanto pelo
  webhook (`WhatsappController::bumpVersao()`) quanto pelo envio manual.
- Respostas rápidas: `<template id="wa-respostas-rapidas-data">` injeta o JSON no HTML, JS monta o
  `<select>`. Inserção é sempre no fim do texto (não substitui o que já tinha sido digitado).
- Descoberta: aba "WhatsApp" em `autenticado/marketing/partials/nav.blade.php`, item na SIDEBAR do
  chapéu `marketing` (`autenticado/partials/sidebar.blade.php`, com badge = conversas não lidas) e
  entrada no Ctrl+K (`PaletteRegistry`, gate `whatsapp`).
  🔴 **`/app/whatsapp` não mora sob `/app/marketing`** (gate é `EnsureWhatsappAcesso`, mais largo que
  `EnsureMarketing` — cobre override de `whatsapp_agentes` fora do padrão admin/marketing), mas
  `User::chapeuParaCaminho()` mapeia o caminho pro MESMO chapéu `marketing`, então admin (que herda
  `podeAcessarMarketing()`) vê a sidebar dedicada ali também — não existe uma 3ª árvore só pra esta
  tela. Efeito colateral aceito: quem tem acesso só via `whatsapp_agentes` (fora do padrão
  admin/marketing) cai no chapéu `cliente` — vê o menu normal do produto, não a sidebar dedicada,
  mas a PÁGINA continua acessível.
- **Dentro do console admin** (chapéu `admin`, `/app/admin/*`) a sidebar é por GRUPO
  (`App\Support\AdminNav::grupos()`), não por tela — por isso o item lá é um grupo próprio
  (`mensageria`, rótulo "WhatsApp", `filhos: []`, igual "Visão Geral") em vez de nascer dentro de
  outro grupo. `href` foge do padrão `/app/admin/*` de propósito: clicar nele SAI do console pro
  chapéu `marketing` — `AdminNav::grupoDoCaminho()` nunca marca esse grupo como ativo (só considera
  caminho `/app/admin/*`), o que é o comportamento certo.

## 🔴 O número que sai para a Evolution PRECISA do `55` (achado em 2026-09-24)

**Todo envio para contato com telefone guardado morria em 400, e o painel não contava.**
`TelefoneBr::canonico()` devolve DDD+número **sem** o código do país por desenho (o `55` é do
LINK — está no docblock de `linkWhatsapp()`), e esse canônico cru ia direto para a Evolution.
Medido com `POST /chat/whatsappNumbers`, que é **leitura e não gasta envio**:

| enviado | resposta |
|---|---|
| `67991234567` | `exists:false` |
| `5567991234567` | `exists:true`, jid `556791234567@s.whatsapp.net` |

⚠️ **O sintoma enganava de novo:** responder funcionava nos chats `@lid` — 4 dos 5 da instância —,
porque ali `enviar()` cai no `remote_jid` e jid passa cru. Só quebrava quem tinha telefone.

A correção mora em **`EvolutionWhatsappService::destino()`**, ponto único dos três endpoints de
envio: quem tem `@` passa cru (jid), o resto vira `55` + canônico, e o que não tem forma de
telefone brasileiro volta como veio. Não normalizar número em chamador nenhum — era a regra em dois
lugares que deixou o `55` de fora.

### E falhar passou a ser barulhento

🔴 **`enviar()` gravava a bolha mesmo quando a origem recusava**: `['key']['id'] ?? Str::uuid()`
inventava um id, marcava `status_entrega = enviada` e respondia **200**. Quem atendia via a
mensagem na tela sem que nada tivesse saído — pior que erro, porque ninguém reenvia o que parece
entregue. No log de produção de 2026-09-24 isso aparece como `POST /app/whatsapp/7/enviar` → 200
com um `falha ao enviar texto` status 400 na mesma linha do tempo.

Hoje `postDeEnvio()` é o único lugar que decide, e lança `EnvioWhatsappException`
(`daResposta()` traduz `exists:false` para "Este número não tem WhatsApp"; o resto vai genérico e
técnico só no log). Ele exige `key.id` — **não** `key.remoteJid`, que os envios de mídia nem sempre
trazem e de que só quem CRIA conversa precisa. Os dois controllers convertem em erro de formulário
(`errors.corpo`), que o `whatsapp.js` já mostra. Testes: `tests/Feature/Whatsapp/DestinoEnvioTest.php`
e `EnvioFalhaTest.php`.

## Nova conversa pelo próprio inbox (2026-09-24)

Antes só havia duas portas: responder quem escreveu primeiro, ou abordar um **lead** pelo botão do
painel de marketing. Falar com um número que não é lead de ninguém não tinha caminho.

- **`GET /app/whatsapp/contatos?q=`** (JSON) — `App\Services\Whatsapp\BuscaContatosService`. Três
  fontes, nessa ordem de confiança: conversa existente → agenda do aparelho (`findContacts`, cache
  de 5 min) → base (lead, cliente, participante). Dedup pelo **telefone canônico**: quem chega
  primeiro define `origem` e `nome`, quem chega depois só preenche buraco — é assim que a linha da
  conversa acaba carregando o `lead_id` e a ficha abre ao lado sem uma segunda busca. Mínimo de 2
  caracteres (a agenda tem ~1.400 registros e o modal busca a cada tecla) e teto de 20.
  🔴 **A base é gateada por `podeAcessarMarketing()`**, não pelo gate da rota: `EnsureWhatsappAcesso`
  cobre override por `whatsapp_agentes`, e quem não abre a ficha de um lead não varre a base inteira
  por busca. Contato `@lid` da agenda fica de fora — sem telefone, seria um destino que só pode falhar.
- **`POST /app/whatsapp/iniciar`** — `telefone` + `corpo` + `apelido?`. Antes de enviar chama
  `numeroExiste()` (leitura, não gasta envio): `exists:false` recusa com a frase certa em vez de um
  erro genérico depois. 🔴 **Fail-open**: `null` (origem fora do ar) segue para o envio — a checagem
  é conveniência, não autoridade, e o envio agora erra alto sozinho.
- **"Salvar contato" é o `apelido`**, e só. A agenda do aparelho **não tem API de escrita**
  (Baileys não expõe; a Evolution só lê `findContacts`), então o nome digitado vira `apelido`, que
  é a fonte nº 1 de `WhatsappConversa::rotulo()` e já aparece na lista, na thread e na busca. Uma
  chamada sem apelido nunca apaga o que já estava anotado.
- **`App\Services\Whatsapp\IniciarConversaService`** é a regra ÚNICA de "abordagem que cria
  conversa" — `iniciarComLead()` passou a delegar para ele. Enquanto morava dentro do controller,
  abrir a segunda porta significava copiar a invariante do `key.remoteJid`, do `nao_lidas` explícito
  e do registro de `ContatoMarketing` preso a `$nasceuAgora`.
- **`ContatoMarketing` só quando o número é de um lead.** `contatos_marketing.user_id` é FK
  obrigatória para `users`: número solto não tem onde pendurar, e criar cadastro só para poder
  registrar a abordagem encheria a base de leads falsos.
- UI: botão `#wa-nova-btn` no topo da lista + `<x-modal-painel id="wa-modal-nova">` (busca com
  debounce de 300ms, resultados delegados no `<ul>`, telefone, nome e mensagem). Contato que já tem
  conversa **não** vira primeira mensagem — abre a thread existente, que preserva o histórico.
  Testes: `BuscaContatosTest.php`, `IniciarConversaAvulsaTest.php`, `NovaConversaTelaTest.php`.

## 🔴 A boas-vindas saiu duas vezes (2026-09-24) — e a trava não é de botão

Lead 582 recebeu a MESMA mensagem às **20:30:57 e 20:30:59**. Causa: `thread-rascunho.blade.php` é
formulário HTML puro, sem JS, e `iniciarComLead` não tinha guarda — a segunda chamada reusava a
conversa e só empilhava outra mensagem.

⚠️ **Travar o botão não resolveria**, e é o diagnóstico que importa: os dois POSTs vieram com 2s de
intervalo e o primeiro já tinha **terminado** (1,39s, o tempo da chamada à Evolution). Não houve
concorrência nenhuma — foi clicar, achar que não foi, e clicar de novo. Nenhum mutex, lock ou
`disabled` pega isso.

A guarda é de **ESTADO**, em `IniciarConversaService::conversaJaExiste()`: quem já tem conversa já
foi abordado, e "iniciar" deixou de ser a operação certa para essa pessoa. Vale também para a
boas-vindas automática do cadastro (desde 17/12/2026) e para as duas portas manuais
(rascunho de lead e modal de nova conversa), com respostas diferentes — redirect com aviso para o
formulário, JSON `ja_existia: true` para quem chama por `fetch`. A trava do botão entrou junto, mas
como **conforto**: 1,4s sem sinal na tela é o que produz o segundo clique.

## Abordagem a partir do marketing (2026-09-22)

O painel de marketing (`docs/plataforma/perfil-marketing.md`) e o inbox de WhatsApp deixaram de ser
dois mundos: o botão "Abrir WhatsApp" de um lead leva para cá, e a conversa carrega a ficha do lead
de volta.

- **`whatsapp_conversas.lead_user_id`** (FK `users`, nullable, `ON DELETE SET NULL`, indexada) é o
  vínculo com o LEAD do marketing — eixo diferente de `cliente_id`/`participante_id`. Resolvido por
  `App\Support\Whatsapp\ResolvedorContato::porTelefone()`, que devolve `[cliente_id,
  participante_id, lead_user_id]` com **match único obrigatório**: dois cadastros de `users`
  (`is_admin=false`, `perfil=cliente`, sem anonimização) no mesmo telefone devolvem `null` em vez de
  chutar. A query espelha os três predicados de `MarketingClientesService::somenteClientes()` — sem
  isso o inbox vincularia a conversa à conta de quem opera o painel. Efeito colateral: um lead que
  escreve PRIMEIRO (antes de qualquer abordagem) já nasce com `lead_user_id` preenchido pelo
  webhook, sem precisar do botão do marketing.
- **`GET /app/whatsapp?lead={id}`** é o destino do botão. Duas saídas, nunca uma terceira:
  - já existe conversa para aquele lead (por `lead_user_id` ou, na ausência, pelo telefone
    canônico do cadastro) → redirect para ela, carimbando `lead_user_id` na hora se a conversa
    tinha nascido sem o vínculo (por exemplo, criada pelo webhook antes de alguém clicar no botão);
  - não existe → abre um **rascunho**: a thread nasce pré-preenchida com o texto de
    `MensagensMarketing::paraCliente()` (`?modelo=` escolhe qual, senão o primeiro que serve para a
    persona). 🔴 **Nada é gravado no rascunho** — nem conversa, nem mensagem, nem
    `contatos_marketing`. Só existe em memória até o envio de fato.
- **`POST /app/whatsapp/lead/{lead}/iniciar`** (`WhatsappController::iniciarComLead`) é quem envia o
  rascunho. 🔴 **Envia primeiro, grava depois**: chama `EvolutionWhatsappService::enviarTexto()` e só
  então cria a conversa, usando o `key.remoteJid` **que a resposta da Evolution devolveu** — nunca
  um JID montado aqui (a origem normaliza nono dígito e `@lid`; um JID inventado criaria uma
  conversa órfã que o webhook nunca casaria, estourando a unique `(instance, remote_jid)` na
  primeira mensagem recebida). Envio que a Evolution não confirma (`key.remoteJid`/`key.id`
  ausentes) não grava nada — zero linhas, mesmo efeito de "nunca ter clicado".
- **Auto-registro de `ContatoMarketing`** (`canal=whatsapp`, `resultado=pendente`) dispara **só
  quando a conversa nasce**, dentro do mesmo bloco que decide `$nasceuAgora` — nunca por mensagem. Um
  `iniciar` repetido na mesma conversa (corrida com o redirect, ou requisição direta) não duplica a
  linha de "quem já foi abordado".
- **O painel do lead dentro da thread** (`<x-marketing.painel-lead origem="whatsapp">`,
  `WhatsappController::painelLead()`) tem **gate próprio**, mais estreito que o da rota:
  `EnsureWhatsappAcesso` cobre o override de `whatsapp_agentes` (agente liberado fora do padrão
  admin/marketing), mas só quem passa em `podeAcessarMarketing()` vê a ficha. Sem isso, um agente
  de suporte liberado só para o inbox enxergaria dado de lead que a fronteira do marketing não deixa
  passar. Os dados vêm sempre da projeção fechada de `MarketingClientesService` — nunca de
  `User::find()` direto. `WhatsappController::mensagens()` devolve `painel_html` no mesmo JSON da
  troca de conversa, porque a troca é 100% AJAX: sem isso o `<aside>` ficaria com o card — e o
  `action` do formulário — do lead ANTERIOR, e registrar contato gravaria na pessoa errada enquanto
  a thread na tela já era de outra.

**Backlog:** `EvolutionWhatsappService::enviarTexto()` segue **não testado com número real** (ver
seção "Testado em 2026-09-22" acima) — a rota `iniciar` é o primeiro caminho de produção que vai
exercitá-lo de fato. Marcar aqui assim que o primeiro `iniciar` real rodar em produção.

## Mobile — um painel por vez (2026-09-24)

Abaixo de `lg` o inbox é **um painel por vez**, não três empilhados: `data-wa-pane` em `#wa-app`
manda, e o alternador é a classe `max-lg:hidden` nos três (`#wa-pane-lista`, `#wa-pane-thread`,
`#wa-painel-lead`). Em `lg+` nada disso vale — lista e thread lado a lado, ficha em `xl+`, como
sempre foi.

O que havia antes: lista travada em `h-64` (256px, com 4 chips e busca dentro = ~2 conversas e
meia visíveis), thread com o resto (~200px numa tela de 700px), e a ficha do lead em
`hidden xl:block` — ou seja, **abaixo de 1280px a ficha não existia**, e a atualização de situação
do lead, que é o ponto da integração com o marketing, não estava disponível justamente onde se
atende WhatsApp.

- 🔴 **`max-lg:hidden`, nunca `hidden` cru.** `hidden` fecharia o painel em TODA largura e
  derrubaria o split do desktop junto. Quem decide por largura é a variante do Tailwind — sem
  listener de `resize` e sem media query duplicada em JS para layout.
- 🔴 **A ficha usa `max-lg:hidden lg:hidden xl:block`**, e os três são necessários: o mobile a abre
  como 3º painel (o JS tira o primeiro), a faixa entre `lg` e `xl` segue fechada como sempre, e o
  `xl+` mantém a coluna fixa. O `style` inline no `display` continua gatilhando "tem lead ou não".
- **`100vh` → `100dvh`.** No celular a barra de endereço aparece e some, e `vh` conta sempre a
  altura MAIOR: a barra de digitação ficava fora da tela justamente enquanto se digitava.
- **Quem decide o painel inicial é o SERVIDOR** (`conversaExplicita` no `$data` do `index()`):
  `?conversa=` ou `?lead=` é escolha de quem clicou ou recebeu o link. Sem eles,
  `$conversaSelecionada` é só o primeiro da lista por conveniência do desktop — abrir naquela
  thread no celular poria a pessoa dentro de uma conversa que ela não escolheu, com o campo de
  digitar logo ali.
- **`popstate`**: o Voltar do navegador recua um painel em vez de sair do inbox. Registrado E
  REMOVIDO no cleanup — é listener de `window`, que sobrevive à navegação do SPA e acumularia um
  por visita.
- Chips de filtro viram faixa rolável horizontal no mobile; o botão "Ficha" no cabeçalho da thread
  só aparece quando a conversa tem `lead_user_id`, senão abriria painel vazio.

Testes: `tests/Feature/Whatsapp/InboxMobileTest.php` — qual painel nasce escondido e a presença das
voltas. Os que decidem o painel foram provados invertendo o ternário do estado inicial.

## Backfill do histórico (`whatsapp:importar-historico`)

O webhook só grava mensagem **NOVA** — o número já vinha em uso antes da conexão (113
mensagens/1.390 contatos/5 chats), e sem backfill o inbox nascia vazio com histórico real
disponível na origem. Comando idempotente (`updateOrCreate` por `(instance, remote_jid)` e
`(conversa, remote_message_id)` — rodar de novo reconcilia, não duplica):

```bash
docker exec -u www-data -e HOME=/tmp oficialdata-app-1 php artisan whatsapp:importar-historico
```

- `EvolutionWhatsappService::buscarChats()` (`/chat/findChats`) + `buscarMensagens()`
  (`/chat/findMessages`, paginado, teto `--max-paginas=5`) + `buscarContatos()`
  (`/chat/findContacts`, nome preferido).
- Descarta `@g.us` (grupo), `broadcast` e o chat `0@s.whatsapp.net` (avisos do próprio WhatsApp,
  não é contato real).
- `created_at` da mensagem é forçado pro `messageTimestamp` real via query builder (não o `now()`
  que `updateOrCreate` grava por padrão) — histórico com data errada seria pior que sem histórico.
- Rodado em 2026-09-22: **4 conversas, 111 mensagens** importadas (113 − 2 do chat de sistema
  descartado). `ExtratorMensagem`/`ResolvedorContato` foram extraídos de dentro do
  `WhatsappWebhookController` pra serem a MESMA lógica do webhook e do backfill — não duas cópias
  que divergem na primeira mensagem de tipo novo.

## Debug "clique não abre a conversa" (2026-09-22)

Backend validado 100% funcional via HTTPS real (não só tinker interno): sessão Laravel genuína
construída manualmente (`CookieValuePrefix` + `Encrypter`) e testada contra
`https://oficialdata.com.br` de verdade — `/app/whatsapp` e `/app/whatsapp/{id}/mensagens`
responderam 200 com JSON correto. `public/js/whatsapp.js` servido idêntico ao arquivo local, sem
cache velho, sem CSP bloqueando. Sem acesso a browser real (Claude in Chrome não configurado nesta
sessão), não dava pra reproduzir o clique — três gaps genuínos corrigidos mesmo assim:

- `abrirConversa`/`enviarMensagem` tinham `.catch(() => {})` — erro de rede virava **silêncio
  total**, sem log nenhum. Agora cai em `erroInline()` (console.error + aviso na tela).
- Trocar de conversa não atualizava o CABEÇALHO (nome/telefone) — só as mensagens. Novo
  `atualizarCabecalho()` lê `data.conversa` da resposta de `mensagens()`.
- `#wa-app` em `flex-col` (mobile/janela < 1024px) não dava altura própria pra `<aside>` — a
  thread podia nascer espremida ou fora da viewport sem indicação de rolar. `aside` ganhou
  `h-64 lg:h-auto`, `section` ganhou `min-h-0`.

Se ainda não abrir depois disso: abrir DevTools (F12) → aba Console, clicar numa conversa, mandar
o erro exato — a partir daqui incluindo o `erroInline` isso não deveria mais falhar em silêncio.

## Avisos ao cliente pelo canal de notificação (2026-10-08)

Certidão de duas etapas pronta (`CertidaoProntaNotification`, `CertidaoLoteProntoNotification`)
sai por e-mail **e** pelo `App\Notifications\Channels\WhatsappChannel`. Notificação nova que
queira o WhatsApp: pôr o canal no `via()` e implementar `toWhatsapp()` devolvendo
`App\Support\Whatsapp\AvisoWhatsapp` (chave de dedup, texto, PDF opcional). O relatório semanal
é o próximo candidato.

- **Canal nunca lança nem envia**: checa `services.evolution.avisos_ativo` (env
  `WHATSAPP_AVISOS_ATIVO`, default = `APP_ENV === production`, porque o `app-test` monta o `.env`
  de prod), o opt-out `users.whatsapp_avisos` (toggle em `/app/configuracoes`), celular válido e
  dedup de 7 dias no cache (`whatsapp:aviso:{chave}`); então enfileira `EnviarAvisoWhatsappJob`
  (3 tentativas, backoff 1/5/15 min).
- `AvisoWhatsappService`: `numeroExiste === false` pula sem erro; uma mensagem só por aviso: PDF até
  15 MB vai como `document` com o texto de legenda e **sem imagem** (21/11/2026); sem PDF, a imagem
  do tipo com a legenda; sem os dois, só texto; grava conversa/mensagem pelo `remoteJid`
  devolvido, `updateOrCreate` por `remote_message_id` (o eco do webhook grava a mesma linha),
  `enviada_por = null` (sistema). Falha ao registrar depois de enviado não vira retry.
- Envio manual/reenvio: `php artisan certidoes:enviar-whatsapp {pedido} [--previa]` (só WhatsApp).
- 1º envio real (pedido 85, DDD 67, jid sem o nono dígito): **chegou** — confirmado pelo usuário —
  apesar de o webhook ter marcado `status_entrega = error` em seguida. ⚠️ Esse `error` não é prova
  de falha de entrega; não reenviar por causa dele. O PDF enviado era o recibo do cartório, não a
  certidão: bug do motor, não do canal (ver `docs/provedores/infosimples/registradores-certid.md`).
- Testes: `tests/Feature/Whatsapp/AvisoWhatsappTest.php`.

## Backlog (o que falta)

- [ ] Aviso HITL (e-mail + WhatsApp pra equipe designada) quando conversa chega sem
  `atribuido_a` — mencionado no desenho original, **não construído ainda**
- [ ] `connection.update` — hoje o evento chega e é ignorado; sem alerta se a instância cair
- [ ] Tela de gestão de `whatsapp_agentes` e `whatsapp_respostas_rapidas` (hoje só via tinker)
- [x] Envio de mídia (imagem/documento) pelo painel — implementado; ver seção Anexos
- [x] ~~`enviarTexto()` não testado com número real~~ — o caminho estava **quebrado**, não só não
  testado: faltava o `55` (ver seção do achado de 2026-09-24). Corrigido e coberto por teste; falta
  o primeiro envio real em produção para fechar o ciclo
- [ ] Envio pra contato `@lid` é best-effort (manda o `remote_jid` cru) — nunca testado com número
  real; a Evolution pode não aceitar `number` nesse formato. É o único caminho de envio que a
  correção do `55` não cobre, porque ali não existe telefone nenhum

## Fase 2 — o disparo em lote existe, o resto não (2026-09-24)

O **mutirão de boas-vindas** foi construído e mora no painel de marketing, não aqui: seleção na
fila, confirmação com o texto de cada um, e um job por lead com jitter, janela, teto diário e
serialização entre os 3 workers. Spec e os quatro freios:
[`perfil-marketing.md`](perfil-marketing.md#boas-vindas-sem-o-vai-e-vem-e-em-lote-2026-09-24).

Continua **não existindo**: funil automático, chatbot, sequência de follow-up, campanha agendada e
warm-up progressivo. Não é esquecimento — com ~1,4 cadastro/dia aquilo é peso morto, e a decisão se
reabre se a base crescer uma ordem de grandeza.

## Leitura da matrícula para a Ficha

Desligado (`FICHA_LEITURA_WHATSAPP=false`). A Ficha do Imóvel usa este número para receber a foto da matrícula. `RepasseLeituraFicha` roda depois de a mensagem ser gravada e nunca derruba o inbox.

- **Começo:** só a frase do link da Ficha, “Quero ler minha matrícula”, abre a sessão, que dura 24 horas.
- **O que sai:** foto, PDF e as respostas SIM, NÃO, PRONTO e PARAR. O resto da conversa não é repassado. A Ficha recebe o id da mensagem e um HMAC do número, nunca o telefone.
- **Envio:** `RepassarLeituraFichaJob`, um por vez em cada conversa, assinado com `X-Ficha-Hora` e `X-Ficha-Assinatura` (HMAC-SHA256 de `hora.corpo`). Três erros encerram a entrega.
- **Volta:** `GET /v1/leitura-whatsapp/{mensagem}/midia` e `POST /v1/leitura-whatsapp/{mensagem}/resposta` (`texto`, `chave`, `encerrar`). Só a conta da Ficha (`api.relatorios.marca_ficha`) e só mensagem repassada nas últimas 48 horas. A mesma `chave` não envia duas vezes. A resposta entra no inbox sem autor.
- **Ligar:** `FICHA_LEITURA_WHATSAPP_URL`, `FICHA_LEITURA_WHATSAPP_SEGREDO` (igual ao da Ficha) e, por último, `FICHA_LEITURA_WHATSAPP`. O passo a passo está na documentação da Ficha.

## Fase 2 — outreach FRIO (não iniciada, de propósito)

Funis/disparos/chatbot para lista fria — desenho antigo em
[`../comercial/leads/n8n/README.md`](../comercial/leads/n8n/README.md), **congelado**: pressupunha
n8n, que saiu do projeto. Decisão já tomada: reescrever como job na fila `database`, não
reintroduzir n8n. Reaproveita a mesma instância/webhook desta fundação.

### Log de 09/10/2026
- 2026-10-09 — Pedidos de trial disparam `AvisarPedidoTrialAdminJob` após commit para 5567999844366.
- 2026-10-15 — Ligações no painel solicitadas com uso simultâneo do aplicativo oficial no telefone; `offerCall()` fictício, conector Wavoip embutido e token ausente verificados em produção; alternativa QR Code depende de conta/teste de áudio, sem chamadas ou alteração da conexão.

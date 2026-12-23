---
status: concluido
atualizado: 2026-12-20
owner: OficialData
tags: [comercial, planos, trial, brasil-salomao]
---

# Trial manual por aprovação administrativa

## Estado atual

- [x] O [convite da Ficha](landing.md#indicação-da-ficha-do-imóvel) informa que a conta é independente. A entrada pelo login e o cadastro levam ao formulário de solicitação. Uma consulta informada pelo próprio visitante mantém a prioridade.

- [x] Cadastro e confirmação de e-mail mantêm Gratuito, R$ 0, sem trial automático.
- [x] Formulário completo registra um pedido; somente admin aprova três dias do **Escritório** (eram sete até 16/12/2026) (desde 09/12/2026; de 13/10 a 09/12/2026 o Comercial; até 12/10 o Empresarial), sem saldo. A aprovação começa o prazo; nenhuma reunião é obrigatória para aprovar.
- [x] Aviso por WhatsApp ao responsável 67 99984-4366 quando chega pedido; sem abordagem automática ao solicitante.

## Fluxo e artefatos

`config/trial.php`: três dias, saldo0, aprovação manual, destino administrativo. `config/bonus_qualificacao.php` continua sendo o catálogo das perguntas; valores de formulário/atendimento fixos em0. Nome interno/rota antiga preservados por compatibilidade, sem promessa de “ganhe saldo”.

`EnviarBonusQualificacaoRequest` valida respostas, áreas condicionais e opções. Somente dono da conta, e-mail confirmado, nunca usou trial, um pedido por conta (`UNIQUE(account_id)`). Serviço `BonusQualificacaoService::enviar` grava `respondido`, sem crédito ou entitlement, e despacha `AvisarPedidoTrialAdminJob::afterCommit()`.

Admin em `/app/admin/qualificacoes` lê formulário, pode marcar conversa/WhatsApp, negar ou **Aprovar trial · 3 dias** (o rótulo lê `trial.validade_dias`). `concluir` exige admin, valor0, pedido aberto e dono sem uso anterior; locks de usuário/pedido impedem dupla aprovação. Grava `trial_used`, início/fim e `trial_source=trial_empresarial_admin`, fecha pedido e registra `admin_action_logs` (`trial_aprovar`). Campo positivo de bônus é recusado; editor administrativo também bloqueia aumento de saldo e nova concessão sem formulário aprovado.

Benefícios e preços são os do plano de `trial.plano_manual_codigo`, hoje o **Escritório** (Felipe, 09/12/2026), sem nada a mais: `EntitlementService::planoTrialManual()` clona o plano do banco, mantém o código e só renomeia para "Escritório (trial)". Na cota diária (08/12/2026) isso dá 75 consultas por dia (zeram à meia-noite de São Paulo; além delas R$ 0,50 na tela), 3 atos de cartório por dia sem taxa (fora disso a taxa do degrau, 2,90/3,90/4,90), 5 OABs, 3 partes semanais, 50% de desconto nos relatórios, com piso, e nenhum relatório incluso. O que segue mensal conta a partir da aprovação (`FranquiaCota::inicioDoCiclo`). 🔴 O plano é lido a cada pergunta, não gravado na conta: trocar o código na config troca também os trials em curso. O trial vale mesmo sobre plano maior: conta que já assina o Comercial e recebe trial cai para o Escritório até vencer, então não aprovar trial para quem assina acima dele. `trial.plano_codigo` (`enterprise`) ficou só para os trials legados anteriores a 30/09. Textos públicos dizem o nome por `TrialOferta::plano()`. Não cria assinatura, não cobra a mensalidade e não deposita saldo. Membros herdam a conta. Acordo personalizado vigente continua soberano. Expiração retorna à assinatura vigente ou Gratuito.

Aviso pela Evolution: nome/e-mail/telefone e link `.../app/admin/qualificacoes#pedido-ID`, destino `5567999844366`. Job único por pedido, três tentativas; só marca `respostas._aviso_admin_em` depois de confirmação de ID da mensagem. Falha de transporte não concede trial. Avisos anteriores não são reenviados retroativamente. Aprovação não inicia mensagem ao cliente.

## Compatibilidade

Saldos e trials anteriores já concedidos permanecem com vencimento original. Pedidos antigos concluídos mostram “Atendimento concluído”, sem afirmar que ganharam trial. Não apagar histórico financeiro nem renomear tabelas, colunas ou rotas antigas nesta alteração.

## Validação

`tests/Feature/Planos/EscadaOrdinarias20261009Test.php`, `tests/Feature/Cadastro/OfertaTrialPublicaTest.php`, `tests/Feature/Cadastro/TrialAposVerificacaoTest.php`: 112 testes/417 asserções. WhatsApp simulado; sem mensagem real de teste. Formulário e admin revisados em Chromium em1440/390px, claro/escuro.

## Log

- 20/12/2026 — Retorno da Ficha ao formulário da OficialData, sem alterar a aprovação, o saldo ou o plano do usuário.
- 2026-12-16 — **Trial manual cai de 7 para 3 dias** (Felipe: "tá bom demais nosso trial"; ele citou 1 a 3 dias). Três é o mínimo para um advogado testar de verdade: o inteiro teor sai em horas úteis. Só `trial.validade_dias` muda; telas e botão do admin leem o config. Trials já aprovados guardam a data de fim e não mudam.
- 2026-12-09 — **Trial manual passa a ser o Escritório** (Felipe): o Comercial no topo não converteu nenhum dos 15 trials manuais concedidos, e o Escritório (75 consultas e 3 atos de cartório por dia) basta para testar e deixa o Comercial como degrau seguinte. Só `trial.plano_manual_codigo` muda; prazo segue 7 dias. O trial de integrador não é concedido desde 07/12/2026, quando o plano saiu da venda (`TrialOferta::concessiveis()`). Testes do trial (escada, cota diária, topbar, portal da API, margem, bônus, cadastro) atualizados.
- 2026-11-11 — **Dois tipos de trial manual.** Além do Comercial de 7 dias (`trial_empresarial_admin`, padrão), nasce o **trial de integrador** (`trial_integrador_admin`): plano Integrador por 15 dias, sem saldo. Vale como o plano em todo lugar que pergunta "qual plano": taxa de cartório 2,90/3,90/4,90, preço de assinante por requisição e porta da API aberta pelo plano. Fonte única `App\Support\TrialOferta::manuais()`; os pontos que comparavam a string do Comercial passaram a `TrialOferta::ehManual()`. `EscadaPlanos::codigo()` dá o código do plano que vale (no trial, o contratado é Gratuito). Tela `/app/admin/qualificacoes` ganhou um botão por tipo. Código novo de trial exige reinício dos workers ANTES da primeira aprovação: worker antigo lê a origem desconhecida como trial legado (`enterprise`). Primeira concessão: pedido #4 (conta 123), até 26/11. Teste: `tests/Feature/BonusQualificacao/TrialIntegradorTest.php`. Não validado no navegador: os dois botões do admin e o banner do cliente em trial de integrador.
- 2026-10-14 — Os 13 trials legados `landing_signup` ainda ativos viraram trial manual (Comercial) até sexta 16/10/2026 23:59 SP, saldo restante preservado até o fim; contas de acordo antigo (Brasil Salomão ×2, Grupo UTAM, Lange e Conti) e o `enterprise` legado do Santiago foram para o acordo Empresarial. Trilha em `admin_action_logs`.
- 2026-10-13 — Trial manual passa a ser o Comercial R$ 899 por sete dias (era o Empresarial sintético); `trial.plano_manual_codigo`, textos de landing/preços/dúvidas/painel/admin/e-mail/WhatsApp por `TrialOferta::plano()`. Nenhum trial manual ativo no momento da troca; 15 legados `landing_signup` intocados. Testes do trial (escada, topbar, catálogo, bônus) verdes; falhas restantes de `PrecoRelatorioBens` são anteriores.
- 2026-10-09 — Substituído bônus por trial manual Empresarial de sete dias, sem saldo, com aviso WhatsApp administrativo e guarda de aprovação/repetição.

- 2026-10-09 — Revisão final: 112 testes/417 asserções; Pint em 37 arquivos; Chromium: 60 revisões em 1440/390 px, claro/escuro, sem overflow ou erros JS; alternância verificada e cards com benefícios/cores idênticos. Evidências em `assets-privados/comercial/propostas-historicas/revisao-2026-10-09/`. Evolution conectada (`open`), sem mensagem real de teste. Configuração recarregada em app/scheduler/3 workers e restart gracioso de fila solicitado.

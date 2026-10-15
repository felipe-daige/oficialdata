---
status: concluido
atualizado: 2026-10-09
owner: OficialData
tags: [comercial, planos, trial, brasil-salomao]
---

# Trial Empresarial por aprovação administrativa

## Estado atual

- [x] Cadastro e confirmação de e-mail mantêm Gratuito, R$ 0, sem trial automático.
- [x] Formulário completo registra um pedido; somente admin aprova sete dias do Empresarial R$ 1.299, sem saldo. A aprovação começa o prazo; nenhuma reunião é obrigatória para aprovar.
- [x] Aviso por WhatsApp ao responsável 67 99984-4366 quando chega pedido; sem abordagem automática ao solicitante.

## Fluxo e artefatos

`config/trial.php`: sete dias, saldo0, aprovação manual, destino administrativo. `config/bonus_qualificacao.php` continua sendo o catálogo das perguntas; valores de formulário/atendimento fixos em0. Nome interno/rota antiga preservados por compatibilidade, sem promessa de “ganhe saldo”.

`EnviarBonusQualificacaoRequest` valida respostas, áreas condicionais e opções. Somente dono da conta, e-mail confirmado, nunca usou trial, um pedido por conta (`UNIQUE(account_id)`). Serviço `BonusQualificacaoService::enviar` grava `respondido`, sem crédito ou entitlement, e despacha `AvisarPedidoTrialAdminJob::afterCommit()`.

Admin em `/app/admin/qualificacoes` lê formulário, pode marcar conversa/WhatsApp, negar ou **Aprovar trial · 7 dias**. `concluir` exige admin, valor0, pedido aberto e dono sem uso anterior; locks de usuário/pedido impedem dupla aprovação. Grava `trial_used`, início/fim e `trial_source=trial_empresarial_admin`, fecha pedido e registra `admin_action_logs` (`trial_aprovar`). Campo positivo de bônus é recusado; editor administrativo também bloqueia aumento de saldo e nova concessão sem formulário aprovado.

Benefícios e preços leem o perfil Empresarial sintético em `EntitlementService`/`EscadaPlanos`: 300 ordinárias,15 OABs,10 combinações semanais,1 Essencial + 1 Completo,80% desconto em relatórios com piso, extraordinárias custo+R$0,10+impostos. Uma cota por período de sete dias (`FranquiaCota::inicioDoCiclo` ancorado na aprovação), sem renovação mensal nesse período. Não cria assinatura, não cobra R$ 1.299 e não deposita saldo. Membros herdam a conta. Acordo personalizado vigente continua soberano. Expiração retorna à assinatura vigente ou Gratuito.

Aviso pela Evolution: nome/e-mail/telefone e link `.../app/admin/qualificacoes#pedido-ID`, destino `5567999844366`. Job único por pedido, três tentativas; só marca `respostas._aviso_admin_em` depois de confirmação de ID da mensagem. Falha de transporte não concede trial. Avisos anteriores não são reenviados retroativamente. Aprovação não inicia mensagem ao cliente.

## Compatibilidade

Saldos e trials anteriores já concedidos permanecem com vencimento original. Pedidos antigos concluídos mostram “Atendimento concluído”, sem afirmar que ganharam trial. Não apagar histórico financeiro nem renomear tabelas, colunas ou rotas antigas nesta alteração.

## Validação

`tests/Feature/Planos/EscadaOrdinarias20261009Test.php`, `tests/Feature/Cadastro/OfertaTrialPublicaTest.php`, `tests/Feature/Cadastro/TrialAposVerificacaoTest.php`: 112 testes/417 asserções. WhatsApp simulado; sem mensagem real de teste. Formulário e admin revisados em Chromium em1440/390px, claro/escuro.

## Log
- 2026-10-14 — Os 13 trials legados `landing_signup` ainda ativos viraram trial manual (Comercial) até sexta 16/10/2026 23:59 SP, saldo restante preservado até o fim; contas de acordo antigo (Brasil Salomão ×2, Grupo UTAM, Lange e Conti) e o `enterprise` legado do Santiago foram para o acordo Empresarial. Trilha em `admin_action_logs`.
- 2026-10-09 — Substituído bônus por trial manual Empresarial de sete dias, sem saldo, com aviso WhatsApp administrativo e guarda de aprovação/repetição.

- 2026-10-09 — Revisão final: 112 testes/417 asserções; Pint em 37 arquivos; Chromium: 60 revisões em 1440/390 px, claro/escuro, sem overflow ou erros JS; alternância verificada e cards com benefícios/cores idênticos. Evidências em `assets-privados/comercial/propostas/revisao-2026-10-09/`. Evolution conectada (`open`), sem mensagem real de teste. Configuração recarregada em app/scheduler/3 workers e restart gracioso de fila solicitado.

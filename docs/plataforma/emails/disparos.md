---
status: concluido
atualizado: 2026-11-09
owner: OficialData
tags: [plataforma, emails, disparos, verticais]
---

# E-mails transacionais — roadmap de cada disparo

> Mapa canônico de **todo** e-mail que sai do OficialData: quando dispara, de onde
> no código, e o teste que trava o gatilho. Enumerado por `grep` de todos os
> `->notify(` / `Notification::send(` / `Mail::to()` em `app/` (2026-08-31) — se um
> disparo novo for adicionado, ele entra aqui **e** ganha um teste de gatilho.

> 🔴 **A matriz de 2026-07-12 declarava 12 e-mails ao usuário. Eram 21.** Nove disparos
> nasceram depois (entrega de certidão, pesquisa prévia, digest de monitoramento, resumo
> de monitoramento, vigilância, fila de crédito, addon, convite de equipe, pendência
> resolvida) e nenhum entrou aqui. A auditoria de 2026-08-31 refez a enumeração.

## Como um e-mail sai

Todos os e-mails ao usuário final são `Notification implements ShouldQueue` (fila
`database`, worker) — exceto `RecargaAutomaticaPausada`, que é `Mailable` (legado,
já no tema). Conteúdo/tema travados por `TemaEmailTest` (marca, logo CID, dark
mode, pt-BR). Aqui o foco é o **gatilho** (o disparo dispara de fato do fluxo real).

## 🔴 A vertical decide quem recebe (2026-08-31)

**Alerta que não serve à área de quem recebe fica na Central e no resumo, mas não vira e-mail.**
Quem decide é o catálogo — `App\Support\Alertas\CatalogoAlertas::serveAVisao($alerta, $visao)` —,
não uma segunda lista. `CatalogoAlertas::TIPOS` já mapeava `tipo => verticais` desde 2026-08-12,
mas o único consumidor era o filtro da Central: o gate de e-mail olhava apenas categoria e
severidade, e **advogado que consultava um CNPJ recebia `certidao_positiva`, `consulta_vencida` e
`nunca_consultado`** — tipos que o próprio catálogo marca como `['contador', 'imobiliaria']`.

Duas regras que definem o desenho:

1. **Alerta de `categoria = monitoramento` SEMPRE passa.** Ele só existe porque o usuário
   contratou o monitoramento (processual, de CNPJ ou vigilância de parte), e a visão é
   empacotamento de navegação — "nunca gate de compra" (`User::VISOES`). Calar um alerta pago
   porque a sidebar está na outra visão é prazo perdido. Só os detectores que rodam **sozinhos**
   no `alertas:recalcular` (notas fiscais, PIS/COFINS, compliance, fornecedores, importação)
   passam pelo filtro — são inferência nossa, não pedido do usuário.
2. **Barrar pela vertical NÃO marca `notificado_em`.** A marca é o que fecha a fila dos outros
   canais; marcá-la aqui faria a novidade sumir também do digest e do resumo. Mesma disciplina do
   escape de cadência que já existia.

Tipo fora do catálogo cai em `User::VISOES` (`verticaisDe()`) e chega a todo mundo — o mesmo balde
de menor dano de `classeDe()`. Sumir da caixa de entrada é pior que sobrar.

**A cópia do resumo periódico também é da vertical.** `ResumoSemanalNotification::COPY` troca
assunto, saudação, primeira ação recomendada e o botão do estado vazio; o placar sai de
`ResumoSemanalService::PLACAR`. Antes era fiscal cravado — "Resumo fiscal", "Sua semana fiscal",
"Abrir painel fiscal" e um placar de SEFAZ + importações de EFD, com dois zeros garantidos para
advogado e imobiliária.

| Vertical | Assunto | Placar |
|---|---|---|
| `contador` | Resumo fiscal | CNPJs consultados · Documentos na SEFAZ · Importações |
| `advogado` | Resumo do contencioso | Consultas realizadas · Movimentações captadas · Certidões emitidas |
| `imobiliaria` | Resumo das operações | Consultas realizadas · Certidões emitidas · Pesquisas de matrícula |

## 🔴 Aviso de consulta vai para quem consultou (2026-09-13)

O lote é gravado com o `user_id` do **dono** da conta (o caixa é um só), e os disparos #12, #13,
#14, #15, #22 e #23 faziam `$lote->user->notify()`. Numa conta com assentos, a titular recebia a
certidão que o colega pediu, e o colega não recebia nada. Hoje os seis perguntam a
`App\Support\Mail\DestinatarioConsulta::doLote($loteId, $reserva)`:

1. autor pelo log `consulta_criada` (vence débito posterior de outro ator no mesmo lote);
2. senão, o primeiro débito do ledger com `actor_user_id` naquele lote;
3. o assento só recebe se ainda for **membro da conta do dono e ativo** (sem `bloqueado_em`/
   `anonimizado_em`); do contrário, e sem prova de autoria, recebe o dono.

O opt-in do #22 (`email_consulta_concluida`) é lido **do destinatário**. Disparo novo que avisa
sobre um lote usa o mesmo resolvedor — nunca `$lote->user`. Os disparos de conta, cobrança,
resumo e monitoramento seguem no dono. Testes: `Emails/AvisoVaiParaQuemConsultouTest`.

## 🔴 Nada é recontado na segunda de manhã (2026-08-31)

`monitoramento:resumo-semanal` roda 07:00 e `alertas:enviar-resumo-semanal` 08:00, no mesmo dia,
para o mesmo usuário. O segundo recontava os alertas que o primeiro tinha acabado de entregar:
`ResumoSemanalService::montar` lia a tabela `alertas` inteira, sem olhar `categoria` nem
`notificado_em`. Agora **alerta de `categoria = monitoramento` com `notificado_em` preenchido fica
de fora** — a guarda é a mesma que o digest e o resumo de monitoramento usam para fechar a fila.
Monitoramento ainda NÃO notificado continua entrando: o resumo é o único canal dele.

E o **piso de relevância** passou a ser da vertical: `vazio` era `alertas == 0 && consultas == 0 &&
clearance == 0 && importacoes == 0`, e as duas últimas são sempre 0 fora do contador — advogado e
imobiliária caíam sempre no lado "tem coisa". Hoje `vazio` compara o placar da própria vertical.

### Conteúdo por vertical — boas-vindas (2026-11-09)

🔴 **Os 3 primeiros passos do e-mail de boas-vindas saem de `users.persona`, não de uma lista fixa.**
Até 2026-11-09 todo mundo recebia o roteiro do contador ("consulte um CNPJ / importe um SPED / ligue
o monitoramento") — texto de uma vertical para a base inteira, que tinha 13 advogados e 8
imobiliárias contra 2 contadores, e que invertia a ordem de comunicação do produto (advogado
primeiro). `BoasVindasNotification::passos()` tem roteiro para `advogado`, `imobiliaria`,
`contador`, `empresa` e um genérico para persona ausente (34 contas antigas), e `atalhos()` monta a
linha de links da vertical, porque o único botão do e-mail está gasto no trial.

A pergunta final deixou de ser "não sabe qual **consulta** usar" e virou aberta: pede (a) o caso real
em uma linha e (b) **o que a pessoa procurou e não achou**, inclusive tribunal, cartório ou órgão que
falta — é a entrada mais barata para descobrir fonte faltando. Travado por
`tests/Feature/Cadastro/BoasVindasPorPersonaTest.php`.

⚠️ `BoasVindasNotification::$bonusMaximo` é vestigial: `TrialOferta::maximo()` devolve R$ 0,00 desde
2026-09-30 (o trial aprovado empresta o **plano**, não saldo) e o valor não é exibido. Dois testes
ainda afirmavam o saldo antigo (`$n->saldoTrial`, que nem existe mais como propriedade, e
`toContain('0,00')`) e estavam **vermelhos desde então** — corrigidos em 2026-11-09.

## Matriz de disparos — ao usuário final

| # | E-mail | Quando dispara | Código (arquivo:local) | Teste do gatilho |
|---|--------|----------------|------------------------|------------------|
| 1 | **BoasVindas** | Signup (após `DB::commit`) — **não** concede trial nem saldo; convida para o pedido | `AuthController::createTrialAccount` (`:755`) | `Emails/VerificacaoEmailTest` + `Cadastro/BoasVindasPorPersonaTest` |
| 2 | **VerifyEmail** (`VerifyEmailQueued`) | (a) Signup; (b) botão "reenviar" no perfil | `User::sendEmailVerificationNotification` (`:412`) | `Emails/VerificacaoEmailTest` |
| 3 | **ConfirmarTrocaEmail** | Pedido de troca de e-mail (ao endereço NOVO, on-demand) | `EmailVerificationController::solicitarTroca` (`:93`) | `Emails/VerificacaoEmailTest` (`assertSentOnDemand`) |
| 4 | **ResetPassword** (`ResetPasswordQueued`) | "Esqueci senha" (broker `Password::sendResetLink`) | `User::sendPasswordResetNotification` (`:407`) | `Auth/EsqueciSenhaTest` + `Unit/Notifications/ResetPasswordQueuedTest` |
| 5 | **AccountInvitation** | Convite de membro para a conta (on-demand, ao e-mail convidado) | `AccountTeamController::store` (`:183`) | `Accounts/AccountTeamTest` |
| 6 | **AlertaImediato** | 1 alerta alta/média novo **da vertical** no `recalcular`, ou evento de monitoramento 1-a-1 | `AlertaCentralService::notificarSeRelevante` → `enviarSemFalhar` (`:461`) | `Emails/AlertasEmailTest` + `Emails/AlertaDigestTest` + `Emails/VerticalDoEmailTest` |
| 7 | **AlertaDigest** | 2+ alertas alta/média **da vertical** na MESMA execução de `recalcular` | `AlertaCentralService::flushColeta` | `Emails/AlertaDigestTest` |
| 8 | **MonitoramentoDigest** | Diário 18:00 — novidades + vésperas + certidões; apontamento/regularização com comprovante PDF (ou pacote identificado), também no WhatsApp | `EnviarDigestMonitoramentoCommand::handle` | `Monitoramento/DigestEAlteracoesTest` + `RenovacaoAnexosTest` |
| 9 | **ResumoSemanalMonitoramento** | Seg 07:00 — fila da semana de quem escolheu cadência `semanal` | `EnviarResumoSemanalMonitoramentoCommand::handle` (`:101`) | `Monitoramento/DigestEAlteracoesTest` |
| 10 | **ResumoSemanal** (conta) | Seg 08:00, por usuário com `resumo_periodico` + atividade **da vertical** | `EnviarResumoSemanalCommand::handle` (`:85`) | `Emails/AlertasEmailTest` + `Emails/VerticalDoEmailTest` + `Emails/ResumoSemanalVisualTest` |
| 11 | **RelatorioVigilancia** | Mensal (dia 1, 09:00) — "vigiamos X e nada novo apareceu" | `EnviarRelatorioVigilanciaCommand::handle` (`:135`) | `Monitoramento/PartesEVigilanciaTest` |
| 12 | **CertidaoPronta** | Certidão de 2 etapas concluída e arquivada — **PDF anexo** (teto 15 MB) | `CertidaoPedidoService` (`:920`) | `Advocacia/CertidaoPedido2EtapasTest` + `CertidaoEmailIngestorTest` |
| 13 | **PesquisaPreviaPronta** | Pesquisa prévia do ONR respondida e entregue — desfecho no corpo + **comprovante anexo** | `RpaPesquisaPreviaEntregarCommand` (`:213`) | `Rpa/PesquisaPreviaEsperaTelaTest` |
| 14 | **EmissaoRepresada** | Pedido pago que ficou represado por saldo do provedor | `FilaCreditoService` (`:271`) | `Advocacia/FilaCreditoProvedorTest` + `EsperaComCanalDeContatoTest` |
| 15 | **ConsultaPendenteResolvida** | Fonte pendurada voltou — 1 e-mail por (usuário, lote), com o **veredito de cada fonte** e o **kit em ZIP** | `ReprocessarPendenciasCommand::notificar` (`:150`) | `Consultas/PendenciaResolvidaEmailTest` (conteúdo) — ⚠️ gatilho ainda sem teste |
| 16 | **AddonSuspenso** | Assento extra ou espaço adicional suspenso por falta de pagamento | `AddonService` (`:144`, `:154`) | `Subscription/AddonRecorrenteTest` |
| 17 | **CompraConfirmada** | Pagamento MP avulso `tipo=purchase` aprovado (após commit) | `ProcessarPagamentoMercadoPago::execute` (`:118`) | `MercadoPago/EmailsPagamentoTest` |
| 18 | **RecargaAutomaticaConfirmada** | (a) Auto top-up saldo-baixo aprovado; (b) recarga por tempo aprovada | (a) `ProcessarPagamentoMercadoPago:118`; (b) `CobrarRecargaMercadoPago:99` | `MercadoPago/EmailsPagamentoTest` |
| 19 | **AssinaturaRenovada** | Cobrança recorrente `status=approved` (1ª vez do authorized_payment) | `RegistrarCobrancaAssinatura::execute` (`:87`) | `MercadoPago/EmailsPagamentoTest` |
| 20 | **AssinaturaPagamentoFalhou** | Cobrança recorrente `rejected`/`cancelled` (dunning) | `RegistrarCobrancaAssinatura::execute` (`:87`) | `MercadoPago/EmailsPagamentoTest` |
| 21 | **RecargaAutomaticaPausada** (Mailable) | Recarga automática interrompida: (a) cartão recusado no auto top-up; (b) cartão recusado na recarga por tempo; (c) limite diário atingido | (a) `ProcessarPagamentoMercadoPago:110`; (b) `CobrarRecargaMercadoPago:107`; (c) `ProcessarAutoTopUpJob:78` | `MercadoPago/AutoTopUpWebhookTest` · `EmailsPagamentoTest` · `ProcessarAutoTopUpJobTest` |
| 22 | **ConsultaConcluida** 🔕 **opt-in** | Lote síncrono fechado — kit de documentos em ZIP. `users.email_consulta_concluida` nasce **`false`**: só sai para quem LIGOU em /app/configuracoes, e ainda assim só quando há **documento arquivado**. Não sai para lote de API nem para lote só com pedidos em emissão | `FecharLoteService::fechar` → `AvisoConsultaConcluidaService::avisar` | `Consultas/ConsultaConcluidaEmailTest` |
| 23 | **ConsultaReexecutada** 🔕 **opt-in do operador** | Fonte re-executada por `consultas:backfill-fonte` depois de um defeito NOSSO — 1 e-mail por lote, com o veredito, o **kit anexo** e o estorno que continua com o cliente. Só sai com `--avisar-cliente`: re-execução é rotina de operação e não pode virar flood. ⚠️ **Não reusar a `ConsultaPendenteResolvida`**: aquela diz "o órgão estava fora do ar", que aqui é mentira — no lote 622 o TRT12 estava de pé e quem errou o parâmetro fomos nós | `BackfillFonteCommand::avisarClientes` | `Consultas/BackfillFonteLedgerTest` (gatilho **e** conteúdo) |

> 🔴 **O e-mail de consulta síncrona é OPT-IN, e isso é regra de produto, não acaso** (2026-09-04).
> A consulta síncrona termina com o cliente **olhando a tela**: avisar por e-mail que acabou o que
> ele acabou de ver é flood, e caixa de entrada que recebe o dispensável para de ser lida quando
> chega o que importa. O único valor do disparo é o **anexo** — ter o PDF arquivável meses depois
> sem voltar ao sistema —, e isso é escolha de quem arquiva. Nasceu `default true` de manhã e virou
> `false` no mesmo dia, depois do primeiro lote real. Disparo novo que apenas *repete a tela*
> nasce desligado.

> 🔴 **Veredito no e-mail passa por `App\Support\FonteSemVeredito`.** Aquele primeiro lote real
> chegou anunciado como **"Apontamentos encontrados · Positiva (Irregular)"** sobre uma ficha de
> contatos por CPF: a fonte grava `status: "Positiva"` para dizer *encontrei*, e o `CertidaoBadge`
> lê "positiva" como certidão positiva = dívida. A lista de fontes sem veredito já existia — era
> privada no `ResultadoDetalhePresenter`, e o e-mail não a enxergava. Hoje é classe própria, lida
> pelos dois. Sem NENHUMA fonte de veredito no lote, o e-mail também não declara "nada consta": a
> inversão contrária é igualmente falsa.

### De plantão — ao admin, não ao cliente

Saem por `Notification::send($admins, …)`: um envio por admin, todos apontando para o mesmo fato.
Não usam preferência de usuário nem filtro de vertical.

| E-mail | De onde | Teste |
|--------|---------|-------|
| **SaldoProvedorBaixo** | `VerificarSaldoProvedoresCommand` (`:82`) | `Provedores/PainelProvedoresTest` |
| **SaldoProvedorEsgotado** | `FilaCreditoService` (`:303`) | `Advocacia/FilaCreditoProvedorTest` + `SemSaldoMudoTest` |
| **FonteIndisponivel** | `FonteSaudeService` (`:420`) | `Consultas/FonteSaudeServiceTest` |
| **RpaCanarioQuebrou** | `RpaCanarioCommand` (`:124`) | `Rpa/RpaClientTest` |
| **PesquisaPreviaOrfa** | `ReconciliacaoPesquisaPrevia` (`:335`) | `Rpa/ReconciliacaoPesquisaPreviaTest` |

### Fora do escopo do usuário final

| E-mail | De onde | Nota |
|--------|---------|------|
| Suporte interno | `SupportController::store` (`Mail::to(Marca::emailSuporte())`) | Não é comunicação ao cliente; não usa o tema de marca. |

## Agendamento (`routes/console.php`)

| Comando | Quando | E-mail |
|---|---|---|
| `alertas:recalcular` | diário 06:00 | AlertaImediato / AlertaDigest |
| `monitoramento:digest` | diário 18:00 | MonitoramentoDigest |
| `monitoramento:resumo-semanal` | seg 07:00 | ResumoSemanalMonitoramento |
| `alertas:enviar-resumo-semanal` | seg 08:00 | ResumoSemanal |
| `monitoramento:relatorio-vigilancia` | dia 1, 09:00 | RelatorioVigilancia |

## Preferências do usuário (frequência)

Gerenciáveis em **`/app/perfil/configuracoes`** (`PATCH /app/configuracoes/notificacoes`, `DashboardController`; `/app/configuracoes` responde 301):

| Campo | Valores | Default | Afeta |
|-------|---------|---------|-------|
| `alertas_operacionais` | on/off | `true` | Gate #6/#7 para alerta que NÃO é de monitoramento |
| `alertas_monitoramento` | on/off | `true` | Gate #6/#7 de monitoramento + #8/#9/#11 |
| `alertas_severidade_minima` | `media` (alta+média) / `alta` | `media` | Gate #6/#7 — abaixo do nível segue na Central e no resumo |
| `alertas_monitoramento_cadencia` | `imediato` / `diario` / `semanal` | `imediato` | Roteia entre #6, #8 e #9 |
| `resumo_periodico` | on/off | `true` | Disparo #10 |
| `resumo_frequencia` | `semanal` / `mensal` | `semanal` | Disparo #10 — cadência abaixo |

**Cadência do resumo (#10) é guardada por `users.ultimo_resumo_em`, NÃO pela data do cron:**
mensal sai no máximo 1×/mês civil, semanal 1×/6 dias — rodar o comando 2× no mesmo período
não reenvia, e mudar o schedule não muda a frequência prometida ao usuário. A **janela** do
próximo resumo é **ancorada no último envio** (janela fixa de 30 dias perdia até 5 dias de
alertas, porque o intervalo entre 1as-segundas é 28 **ou 35** dias). `--force` reenvia com a
janela nominal e **não move a âncora**; período vazio também não move. Mesma disciplina de âncora
em `ultimo_resumo_monitoramento_em` (#9, 6 dias) e `ultimo_relatorio_vigilancia_em` (#11, 25 dias).

Avisos de **conta e cobrança** (verificação, pagamento, dunning, convite) **não são desligáveis** —
fazem parte do serviço. E **nenhum** deles passa pelo filtro de vertical: cobrança é de quem paga,
não de uma área do negócio.

## Regra de manutenção

Ao adicionar um disparo novo:
1. Notification `ShouldQueue` (ou justificar Mailable), tema pela raiz (logo CID automática).
2. Aviso sobre um lote de consulta? Destinatário é `DestinatarioConsulta::doLote()`, nunca `$lote->user`.
3. Disparar **após** `DB::transaction()` retornar (nunca de dentro — sob `RefreshDatabase` o `afterCommit` não roda; ver [[project-emails-transacionais]]).
4. **Teste do gatilho** (dispara do fluxo real com `Notification::fake`/`Mail::fake`).
5. Entra em `TemaEmailTest` (dataset) para travar marca/tema.
6. Linha nova nesta matriz.
7. É alerta? O tipo entra em `CatalogoAlertas::TIPOS` com a `classe` e as `verticais` — é dali que
   sai a aba da Central, o filtro por vertical, o agrupamento do PDF **e** o gate de e-mail.

## Cobertura (2026-08-31)

23 e-mails ao usuário + 5 de plantão + 1 interno. **Um disparo sem teste de gatilho**
(`ConsultaPendenteResolvida`, #15 — o CONTEÚDO ganhou teste em 2026-09-04, o gatilho não) —
registrado no `docs/backlog.md`.

🔴 **Entrega imediata e entrega diferida prometem a mesma coisa, então compartilham as peças.** O
ZIP dos comprovantes é o `App\Support\Mail\KitDocumentos` e a leitura do desfecho ("Positiva
(Irregular)") é o `App\Support\Mail\VereditoFonte`, usados pelos #12/#15. Enquanto o kit morou só
na `ConsultaConcluidaNotification`, o aviso da fonte que voltou (lote 573, 2026-09-04) saiu sem
documento nenhum — sobre um PDF que já estava arquivado. Testes de e-mail:
`tests/Feature/Emails/*` (123 verdes) + `tests/Feature/MercadoPago/EmailsPagamentoTest` +
`tests/Feature/Monitoramento/DigestEAlteracoesTest` + `tests/Feature/Auth/Esqueci*` +
`tests/Unit/Notifications/*` + `tests/Unit/Mail/*`.

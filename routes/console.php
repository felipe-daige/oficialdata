<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// Instalação independente da Ficha do Imóvel: só a agenda dela, nada do que vem abaixo.
if (config('app.papel') === 'ficha') {
    require __DIR__.'/console_ficha.php';

    return;
}

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use App\Console\Commands\RpaCanarioCommand;
use Illuminate\Support\Facades\Schedule;

Artisan::command('provedores:sincronizar-fatura-diaria', function (\App\Services\Provedores\PosPagoProvedorService $servico) {
    $servico->atualizarFaturamentoDiario();
})->dailyAt('04:15')->timezone('America/Sao_Paulo')->withoutOverlapping();

// Executado pelo tick real; a telemetria do host lê sem depender de Laravel, fila ou Docker exec.
Schedule::command('saude:batimento-scheduler')->everyMinute()->withoutOverlapping(2);

// Auditoria TJSP isolada: duas observações gratuitas do controle institucional USP. O comando
// também limita datas e dez leituras; reserva a data antes da rede e não repete após falha.
// Expira em20/10/2026; não cria vigilância, não liga os gates do motor e não envia notificações.
Schedule::command('tjsp:observar-piloto --executar')->dailyAt('09:35')->timezone('America/Sao_Paulo')
    ->when(fn () => in_array(now('America/Sao_Paulo')->toDateString(), ['2026-10-19', '2026-10-20'], true))
    ->withoutOverlapping(15)->runInBackground();

// Disparo ÚNICO, aprovado pelo Felipe em 2026-10-27: orientar o Marcello (Brasil Salomão, user
// 584) a trocar a repetição do TJMG pelo catálogo pela Vigilância, antes de o ciclo cobrar de novo
// em 29/10 04:00. A janela de um dia é a guarda; a trava de uma vez por destinatário é do próprio
// comando (`Cache::add`), então um tick repetido não manda dois e-mails. Depois de 28/10 esta
// linha não tem mais efeito e pode sair.
Schedule::command('vigilancia:orientar 584 --enviar')->dailyAt('07:00')->timezone('America/Sao_Paulo')
    ->when(fn () => now('America/Sao_Paulo')->toDateString() === '2026-10-28')
    ->withoutOverlapping(10);

Schedule::command('alertas:recalcular')->dailyAt('06:00');
// CND estadual SP pelo SIDEB próprio (09/12/2026): atendente fora do ar ou travado avisa o admin. Só lê o estado.
Schedule::command('sefaz-sp:vigiar')->hourlyAt(7)->between('07:00', '21:00')->timezone('America/Sao_Paulo')->withoutOverlapping(10);
// Ledger opt-in: somente intenções individuais já vencidas; não consulta origem.
// O `when` roda dentro do próprio tick: sem entrega a fazer, nenhum processo PHP novo sobe (a
// Hostinger apontou este comando como o maior consumo de CPU por minuto em 23/12/2026).
Schedule::command('processos:despachar-avisos')->everyMinute()->withoutOverlapping(2)
    // Erro na pergunta (banco fora) não pode derrubar o resto do tick: na dúvida, roda como antes.
    ->when(fn () => rescue(fn () => \App\Models\ProcessoAvisoEntrega::query()
        ->where(fn ($q) => $q->where('estado', 'pendente')->where('disponivel_em', '<=', now()))
        ->orWhereIn('estado', ['enfileirado', 'processando'])->exists(), true, false));
Schedule::command('ficha:conferir-pedidos')->everyMinute()->withoutOverlapping(5);
Schedule::command('ficha:apagar-dados-vencidos')->dailyAt('03:40')->timezone('America/Sao_Paulo')->withoutOverlapping(30);
// PDFs que o cliente enviou (LGPD, 15/12/2026): o original em 30 dias, a matrícula lida e a explicação em 6 meses.
Schedule::command('anexos:apagar-vencidos')->dailyAt('03:50')->timezone('America/Sao_Paulo')->withoutOverlapping(30);
// Cruzamento entre o que as consultas JÁ PAGAS nomearam e o cadastro do usuário. Não consulta
// origem e não cobra: relê `consulta_resultados`. Roda logo depois do recálculo diário porque o
// achado nasce pelos DOIS lados — consulta nova sobre cadastro velho E cadastro novo sobre
// consulta velha —, e só uma varredura completa pega o segundo.
// Medido em 2026-09-04: 200 mil consultas e 600 mil documentos em 2,4 s, memória constante.
Schedule::command('investigacao:avisar-cruzamentos')->dailyAt('06:20');
Schedule::command('trial:expirar-saldo')->dailyAt('01:00');
// Índices de correção dos cálculos. Sem isto a série só andava quando alguém abria um cálculo
// daquele índice, e o banco (fallback quando IPEADATA/BCB oscila) ficava meses atrás. 07h e 13h:
// IBGE e FGV publicam de manhã, a segunda passada pega o dia de divulgação mesmo com a 1ª falhando.
Schedule::command('indices:atualizar')->twiceDaily(7, 13)->withoutOverlapping(30);

// Caixa nos provedores externos. DUAS vezes por dia, não de hora em hora: o alerta é preventivo
// (o saldo ainda atende), a trava de reenvio é de 12 h, e checar mais vezes só produziria o mesmo
// aviso engolido pela trava. Quem precisa de reação imediata é o saldo ESGOTADO, e esse já avisa
// no ato pelo `FilaCreditoService`.
Schedule::command('provedores:verificar-saldo')->twiceDaily(9, 16);
// Gasto no ONR que não passou pelo sistema (20/10/2026: a suíte de testes pagou 3 pedidos que
// nenhuma tela mostrava). Lê o saldo no portal — grátis, ~6 s de robô — e compara com o ledger.
// Em segundo plano (23/12/2026): uma passada levou 3 min e prendeu a rodada do minuto inteira.
Schedule::command('onr:vigiar-caixa')->cron('7-59/10 * * * *')->withoutOverlapping(15)->runInBackground();
// Assinatura de provedor (bot do Telegram): UMA vez por dia, de manhã. O corte é por DATA e
// alcança todas as fontes do provedor de uma vez — mas o aviso começa dias antes, e repetir de
// hora em hora só produziria o mesmo lembrete engolido pela trava diária. Quem trava a venda é a
// resposta da origem, não este comando.
Schedule::command('provedores:verificar-mensalidades')->dailyAt('09:05');
// Captcha do bot do Skynet: com trava, lê o chat (grátis, não envia nada) e libera quando o desafio
// some, que é o sinal de resolvido. Sem trava, sai sem tocar na ponte.
Schedule::command('skynet:verificacao vigiar')->everyMinute()->withoutOverlapping(2)
    ->when(fn () => rescue(fn () => app(\App\Services\Telegram\VerificacaoSkynet::class)->pendente(), true, false));
// Provedor PÓS-PAGO (Sollos): fecha no dia 1 (`provedores.pos_pago.*.dia_fechamento`). Roda todo dia
// e avisa UMA vez por competência — se a Sollos estiver fora no dia 1, o aviso sai no dia seguinte.
Schedule::command('provedores:fechar-pos-pago')->dailyAt('09:10')->timezone('America/Sao_Paulo');
// Resumo da operação no WhatsApp do admin: ontem às 8h (dia sem movimento não manda nada) e a
// semana passada na segunda às 8h05, comparada com a anterior. Ver `ResumoOperacao`.
Schedule::command('resumo:operacao diario --enviar')->dailyAt('08:00')->timezone('America/Sao_Paulo')->withoutOverlapping();
Schedule::command('resumo:operacao semanal --enviar')->weeklyOn(1, '08:05')->timezone('America/Sao_Paulo')->withoutOverlapping();
// 🔴 `withoutOverlapping()` SEM argumento trava por 1440 min. A trava mora no banco (cache
// driver `database`) e o processo que morre — worker reciclado, container reiniciado, OOM — a
// deixa para trás: o comando some do agendador por 24 h e ninguém é avisado. Aconteceu em
// 2026-09-03: `consultas:reprocessar-pendencias` parou às 05:32 UTC e ficou 14 h fora, com a
// pendência de uma cliente vencida às 17:56 sem uma única tentativa e o valor retido parado.
// Por isso todo comando de cadência curta declara o TTL: alguns múltiplos da própria duração,
// o bastante para não cortar uma passada legítima e pouco para se curar sozinho.
// E fora do :00 (23/12/2026): tudo de 5, 10, 15 e 30 min e de hora em hora caía no mesmo minuto, 41
// processos PHP de uma vez. Comando novo de cadência curta ganha o minuto menos cheio; o
// SchedulerBatimentoTest acusa minuto com mais de 15 comandos.
// Gêmeo do acima para o lote de CONSULTA. O lote só fecha pelo `finally` do `Bus::batch`: worker
// reciclado no meio, job sem tentativa ou exceção fora do try derrubam o callback e o lote fica
// ABERTO para sempre — cobrado, sem estorno e exibindo "Aguardando resultados" indefinidamente.
// A cada 5 min basta: a janela é de 20 (`consultas.lote.stale_minutos`) e o fechamento mexe em
// saldo. withoutOverlapping porque a passada estorna.
Schedule::command('consultas:expirar-travados')->cron('1-59/5 * * * *')->withoutOverlapping(15);
// Fonte registrada sem linha em `integracao_statuses` é invisível ao breaker; salvar o arquivo já
// publica a fonte, então quem semeia é o agendador (não há passo de deploy para isso).
Schedule::command('integracoes:sincronizar')->cron('1-59/5 * * * *')->withoutOverlapping(10);
// Sweep de recuperação do follow-up: tick de 30 s para a conferência própria do inteiro teor.
// A chamada externa só acontece pros pedidos realmente vencidos (claim atômico); as outras
// fontes preservam suas agendas em minutos/expediente. withoutOverlapping
// evita dois sweeps concorrentes empilhando dispatches.
// Tick de 1 min desde 23/12/2026 (era 30 s): a certidão leva horas, e cada tick liga o Laravel inteiro.
Schedule::command('certidoes:verificar-pedidos')->everyMinute()->withoutOverlapping(10);
// Cadeia dominial (BETA): pedido R$ 0, orçamento do cartório, prazo e quitação reagendada. Inerte com o portão fechado.
Schedule::command('onr:conferir-orcamentos')->cron('7-59/15 * * * *')->withoutOverlapping(10);
// Pedido de cartório pago esperando crédito nosso no ONR: retoma, devolve no prazo e avisa o admin (EsperaCaixaOnr).
Schedule::command('onr:retomar-espera-caixa')->cron('2-59/5 * * * *')->withoutOverlapping(10);
// Pesquisa qualificada: retoma envio em dúvida, devolve envio que não começou. Roda com o portão fechado também.
Schedule::command('onr:conferir-qualificadas')->everyTwoMinutes()->withoutOverlapping(10);
// Certidões por tipo: mesma rede de segurança (envio em dúvida, envio que não começou, cotação sem resposta).
Schedule::command('onr:conferir-certidoes-tipo')->cron('1-59/2 * * * *')->withoutOverlapping(10);
Schedule::command('onr:conferir-nacionais')->cron('2-59/5 * * * *')->withoutOverlapping(15);
Schedule::command('onr:conferir-monitores')->cron('3-59/5 * * * *')->withoutOverlapping(30);
Schedule::command('onr:conferir-eprotocolos')->cron('3-59/5 * * * *')->withoutOverlapping(30);
Schedule::command('relatorios:reconciliar-cartorio')->cron('4-59/5 * * * *')->withoutOverlapping(10);
Schedule::command('relatorios:compensar-cobertura')->cron('4-59/5 * * * *')->withoutOverlapping(10);
// Vigia até a escritura: rodadas semanais, véspera e relatório final (o job faz; isto só acorda).
Schedule::command('relatorios:vigiar')->hourlyAt(23)->withoutOverlapping(30);
Schedule::command('relatorios:retencao --registrar --excluir-vencidos')->dailyAt('03:30')->timezone('America/Sao_Paulo')->withoutOverlapping(30);

// Reteste das consultas penduradas por indisponibilidade da origem (docs/plataforma/camada-consultas/saude-fontes.md).
// everyMinute porque o 1º degrau da escada é de 5 min e a sonda de fonte fora precisa reabrir a
// venda assim que o órgão volta; `withoutOverlapping` porque o ciclo faz chamadas externas lentas.
Schedule::command('consultas:reprocessar-pendencias')->everyMinute()->withoutOverlapping(10);

// Dúvidas de "o cartório protocolou ou não?" que a reconciliação em processo não fechou porque a
// origem estava muda. Cada dúvida não resolvida é um emolumento possivelmente pago e um documento
// órfão — o pior desfecho do `605`, e o único que sobrou depois de 2026-08-21.
//
// A cada 30 min, não everyMinute: o que se espera aqui é a ORIGEM VOLTAR, e isso leva minutos ou
// horas. `withoutOverlapping` porque a chamada é externa.
//
// 🔴 Custo zero no dia normal: sem dúvida na fila o comando sai antes de tocar na origem. Quando há,
// UMA chamada (~R$ 0,20) confere a fila inteira — o `matric/lista` é da conta, não do imóvel. E o
// teto de tentativas impede que uma dúvida insolúvel fique cobrando R$ 0,20 para sempre.
Schedule::command('consulta:reconciliar-cartorio')->cron('17,47 * * * *')->withoutOverlapping(60);

// Trilha de atividade das contas: ganha 1 linha por página aberta desde que a auditoria de
// equipe passou a cobrir navegação. Duas réguas dentro do comando (navegação curta, equipe e
// consumo longos) — docs/plataforma/multiusuario.md.
Schedule::command('trilha:podar')->dailyAt('02:20');
// O store `database` só apaga chave vencida quando ela é relida — sem isto a tabela `cache` cresce
// para sempre (44% de linhas mortas em 2026-09-28) e vai inteira para o backup.
Schedule::command('cache:limpar-vencidas')->dailyAt('02:10');
// Trilha de saúde ganha 1 linha por falha de origem — sem poda a tabela só cresce.
Schedule::command('saude:podar-eventos')->dailyAt('02:40');
// Solta fonte presa em INDISPONÍVEL com evidência vencida. Sem isto ela fica presa para SEMPRE:
// quem reabre é o primeiro sucesso, mas estando `fora` o gate impede a chamada, e o único reteste
// existente anda em `consulta_pendencias` — fonte derrubada sem pendência nunca mais volta
// (`cadastro`, 31 h a partir de 2026-09-14 04:00). De 15 em 15 min basta: o prazo é de 120 min, e
// a precisão do minuto não muda nada para quem já esperou 2 h.
Schedule::command('saude:expirar-evidencia')->cron('9-59/15 * * * *')->withoutOverlapping(10);
// Trilha e-mail das certidões de 2 etapas: lê a caixa de sistema (IMAP) e ingere os PDFs. No-op
// enquanto o reader não estiver disponível (sem ext-imap ou sem creds) — barato. everyFiveMinutes
// basta (o tribunal entrega em ~6h). docs/verticais/advocacia/certidoes.md.
Schedule::command('certidoes:ler-inbox')->cron('1-59/5 * * * *')->withoutOverlapping(15);
// Antes da concessão: renovação paga no Asaas cujo webhook se perdeu entra aqui.
Schedule::command('asaas:conciliar-assinaturas')->dailyAt('03:15')->withoutOverlapping(30);
Schedule::command('assinatura:conceder-saldo')->dailyAt('03:30');
Schedule::command('monitoramento:executar-pendentes')
    ->dailyAt(\App\Models\MonitoramentoAssinatura::HORA_VARREDURA_RECORRENTE)->withoutOverlapping();
// Renovação automática de certidão: de hora em hora, só em dia útil e horário comercial (SP).
// `timezone()` ANTES de `between()`: o Laravel fixa o fuso da janela na chamada, e depois dela a
// janela saía em UTC (06h–14h de SP). Feriado é checado dentro do comando.
// docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md
Schedule::command('monitoramento:executar-pendentes --modo=vencimento')
    ->timezone('America/Sao_Paulo')->hourlyAt(5)->weekdays()->between('09:00', '17:00')->withoutOverlapping();
// Monitoramento de movimentações processuais. HOURLY e não diário porque a varredura de cada
// processo é agendada para as 6h do dia dela (cadência adaptativa 1→4 dias): rodar de hora em hora
// só pega o que venceu e dá margem de recuperação se o worker cair — sem a rodada perder o dia.
// Cadência diária é requisito de CORREÇÃO: a fonte devolve só as 5 últimas movimentações, e em 11%
// dos processos essa janela cobre menos de 7 dias (medido). docs/produtos/monitoramento-processos/README.md
Schedule::command('monitoramento:varrer-processos')->hourlyAt(33)->withoutOverlapping(90);

// Passaporte do Anubis (TRT23): a cada 10 min decide; renova só quando falta/vence (madrugada,
// ou < 12 h a qualquer hora). Em background: a prova come ~5 min de CPU e não pode segurar a
// agenda. Trava de 30 min — nunca `withoutOverlapping()` sem argumento (trava 1440 min).
Schedule::command('pje:anubis-renovar')->cron('3-59/10 * * * *')->withoutOverlapping(30)->runInBackground();
// Digest do monitoramento: 18h, depois da varredura das 6h e do dia inteiro de recuperação dos
// ticks horários. Carrega o que NÃO é urgente (movimentação relevante e mudança cadastral de
// severidade baixa); prazo e decisão saem na hora e nunca esperam aqui. Fim de tarde e não manhã
// de propósito: é resumo do que aconteceu, não pauta do dia — quem precisa agir hoje já foi
// avisado. docs/verticais/advocacia/feats/digest-e-alertas.md
Schedule::command('monitoramento:digest')->dailyAt('18:00')->timezone('America/Sao_Paulo')->withoutOverlapping();
// Aviso ANTES da renovação de certidões (3 dias, e a falta de saldo para elas): grava os alertas
// 10 min antes do resumo, que é o único canal deles. docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-avisos.md
Schedule::command('monitoramento:renovacoes-previstas')->dailyAt('17:50')->timezone('America/Sao_Paulo')->withoutOverlapping(30);
// Vigilância da parte (processo NOVO contra o cliente). Hourly pelo mesmo motivo da varredura de
// processos: cada vigilância é agendada para o dia dela, então o tick só pega o que venceu. O
// comando sai cedo quando a feature está desligada — docs/verticais/advocacia/feats/vigilancia-da-parte.md
Schedule::command('monitoramento:varrer-vigilancias')->hourlyAt(44)->withoutOverlapping(90);
// Monitoramento por OAB (DJEN) — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3.
// 🔴 Horas em São Paulo (2026-10-01): sem `timezone()` o cron era lido em UTC e rodava de 04:15 a 18:15,
// perdendo o fim da tarde. Vale para o digest e os resumos abaixo — tests/Feature/Monitoramento/AgendaHorarioSaoPauloTest.php.
// A cada 2 h no horário comercial: o DJEN publica o dia ao longo da manhã e "no mesmo dia" é a
// promessa. `--dias=30` no domingo é a reconciliação de cancelados (medido: 60 numa OAB só).
Schedule::command('oab:varrer-djen')->cron('15 7-21/2 * * *')->timezone('America/Sao_Paulo')->withoutOverlapping(110);
Schedule::command('oab:varrer-djen --dias=30')->weeklyOn(0, '03:30')->timezone('America/Sao_Paulo')->withoutOverlapping(180);
// Rebusca semanal da carteira por OAB nos tribunais marcados: pega processo novo que ainda não
// publicou nada no DJEN (e por isso não chegou pela varredura diária).
Schedule::call(fn () => \App\Models\OabMonitorada::where('status', 'ativa')->pluck('id')
    ->each(fn ($id) => \App\Jobs\BuscarCarteiraOabJob::dispatch($id)))->weeklyOn(6, '02:00')->name('oab:carteira-semanal');
// Extrato MENSAL da vigilância ("vigiamos X, nada novo"). Dia 1 às 09:00. Existe porque a
// vigilância, funcionando bem, fica calada — e para quem paga, silêncio é indistinguível de
// serviço parado. Mensal e não semanal de propósito: é prova de trabalho, não fila de trabalho, e
// um e-mail rotineiro demais treinaria o usuário a filtrar justamente o canal do alerta real. Só
// sai para quem NÃO teve processo novo no período. docs/verticais/advocacia/feats/vigilancia-da-parte.md
Schedule::command('monitoramento:relatorio-vigilancia')->monthlyOn(1, '09:00')->timezone('America/Sao_Paulo')->withoutOverlapping();
// LGPD fase 2.3: DRY-RUN diário (sem --force) — só lista/loga quem seria anonimizado.
// A anonimização real é irreversível em prod, então continua manual (`--force`) de propósito.
Schedule::command('lgpd:processar-exclusoes')->dailyAt('05:30');
// Resumo semanal: segunda 08:00, depois do recalcular de 06:00 daquele dia.
Schedule::command('alertas:enviar-resumo-semanal')->weeklyOn(1, '08:00')->timezone('America/Sao_Paulo')->withoutOverlapping();
// Resumo semanal do MONITORAMENTO PROCESSUAL, por cliente — só para quem escolheu a cadência
// `semanal`. Segunda 07:00 e não 18h como o digest: este e-mail é pauta da semana (e o repasse ao
// cliente final), não fechamento do dia. Vem ANTES do resumo da conta das 08:00 para o e-mail de
// trabalho chegar primeiro. docs/verticais/advocacia/feats/digest-e-alertas.md
Schedule::command('monitoramento:resumo-semanal')->weeklyOn(1, '07:00')->timezone('America/Sao_Paulo')->withoutOverlapping();
// Canário da camada RPA (docs/plataforma/rpa/README.md). Diário e não horário porque o que ele
// vigia — layout de portal ASPX — muda em deploy do ONR, não em minutos; e às 07:20 de propósito,
// dentro do expediente cartorário e antes do primeiro pedido do dia, para a quebra ser descoberta
// com o operador acordado. Custo R$ 0: o canário não faz login e não protocola pedido.
// 🔴 `timezone()` explícito: `config('app.timezone')` é UTC (e continua sendo, por causa dos
// timestamps persistidos), então `dailyAt('07:20')` sem isto disparava às 04:20 de São Paulo — o
// aviso de 2026-08-22 chegou de madrugada, que é justamente o contrário do que este horário quer.
Schedule::command('rpa:canario --alvo=onr')->dailyAt('07:20')->timezone('America/Sao_Paulo')->withoutOverlapping();

// 🔴 REPESCAGEM — não é cadência maior, é a mesma corrida diária insistindo enquanto a leitura do
// dia não aconteceu. Em 2026-09-12 o portal do RI Digital ficou inalcançável das 05:00 às 08:00 de
// São Paulo (quatro rotas seguidas morrendo em `Navigation timeout of 45000 ms exceeded`, nenhuma
// chegando a LER a página); a corrida das 07:20 caiu dentro da janela e devolveu `TIMEOUT`, e a
// forma ficou 24 h sem vigilância. Às 08:00 o portal respondia em 220 ms outra vez.
//
// O argumento da corrida diária continua de pé — layout de ASPX muda em deploy do ONR, não em
// minutos, e é por isso que a CNDT é de 10 em 10 e esta não. O que mudou é que a corrida que NÃO
// LEU a página não conta como aferição: o `skip()` apaga estes slots no instante em que uma corrida
// lê o portal, inclusive quando o veredito dela é "forma quebrada"
// ({@see RpaCanarioCommand::CODIGOS_COM_VEREDITO}). No dia normal o custo é zero corridas extras.
//
// Os slots param às 13:20 de propósito: repescar de noite descobriria a quebra com o operador
// dormindo, que é justamente o que o horário das 07:20 evita.
foreach (['09:20', '11:20', '13:20'] as $repescagem) {
    Schedule::command('rpa:canario --alvo=onr')
        ->dailyAt($repescagem)
        ->timezone('America/Sao_Paulo')
        ->withoutOverlapping()
        ->skip(fn () => RpaCanarioCommand::formaAferidaHoje('onr'));
}

// 🔴 A CNDT é vigiada a cada 10 MINUTOS, não uma vez por dia — e o motivo é uma quebra medida.
// Em 2026-09-04 o TST trocou a stack do portal às ~17h; a corrida diária tinha rodado às 07:20,
// dez horas antes, e a seguinte só viria catorze horas depois. No meio, quem descobriu foi o
// LOTE #568 DE UM CLIENTE PAGANDO. O raciocínio do ONR acima (layout muda em deploy, e o horário
// é escolhido para o operador estar acordado) não vale aqui: o TST publicou no meio da tarde e a
// origem é a que mais muda. O e-mail continua limitado a 1 por `rpa.canario.janela_aviso_minutos`
// (6 h) por alvo, então isto NÃO vira 144 avisos por dia.
//
// 🔴 **"Corrida grátis" era verdade até 2026-09-06, e a premissa não foi revisitada quando deixou
// de ser.** A corrida não faz login, não emite e não gasta solve — mas desde que a saída virou o
// proxy residencial PAGO, ela gasta BANDA: 144 corridas/dia × duas páginas HTML inteiras. Foi
// isso que consumiu o 1 GB comprado em 2026-08-29 e derrubou a fonte por 19 h em 2026-09-18, com
// `402 Payment Required` em todo nó. Desde então a corrida é PARTIDA: a vivacidade
// (`GET /api/captcha`, leve) continua de 10 em 10 min e é ela que pega a origem caindo; a FORMA
// (as duas páginas) é conferida 1×/h, pelo marcador `rpa:canario:forma-hora:`. Mexer na cadência
// daqui sem olhar `CndtOrigem::canario($conferirForma)` volta a gastar o que não precisa.
Schedule::command('rpa:canario --alvo=cndt')->cron('9-59/10 * * * *')->withoutOverlapping(8);

// 🔴 Canário de TRIBUNAL. Em 2026-09-12 o TJSP ficou dois dias sem entregar e nada soube — a última
// consulta de cliente era de 10/09. A corrida é a busca que o cliente faria, R$ 0, e tira da venda o
// tribunal que parou de devolver acervo (`CanarioTribunalCommand`).
//
// A cadência é pela EXPOSIÇÃO, não uniforme (decisão do Felipe, 2026-09-12): o TJSP carrega 14 dos 15
// sucessos de produção e é o único que entrega a cliente real, então fica de hora em hora. Os outros 11
// portais a cada 6 h — são públicos e gratuitos, e rajada é como tribunal ganha WAF.
Schedule::command('consulta:canario-tribunal --tribunal=tjsp')->hourlyAt(27)->withoutOverlapping(50);
Schedule::command('consulta:canario-tribunal --exceto=tjsp')->cron('44 */6 * * *')->withoutOverlapping(300);

// Canário do TJPR/Projudi (2026-09-21): religa a fonte sozinha quando o pool BR do reCAPTCHA
// por score recupera, e a tira quando queima. A cada 6h e SÓ sonda quando está down (economia
// de IP: fonte no ar é vigiada pelo tráfego real + breaker). Ver
// ConsultaCanarioProjudiCommand.
Schedule::command('consulta:canario-projudi')->cron('47 */6 * * *')->withoutOverlapping(300);

// Quadro societário da RFB (dados abertos do CNPJ). Mensal, dia 15: a RFB publica entre os dias 9 e
// 12, e a carga inteira leva ~10 min. 03:00 porque o snapshot novo convive com o atual até a troca
// e o pico de disco é de ~9 GB — hora em que ninguém mais está escrevendo neste servidor.
// docs/produtos/busca-de-bens/estado-atual.md §11.4
Schedule::command('rfb:socios-sync')->cron(\App\Support\AgendaCargas::cron('rfb_socios'))->withoutOverlapping();
// E-mails e telefones vêm do mesmo dump, mas de `Estabelecimentos*.zip`. Começa depois da carga
// societária para não disputar rede, disco e CPU com ela; a view anterior segue respondendo até a
// publicação atômica do snapshot novo.
Schedule::command('rfb:estabelecimentos-sync')->cron(\App\Support\AgendaCargas::cron('rfb_contatos'))->withoutOverlapping();
// Lista curada de CNPJs do sitemap de empresas (docs/produtos/consulta-publica/README.md §9).
Schedule::command('rfb:cnpj-indexavel-sync')->cron(\App\Support\AgendaCargas::cron('rfb_cnpj_indexavel'))->withoutOverlapping();
// Dívida ativa da União (dados abertos da PGFN). A origem é TRIMESTRAL e sem data fixa (a posição
// 06/2026 saiu em 23/07), então roda todo mês e vira no-op quando o trimestre já está publicado.
// Dia 28, longe da carga da RFB do dia 15: o pico de disco é de ~13 GB e os dois não podem somar.
// docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md §8
Schedule::command('pgfn:devedores-sync')->cron(\App\Support\AgendaCargas::cron('pgfn'))->withoutOverlapping();
// Listas públicas (OFAC, ONU, ICIJ, lista suja do MTE, PEP, UE, Reino Unido) no `rfb`; no-op se o da
// origem é igual ao publicado. docs/plataforma/camada-consultas/listas-publicas.md
foreach (['ofac', 'onu', 'mte_escravo', 'icij', 'ue', 'uk', 'pep'] as $lista) {
    Schedule::command('listas:sync', [$lista])->cron(\App\Support\AgendaCargas::cron('lista_'.$lista))->withoutOverlapping()->runInBackground();
}
// Vendas do ITBI (docs/produtos/quanto-vale.md), no mesmo ledger das listas.
foreach (array_keys((array) config('vendas_itbi.cidades')) as $cidade) {
    Schedule::command('vendas-itbi:sync', [$cidade])->cron(\App\Support\AgendaCargas::cron('lista_itbi_'.$cidade))->withoutOverlapping()->runInBackground();
}
if (config('leiloes.ativo', false)) {
    foreach (array_keys(config('leiloes.fontes', [])) as $fonte) {
        Schedule::command('leiloes:sync', [$fonte])->cron(\App\Support\AgendaCargas::cron('lista_leiloes_'.$fonte))
            ->withoutOverlapping()->runInBackground();
    }
}
// Os horários das cargas acima moram em `App\Support\AgendaCargas` — é de lá que o painel
// `/app/admin/bases-locais` lê "próxima execução". O botão "atualizar agora" do painel só grava um
// PEDIDO; quem executa é este comando, aqui no scheduler, porque a carga da PGFN leva ~17 min e o
// worker mata job aos 10 (`--timeout=600`) e a fila o reentrega aos ~16 (`retry_after`).
// `runInBackground` para não travar o laço do `schedule:work` durante a carga.
Schedule::command('bases:atender-pedidos')->everyMinute()->withoutOverlapping(180)->runInBackground();
// Auditoria do padrão de alocação da frota de RPA (docs/plataforma/rpa/organizacao-da-frota.md §8).
//
// DIÁRIO, e de madrugada, porque o que ele mede não muda de minuto a minuto: perfil fora de volume,
// contêiner fora do compose, dois donos no mesmo perfil, código de produção fora do repositório.
// Cadência de plantão aqui seria desperdício — quem cuida do que muda rápido é o `rpa:juntas-vigiar`.
//
// 🔴 `--avisar` só manda e-mail/Telegram quando aparece achado NOVO (`AuditorFrota::novos()`). A
// frota carrega violações estruturais que só saem com janela do Felipe, e repetir as mesmas toda
// noite treinaria o leitor a apagar o aviso — é assim que a próxima passa batida.
//
// ⚠️ Depende do inventário que o HOST grava (`scripts/rpa/rpa-frota-inventario.sh`), porque o
// `app-1` não tem socket do Docker. Sem ele o comando roda e diz, item por item, o que ficou SEM
// PROVA — nunca acusa por falta de dado.
Schedule::command('rpa:auditar-frota --avisar')->dailyAt('04:40')->timezone('America/Sao_Paulo')->withoutOverlapping();

// Mantém viva a sessão do RI Digital aberta por humano. HORÁRIO porque a janela do portal é de 4 h
// e ROLANTE (medido 2026-08-19): tocar a sessão renova, e renovar é muito mais barato — e mais
// seguro — que relogar, já que o login é onde o captcha aparece. De hora em hora dá 4 chances de
// acertar dentro de cada janela: sobrevive a container reiniciado, fila travada e portal fora do ar
// por um tempo. É no-op barato quando não há sessão importada.
Schedule::command('rpa:sessao-manter')->hourlyAt(37)->withoutOverlapping(90);

// eproc: janela TJSP de 1 h, rolante. Não herdar o intervalo/lock longo do ONR.
//
// 🔴 SEM `runInBackground()` DE PROPÓSITO (medido 2026-09-22): com background, um processo morto
// no meio (recreate de app/scheduler pegando a chamada em voo) some sem log — nem sucesso nem
// falha, silêncio total. Foi o que matou a sessão: 3 disparos em 05:40-06:40 que nunca chegaram no
// `rpa-1` (log dele mudo na janela) e nenhum `Log::warning` correspondente. Rodar INLINE garante
// que o scheduler espera terminar e sempre grava a linha — sucesso ou falha. Custo: ~1-2 s de
// bloqueio do laço do `schedule:work` a cada 20 min, igual aos outros comandos HTTP-only da lista
// acima (nenhum deles usa background). Lock de 5 min segue como segunda trava contra corrida dupla.
Schedule::command('tjsp-eproc:sessao-manter')->cron('*/20 * * * *')->withoutOverlapping(5);
// TJMS (23/11/2026): sessão própria, janela de 2 h. Fora do minuto do TJSP/TJSC para não disputar o RPA.
Schedule::command('tjsp-eproc:sessao-manter --tribunal=tjms')->cron('10,30,50 * * * *')->withoutOverlapping(5);
// Índice da Lista de Distribuição do eproc do TJSP (2026-10-02): ontem e anteontem — o 2º dia pega
// os lançamentos tardios (30/09 tinha 11.271 à noite e 11.273 na manhã seguinte). runInBackground:
// a coleta leva ~2 min e não pode prender o laço do schedule:work. docs/produtos/monitoramento-processos/eproc-distribuicao-tjsp.md
Schedule::command('eproc:distribuicao-coletar --dias=2')->dailyAt('06:30')->timezone('America/Sao_Paulo')->withoutOverlapping(60)->runInBackground();
// A lista do dia corrente já sai ao vivo (medido 2026-10-02 17:36: veio até a distribuição de 17:36:29).
// 3 leituras no dia — de hora em hora ficava caro (decisão do Felipe, 2026-10-02). Cada coleta já faz
// as vigilâncias do TJSP lerem o índice.
Schedule::command('eproc:distribuicao-coletar --hoje')->cron('0 11,15,19 * * 1-5')->timezone('America/Sao_Paulo')->withoutOverlapping(60)->runInBackground();
// Keep-alive das juntas (govbr-manter.mjs no rpa-1) relata a cada 5 min; restart do rpa-1 mata o
// processo sem deixar ninguém relatar, então o SILÊNCIO é o sinal. Aviso 1× por episódio.
Schedule::command('rpa:juntas-vigiar')->cron('3-59/10 * * * *')->withoutOverlapping(5);
// Saldo do 2Captcha (20/11/2026): todo relogin gov.br depende dele; o vigia acima acusa abaixo de R$ 5.
Schedule::command('rpa:saldo-solver')->hourlyAt(53)->withoutOverlapping(5);
// Entradas públicas: 6h quando aprovadas; reteste de falha em10min. GET/schema, sem emissão/solver.
Schedule::command('rpa:canario-publico')->cron('5-59/10 * * * *')->withoutOverlapping(8);

// Reconciliação da Pesquisa Prévia: confere na origem o que as nossas linhas dizem. Só LÊ — nunca
// paga. Duas vezes ao dia porque o pendente do portal vence em 5 dias e o caso ruim (dinheiro fora
// sem serviço) tem de aparecer no mesmo dia, não na semana seguinte.
Schedule::command('rpa:reconciliar')->twiceDaily(9, 16)->withoutOverlapping();

// F3 — a MESMA reconciliação no sentido contrário: pedido pago no PNB sobre o qual não temos linha
// nenhuma. `rpa:reconciliar` sozinho nunca acha esses, porque parte da nossa linha; foi assim que
// dois pedidos (R$ 15,24) saíram do saldo em 2026-08-19 sem nada do nosso lado saber que existiam.
//
// Uma vez por dia, e não duas: a listagem é grátis mas percorre 90 dias, e o achado aqui não é
// prazo — é dinheiro parado, que espera algumas horas sem piorar. `--aplicar` grava o protocolo no
// pedido nosso que perdeu o vínculo e avisa os admins do órfão de verdade; nenhum dos dois
// caminhos paga ou protocola coisa nenhuma.
Schedule::command('rpa:reconciliar --listagem --aplicar')->dailyAt('06:40')->withoutOverlapping();

// Entrega tardia da Pesquisa Prévia: o que passou da espera de tela (3 min) e ficou no card como
// acompanhamento. A cada minuto porque a origem responde em ~1 min — de meia em meia hora, um
// resultado pronto ficaria invisível por meia hora com o cliente já cobrado. Leitura grátis, e a
// varredura é vazia quando não há pedido esperando.
// Em segundo plano e com trava de 30 min: o download de um CNPJ com muitos imóveis leva ~10 min
// (lote 889) e `rpa.onr.resultado_timeout` deixa esperar até 15; no laço do `schedule:work` isso
// atrasaria todo o resto do minuto. Duplicata não acontece — cada pedido tem trava própria.
Schedule::command('rpa:pesquisa-previa-entregar')->everyMinute()->withoutOverlapping(30)->runInBackground();
// Rede de segurança da fila por conta: pedido ENFILEIRADO cujo job foi descartado na trava e não foi
// chamado pelo anterior. Ver `RpaPesquisaPreviaDespacharCommand`.
Schedule::command('rpa:pesquisa-previa-despachar')->cron('1-59/2 * * * *')->withoutOverlapping(5);

// Concessões administrativas: o entitlement já respeita o instante exato de término, então isto
// só arruma o registro e não precisa rodar todo minuto.
Schedule::command('assinatura:expirar-personalizados')->cron('13-59/15 * * * *')->withoutOverlapping(10);

// Cancelada pelo cliente: o plano vale até o fim do período pago (Termos de Uso, 2026-10-16).
Schedule::command('assinatura:encerrar-canceladas')->everyFiveMinutes()->withoutOverlapping(10);

// Sonda da fila `api` (§9.5 do padrão da API, 2026-10-14). Com worker próprio, o modo de falha da
// API é parar em silêncio: o cliente faz polling num protocolo que ninguém processa. Avisa admin por
// e-mail + Telegram quando um job passa de `api.sonda.idade_maxima_minutos` esperando; 1 aviso/hora.
Artisan::command('parceiro:retomar-teto', function (\App\Services\Api\TetoCartorioParceiro $teto) {
    foreach (\App\Models\Account::whereIn('id', config('api.relatorios.isentas', []))->get() as $conta) {
        $teto->retomar($conta);
    }
});
Artisan::command('parceiro:liberar-teto {valor}', function (\App\Services\Api\TetoCartorioParceiro $teto) {
    $valor = str_replace(',', '.', $this->argument('valor'));
    if (! preg_match('/^\d{1,9}(?:\.\d{1,2})?$/D', $valor) || (float) $valor <= 0) {
        $this->error('Informe um valor positivo em reais.');

        return 1;
    }
    $teto->adicionar((float) $valor);

    return $this->call('parceiro:retomar-teto');
});
// Minuto 4 de cada cinco: o :00 já tem 15 comandos em alguns horários (SchedulerBatimentoTest).
Schedule::command('parceiro:retomar-teto')->cron('4-59/5 * * * *')->withoutOverlapping();
Schedule::command('api:sonda-fila')->everyFiveMinutes()->withoutOverlapping(10);
// Cota diária (08/12/2026): fim do dia de São Paulo, quando o uso do dia já está fechado. Só avisa.
Schedule::command('planos:vigiar-cota-diaria')->dailyAt('23:50')->timezone('America/Sao_Paulo')->withoutOverlapping();
// Vigia do gasto do assistente (tetos por faixa, dia comercial em SP): acusa conta acima do teto.
Schedule::command('assistente:vigiar-gasto')->cron('14-59/15 * * * *')->withoutOverlapping(10);
Schedule::command('pdpj:vigiar-recusa')->cron('11-59/15 * * * *')->withoutOverlapping(5);
Schedule::command('analista:derivar-desistencias')->cron('1-59/10 * * * *')->withoutOverlapping(10);
Schedule::command('analista:classificar')->hourlyAt(8)->withoutOverlapping();
// Poda do rastro de uso (retencao em `analista.eventos_retencao_dias`, 180 dias). O volume e o
// unico risco real de infraestrutura desta feature, e navegacao de pessoa nomeada guardada alem da
// utilidade e passivo. Madrugada, fora da janela em que alguem olha a tela.
Schedule::command('analista:podar-eventos')->dailyAt('03:20')->timezone('America/Sao_Paulo')
    ->withoutOverlapping();
// O parecer da IA: SEM ele o analista nunca tem o que recomendar, e o aviso das linhas abaixo
// fica mudo para sempre. `--limite=10` é o teto de custo por construção: a R$ 0,002 o parecer,
// são ~R$ 0,60/mês. Subiu de 3 para 10 em 05/11 a pedido do Felipe: a 3/dia as 34 pessoas de
// `nunca_rodou` levavam 12 dias para ter parecer, a 10/dia levam 4. O teto de quantas
// recomendações CHEGAM a ele não muda (2/resumo, 3/dia em `config/analista.php`): escrever mais
// enche a fila da tela, não o WhatsApp dele.
// Antes do `analista:medir` (07:40) e do resumo das 08:00, para o bloco do dia sair com parecer
// novo. Idempotente: não repete quem já tem pendente no mesmo estado.
Schedule::command('analista:parecer --limite=10')->dailyAt('07:30')->timezone('America/Sao_Paulo')
    ->withoutOverlapping(30);
// Medição da campanha: gasto de cada crédito aprovado em 14 dias. Depois do parecer (07:30), antes do resumo (08:00).
Schedule::command('analista:medir')->dailyAt('07:40')->timezone('America/Sao_Paulo')->withoutOverlapping();
// Aviso imediato do analista ao WhatsApp do dono: só classe quente, 1 por hora, dentro do teto do dia.
// Depois da classificação (hh:05) para ver o estado do momento.
Schedule::command('analista:avisar --enviar')->hourlyAt(19)->timezone('America/Sao_Paulo')->withoutOverlapping(30)
    ->when(fn () => (bool) config('analista.aviso_ativo'));

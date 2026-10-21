<?php

namespace App\Services\Monitoramento;

use App\Jobs\VarrerProcessosJob;
use App\Models\Processo;
use App\Models\User;
use App\Services\SaldoService;

/**
 * Liga e desliga o monitoramento de UM processo, e agenda a próxima varredura.
 *
 * A unidade é o processo (R$ 15/mês cada), e não o cliente, porque o CUSTO também escala com a
 * dispersão da carteira: uma consulta cobre até 25 processos **da mesma parte**, então 50
 * processos de 30 clientes custam 30 chamadas, não 2. Cobrar por cliente daria prejuízo em
 * carteira fragmentada — ver docs/produtos/monitoramento-processos/README.md §Cobrança.
 */
class MonitorarProcessoService
{
    public function __construct(
        private TribunalRouter $router,
        private SaldoService $saldo,
        private PrecoMonitoramento $precos,
        private AbatimentoBusca $abatimento,
        private VinculosProcesso $vinculos,
        // Etapa 1 da espera sai daqui, no mesmo instante do despacho: strip que só nasce quando o
        // worker pega o job deixaria o primeiro segundo depois do pagamento sem estado nenhum —
        // que é exatamente o spinner cego que esta feature veio remover.
        private ProgressoVarredura $progresso,
        // Quem decide a pasta do processo. Processo sem parte vira chamada paga por processo em
        // vez de por parte, e some das pastas do acervo — ver `ParteDoProcesso`.
        private ParteDoProcesso $partes,
    ) {}

    /**
     * Ativa o monitoramento de um processo, criando o registro se ainda não existir.
     *
     * @param  bool  $despacharVarredura  false quando quem chama vai despachar o lote inteiro de
     *                                    uma vez — um job por processo destruiria o agrupamento.
     * @param  bool  $semPastaPermitido  cliente opcional (2026-10-21): sem escolha nem herança o
     *                                   processo nasce com cliente e participante nulos.
     * @return array{ok: bool, processo: ?Processo, erro: ?string, abatido: float}
     */
    public function ativar(
        User $user,
        string $numero,
        ?int $clienteId = null,
        ?int $participanteId = null,
        mixed $periodo = null,
        bool $despacharVarredura = true,
        bool $parteJaResolvida = false,
        bool $semPastaPermitido = false,
    ): array {
        $numeroCnj = Processo::normalizarNumero($numero);

        // Cobertura ANTES de qualquer coisa: vender monitoramento de tribunal que não se consegue
        // consultar é o pior defeito possível — o cliente paga e recebe silêncio, que é
        // indistinguível de "nada aconteceu".
        if (($motivo = $this->router->motivoNaoCobre($numeroCnj)) !== null) {
            return ['ok' => false, 'processo' => null, 'erro' => $motivo, 'abatido' => 0.0];
        }

        // A PASTA vem antes de qualquer escrita: processo sem parte é cobrado por processo em vez
        // de por parte e some das pastas do acervo. Depois do guard de cobertura de propósito —
        // "este tribunal não é atendido" é a resposta mais útil e não pode perder a vez para
        // "escolha um cliente". Ver `ParteDoProcesso`.
        if (! $parteJaResolvida) {
            $parte = $this->partes->resolver($user, $participanteId, $clienteId, $numeroCnj, $semPastaPermitido);

            if (! $parte['ok']) {
                return [
                    'ok' => false,
                    'processo' => null,
                    'erro' => $parte['erro'],
                    'codigo' => $parte['codigo'],
                    'abatido' => 0.0,
                ];
            }

            [$participanteId, $clienteId] = [$parte['participante_id'], $parte['cliente_id']];
        }

        // `comArquivados()`: o dormente existe para a unique `(user_id, numero_cnj)` mesmo
        // escondido do acervo. Sem isto, mandar monitorar um processo arquivado tentaria criar
        // um segundo e estouraria. Monitorar é justamente o ato que o traz de volta — inclusive o
        // que o usuário excluiu: é pelo número, então ele quer ESTE processo (ver `ExcluirProcessos`).
        $processo = Processo::comArquivados()->firstOrNew([
            'user_id' => $user->id,
            'numero_cnj' => $numeroCnj,
        ]);
        $processo->arquivado_em = null;
        $processo->excluido_em = null;

        if ($processo->monitorado) {
            // Nada de novo foi assumido — e o abatimento paga a CONVERSÃO, não o clique.
            return ['ok' => true, 'processo' => $processo, 'erro' => null, 'abatido' => 0.0];
        }

        // Saldo é checado na ativação para o usuário saber na hora; quem debita é a varredura
        // (`CobrancaMonitoramento`), imediatamente antes de consultar. O piso é UMA varredura —
        // que é o que a ativação vai gastar — e não a projeção do mês: exigir 30 verificações
        // adiantadas recusaria quem tem saldo para começar, e o produto já sabe pausar sozinho
        // quando o saldo acaba no meio do caminho.
        if (! $this->saldo->hasEnough($user, $this->precos->precoMonitoramentoDe(
            $user, $this->precos->chaveFonteDe($numeroCnj, $processo->grau),
        ))) {
            return [
                'ok' => false,
                'processo' => null,
                'erro' => 'Saldo insuficiente para monitorar mais um processo.',
                'abatido' => 0.0,
            ];
        }

        // Com o GRAU que o processo já tem: o nascido pelo DJEN com origem `0000` é 2º grau, e sem
        // isto ganhava a fonte do 1º grau (processo 12159, 2026-09-30).
        $fonte = $this->router->resolver($numeroCnj, $processo->grau);
        // Período inválido cai no automático em vez de recusar a ativação: o usuário quer
        // monitorar, e o default é seguro (diário).
        $escolhido = Processo::periodoValido($periodo);

        $processo->fill([
            'numero_formatado' => Processo::formatarNumero($numeroCnj),
            'tribunal' => Processo::tribunalDoNumero($numeroCnj),
            'fonte_chave' => method_exists($fonte, 'chave') ? $fonte->chave() : null,
            'monitorado' => true,
            'monitorado_desde' => now(),
            'frequencia_escolhida' => $escolhido,
            'frequencia_dias' => $escolhido ?? 1,
            // Primeira varredura imediata: é ela que traz a linha de base (as 5 movimentações
            // atuais), e sem ela a tela fica vazia até o dia seguinte.
            'proxima_varredura_em' => now(),
            'monitoramento_pausado_motivo' => null,
        ]);

        $processo->participante_id ??= $participanteId;
        $processo->cliente_id ??= $clienteId;
        $processo->primeira_vez_em ??= now();
        $processo->save();

        // Religa os apensos que apontavam para ESTE número e ainda não tinham processo no acervo.
        //
        // Sem isto, monitorar o apenso pelo botão "Monitorar também" não fechava o aviso de
        // cobertura falsa do principal: `apensosDescobertos()` olha `ligado?->monitorado`, e o
        // `ligado` só existe depois que `processo_ligado_id` é preenchido. Como o preenchimento só
        // acontecia na PERSISTÊNCIA (após a varredura, que é assíncrona e nem dispara para
        // processo que já tem histórico), a tela seguia dizendo "1 apenso está fora do
        // monitoramento" logo depois de o usuário ter pago para cobri-lo — o pior momento
        // possível para o produto parecer errado. Ver docs/verticais/advocacia/feats/apensos-e-processos-ligados.md.
        $this->vinculos->religarPendentes($processo);

        // Abatimento da busca: o produto cobra por PROCESSO, e a busca que descobriu esta parte
        // volta ao saldo agora que ela virou assinatura. Roda por parte e uma vez só — chamar aqui,
        // e não no lote, cobre também quem clica "Monitorar" numa linha da listagem.
        // O teto é o compromisso MENSAL estimado, não a varredura única que acabou de ser
        // assumida: a busca custa mais que R$ 0,60, e limitar a devolução ao débito imediato
        // faria a caução voltar em migalhas — que é o oposto de "quem converte não paga pela
        // descoberta".
        $abatido = $this->abatimento->aplicar(
            $user,
            $processo->participante_id,
            $processo->cliente_id,
            $this->precos->mensalEstimadoPorProcesso($user, $processo->frequencia_dias),
        );

        if ($despacharVarredura) {
            if ($this->precisaLinhaDeBase($processo)) {
                $this->progresso->fila([$processo]);
            }

            // O job inicia a cobrança para TODO processo novo. Só consulta o tribunal quando falta
            // a linha de base; histórico vindo da busca não é pago duas vezes, mas o primeiro ciclo
            // também não fica até uma hora esperando o scheduler.
            VarrerProcessosJob::dispatch([$processo->id]);
        }

        return ['ok' => true, 'processo' => $processo, 'erro' => null, 'abatido' => $abatido];
    }

    /**
     * O processo precisa de uma varredura AGORA, ou já chegou com histórico?
     *
     * Quem cola o número CNJ não trouxe nada junto: sem varredura imediata a timeline fica vazia
     * até o próximo tick horário do scheduler. Já o processo que veio da busca por documento foi
     * gravado pelo `ProcessarConsultaJob` junto com as movimentações que a consulta paga trouxe —
     * varrer de novo seria pagar duas vezes pelo mesmo dado, com segundos de diferença.
     *
     * Contar movimentação separa os dois casos sem o serviço precisar saber de onde veio o clique.
     */
    private function precisaLinhaDeBase(Processo $processo): bool
    {
        return ! $processo->temHistoricoDoTribunal();
    }

    /**
     * Ativa vários processos de uma vez — o desfecho da busca por documento, em que o usuário vê
     * a relação da parte e escolhe o que acompanhar.
     *
     * A diferença que justifica um método próprio é o **saldo**: `ativar()` confere uma unidade
     * por vez, e num lote de 25 isso significaria ligar 18 e recusar 7 no meio, deixando o
     * usuário com uma carteira que ele não escolheu. Aqui a conferência é do TOTAL, antes de
     * ligar qualquer coisa: ou cabe tudo, ou não começa.
     *
     * Devolve DOIS números, e eles não são o mesmo (desde 2026-08-18):
     *  - `custo_imediato` — o que sai do saldo agora, uma varredura por processo ligado. É contra
     *    ele que o saldo é conferido, porque é o único valor certo.
     *  - `custo_mensal_estimado` — projeção no ritmo diário, que é como todo processo nasce. Cai
     *    sozinha quando a cadência adaptativa afrouxa, então é estimativa e a tela precisa dizer
     *    isso.
     *
     * @param  list<string>  $numeros
     * @return array{ok: bool, erro: ?string, ativados: int, ja_monitorados: int, custo_imediato: float, custo_mensal_estimado: float, unitario: float, abatido: float, falhas: list<array{numero: string, erro: string}>}
     */
    public function ativarVarios(
        User $user,
        array $numeros,
        ?int $clienteId = null,
        ?int $participanteId = null,
        mixed $periodo = null,
    ): array {
        $numeros = array_values(array_filter(array_unique(
            array_map(fn ($n) => Processo::normalizarNumero((string) $n), $numeros),
        )));

        $jaMonitorados = Processo::where('user_id', $user->id)
            ->whereIn('numero_cnj', $numeros)
            ->where('monitorado', true)
            ->pluck('numero_cnj')
            ->all();

        $aLigar = array_values(array_diff($numeros, $jaMonitorados));

        $unitario = $this->precos->precoMonitoramentoDe($user);
        $imediato = round(count($aLigar) * $unitario, 2);

        // Processo novo nasce diário (`frequencia_dias = 1`), então a projeção do lote usa esse
        // ritmo — é o teto, e o número só cai daqui para baixo quando a cadência afrouxar.
        $mensal = round(count($aLigar) * $this->precos->mensalEstimadoPorProcesso($user, 1), 2);

        $vazio = [
            'ativados' => 0,
            'ja_monitorados' => count($jaMonitorados),
            'custo_imediato' => $imediato,
            'custo_mensal_estimado' => $mensal,
            'unitario' => $unitario,
            'abatido' => 0.0,
            'falhas' => [],
        ];

        if ($aLigar === []) {
            return ['ok' => true, 'erro' => null] + $vazio;
        }

        // Confere contra o débito IMEDIATO, não contra a projeção: recusar quem tem R$ 5 porque o
        // mês projetado dá R$ 18 seria barrar uma compra que o saldo cobre — e o produto pausa
        // sozinho, sem dívida, se o saldo acabar depois.
        if (! $this->saldo->hasEnough($user, $imediato)) {
            return [
                'ok' => false,
                'erro' => 'Saldo insuficiente para monitorar '.count($aLigar).' processo(s): '
                    .'a primeira verificação de cada um custa R$ '
                    .number_format($imediato, 2, ',', '.').'.',
            ] + $vazio;
        }

        // Pasta resolvida UMA vez para o lote inteiro, não por número. Resolver dentro do laço
        // transformaria um erro único de configuração em 25 falhas individuais e, pior, poderia
        // herdar pastas diferentes por processo — metade do lote num cliente, metade em outro.
        $parte = $this->partes->resolver($user, $participanteId, $clienteId);

        if (! $parte['ok']) {
            return ['ok' => false, 'erro' => $parte['erro'], 'codigo' => $parte['codigo']] + $vazio;
        }

        [$participanteId, $clienteId] = [$parte['participante_id'], $parte['cliente_id']];

        $ativados = 0;
        $abatido = 0.0;
        $falhas = [];
        $ativadosIds = [];

        foreach ($aLigar as $numero) {
            $r = $this->ativar($user, $numero, $clienteId, $participanteId, $periodo, false, true);

            if ($r['ok']) {
                $ativados++;
                $ativadosIds[] = $r['processo']->id;
                // Só a primeira ativação da parte devolve algo (a trava é por parte); somar aqui
                // é o que faz o valor chegar à tela sem o lote precisar saber dessa regra.
                $abatido += $r['abatido'];

                if ($this->precisaLinhaDeBase($r['processo'])) {
                    $this->progresso->fila([$r['processo']]);
                }

                continue;
            }

            // Falha individual NÃO aborta o lote: numa relação de 25 processos da mesma parte, um
            // que caiu em tribunal descoberto não pode impedir os outros 24. O motivo volta por
            // número para a tela dizer qual e por quê.
            $falhas[] = ['numero' => Processo::formatarNumero($numero) ?? $numero, 'erro' => (string) $r['erro']];
        }

        // UM job para a coleção inteira. `VarreduraProcessos::agrupar()` cobre até 25 processos da
        // mesma parte numa chamada só — despachar por processo viraria 25 chamadas pagas.
        if ($ativadosIds !== []) {
            VarrerProcessosJob::dispatch($ativadosIds);
        }

        return [
            'ok' => true,
            'erro' => null,
            'ativados' => $ativados,
            'ja_monitorados' => count($jaMonitorados),
            'custo_imediato' => round($ativados * $unitario, 2),
            'custo_mensal_estimado' => round($ativados * $this->precos->mensalEstimadoPorProcesso($user, 1), 2),
            'unitario' => $unitario,
            'abatido' => round($abatido, 2),
            'falhas' => $falhas,
        ];
    }

    /** Desliga o monitoramento. O acervo e a timeline ficam — o usuário pagou por eles. */
    public function desativar(Processo $processo): void
    {
        $processo->update([
            'monitorado' => false,
            'proxima_varredura_em' => null,
            'monitoramento_pausado_motivo' => 'manual',
            // Carimba até onde a cobertura foi paga. É isto que faz a frase acima ser verdade: sem
            // a marca, a trava comercial só conhecia a borda da DESCOBERTA e engolia de volta toda
            // a trilha da assinatura — o usuário desligava e via meses de movimentação já lida
            // virarem "Assine para ver". Ver `ProcessoMovimentacao::foraDaCobertura()`.
            'monitorado_ate' => now(),
        ]);
    }

    /**
     * Define o período de verificação escolhido pelo cliente.
     *
     * `null` devolve o processo ao modo AUTOMÁTICO (o motor decide, com backoff). Período fixado
     * desliga o backoff — respeitar a escolha é o ponto de existir a opção.
     *
     * @return bool false se o período não é um dos aceitos
     */
    public function definirPeriodo(Processo $processo, mixed $dias): bool
    {
        if ($dias !== null && Processo::periodoValido($dias) === null) {
            return false;
        }

        $escolhido = $dias === null ? null : Processo::periodoValido($dias);

        $processo->update([
            'frequencia_escolhida' => $escolhido,
            // Aplica já: mudar de mensal para diário e só valer no mês que vem seria o oposto do
            // que o usuário pediu ao apertar o botão.
            'frequencia_dias' => $escolhido ?? 1,
            'proxima_varredura_em' => $processo->monitorado
                ? $processo->momentoDaVarredura(now()->addDays($escolhido ?? 1))
                : null,
        ]);

        return true;
    }

    /**
     * Agenda a próxima varredura.
     *
     * Dois modos:
     *  - **escolhido pelo cliente** — respeita o período, sem backoff;
     *  - **automático** (default) — achou movimentação ⇒ volta a diário (processo quente costuma
     *    continuar quente: o corpus tem caso de 5 movimentações em 2 dias); nada achou ⇒ afrouxa
     *    1 → 2 → 4, teto em `FREQUENCIA_MAX_DIAS`, porque dormente acorda.
     *
     * ⚠️ **A economia do modo automático virou do CLIENTE** (2026-08-18). Enquanto o preço era
     * mensal, afrouxar a cadência reduzia só o custo interno e a fatura não mudava. Com R$ 0,60
     * por varredura, cada dia a mais de intervalo é uma cobrança a menos — um processo dormente
     * desce sozinho de ~R$ 18 para ~R$ 4,50 no mês. O efeito colateral é que quem decide o tamanho
     * da fatura passou a ser este método: nenhuma tela pode prometer valor mensal fechado.
     */
    public function agendarProxima(Processo $processo, bool $houveMovimentacao): void
    {
        if ($processo->periodoFixadoPeloCliente()) {
            $frequencia = Processo::periodoValido($processo->frequencia_escolhida);
        } else {
            $frequencia = $houveMovimentacao
                ? 1
                : min($processo->frequencia_dias * 2, Processo::FREQUENCIA_MAX_DIAS);
        }

        // Lacuna força diário — inclusive sobre a escolha do cliente. Já se perdeu movimentação
        // uma vez neste processo, e a única defesa possível é encurtar o intervalo: não existe
        // consulta profunda nesta fonte (medido). O usuário é avisado na tela, e o período dele
        // volta a valer quando a lacuna for suprida.
        if ($processo->possivel_lacuna) {
            $frequencia = 1;
        }

        // Plano de mensalidade (Gratuito, 2026-10-08): fonte com custo real fica no teto de
        // cadência — o mês é preço fechado, e varredura diária no PJe do TJBA passaria dele.
        if ($processo->user !== null) {
            $frequencia = max($frequencia, $this->precos->frequenciaMinimaDias(
                $processo->user,
                $this->precos->chaveFonteDe($processo->numero_cnj, $processo->grau),
            ));
        }

        $processo->update([
            'frequencia_dias' => $frequencia,
            // Só DIA ÚTIL (2026-08-19): o tribunal não distribui no fim de semana e o DJE não
            // publica, então varrer no sábado devolve a resposta de sexta e cobra R$ 0,60 do
            // cliente por ela. No ritmo diário isso eram ~9 das 30 verificações do mês.
            // Espalhado em 03:00–06:00 SP por `id` (fila de 2026-10-01): ver `Processo::momentoDaVarredura`.
            'proxima_varredura_em' => \App\Support\Monitoramento\CalendarioForense::proximoDiaUtil(
                $processo->momentoDaVarredura(now()->addDays($frequencia))
            ),
            'ultima_verificacao_em' => now(),
            // Varredura que chegou até aqui CONSULTOU: o tribunal voltou. Limpar o motivo é o que
            // reabre o ciclo de cobrança (a cobrança pula quem está pausado por cobertura) e o que
            // tira o aviso de fonte fora do ar da tela. Antes quem limpava era só a cobrança —
            // com a cobrança agora pulando esses processos, o motivo grudaria para sempre e o
            // processo nunca mais seria cobrado. Pausa por SALDO não se limpa aqui: quem a
            // resolve é o pagamento do ciclo.
            'monitoramento_pausado_motivo' => $processo->monitoramento_pausado_motivo === 'cobertura'
                ? null
                : $processo->monitoramento_pausado_motivo,
        ]);
    }

    /** Pausa por saldo — reversível sozinha quando o usuário recarrega. */
    public function pausarPorSaldo(Processo $processo): void
    {
        $processo->update([
            'monitoramento_pausado_motivo' => 'saldo',
            // NÃO desliga `monitorado`: a assinatura continua existindo e volta a rodar assim que
            // houver saldo. Desligar exigiria o usuário reativar à mão, e ele perderia prazo sem
            // entender por quê.
            'proxima_varredura_em' => now()->addDay(),
        ]);
    }
}

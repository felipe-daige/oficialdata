<?php

namespace App\Services\Monitoramento;

use App\Jobs\VarrerLoteMonitoradoJob;
use App\Models\Processo;
use App\Models\ProcessoColagem;
use App\Models\ProcessoGaveta;
use App\Models\User;
use App\Services\PricingCatalogService;
use App\Services\SaldoService;
use App\Support\Monitoramento\NumeroCnj;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

/**
 * Lote colado de números CNJ: o usuário cola até 100 números, vê o total e confirma uma vez.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md. O total sai na confirmação e a
 * leitura é PRÉ-PAGA: a primeira verificação de cada processo novo é cobrada aqui, na requisição, o
 * valor fica gravado na linha (`processos.prepago_valor`) e os jobs saem com `prepago: true`. Quem ler
 * primeiro passa pela `cobrarProcesso`, que consome esse valor sem debitar de novo; o que ninguém ler
 * volta ao saldo pelo valor guardado. A leitura corre em jobs por grupo (`DespachoVarredura`) e não
 * num job único porque o worker tem `--timeout=600`: 100 leituras por número num só job estourariam.
 *
 * ⚠️ O débito sai POR PROCESSO (`cobrarProcesso`, o único primitivo com reserva e trilha), não numa
 * transação única do total: o saldo é conferido antes, mas um gasto concorrente dentro da mesma
 * requisição ainda pode deixar parte dos processos sem cobrança — esses aparecem em
 * `pausados_saldo`, ligados e pausados por saldo. Desvio aceito do "total numa transação só" da spec.
 *
 * Ordem de ligar (determinística, e é ela que faz o total mostrado ser o debitado): primeiro os
 * `religar` por id crescente, depois os `buscar` na ordem do texto. A franquia de processos
 * inclusos é por posição, então `conferir` precifica nessa MESMA ordem — inclusive os que têm
 * histórico, que ocupam vaga mas não pagam — e `confirmar` confere a soma real depois de ligar,
 * desligando tudo e devolvendo `preco_mudou` se ela passar do que foi mostrado.
 *
 * `conferir` não escreve nada e `confirmar` roda em ordem fixa, cada passo só depois do anterior,
 * para que recusa (limite, preço, saldo, pasta, gaveta) nunca deixe processo criado pela metade.
 */
class LoteColadoCnj
{
    public const LIMITE = 100;

    public const GAVETA_MAX = 120;

    public function __construct(
        private PrecoMonitoramento $precos,
        private TribunalRouter $router,
        private SaldoService $saldo,
        private ParteDoProcesso $partes,
        private MonitorarProcessoService $monitorar,
        private CobrancaMonitoramento $cobranca,
        private ProgressoVarredura $progresso,
        private DespachoVarredura $despacho,
    ) {}

    /**
     * @return array{ok: bool, erro: ?string, codigo: ?string, itens: list<array<string, mixed>>, contagem: array<string, int>, custo_agora: float, custo_mensal_estimado: float, saldo_suficiente: bool, saldo_motivo?: ?string, saldo_mensagem?: ?string}
     */
    public function conferir(User $user, string $texto, mixed $periodo = null): array
    {
        $extraidos = NumeroCnj::extrairTodos($texto);
        $numeros = $extraidos['numeros'];

        $base = [
            'itens' => [],
            'contagem' => ['buscar' => 0, 'no_acervo' => 0, 'nao_atendido' => 0, 'invalido' => 0],
            'custo_agora' => 0.0,
            'custo_mensal_estimado' => 0.0,
            'saldo_suficiente' => true,
        ];

        if (count($numeros) > self::LIMITE) {
            return ['ok' => false, 'codigo' => 'limite',
                'erro' => 'Cole até '.self::LIMITE.' números por vez. Esta lista tem '.count($numeros).'.'] + $base;
        }

        // Só "nenhum número" é vazio: texto com inválidos ou tribunal não atendido mostra os itens.
        if ($numeros === [] && $extraidos['invalidos'] === []) {
            return ['ok' => false, 'codigo' => 'vazio', 'erro' => 'Nenhum número de processo encontrado no texto.'] + $base;
        }

        $existentes = Processo::comArquivados()
            ->where('user_id', $user->id)
            ->whereIn('numero_cnj', $numeros)
            ->get()
            ->keyBy('numero_cnj');

        $itens = [];

        foreach ($numeros as $numero) {
            $processo = $existentes->get($numero);
            $item = [
                'numero' => $numero,
                'numero_formatado' => Processo::formatarNumero($numero),
                'tribunal' => ($tr = Processo::tribunalDoNumero($numero)) ? TribunalCnj::sigla($tr) : null,
                'grupo' => 'buscar',
                'motivo' => null,
                'preco' => 0.0,
                // Lido na confirmação? Novo e religado sem histórico, sim; religado com histórico só
                // entra na próxima varredura. O drawer usa para não prometer "busca" a quem não é lido.
                'le_agora' => false,
            ];

            if ($processo?->monitorado) {
                $item['grupo'] = 'monitorado';
            } elseif (($motivo = $this->router->motivoNaoCobre($numero)) !== null) {
                $item['grupo'] = 'nao_atendido';
                $item['motivo'] = $motivo;
            } else {
                $item['grupo'] = $processo ? 'religar' : 'buscar';
            }

            $itens[] = $item;
        }

        foreach ($extraidos['invalidos'] as $invalido) {
            $itens[] = [
                'numero' => $invalido, 'numero_formatado' => $invalido, 'tribunal' => null,
                'grupo' => 'invalido', 'motivo' => 'Número fora do padrão CNJ ou com dígito verificador errado.',
                'preco' => 0.0, 'le_agora' => false,
            ];
        }

        // Preço na ORDEM DE LIGAR (religar por id, depois buscar), com ou sem histórico: quem tem
        // histórico ocupa vaga da franquia mas sai a R$ 0.
        $ordem = $this->ordemDeLigar($itens, $existentes);
        $mensalidade = $this->precos->mensalidadeProcessoDe($user) !== null;
        $chaves = array_map(fn (int $i) => $this->precos->chaveFonteDe($itens[$i]['numero'], $existentes->get($itens[$i]['numero'])?->grau), $ordem);
        $precos = $this->precos->primeirasVerificacoes($user, $chaves);

        foreach ($ordem as $posicao => $i) {
            $processo = $existentes->get($itens[$i]['numero']);
            if (! $this->semHistorico($processo)) {
                continue;
            }
            $itens[$i]['le_agora'] = true;
            $itens[$i]['preco'] = (float) (($mensalidade && $processo !== null)
                ? $this->precos->precoMonitoramentoDe($user, $chaves[$posicao], $processo)
                : $precos[$posicao]);
        }

        $contagem = ['buscar' => 0, 'no_acervo' => 0, 'nao_atendido' => 0, 'invalido' => 0];
        foreach ($itens as $item) {
            match ($item['grupo']) {
                'buscar' => $contagem['buscar']++,
                'religar', 'monitorado' => $contagem['no_acervo']++,
                'nao_atendido' => $contagem['nao_atendido']++,
                default => $contagem['invalido']++,
            };
        }

        $custo = round(array_sum(array_column($itens, 'preco')), 2);
        $aAtivar = $contagem['buscar'] + count(array_filter($itens, fn ($i) => $i['grupo'] === 'religar'));
        $mensal = round($aAtivar * $this->precos->mensalEstimadoPorProcesso($user, Processo::periodoValido($periodo) ?? 1), 2);
        $suficiente = $this->saldo->hasEnough($user, $custo);

        return [
            'ok' => true, 'erro' => null, 'codigo' => null,
            'itens' => $itens, 'contagem' => $contagem,
            'custo_agora' => $custo,
            'custo_mensal_estimado' => $mensal,
            'saldo_suficiente' => $suficiente,
            // POR QUE não cabe: `saldo` (o caixa da conta, que o dono recarrega) ou `cota` (o teto
            // do membro, que recarregar não resolve). A tela só oferece "Recarregar saldo" no primeiro.
            ...$this->motivoSemSaldo($user, $custo, $suficiente),
        ];
    }

    /**
     * Quando é o saldo da CONTA que não cobre, diz também quanto falta, o saldo e a recarga mínima:
     * o drawer mostra "Faltam R$ X" em vez de só travar o botão. A recarga mínima vai junto porque
     * ela costuma passar do que falta (spec colar-varios-cnj-conferencia.md, detalhe 2).
     *
     * @return array{saldo_motivo: ?string, saldo_mensagem: ?string, saldo_falta?: float, saldo_atual?: float, recarga_minima?: float}
     */
    private function motivoSemSaldo(User $user, float $custo, bool $suficiente): array
    {
        if ($suficiente) {
            return ['saldo_motivo' => null, 'saldo_mensagem' => null];
        }

        $saldo = round($this->saldo->getBalance($user), 2);
        if ($saldo < round($custo, 2)) {
            return [
                'saldo_motivo' => 'saldo', 'saldo_mensagem' => 'O saldo da conta não cobre este total.',
                'saldo_falta' => round($custo - $saldo, 2),
                'saldo_atual' => $saldo,
                'recarga_minima' => app(PricingCatalogService::class)->getMinimumDeposit(),
            ];
        }

        return ['saldo_motivo' => 'cota', 'saldo_mensagem' => $this->saldo->motivoIndisponibilidade($user, $custo)];
    }

    /**
     * @return array{ok: bool, erro: ?string, codigo: ?string, gaveta_id: ?int, processo_ids: list<int>, cobrado: float, falhas: list<array{numero: string, erro: string}>, pausados_saldo: int, colagem_id: ?int}
     */
    public function confirmar(
        User $user,
        User $ator,
        string $texto,
        string $gavetaNome,
        ?int $clienteId,
        ?int $participanteId,
        mixed $periodo,
        float $precoConfirmado,
    ): array {
        // Carimbo da colagem tirado NA ENTRADA: uma leitura que termine durante a confirmação (outro
        // executor já com a varredura reservada) tem de contar como desfecho desta lista.
        $confirmadaEm = now();
        $saida = fn (?string $erro = null, ?string $codigo = null) => [
            'ok' => $erro === null, 'erro' => $erro, 'codigo' => $codigo, 'gaveta_id' => null,
            'processo_ids' => [], 'cobrado' => 0.0, 'falhas' => [], 'pausados_saldo' => 0, 'colagem_id' => null,
        ];

        $conf = $this->conferir($user, $texto, $periodo);
        if (! $conf['ok']) {
            return $saida($conf['erro'], $conf['codigo']);
        }

        if (round($precoConfirmado, 2) !== round($conf['custo_agora'], 2)) {
            return $saida('O preço mudou desde a conferência. Revise o total e confirme de novo.', 'preco_mudou');
        }

        if (! $this->saldo->hasEnough($user, $conf['custo_agora'])) {
            return $saida($this->motivoSemSaldo($user, $conf['custo_agora'], false)['saldo_mensagem'] ?? 'Saldo insuficiente para este lote.', 'sem_saldo');
        }

        // Só inválidos e/ou tribunal não atendido: nada a acompanhar, e nem gaveta se cria.
        if ($conf['contagem']['buscar'] + $conf['contagem']['no_acervo'] === 0) {
            return $saida('Nenhum processo deste texto pode ser acompanhado.', 'vazio');
        }

        if ($clienteId !== null || $participanteId !== null) {
            $parte = $this->partes->resolver($user, $participanteId, $clienteId, null, true);
            if (! $parte['ok']) {
                return $saida($parte['erro'], $parte['codigo'] === ParteDoProcesso::ERRO_OUTRA_CONTA ? 'outra_conta' : $parte['codigo']);
            }
        }

        $nome = trim($gavetaNome);
        if ($nome === '' || mb_strlen($nome) > self::GAVETA_MAX) {
            return $saida('Dê à gaveta um nome de 1 a '.self::GAVETA_MAX.' caracteres.', 'gaveta');
        }

        try {
            $gaveta = ProcessoGaveta::paraNome($user->id, $nome, $ator->id);
        } catch (UniqueConstraintViolationException) {
            // Duas requisições com o mesmo nome ao mesmo tempo: a outra criou primeiro.
            $gaveta = ProcessoGaveta::where('user_id', $user->id)->where('nome', $nome)->firstOrFail();
        }

        $resultado = $saida();
        $resultado['gaveta_id'] = $gaveta->id;

        $existentes = Processo::comArquivados()->where('user_id', $user->id)
            ->whereIn('numero_cnj', array_column($conf['itens'], 'numero'))->get()->keyBy('numero_cnj');

        $ativados = [];   // Processo, na ordem de ligar
        $anexados = [];   // ids anexados à gaveta NESTA chamada
        $situacoes = [];  // número → [situacao, processo_id, erro], para o registro da colagem

        foreach ($this->ordemDeLigar($conf['itens'], $existentes) as $i) {
            $item = $conf['itens'][$i];

            $r = $this->monitorar->ativar(
                $user, $item['numero'], $clienteId, $participanteId, $periodo,
                despacharVarredura: false, parteJaResolvida: false, semPastaPermitido: true,
            );

            if (! $r['ok'] || ! $r['processo'] instanceof Processo) {
                $erro = (string) ($r['erro'] ?? 'Não foi possível monitorar.');
                $resultado['falhas'][] = ['numero' => $item['numero'], 'erro' => $erro];
                $situacoes[$item['numero']] = [ProcessoColagem::FALHA, null, $erro];

                continue;
            }

            $ativados[] = $r['processo'];
            // Logo após ligar: uma exceção adiante não pode deixar processo ligado fora da gaveta.
            $anexados = [...$anexados, ...$this->anexar($gaveta, [$r['processo']->id])];
        }

        // Os já monitorados também entram na gaveta.
        $jaMonitorados = Processo::where('user_id', $user->id)
            ->whereIn('numero_cnj', array_column(array_filter($conf['itens'], fn ($i) => $i['grupo'] === 'monitorado'), 'numero'))
            ->pluck('id', 'numero_cnj')->all();
        $this->anexar($gaveta, array_values($jaMonitorados));
        foreach ($jaMonitorados as $numero => $id) {
            $situacoes[$numero] = [ProcessoColagem::JA_MONITORADO, (int) $id, null];
        }

        $resultado['processo_ids'] = array_map(fn (Processo $p) => $p->id, $ativados);

        $aCobrar = array_values(array_filter($ativados, fn (Processo $p) => $this->semHistorico($p)));

        // Guarda: com todos já ligados, a soma do preço de cada um é a conta exata da franquia. Se
        // passar do que foi mostrado, desfaz esta chamada e não cobra nada.
        $soma = round(array_sum(array_map(
            fn (Processo $p) => $this->precos->precoMonitoramentoDe($user, $this->precos->chaveFonteDe($p->numero_cnj, $p->grau), $p),
            $aCobrar,
        )), 2);

        if ($soma > round($precoConfirmado, 2)) {
            foreach ($ativados as $p) {
                $this->monitorar->desativar($p);
            }
            if ($anexados !== []) {
                $gaveta->processos()->detach($anexados);
            }

            return $saida('O preço mudou desde a conferência. Revise o total e confirme de novo.', 'preco_mudou');
        }

        $mensalidade = $this->precos->mensalidadeProcessoDe($user) !== null;
        $pagos = [];

        // `finally`: uma exceção no meio da cobrança não pode deixar sem leitura quem já pagou. Mesmo
        // sem o despacho, o pré-pago fica na linha e o scheduler o consome sem debitar quando a
        // reserva de 15 min vencer — o `finally` só poupa essa espera.
        try {
            foreach ($ativados as $p) {
                // Padrão: a leitura sai (paga aqui, pré-paga antes ou reservada por outro executor).
                $situacoes[$p->numero_cnj] = [ProcessoColagem::BUSCANDO, $p->id, null];

                if (! $this->semHistorico($p)) {
                    // A linha de base já existe: só agenda a próxima, sem cobrar nem consultar.
                    $situacoes[$p->numero_cnj] = [ProcessoColagem::RELIGADO, $p->id, null];
                    $p->update(['proxima_varredura_em' => $p->momentoDaVarredura(now()->addDays(max(1, (int) $p->frequencia_dias)))]);

                    continue;
                }

                // Pago numa confirmação anterior e ainda não lido (desligado e colado de novo antes
                // do job): a `cobrarProcesso` consumiria esse pré-pago sem debitar, e gravar outro
                // por cima diria que esta chamada cobrou. Reaproveita o que já foi pago.
                if (Processo::withoutGlobalScopes()->whereKey($p->id)->whereNotNull('prepago_valor')->exists()) {
                    $pagos[] = $p;

                    continue;
                }

                $valor = $this->precos->precoMonitoramentoDe($user, $this->precos->chaveFonteDe($p->numero_cnj, $p->grau), $p);

                switch ($this->cobranca->cobrarProcesso($p)) {
                    case CobrancaMonitoramento::COBRADO:
                        $resultado['cobrado'] = round($resultado['cobrado'] + $valor, 2);
                        VarrerLoteMonitoradoJob::marcarPrepago($p, $valor, $mensalidade);
                        $pagos[] = $p;
                        break;
                    case CobrancaMonitoramento::SEM_SALDO:
                        $resultado['pausados_saldo']++;
                        $situacoes[$p->numero_cnj] = [ProcessoColagem::PAUSADO_SALDO, $p->id, null];
                        break;
                    case CobrancaMonitoramento::AGENDADA:
                        // Outro executor já reservou esta varredura: ele lê, e ninguém é cobrado duas vezes.
                        break;
                    default:
                        $resultado['falhas'][] = ['numero' => $p->numero_cnj, 'erro' => 'Não foi possível cobrar a primeira verificação.'];
                        $situacoes[$p->numero_cnj] = [ProcessoColagem::FALHA, $p->id, 'Não foi possível cobrar a primeira verificação.'];
                }
            }
        } finally {
            if ($pagos !== []) {
                $colecao = collect($pagos);
                $this->progresso->fila($colecao);
                $this->despacho->despachar($colecao, prepago: true);
            }
        }

        $resultado['colagem_id'] = $this->registrarColagem($user, $ator, $gaveta, $conf['itens'], $situacoes, $resultado['cobrado'], $confirmadaEm);

        return $resultado;
    }

    /**
     * O retrato desta confirmação para a tela de acompanhamento. Roda depois de tudo cobrado e
     * despachado, e nunca derruba a confirmação: sem ele a lista só perde a tela própria (o
     * drawer cai na gaveta), e o dinheiro já saiu.
     *
     * @param  list<array<string, mixed>>  $itens  os itens do `conferir`
     * @param  array<string, array{0: string, 1: ?int, 2: ?string}>  $situacoes  número → [situacao, processo_id, erro]
     */
    private function registrarColagem(User $user, User $ator, ProcessoGaveta $gaveta, array $itens, array $situacoes, float $cobrado, \DateTimeInterface $confirmadaEm): ?int
    {
        try {
            return ProcessoColagem::create([
                'user_id' => $user->id,
                'criado_por' => $ator->id,
                'gaveta_id' => $gaveta->id,
                'gaveta_nome' => $gaveta->nome,
                'cobrado' => $cobrado,
                'confirmada_em' => $confirmadaEm,
                'itens' => array_map(function (array $item) use ($situacoes) {
                    [$situacao, $processoId, $erro] = $situacoes[$item['numero']] ?? [ProcessoColagem::FORA, null, null];

                    return [
                        'numero' => $item['numero'],
                        'numero_formatado' => $item['numero_formatado'],
                        'tribunal' => $item['tribunal'],
                        'grupo' => $item['grupo'],
                        'motivo' => $item['motivo'],
                        'preco' => $item['preco'],
                        'situacao' => $situacao,
                        'processo_id' => $processoId,
                        'erro' => $erro,
                    ];
                }, $itens),
            ])->id;
        } catch (\Throwable $e) {
            Log::warning('processos.colagem.nao_registrada', ['user_id' => $user->id, 'gaveta_id' => $gaveta->id, 'erro' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Índices dos itens a ligar, na ordem canônica: `religar` por id crescente, depois `buscar` na
     * ordem do texto.
     *
     * @param  list<array<string, mixed>>  $itens
     * @param  \Illuminate\Support\Collection<string, Processo>  $existentes
     * @return list<int>
     */
    private function ordemDeLigar(array $itens, $existentes): array
    {
        $religar = [];
        $buscar = [];
        foreach ($itens as $i => $item) {
            if ($item['grupo'] === 'religar') {
                $religar[$i] = (int) $existentes->get($item['numero'])?->id;
            } elseif ($item['grupo'] === 'buscar') {
                $buscar[] = $i;
            }
        }
        asort($religar);

        return [...array_keys($religar), ...$buscar];
    }

    /**
     * Anexa à gaveta só quem ainda não está (attach, não sync com atributos: o sync reescreveria o
     * `created_at` de quem já estava).
     *
     * @param  list<int>  $ids
     * @return list<int> os efetivamente anexados agora
     */
    private function anexar(ProcessoGaveta $gaveta, array $ids): array
    {
        $novos = array_values(array_diff($ids, $gaveta->processos()->whereIn('processos.id', $ids)->pluck('processos.id')->all()));
        if ($novos !== []) {
            $gaveta->processos()->attach(collect($novos)->mapWithKeys(fn ($id) => [$id => ['created_at' => now()]])->all());
        }

        return $novos;
    }

    /** Sem leitura do tribunal ainda: é a primeira verificação que se cobra. */
    private function semHistorico(?Processo $processo): bool
    {
        return $processo === null || ($processo->ultima_verificacao_em === null && ! $processo->temHistoricoDoTribunal());
    }
}

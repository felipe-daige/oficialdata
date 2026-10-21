<?php

namespace App\Services\Monitoramento;

use App\Jobs\VarrerLoteMonitoradoJob;
use App\Models\Processo;
use App\Models\ProcessoGaveta;
use App\Models\User;
use App\Services\SaldoService;
use App\Support\Monitoramento\NumeroCnj;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Lote colado de números CNJ: o usuário cola até 100 números, vê o total e confirma uma vez.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md. O total sai na confirmação e a
 * leitura é PRÉ-PAGA: a primeira verificação de cada processo novo é cobrada aqui, na requisição, e
 * os jobs saem com `prepago: true` — só leem, sem cobrar de novo (a marca guarda o valor para o
 * estorno). O lote não estoura o timeout da requisição porque a leitura corre em jobs por grupo
 * (`DespachoVarredura`), não aqui.
 *
 * O caso raro de saldo gasto entre a conferência do total e a cobrança, na mesma requisição, aparece
 * em `pausados_saldo`: esses processos ficam pausados por saldo como em qualquer outro caminho.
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
     * @return array{ok: bool, erro: ?string, codigo: ?string, itens: list<array<string, mixed>>, contagem: array<string, int>, custo_agora: float, custo_mensal_estimado: float, saldo_suficiente: bool}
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

        if ($numeros === [] && $extraidos['invalidos'] === []) {
            return ['ok' => false, 'codigo' => 'vazio', 'erro' => 'Nenhum número de processo encontrado no texto.'] + $base;
        }

        $existentes = Processo::comArquivados()
            ->where('user_id', $user->id)
            ->whereIn('numero_cnj', $numeros)
            ->get()
            ->keyBy('numero_cnj');

        $itens = [];
        $aPrecificar = [];   // índice do item => chave da fonte, na ordem do texto

        foreach ($numeros as $numero) {
            $processo = $existentes->get($numero);
            $item = [
                'numero' => $numero,
                'numero_formatado' => Processo::formatarNumero($numero),
                'tribunal' => ($tr = Processo::tribunalDoNumero($numero)) ? TribunalCnj::sigla($tr) : null,
                'grupo' => 'buscar',
                'motivo' => null,
                'preco' => 0.0,
            ];

            if ($processo?->monitorado) {
                $item['grupo'] = 'monitorado';
            } elseif (($motivo = $this->router->motivoNaoCobre($numero, $processo?->grau)) !== null) {
                $item['grupo'] = 'nao_atendido';
                $item['motivo'] = $motivo;
            } else {
                $item['grupo'] = $processo ? 'religar' : 'buscar';
                if ($this->semHistorico($processo)) {
                    $aPrecificar[count($itens)] = $this->precos->chaveFonteDe($numero, $processo?->grau);
                }
            }

            $itens[] = $item;
        }

        foreach ($extraidos['invalidos'] as $texto) {
            $itens[] = [
                'numero' => $texto, 'numero_formatado' => $texto, 'tribunal' => null,
                'grupo' => 'invalido', 'motivo' => 'Número fora do padrão CNJ ou com dígito verificador errado.',
                'preco' => 0.0,
            ];
        }

        $precos = $this->precos->primeirasVerificacoes($user, array_values($aPrecificar));
        foreach (array_keys($aPrecificar) as $i => $indice) {
            $itens[$indice]['preco'] = (float) $precos[$i];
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

        return [
            'ok' => true, 'erro' => null, 'codigo' => null,
            'itens' => $itens, 'contagem' => $contagem,
            'custo_agora' => $custo,
            'custo_mensal_estimado' => $mensal,
            'saldo_suficiente' => $this->saldo->hasEnough($user, $custo),
        ];
    }

    /**
     * @return array{ok: bool, erro: ?string, codigo: ?string, gaveta_id: ?int, processo_ids: list<int>, cobrado: float, falhas: list<array{numero: string, erro: string}>, pausados_saldo: int}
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
        $saida = fn (?string $erro = null, ?string $codigo = null) => [
            'ok' => $erro === null, 'erro' => $erro, 'codigo' => $codigo, 'gaveta_id' => null,
            'processo_ids' => [], 'cobrado' => 0.0, 'falhas' => [], 'pausados_saldo' => 0,
        ];

        $conf = $this->conferir($user, $texto, $periodo);
        if (! $conf['ok']) {
            return $saida($conf['erro'], $conf['codigo']);
        }

        if (round($precoConfirmado, 2) !== round($conf['custo_agora'], 2)) {
            return $saida('O preço mudou desde a conferência. Revise o total e confirme de novo.', 'preco_mudou');
        }

        if (! $this->saldo->hasEnough($user, $conf['custo_agora'])) {
            return $saida('Saldo insuficiente para este lote.', 'sem_saldo');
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

        $ativados = [];   // Processo, na ordem do texto
        $monitorados = [];

        foreach ($conf['itens'] as $item) {
            if ($item['grupo'] === 'monitorado') {
                $monitorados[] = Processo::where('user_id', $user->id)->where('numero_cnj', $item['numero'])->value('id');

                continue;
            }
            if (! in_array($item['grupo'], ['buscar', 'religar'], true)) {
                continue;
            }

            $r = $this->monitorar->ativar(
                $user, $item['numero'], $clienteId, $participanteId, $periodo,
                despacharVarredura: false, parteJaResolvida: false, semPastaPermitido: true,
            );

            if (! $r['ok'] || ! $r['processo'] instanceof Processo) {
                $resultado['falhas'][] = ['numero' => $item['numero'], 'erro' => (string) ($r['erro'] ?? 'Não foi possível monitorar.')];

                continue;
            }

            $ativados[] = $r['processo'];
        }

        $ids = array_map(fn (Processo $p) => $p->id, $ativados);
        $gaveta->processos()->syncWithoutDetaching(
            collect([...$ids, ...array_filter($monitorados)])
                ->mapWithKeys(fn ($id) => [$id => ['created_at' => now()]])->all(),
        );
        $resultado['processo_ids'] = $ids;

        $mensalidade = $this->precos->mensalidadeProcessoDe($user) !== null;
        $pagos = [];

        foreach ($ativados as $p) {
            if (! $this->semHistorico($p)) {
                // A linha de base já existe: só agenda a próxima, sem cobrar nem consultar.
                $p->update(['proxima_varredura_em' => $p->momentoDaVarredura(now()->addDays(max(1, (int) $p->frequencia_dias)))]);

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
                    break;
                default:
                    $resultado['falhas'][] = ['numero' => $p->numero_cnj, 'erro' => 'Não foi possível cobrar a primeira verificação.'];
            }
        }

        if ($pagos !== []) {
            $colecao = collect($pagos);
            $this->progresso->fila($colecao);
            $this->despacho->despachar($colecao, prepago: true);
        }

        return $resultado;
    }

    /** Sem leitura do tribunal ainda: é a primeira verificação que se cobra. */
    private function semHistorico(?Processo $processo): bool
    {
        return $processo === null || ($processo->ultima_verificacao_em === null && ! $processo->temHistoricoDoTribunal());
    }
}

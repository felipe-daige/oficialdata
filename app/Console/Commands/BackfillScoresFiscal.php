<?php

namespace App\Console\Commands;

use App\Models\ConsultaResultado;
use App\Models\ParticipanteScore;
use App\Services\RiskScoreService;
use Illuminate\Console\Command;

/**
 * Backfill do Score de Risco a partir das consultas JÁ realizadas.
 *
 * Contexto: o score só passa a ser persistido (`FecharLoteService::persistirScores`) nos lotes
 * fechados a partir da entrega do Score Fiscal (2026-06-06, hoje Score de Risco). As consultas anteriores têm
 * `resultado_dados` em `consulta_resultados` mas nunca geraram linha em `participante_scores`,
 * então aparecem como "não consultados" na tela. Este comando reprocessa TODOS os resultados
 * em ordem cronológica — cada um mescla suas categorias sobre as anteriores (ver
 * RiskScoreService::persistirScore), então uma consulta parcial (só cadastro) não apaga
 * certidões avaliadas antes. Idempotente (updateOrCreate por participante).
 *
 * Clientes (resultado com `cliente_id`) ficam de fora — `participante_scores` é por participante.
 */
class BackfillScoresFiscal extends Command
{
    protected $signature = 'score:backfill
        {--user= : Restringe a um user_id}
        {--dry-run : Não grava, só relata}';

    protected $description = 'Recalcula e persiste o Score de Risco a partir das consultas já realizadas (consulta_resultados).';

    public function handle(RiskScoreService $riskScoreService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $userOpt = $this->option('user') !== null ? (int) $this->option('user') : null;
        $prefixo = $dryRun ? '[dry-run] ' : '';

        // PARTICIPANTES — histórico completo, do mais antigo ao mais novo (a chave mais
        // recente prevalece no merge do persistirScore).
        $qParticipantes = ConsultaResultado::query()
            ->whereNotNull('participante_id')
            ->whereNotNull('resultado_dados')
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->with('participante')
            ->orderBy('consultado_em')
            ->orderBy('id');

        if ($userOpt !== null) {
            $qParticipantes->whereHas('participante', fn ($q) => $q->where('user_id', $userOpt));
        }

        $vistos = [];
        foreach ($qParticipantes->cursor() as $resultado) {
            if (! $resultado->participante) {
                continue;
            }
            $vistos[$resultado->participante_id] = true;

            if ($dryRun) {
                $this->simular('participante', $resultado->participante_id, $riskScoreService->comLeituraMatricula((array) $resultado->resultado_dados, [(int) $resultado->id]), $riskScoreService);
            } else {
                $riskScoreService->atualizarScore($resultado->participante, $riskScoreService->comLeituraMatricula((array) $resultado->resultado_dados, [(int) $resultado->id]));
            }
        }
        $participantes = count($vistos);

        // CLIENTES — histórico completo, mesma ordem cronológica.
        $qClientes = ConsultaResultado::query()
            ->whereNotNull('cliente_id')
            ->whereNotNull('resultado_dados')
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->with('cliente')
            ->orderBy('consultado_em')
            ->orderBy('id');

        if ($userOpt !== null) {
            $qClientes->whereHas('cliente', fn ($q) => $q->where('user_id', $userOpt));
        }

        $vistosCliente = [];
        foreach ($qClientes->cursor() as $resultado) {
            if (! $resultado->cliente) {
                continue;
            }
            $vistosCliente[$resultado->cliente_id] = true;

            if ($dryRun) {
                $this->simular('cliente', $resultado->cliente_id, $riskScoreService->comLeituraMatricula((array) $resultado->resultado_dados, [(int) $resultado->id]), $riskScoreService);
            } else {
                $riskScoreService->atualizarScoreCliente($resultado->cliente, $riskScoreService->comLeituraMatricula((array) $resultado->resultado_dados, [(int) $resultado->id]));
            }
        }
        $clientes = count($vistosCliente);

        if ($dryRun) {
            $this->relatarTransicoes($riskScoreService);
        }

        $this->info("{$prefixo}Scores recalculados — participantes: {$participantes}, clientes: {$clientes}");

        return self::SUCCESS;
    }

    /** @var array<string, array{antes: string, dados: array}> */
    private array $simulados = [];

    /**
     * Dry-run: reproduz em memória o merge que o persistirScore faria (a partir do que já está
     * gravado), para relatar a transição de classificação sem tocar no banco.
     */
    private function simular(string $tipo, int $id, array $dados, RiskScoreService $svc): void
    {
        $chave = "{$tipo} #{$id}";
        if (! isset($this->simulados[$chave])) {
            $linha = ParticipanteScore::where($tipo.'_id', $id)->first();
            $this->simulados[$chave] = [
                'antes' => (string) ($linha?->classificacao ?? 'sem_linha'),
                'dados' => is_array($linha?->dados_consultados) ? $linha->dados_consultados : [],
            ];
        }
        $this->simulados[$chave]['dados'] = $svc->mesclarDados($this->simulados[$chave]['dados'], $dados);
    }

    private function relatarTransicoes(RiskScoreService $svc): void
    {
        $contagem = [];
        foreach ($this->simulados as $chave => $s) {
            $depois = $svc->avaliar($s['dados'])['classificacao'];
            $transicao = "{$s['antes']} → {$depois}";
            $contagem[$transicao] = ($contagem[$transicao] ?? 0) + 1;
            if ($s['antes'] !== $depois) {
                $this->line("{$chave}: {$transicao}");
            }
        }

        ksort($contagem);
        $this->info('Transições:');
        foreach ($contagem as $transicao => $n) {
            $this->line("  {$transicao}: {$n}");
        }
    }
}

<?php

namespace App\Services\Consultas\Eproc;

use App\Models\EprocDistribuicaoColeta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

/** Completude por dia/grau, nunca inferida da menor/maior data do acervo. */
class CalendarioDistribuicaoTjsp
{
    public function resumo(string $desde, string $ate, array $graus = [1, 2]): array
    {
        $inicio = CarbonImmutable::createFromFormat('!Y-m-d', $desde);
        $fim = CarbonImmutable::createFromFormat('!Y-m-d', $ate);
        if (! $inicio || ! $fim || $inicio->format('Y-m-d') !== $desde || $fim->format('Y-m-d') !== $ate
            || $fim->lt($inicio) || $inicio->diffInDays($fim) > 730 || array_diff($graus, [1, 2]) !== [] || $graus === []) {
            throw new \InvalidArgumentException('Informe intervalo válido de até 731 dias e graus 1/2.');
        }
        $instalado = Schema::hasTable('eproc_distribuicao_coletas');
        // Calendário da lista PRINCIPAL de cada grau; a base EF tem ledger próprio (`base = 'EF'`).
        $coletas = $instalado ? EprocDistribuicaoColeta::where('tribunal', '8.26')->whereIn('grau', $graus)
            ->when(Schema::hasColumn('eproc_distribuicao_coletas', 'base'), fn ($q) => $q->where('base', ''))
            ->whereBetween('dia', [$desde, $ate])->get()->keyBy(fn ($c) => $c->dia->format('Y-m-d').':'.$c->grau) : collect();
        $dias = [];
        $faltam = 0;
        foreach ($inicio->daysUntil($fim) as $dia) {
            foreach ($graus as $grau) {
                $coleta = $coletas->get($dia->format('Y-m-d').':'.$grau);
                $completa = $coleta?->status === 'completa' && $coleta->ultima_completa_em !== null
                    && $coleta->total_declarado !== null && $coleta->total_gravado === $coleta->total_declarado;
                if (! $completa) {
                    $faltam++;
                }
                $dias[] = [
                    'dia' => $dia->format('Y-m-d'), 'grau' => $grau,
                    'status' => $coleta?->status ?? 'sem_evidencia', 'completa' => $completa,
                    'total_origem' => $coleta?->total_declarado, 'total_gravado' => $coleta?->total_gravado,
                    'tentativas' => $coleta?->tentativas ?? 0,
                    'ultima_completa_em' => $coleta?->ultima_completa_em?->toIso8601String(),
                    'necessita_recoleta' => ! $completa, 'motivo' => $coleta?->motivo,
                ];
            }
        }

        return ['desde' => $desde, 'ate' => $ate, 'graus' => $graus, 'ledger_instalado' => $instalado,
            'completo' => $faltam === 0, 'dias_grau_sem_prova' => $faltam, 'dias' => $dias];
    }
}

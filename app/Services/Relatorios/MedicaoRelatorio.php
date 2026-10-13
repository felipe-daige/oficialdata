<?php

namespace App\Services\Relatorios;

use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Mede execução e arquivo; não transforma ausência de tarifa em custo gratuito. */
class MedicaoRelatorio
{
    public static function iniciar(): array
    {
        return ['inicio' => hrtime(true), 'cpu' => self::cpu()];
    }

    public static function registrar(RelatorioPedido $pedido, array $inicio, array $leitura): void
    {
        DB::transaction(function () use ($pedido, $inicio, $leitura) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $comp = (array) $linha->composicao;
            $matricula = ($id = $comp['leitura_id'] ?? null) ? MatriculaLeitura::find($id) : null;
            $totalSegundos = (hrtime(true) - $inicio['inicio']) / 1000000000;
            $iaSegundos = data_get($leitura, 'medicao.segundos');
            if ($iaSegundos === null && data_get($leitura, 'medicao.solicitada') === false) {
                $iaSegundos = 0.0;
            }
            $comp['medicoes_operacionais'][] = [
                'registrado_em' => now()->toIso8601String(),
                'versao' => 2,
                'execucao_segundos' => round($totalSegundos, 3),
                'ia_texto_segundos' => $iaSegundos,
                'montagem_segundos' => $iaSegundos === null ? null : round(max(0, $totalSegundos - $iaSegundos), 3),
                'escopo_tempo' => 'Dados, PDF, anexos e persistência local; exclui fase de IA, filas e origens. Sem duração da IA, montagem permanece desconhecida.',
                'cpu_segundos' => round(max(0, self::cpu() - $inicio['cpu']), 6),
                'pdf_bytes' => Storage::disk('local')->size($linha->arquivo_path),
                'ia_texto' => $leitura['medicao'] ?? ['custo_reais' => null, 'motivo' => 'leitor sem medição'],
                'ia_matricula' => $matricula ? ['id' => $matricula->id, 'custo_reais' => $matricula->custo_reais,
                    'segundos' => $matricula->segundos, 'reutilizavel' => true] : null,
                'custo_processamento_reais' => null,
                'custo_armazenamento_reais' => null,
            ];
            $linha->update(['composicao' => $comp]);
        });
    }

    private static function cpu(): float
    {
        $total = 0.0;
        foreach ([0, 1] as $quem) {
            $uso = getrusage($quem);
            $total += $uso['ru_utime.tv_sec'] + $uso['ru_stime.tv_sec']
                + ($uso['ru_utime.tv_usec'] + $uso['ru_stime.tv_usec']) / 1000000;
        }

        return $total;
    }
}

<?php

namespace App\Services\Relatorios;

use RuntimeException;

/** Reserva de orçamento, não lançamento de consumo nem prova de margem integral. */
class ReservaOperacionalRelatorio
{
    public static function estimar(string $tipo): array
    {
        $config = (array) config('relatorios.reserva_operacional.'.$tipo, []);
        $componentes = [];
        $pendentes = [];
        foreach (['ia_texto', 'processamento', 'armazenamento', 'backups'] as $componente) {
            $valor = $config[$componente] ?? null;
            if ($valor === null) {
                $pendentes[] = $componente;
                $componentes[$componente] = null;
            } elseif (! is_numeric($valor) || ! is_finite((float) $valor) || (float) $valor < 0) {
                throw new RuntimeException('Reserva operacional inválida: '.$componente.'.');
            } else {
                $componentes[$componente] = (float) $valor;
            }
        }
        if ($tipo === 'imovel') {
            // Tokens da única amostra Gemini, recalculados pela tarifa Standard vigente.
            // Não prova o custo de duas leituras GPT atualmente configuradas.
            $tarifa = config('cartorio.leitura_matricula.precos_usd')['gemini-3.6-flash'];
            $componentes['ia_matricula'] = round((4461 * $tarifa[0] + 2088 * $tarifa[1])
                / 1000000 * config('cartorio.leitura_matricula.cambio_usd_brl'), 6);
            if (config('cartorio.leitura_matricula.modelo') !== 'gemini-3.6-flash') {
                $pendentes[] = 'ia_matricula_modelo_atual';
            }
        }

        return ['total' => ceil(array_sum($componentes) * 100 - 0.0000001) / 100,
            'componentes' => $componentes, 'custos_pendentes' => $pendentes,
            'estimativa_completa' => $pendentes === [],
            'referencia' => $tipo === 'imovel' ? 'Amostra Gemini 3.6: 4461 tokens de entrada/2088 de saída, recalculada na tarifa configurada; não mede duas leituras GPT atuais nem garante suficiência.' : 'Reserva configurada por produto; confirmar com consumo e infraestrutura.'];
    }
}

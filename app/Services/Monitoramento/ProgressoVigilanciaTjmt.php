<?php

namespace App\Services\Monitoramento;

use Illuminate\Support\Facades\Cache;

/** Atualiza a mesma espera tanto na continuação em fila quanto na recuperação pelo scheduler. */
class ProgressoVigilanciaTjmt
{
    public static function atualizar(int $vigilanciaId, string $execucao, array $resultado, bool $cancelada = false): void
    {
        $espera = Cache::get('vigilancia:espera:tjmt:'.$vigilanciaId);
        if (! is_array($espera) || ($espera['execucao'] ?? null) !== $execucao) {
            return;
        }
        $chave = 'progresso:'.$espera['user'].':'.$espera['tab'];
        $trava = Cache::lock('tjmt:'.$chave, 10);
        if (! $trava->get()) {
            return;
        }
        try {
            $p = Cache::get($chave);
            if (! is_array($p) || ! in_array($vigilanciaId, $p['pendentes_tjmt'] ?? [], true)) {
                return;
            }
            $p['achados'] = ($p['achados'] ?? 0) + ($resultado['novos'] ?? 0);
            if ($cancelada || ($resultado['canceladas'] ?? 0) > 0) {
                $p['status'] = 'erro';
                $p['mensagem'] = 'Verificação interrompida; a coleta do TJMT não foi concluída.';
            } elseif (! ($resultado['pendentes'] ?? false)) {
                $p['pendentes_tjmt'] = array_values(array_diff($p['pendentes_tjmt'], [$vigilanciaId]));
                $p['vigilancias_feitas'] = min($p['total_vigilancias'], $p['vigilancias_feitas'] + 1);
                $p['progresso'] = (int) round(100 * $p['vigilancias_feitas'] / max(1, $p['total_vigilancias']));
                $p['status'] = $p['progresso'] === 100 ? 'concluido' : 'processando';
                $p['mensagem'] = 'Coleta do TJMT encerrada; consulte o alcance da relação pública.';
            }
            Cache::put($chave, $p, 7200);
        } finally {
            $trava->release();
        }
    }
}

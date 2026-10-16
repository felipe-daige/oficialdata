<?php

namespace App\Services\Consultas\Anubis;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

/**
 * Resolve o PoW do Anubis com o binário nativo (`bin/anubis-pow`). PHP puro faz ~0,9 M hash/s —
 * 80 min na dificuldade 8; o binário faz ~11,8 M/s com 2 threads (330 s), medido em 2026-10-16.
 *
 * Recusa ANTES de gastar CPU o que não vai conseguir (algoritmo de outra família, dificuldade acima
 * do teto) e confere a prova em PHP depois: o binário não é testemunha de si mesmo.
 */
class SolverAnubis
{
    public function resolver(DesafioAnubis $desafio): SolucaoAnubis
    {
        $cfg = (array) config('consultas.providers.pje_consulta_api.anubis', []);

        if (! $desafio->suportado()) {
            throw new AnubisFalhou("Algoritmo do Anubis não suportado: {$desafio->algoritmo}.");
        }

        $teto = (int) ($cfg['dificuldade_maxima'] ?? 8);

        if ($desafio->dificuldade > $teto) {
            throw new AnubisFalhou("Dificuldade {$desafio->dificuldade} do Anubis acima do teto {$teto}.");
        }

        $binario = (string) ($cfg['binario'] ?? '');

        if (! is_file($binario) || ! is_executable($binario)) {
            throw new AnubisFalhou("Solver do Anubis ausente em {$binario} — rodar app/Services/Consultas/Anubis/bin/build.sh no host.");
        }

        $threads = max(1, (int) ($cfg['threads'] ?? 2));

        try {
            $resultado = Process::timeout((int) ($cfg['timeout'] ?? 900))->run([
                'nice', '-n', '19', $binario, $desafio->randomData, (string) $desafio->dificuldade, (string) $threads,
            ]);
        } catch (ProcessTimedOutException) {
            throw new AnubisFalhou('O solver do Anubis estourou o tempo.');
        }

        if (! $resultado->successful()) {
            throw new AnubisFalhou('O solver do Anubis falhou: '.trim($resultado->errorOutput()));
        }

        $json = json_decode(trim($resultado->output()), true);
        $nonce = is_array($json) ? ($json['nonce'] ?? null) : null;
        $hash = is_array($json) ? (string) ($json['hash'] ?? '') : '';

        if (! is_int($nonce) || ! $desafio->aceita($nonce, $hash)) {
            throw new AnubisFalhou('O solver do Anubis devolveu prova que não confere.');
        }

        return new SolucaoAnubis($nonce, strtolower($hash), (float) ($json['segundos'] ?? 0));
    }
}

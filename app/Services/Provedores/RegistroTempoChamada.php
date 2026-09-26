<?php

namespace App\Services\Provedores;

use App\Models\FonteChamada;
use Illuminate\Support\Facades\Log;

/**
 * Grava quanto cada chamada externa demorou (`fonte_chamadas`).
 *
 * O CONTEXTO (lote, origem, fonte da família) não é duplicado aqui: ele já mora no
 * {@see RegistroCustoProvedor}, que o job marca e limpa num `finally`. Ler de lá é o que mantém as
 * duas trilhas — custo e tempo — falando do mesmo lote, sem uma segunda marca para esquecer.
 *
 * Best-effort como o ledger de custo: roda DEPOIS de uma chamada já feita (e talvez paga), e
 * falhar aqui não pode custar ao cliente a resposta que ele comprou.
 */
class RegistroTempoChamada
{
    public function __construct(private RegistroCustoProvedor $contexto) {}

    public function registrar(
        string $provedor,
        string $slug,
        ?string $fonteChave,
        ?string $status,
        ?int $code,
        int $duracaoMs,
    ): void {
        try {
            FonteChamada::create([
                'provedor' => $provedor,
                'slug' => mb_substr($slug, 0, 120),
                'fonte_chave' => $this->contexto->fonteAtual() ?? $fonteChave,
                'status' => $status,
                'code' => $code,
                'duracao_ms' => max(0, $duracaoMs),
                'consulta_lote_id' => $this->contexto->loteAtual(),
                'origem' => $this->contexto->origemAtual(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Falha ao registrar tempo de chamada', [
                'provedor' => $provedor, 'slug' => $slug, 'erro' => $e->getMessage(),
            ]);
        }
    }
}

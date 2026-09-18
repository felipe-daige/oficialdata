<?php

namespace App\Jobs;

use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Espera o atraso de confirmação e só então decide se o operador é acordado.
 *
 * 🔴 Existe porque a TRANSIÇÃO não é o fato. No instante em que o breaker fecha uma fonte ninguém
 * sabe — nem a máquina — se aquilo é uma piscada ou um incidente; só o tempo separa os dois. Este
 * job é essa espera, materializada: ele relê o estado publicado e manda o e-mail apenas se a fonte
 * continuar fora.
 *
 * O caso que o motivou: em 2026-09-15 o `bcb_valores_receber` saiu da venda às 14:59:04 e voltou às
 * 14:59:22. Os 3 alvos que o derrubaram vinham de UM lote paralelo e tomaram `609` — código de
 * retry — antes de a escada do job ter chance; os 3 foram entregues segundos depois, com
 * comprovante, sem cobrar nada. O operador recebeu, mesmo assim, um e-mail dizendo que a fonte
 * estava fora do ar.
 *
 * Não trata `permanente` (602/603): aquilo não se cura por espera, e o `FonteSaudeService` manda
 * direto sem passar por aqui.
 */
class ConfirmarFonteForaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public string $chave,
        public string $motivo,
    ) {}

    public function handle(FonteSaudeService $saude): void
    {
        $avisou = $saude->confirmarSaida($this->chave, $this->motivo);

        // O silêncio também é auditável: sem esta linha, uma queda curta não deixa rastro nenhum
        // fora da trilha de transições, e a pergunta "por que não recebi e-mail daquilo?" não tem
        // resposta.
        Log::info($avisou
            ? 'Fonte confirmada fora — operador avisado'
            : 'Fonte se recuperou dentro do atraso de confirmação — aviso suprimido', [
                'fonte' => $this->chave,
                'motivo' => $this->motivo,
            ]);
    }
}

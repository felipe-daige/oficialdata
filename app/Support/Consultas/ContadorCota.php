<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Consultas\FranquiaCota;

/**
 * O contador que o card mostra no lugar do preço quando a fonte entra numa cota do plano (Felipe,
 * 16/12/2026): `12/75 hoje` com vaga, `75/75 • R$ 0,50` com a cota cheia.
 *
 * O número é o da conta, igual em todos os cards da mesma cota, e não se mexe ao marcar card: quem
 * diz quantas entram e quantas serão cobradas é a cotação do pedido. Lê o mesmo medidor da tela de
 * Assinatura ({@see FranquiaConsumo}), para os dois nunca discordarem.
 *
 * Desenho: `resources/views/components/consultas/contador-cota.blade.php` e `linhaFonte` em
 * `public/js/assistente.js`.
 */
final class ContadorCota
{
    /**
     * @param  float  $valor  R$ da próxima consulta quando a cota acabar
     * @param  int|null  $restante  já lido pelo chamador (memo por eixo), para não recontar o ledger
     * @return array{usado:int, limite:int, diaria:bool, trial:bool, quando:string, cheia:bool, valor:float, por_bloco:bool, peso:int, volta_em:?string}|null
     */
    public static function de(User $usuario, string $eixo, int $peso, float $valor, bool $porBloco = false, ?int $restante = null): ?array
    {
        $franquia = app(FranquiaCota::class);
        $limite = (int) ($franquia->limite($usuario, $eixo) ?? 0);
        // Sem cota declarada não há contador: ausência de capability nunca vira "0/0".
        if ($limite <= 0) {
            return null;
        }
        $restante ??= $franquia->restante($usuario, $eixo);
        $diaria = $franquia->janelaDiaria($usuario, $eixo);
        $dono = $usuario->accountOwner();
        $trial = ! $diaria && $dono->hasActiveTrial() && \App\Support\TrialOferta::ehManual($dono->trial_source);
        $volta = match (true) {
            $diaria => null,
            $trial => $dono->trial_expires_at?->copy(),
            default => FranquiaCota::inicioDoCiclo($dono)->addMonthNoOverflow(),
        };

        return [
            'eixo' => $eixo,
            'usado' => max(0, $limite - $restante),
            'limite' => $limite,
            'diaria' => $diaria,
            'trial' => $trial,
            'quando' => $diaria ? 'hoje' : ($trial ? 'no teste' : 'no mês'),
            'cheia' => $restante < max(1, $peso),
            'valor' => round($valor, 2),
            'por_bloco' => $porBloco,
            'peso' => max(1, $peso),
            'volta_em' => $volta?->timezone('America/Sao_Paulo')->format('d/m'),
        ];
    }
}

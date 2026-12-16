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
     * @return array{usado:int, limite:int, diaria:bool, cheia:bool, valor:float, por_bloco:bool, peso:int, volta_em:?string}|null
     */
    public static function de(User $usuario, string $eixo, int $peso, float $valor, bool $porBloco = false, ?int $restante = null): ?array
    {
        $medidor = FranquiaConsumo::paraUsuario($usuario->id);
        $limite = (int) ($medidor[$eixo]['limite'] ?? 0);
        // Sem cota declarada não há contador: ausência de capability nunca vira "0/0".
        if ($limite <= 0) {
            return null;
        }
        $restante ??= app(FranquiaCota::class)->restante($usuario, $eixo);
        $diaria = (bool) ($medidor[$eixo]['diaria'] ?? $eixo === EixoFranquia::CARTORIO);

        return [
            'usado' => max(0, $limite - $restante),
            'limite' => $limite,
            'diaria' => $diaria,
            'cheia' => $restante < max(1, $peso),
            'valor' => round($valor, 2),
            'por_bloco' => $porBloco,
            'peso' => max(1, $peso),
            'volta_em' => $diaria ? null : $medidor['renova_em']?->copy()->timezone('America/Sao_Paulo')->format('d/m'),
        ];
    }
}

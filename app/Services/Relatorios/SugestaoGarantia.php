<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;

/**
 * A garantia que o R4 sugere, pela cor do inquilino e a do fiador (docs/produtos/relatorios/r4-inquilino.md).
 * 🔴 Nunca mandar somar garantias: mais de uma no mesmo contrato é nula (Lei 8.245/91, art. 37, parágrafo único).
 * Sem fiador vale a sugestão de sempre do parecer amarelo. Texto lido pelo cliente: sem travessão.
 */
final class SugestaoGarantia
{
    public static function texto(string $corInquilino, ?string $corFiador): ?string
    {
        $vermelho = RelatorioPedido::SEMAFORO_VERMELHO;
        $amarelo = RelatorioPedido::SEMAFORO_AMARELO;

        return match (true) {
            $corFiador === null => $corInquilino === $amarelo ? ParecerLocacao::SUGESTAO : null,
            $corFiador === $vermelho => 'O fiador não serve como garantia como está: peça outro fiador, seguro-fiança ou caução.',
            $corInquilino === $vermelho => 'Inquilino com alto risco: a lei aceita uma garantia só por contrato. Compare a fiança com seguro-fiança ou caução e fique com a mais forte.',
            $corFiador === $amarelo => 'Fiança com ressalvas: resolva os pontos do fiador ou peça seguro-fiança ou caução.',
            $corInquilino === $amarelo => 'O fiador tem imóvel conferido e não tem apontamentos: a fiança cobre os pontos de atenção do inquilino.',
            default => 'Inquilino aprovado e fiador com imóvel conferido: a fiança atende ao contrato.',
        };
    }
}

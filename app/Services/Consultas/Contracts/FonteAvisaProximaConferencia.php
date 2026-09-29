<?php

namespace App\Services\Consultas\Contracts;

use Carbon\CarbonInterface;

/**
 * Fonte de 2 etapas cuja espera pode durar DIAS e cujo card precisa dizer, a cada conferência sem
 * documento, quando é a próxima e até quando a origem tem para emitir.
 *
 * Existe por causa do lote 801 (2026-09-29): a cível do eproc de uma empresa com processos vai para
 * análise manual ("até 5 dias úteis"), e o card só dizia "você será avisado". Quem já tem painel de
 * espera próprio ({@see FonteEntregaEmHorasUteis}, {@see FonteEntregaEmail}) não precisa disto — e
 * aquele painel conta em hora de EXPEDIENTE, o que atrasaria para o dia útil seguinte a certidão
 * que o eproc emite em segundos, a qualquer hora.
 */
interface FonteAvisaProximaConferencia extends FonteDuasEtapas
{
    /** Texto do card enquanto espera. `$solicitado` é o instante do protocolo. */
    public function mensagemAguardando(CarbonInterface $proxima, CarbonInterface $solicitado): string;
}

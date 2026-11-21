<?php

namespace App\Support\Api;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Planos\EscadaPlanos;

/**
 * Preço da leitura da matrícula por IA na API (docs/plataforma/api/leitura-matricula.md).
 *
 * Decidido pelo Felipe (20/11/2026): R$ 2,90 avulso, R$ 1,90 para o assinante Integrador. Custo
 * real medido no mesmo dia: R$ 0,01–0,06 por leitura. "Assinante" é a mesma régua da faixa da API
 * ({@see FaixaPrecoApi}, {@see PrecoBuscaNacional}): plano CONTRATADO da categoria integrador.
 */
final class PrecoLeituraApi
{
    public static function para(User $dono): float
    {
        $assinante = (EscadaPlanos::caps($dono)['categoria'] ?? null) === SubscriptionPlan::CATEGORIA_INTEGRADOR;

        // Padrão explícito: config em cache velho (sem a chave) cobraria R$ 0 em silêncio.
        return round((float) ($assinante
            ? config('api.leitura_matricula.preco_assinante', 1.90)
            : config('api.leitura_matricula.preco_avulso', 2.90)), 2);
    }
}

<?php

namespace App\Support\Ficha;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Ficha\AssinaturaFicha;

/** Preços finais de varejo da Ficha. A cotação original continua sendo a referência da API parceira. */
final class ConsultasAssinante
{
    public static function preco(?User $usuario, string $slug): ?float
    {
        $preco = config('planos.consultas_ficha')[$slug] ?? null;
        if ($preco === null || ! $usuario?->exists) {
            return null;
        }

        $plano = app(EntitlementService::class)->planoContratado($usuario);

        return in_array($plano->codigo, AssinaturaFicha::PLANOS, true) ? $preco : null;
    }

    /** Só anuncia preços com oferta no catálogo. Preserva a disponibilidade por UF e tipo de pessoa. */
    public static function ofertas(): array
    {
        $ofertas = [];
        foreach (config('planos.consultas_ficha', []) as $slug => $preco) {
            $doc = DocumentosFicha::buscar($slug);
            if (DocumentosFicha::vende($doc)) {
                $ofertas[$doc['nome']] = min($preco, DocumentosFicha::aPartirDe($slug));
            }
        }

        return $ofertas;
    }
}

<?php

namespace App\Support\Api;

use App\Models\ConsultaLote;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\Contracts\EspecificacaoMultiFonte;

/**
 * Qual API criou este lote — pela MARCA gravada no aceite (`resultado_resumo.api_slug`).
 *
 * 🔴 Existe desde a busca processual nacional (11/11/2026): até ali todo lote da API tinha UMA fonte
 * e o slug se deduzia dela (`canonicas()`). Um lote da busca nacional tem até 34 fontes, várias com
 * spec própria, e a dedução o leria como "Processos TJSP 1º grau" no acompanhamento, no consumo, no
 * portal e no webhook. Quem lê o lote pergunta aqui PRIMEIRO; lote sem marca (todos os anteriores)
 * segue pela dedução por fonte.
 */
final class ApiDoLote
{
    public static function slug(ConsultaLote $lote): ?string
    {
        $slug = $lote->resultado_resumo['api_slug'] ?? null;

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    /** A spec multi-fonte que criou o lote, ou `null` (lote sem marca ou de API de uma fonte). */
    public static function multiFonte(ConsultaLote $lote): ?EspecificacaoApi
    {
        $slug = self::slug($lote);
        $spec = $slug === null ? null : app(CatalogoApisProprias::class)->porSlug($slug);

        return $spec instanceof EspecificacaoMultiFonte ? $spec : null;
    }
}

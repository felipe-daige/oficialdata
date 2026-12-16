<?php

namespace App\Support\Consultas;

use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Support\Planos\EscadaPlanos;

/**
 * Preço único da busca processual (Felipe, 10/11/2026).
 *
 * A mesma consulta a um tribunal por CPF/CNPJ é vendida no catálogo, na busca de `/app/processos`,
 * no relatório judicial e na vigilância da parte. Nenhuma porta pode sair mais vantajosa que outra:
 * o tribunal tem um preço só (`busca_processual.preco_tribunal`), o piso de quem não assina é por
 * BUSCA e não por tribunal, e cada 5 tribunais do alvo gastam 1 da cota (16/12/2026).
 *
 * 🔴 Só robô NOSSO. A categoria `processos` tem fontes da InfoSimples (`tjsp_primeiro_grau`,
 * `tjrj_processos`): vendê-las a R$ 0,25 seria vender abaixo do custo de revenda.
 *
 * Spec: docs/produtos/monitoramento-processos/preco-unico-busca-processual.md.
 */
final class BuscaProcessual
{
    public static function ativa(): bool
    {
        return (bool) config('advocacia.busca_processual.preco_unico', false);
    }

    /** A fonte entra na busca processual de preço único? */
    public static function abrange(string $chave): bool
    {
        if (! self::ativa()) {
            return false;
        }
        $fonte = app(FonteRegistry::class)->get($chave);

        return $fonte instanceof FonteProcessual
            && $fonte->aceitaBuscaPorDocumento()
            && ! in_array($fonte->provider(), (array) config('advocacia.provedores_pagos', []), true);
    }

    /**
     * Custo por consulta do tribunal para o piso: o máximo declarado (fonte de custo variável, como o
     * PJe do TJBA), senão a medição de captcha, nunca abaixo do custo oficial do catálogo.
     */
    public static function custoDe(string $chave): float
    {
        $declarado = config("advocacia.custo_maximo.{$chave}") ?? config("advocacia.custo_medido_captcha.{$chave}");

        return round(max((float) ($declarado ?? 0.0), CustoFonte::de($chave) ?? 0.0), 4);
    }

    /**
     * Piso de uma busca: custo real somado mais UMA margem, com impostos.
     *
     * @param  list<string>  $chaves
     */
    public static function piso(array $chaves): float
    {
        $custo = array_sum(array_map(self::custoDe(...), $chaves));

        return EscadaPlanos::comImpostos($custo + (float) config('advocacia.busca_processual.margem_busca', 0.10));
    }
}

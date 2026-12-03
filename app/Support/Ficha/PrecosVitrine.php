<?php

namespace App\Support\Ficha;

use App\Models\User;
use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Services\Relatorios\ComposicaoBens;

/**
 * Preço mostrado na vitrine da Ficha ANTES do pedido: valor da ficha + taxa do cartório por estado.
 *
 * É estimativa de vitrine, nunca a cobrança: quem cobra é a cotação do pedido (`PedidoFichaService`),
 * que consulta o cartório. Por isso a matrícula usa a MAIOR taxa medida no estado (a tabela varia
 * centavos entre municípios): o valor exato aparece antes do Pix e costuma ser igual ou menor.
 * A busca de bens usa o preço por estado do próprio R3, já separado em taxa e parte nossa.
 */
final class PrecosVitrine
{
    /** Estado já escolhido quando a página abre. */
    public const UF_PADRAO = 'SP';

    /** @return array<string, array{base: float, ufs: array<string, array{taxa: float, busca: float}>}> slug => preço */
    public static function todos(): array
    {
        $matricula = self::matriculaPorUf();

        return [
            'posso-comprar' => ['base' => (float) config('relatorios.imovel.precos.base'), 'ufs' => $matricula],
            'pronto-para-anunciar' => ['base' => (float) config('relatorios.imovel.precos.anunciar'), 'ufs' => $matricula],
            'imoveis-da-pessoa' => ['base' => (float) config('relatorios.bens.precos.base'), 'ufs' => self::buscaPorUf()],
        ];
    }

    public static function brl(float $valor): string
    {
        return 'R$ '.number_format($valor, fmod(round($valor, 2), 1.0) === 0.0 ? 0 : 2, ',', '.');
    }

    /** @return array<string, array{taxa: float, busca: float}> */
    private static function matriculaPorUf(): array
    {
        static $memo = null;
        if ($memo !== null) {
            return $memo;
        }

        $memo = [];
        foreach (EmolumentosOnr::ufs() as $uf => $dados) {
            $valores = array_filter(array_column((array) ($dados['municipios'] ?? []), 'visualizacao'), fn ($v) => is_numeric($v) && (float) $v > 0);
            if ($valores !== []) {
                $memo[(string) $uf] = ['taxa' => round((float) max($valores), 2), 'busca' => 0.0];
            }
        }
        ksort($memo);

        return $memo;
    }

    /** @return array<string, array{taxa: float, busca: float}> */
    private static function buscaPorUf(): array
    {
        $saida = [];
        foreach (app(ComposicaoBens::class)->precosPorUf(new User) as $uf => $total) {
            $taxa = round((float) config("rpa.onr.cobertura_por_uf.{$uf}.valor", 0), 2);
            if ($taxa > 0) {
                $saida[(string) $uf] = ['taxa' => $taxa, 'busca' => round((float) $total - $taxa, 2)];
            }
        }
        ksort($saida);

        return $saida;
    }
}

<?php

namespace App\Support\Ficha;

use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Services\Ficha\Motor\MotorRelatorios;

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

    /**
     * Posso alugar?: `base` é o inquilino pessoa física; com fiador soma `fiador` e a matrícula do imóvel
     * dele (`ufs`). Só aparece com o portão da vitrine aberto para quem olha.
     *
     * @return array<string, array{base: float, fiador?: float, extra?: float, ufs: array<string, array{taxa: float, busca: float}>}> slug => preço
     */
    public static function todos(): array
    {
        $matricula = self::matriculaPorUf();

        return [
            'posso-comprar' => ['base' => (float) config('relatorios.imovel.precos.base'), 'ufs' => $matricula],
            'pronto-para-anunciar' => ['base' => (float) config('relatorios.imovel.precos.anunciar'), 'ufs' => $matricula],
            'imoveis-da-pessoa' => ['base' => (float) config('relatorios.bens.precos.base'), 'ufs' => self::buscaPorUf()],
        ] + (ProdutosFicha::possoAlugar() ? ['posso-alugar' => ['base' => (float) config('relatorios.inquilino.precos.PF'),
            'fiador' => (float) config('relatorios.inquilino.precos.fiador'), 'ufs' => $matricula]] : [])
            // Kit da escritura: o cartório é o da certidão de inteiro teor; `extra` por vendedor a mais.
            + (ProdutosFicha::kitEscritura() ? ['kit-da-escritura' => ['base' => (float) config('relatorios.imovel.precos.escritura'),
                'extra' => (float) config('relatorios.imovel.precos.vendedor_extra'), 'ufs' => self::cartorioPorUf('certidao')]] : [])
            // Vigia: a matrícula do início e a da véspera, então o cartório vai em dobro na estimativa.
            + (ProdutosFicha::vigia() ? ['vigia-ate-a-escritura' => ['base' => (float) config('relatorios.imovel.precos.vigia'),
                'extra' => (float) config('relatorios.imovel.precos.vigia_vendedor_extra'),
                'ufs' => array_map(fn (array $u) => array_map(fn ($v) => round((float) $v * 2, 2), $u), $matricula)]] : []);
    }

    /**
     * Estimativa do documento avulso: a taxa (preço do Gratuito), a execução e o cartório por estado (o
     * MAIOR medido no estado, como na matrícula das fichas). Quem cobra é a cotação.
     *
     * @param  array{slug: string, campos: string, taxa: ?float}  $doc  DocumentosFicha::todos()
     * @return array{base: float, execucao: float, ufs: array<string, array{taxa: float, busca: float}>}
     */
    public static function documento(array $doc): array
    {
        if (in_array($doc['campos'], ['pessoa', 'nacional'], true)) {
            $ufs = [];
            foreach ((array) config('rpa.onr.cobertura_por_uf', []) as $uf => $dados) {
                if (($v = (float) ($dados['valor'] ?? 0)) > 0) {
                    $ufs[(string) $uf] = ['taxa' => round($v, 2), 'busca' => 0.0];
                }
            }
            ksort($ufs);

            return ['base' => (float) $doc['taxa'], 'execucao' => 0.0, 'ufs' => $ufs];
        }
        // "Já tenho a matrícula": preço fechado, sem cartório e sem estado.
        if ($doc['campos'] === 'leitura') {
            return ['base' => (float) $doc['taxa'], 'execucao' => 0.0, 'ufs' => []];
        }
        // Consulta de pessoa: sem cartório; o menor preço em qualquer estado, das opções da API.
        if ($doc['campos'] === 'consulta-pessoa') {
            return ['base' => DocumentosFicha::aPartirDe($doc['slug']) ?? 0.0, 'execucao' => 0.0, 'ufs' => []];
        }
        // Certidão por tipo e pesquisa qualificada: sem execução (como a tela da OficialData) e o cartório só na
        // cotação do robô. IPTU: preço fechado, sem cartório.
        if (in_array($doc['campos'], ['certidao', 'qualificada', 'iptu', 'monitor', 'eprotocolo'], true)) {
            return ['base' => (float) $doc['taxa'], 'execucao' => 0.0, 'ufs' => []];
        }

        return ['base' => (float) $doc['taxa'], 'execucao' => round((float) app(\App\Services\Admin\ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48), 2),
            'ufs' => self::cartorioPorUf($doc['slug'] === 'inteiro-teor' ? 'certidao' : 'visualizacao')];
    }

    public static function quantidade(float $credito, float $base, int $desconto): int
    {
        $centavos = (int) round($base * (100 - $desconto));

        return $centavos > 0 ? intdiv((int) round(max(0, $credito) * 100), $centavos) : 0;
    }

    public static function brl(float $valor): string
    {
        return 'R$ '.number_format($valor, fmod(round($valor, 2), 1.0) === 0.0 ? 0 : 2, ',', '.');
    }

    /** @return array<string, array{taxa: float, busca: float}> */
    private static function matriculaPorUf(): array
    {
        return self::cartorioPorUf('visualizacao');
    }

    /** @return array<string, array{taxa: float, busca: float}> o maior cartório medido por estado, do serviço */
    private static function cartorioPorUf(string $servico): array
    {
        static $memo = [];
        if (isset($memo[$servico])) {
            return $memo[$servico];
        }

        $saida = [];
        foreach (EmolumentosOnr::ufs() as $uf => $dados) {
            $valores = array_filter(array_column((array) ($dados['municipios'] ?? []), $servico), fn ($v) => is_numeric($v) && (float) $v > 0);
            if ($valores !== []) {
                $saida[(string) $uf] = ['taxa' => round((float) max($valores), 2), 'busca' => 0.0];
            }
        }
        ksort($saida);

        return $memo[$servico] = $saida;
    }

    /** @return array<string, array{taxa: float, busca: float}> */
    private static function buscaPorUf(): array
    {
        $saida = [];
        foreach (app(MotorRelatorios::class)->opcoes()['precos_por_uf'] as $uf => $total) {
            $taxa = round((float) config("rpa.onr.cobertura_por_uf.{$uf}.valor", 0), 2);
            if ($taxa > 0) {
                $saida[(string) $uf] = ['taxa' => $taxa, 'busca' => round((float) $total - $taxa, 2)];
            }
        }
        ksort($saida);

        return $saida;
    }
}

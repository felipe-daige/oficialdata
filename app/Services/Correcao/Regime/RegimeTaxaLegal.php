<?php

namespace App\Services\Correcao\Regime;

use App\Services\Correcao\CatalogoIndices;
use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\IndiceIndisponivelException;
use App\Services\Correcao\RepositorioIndices;
use App\Services\Correcao\TaxaLegalMensal;
use Carbon\CarbonInterface;

class RegimeTaxaLegal implements RegimeCalculo
{
    private TaxaLegalMensal $taxaLegal;

    public function __construct(
        private CorrecaoMonetaria $correcao,
        RepositorioIndices $repo,
    ) {
        // A conta dos juros é a MESMA da fase `taxa_legal` do Personalizado — uma peça só.
        $this->taxaLegal = new TaxaLegalMensal($repo);
    }

    public function aplicar(
        int $valorCents,
        ?CarbonInterface $de,
        CarbonInterface $ate,
        bool $rendeJuros,
        ?CarbonInterface $deJuros = null,
    ): array {
        $vazio = [
            'correcao_cents' => 0, 'juros_cents' => 0, 'indice_label' => CatalogoIndices::rotulo('ipca'),
            'defasado' => false, 'corrigido_ate' => null, 'erro' => null, 'trechos' => [], 'avisos' => [],
        ];

        if ($de === null || $ate->lessThanOrEqualTo($de)) {
            return $vazio;
        }

        try {
            $r = $this->correcao->corrigir($valorCents, CorrecaoMonetaria::mesBase($de), $ate->copy()->startOfMonth(), 'ipca');
            $corrigido = $r['valor_corrigido_cents'];
            $inicioJuros = $deJuros && $deJuros->greaterThan($de) ? $deJuros : $de;
            [$pctJuros, $mesesSemTaxa] = $rendeJuros ? $this->taxaLegal->somaPct($inicioJuros, $ate) : [0.0, []];
            $juros = (int) round($pctJuros * $corrigido / 100);
        } catch (IndiceIndisponivelException $e) {
            return [...$vazio, 'erro' => 'Não foi possível corrigir agora — exibindo valores nominais.'];
        }

        return [
            'correcao_cents' => $corrigido - $valorCents,
            'juros_cents' => $juros,
            'indice_label' => CatalogoIndices::rotulo('ipca'),
            'defasado' => $r['defasado'],
            'corrigido_ate' => $r['corrigido_ate'],
            'erro' => null,
            'trechos' => array_values(array_filter([$r['trecho'] ?? null])),
            'avisos' => array_values(array_filter([
                $r['aviso'] ?? null,
                TaxaLegalMensal::aviso($mesesSemTaxa),
            ])),
        ];
    }

    public function rotulo(): string
    {
        return 'Taxa Legal (Lei 14.905/2024)';
    }

    public function baseLegal(): string
    {
        // "Selic" em caixa mista de propósito: a seção de fontes do PDF cita pela sigla em caixa
        // alta, e os juros vêm da série da Taxa Legal, não da SELIC.
        return 'Correção pelo IPCA + juros pela Taxa Legal publicada pelo Banco Central (Selic deduzida do IPCA, zerada se negativa) — Lei 14.905/2024, art. 406, §1º, do Código Civil; Res. CMN 5.171/2024.';
    }
}

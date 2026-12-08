<?php

namespace App\Support\Consultas;

use App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;
use App\Services\Consultas\Fontes\Advocacia\SituacaoFiscalImovelFonte;

/**
 * Lista "Cidade do imóvel" da tela de consultas: a UNIÃO das cidades da certidão de IPTU
 * (`cnd_imovel_municipal`) e da situação fiscal do imóvel (`situacao_fiscal_imovel`), que usam o
 * mesmo campo `imovel_prefeitura` com coberturas diferentes (07/12/2026). Cada fonte recusa, antes
 * de cobrar, a cidade que não cobre (`foraDeCobertura`). O rótulo da certidão vence quando a cidade
 * está nas duas, porque ele diz qual número a prefeitura pede.
 */
final class CidadesImovel
{
    /** @return list<array{valor: string, label: string}> */
    public static function opcoes(): array
    {
        $porValor = [];
        foreach ([...CndImovelMunicipalFonte::opcoesPrefeitura(), ...SituacaoFiscalImovelFonte::opcoesPrefeitura()] as $opcao) {
            $porValor[$opcao['valor']] ??= $opcao;
        }

        $opcoes = array_values($porValor);
        usort($opcoes, fn ($a, $b) => strcmp($a['label'], $b['label']));

        return $opcoes;
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::opcoes(), 'valor');
    }
}

<?php

namespace App\Support\Kyc;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\FonteRegistry;

/**
 * Matriz do KYC, igual na API e na tela. Parte das fontes não tem card (PDPJ sem grau, bureau de
 * cobranças): quem confere se estão no ar é aqui. Fonte fora do ar não entra no lote nem é cobrada.
 *
 * Sem a regra da raiz do CNPJ ({@see AplicabilidadeMatriz::montar()}): matriz e filial no mesmo pedido são
 * dois KYC inteiros, e a CNDT roda nas duas. Com a regra, a filial perdia a CNDT, pagava menos que a cotação
 * e o bloco trabalhista dela voltava `nao_consultado`.
 */
final class MatrizKycEmpresa
{
    /**
     * @param  list<string>  $partes  vazio = todas
     * @param  list<array<string, mixed>>  $alvos
     */
    public static function montar(array $partes, array $alvos): Matriz
    {
        $registry = app(FonteRegistry::class);
        $fontes = ComposicaoKycEmpresa::fontes($partes);
        $noAr = array_values(array_filter($fontes, fn (string $chave) => ($registry->get($chave)?->pronta() ?? false)
            && ! $registry->indisponivel($chave)
            && ! CatalogoFontesAvulsas::emManutencao($chave)));

        return app(AplicabilidadeMatriz::class)->montar($fontes, $alvos, Modo::EXECUCAO, $noAr, umaVezPorRaiz: false);
    }
}

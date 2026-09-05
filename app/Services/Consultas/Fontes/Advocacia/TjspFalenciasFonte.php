<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP · CERT DIST — FALÊNCIAS, CONCORDATAS E RECUPERAÇÕES (`modelo=1`).
 *
 * 🔥 É a certidão de maior valor da família e não havia equivalente para SP.
 * ⚠️ **Não confundir com a fonte `falencias`** (`tribunal/tst/banco-falencias`): aquela é LISTA de
 * indício no Banco Nacional de Falências; esta é CERTIDÃO DE DISTRIBUIÇÃO — documento autenticável
 * do distribuidor, que é o que instrui contrato e processo.
 */
class TjspFalenciasFonte extends TjspDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_falencias';
    }

    protected function modelo(): string
    {
        return '1';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }
}

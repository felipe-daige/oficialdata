<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;

/** Certidão de IPTU de São Paulo (certidão anônima do DUC). Esqueleto: o fluxo entra na Task 4. */
class SpCertidaoImovelProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'sp_certidao_anonima';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $mensagem = 'A certidão do imóvel de São Paulo ainda não está disponível.';

        return new RespostaProvider('retry', 0, ['mensagem' => $mensagem], $mensagem, billable: false, price: 0.0);
    }
}

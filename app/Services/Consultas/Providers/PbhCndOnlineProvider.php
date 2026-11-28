<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;

/** Certidão de IPTU de Belo Horizonte (CNDOnline). Esqueleto: o fluxo entra na Task 2. */
class PbhCndOnlineProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'pbh_cnd_online';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $mensagem = 'A certidão do imóvel de Belo Horizonte ainda não está disponível.';

        return new RespostaProvider('retry', 0, ['mensagem' => $mensagem], $mensagem, billable: false, price: 0.0);
    }
}

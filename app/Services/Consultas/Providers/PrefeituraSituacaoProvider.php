<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;

/**
 * Roteador da situação fiscal do IMÓVEL (`situacao_fiscal_imovel`) pelo sistema da prefeitura, lido
 * do mapa `consultas.situacao_fiscal_imovel.municipios` e passado em `sistema`. Mesmo desenho do
 * `PrefeituraImovelProvider` da certidão: sistema novo = um driver aqui; cidade nova num sistema já
 * atendido = uma linha no mapa.
 */
class PrefeituraSituacaoProvider implements ConsultaProvider
{
    public function __construct(
        private ?PresconSituacaoProvider $prescon = null,
        private ?SpSituacaoProvider $sp = null,
    ) {}

    public function nome(): string
    {
        return 'prefeitura_situacao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $driver = match ((string) ($params['sistema'] ?? '')) {
            'prescon' => $this->prescon ??= app(PresconSituacaoProvider::class),
            'sp_certidao_anonima' => $this->sp ??= app(SpSituacaoProvider::class),
            default => null,
        };

        if ($driver === null) {
            return new RespostaProvider('fatal', 0, ['_motivo' => 'sistema_nao_configurado'],
                'O sistema da prefeitura deste município não está configurado para a situação fiscal do imóvel.',
                billable: false, price: 0.0);
        }

        return $driver->consultar($slug, $params);
    }
}

<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;

class PrefeituraMunicipalProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'prefeitura_municipal';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $provider = match ($params['sistema'] ?? null) {
            'sp_certidao_anonima' => app(SpCertidaoMobiliariaProvider::class),
            'webcidadao' => app(WebCidadaoProvider::class),
            default => null,
        };

        return $provider?->consultar($slug, $params) ?? new RespostaProvider('fatal', 400, [], 'Sistema municipal inválido.');
    }
}

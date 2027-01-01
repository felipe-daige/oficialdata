<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\VendasItbi\ValorPorVendas;

/** Base própria das vendas do ITBI: não sai da máquina e não custa. Entra no resolver para herdar job, trilha e PDF. */
final class VendasItbiProvider implements ConsultaProvider
{
    public function __construct(private readonly ValorPorVendas $valor) {}

    public function nome(): string
    {
        return 'vendas_itbi';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $r = $this->valor->calcular((string) ($params['cep'] ?? ''), (string) ($params['numero'] ?? ''), (float) ($params['area'] ?? 0));
        $raw = ['header' => ['billable' => false, 'price' => 0.0, 'requested_at' => now()->toIso8601String()], 'data' => [$r], 'code_message' => $r['motivo'] ?? null];

        return new RespostaProvider($r['encontrado'] ? 'sucesso' : 'indeterminado', 200, $raw, $r['motivo'] ?? null, billable: false, price: 0.0, origemRespondeu: true, semRetentativa: true);
    }
}

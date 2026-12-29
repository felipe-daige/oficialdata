<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Services\Relatorios\Conhecer\ComposicaoConhecer;

/**
 * Preço do Conhecer (modelo do R1): R$ 39, mais R$ 15 com crédito. Desconto do plano, piso de custo,
 * Corporativo e escada são os do R1 ({@see RelatorioPedidoService::aplicarPlano()}). Os processos do Brasil
 * todo estão no preço, e o relatório incluso do plano não cobre.
 */
class PrecoConhecer
{
    public function __construct(
        private ComposicaoEssencial $composicao,
        private ComposicaoConhecer $conhecer,
        private RelatorioPedidoService $pedidos,
    ) {}

    /** @return array<string, mixed> as chaves de `RelatorioPedidoService::precificar()`, mais `credito` */
    public function precificar(User $owner, string $tipoPessoa, bool $credito): array
    {
        // Sem a fonte de score não há o que cobrar pelo crédito: recusa antes, como o Completo.
        if ($credito && ! $this->composicao->scoreDisponivel($tipoPessoa)) {
            throw new \RuntimeException(RelatorioPedidoService::CREDITO_INDISPONIVEL);
        }
        $doCredito = $credito ? (float) config('relatorios.conhecer.precos.credito', 15.00) : 0.0;
        $bruto = round((float) config('relatorios.conhecer.precos.base', 39.00) + $doCredito, 2);
        // Sem reserva de páginas: o Conhecer só lê página a mais nos tribunais que não cobram por ela.
        $custo = CustoRelatorio::somar($this->fontes($tipoPessoa, $credito, (int) $owner->id));

        return $this->pedidos->aplicarPlano($owner, $bruto, $custo, 'essencial') + [
            'cortesia_plano' => false,
            'aprofundamento' => null,
            'bruto' => $bruto,
            // A parte do crédito no bruto: a devolução lê daqui, não do preço de hoje.
            'credito' => $doCredito,
            'ufs' => 1,
            'chamadas_estimadas' => null,
            'limites_estimativa' => null,
        ];
    }

    /**
     * Fontes do custo estimado: identificação (com a busca por nome, para CPF), etapa principal e os
     * processos do Brasil todo. A base local não custa.
     *
     * @return list<string>
     */
    private function fontes(string $tipoPessoa, bool $credito, int $userId): array
    {
        $pf = $tipoPessoa === 'PF';

        return array_values(array_unique(array_merge(
            $this->composicao->identificacao($tipoPessoa),
            $pf ? $this->composicao->confirmacaoPf() : [],
            $pf ? array_filter([$this->composicao->buscaPorNome()]) : [],
            $this->conhecer->principal($tipoPessoa, $credito),
            $this->conhecer->processos(null, $tipoPessoa, $userId),
        )));
    }
}

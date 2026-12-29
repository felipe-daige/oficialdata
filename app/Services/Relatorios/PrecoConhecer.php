<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Services\Relatorios\Conhecer\ComposicaoConhecer;
use App\Support\Planos\EscadaPlanos;

/**
 * Preço do Conhecer (modelo do R1): R$ 39, mais R$ 15 com crédito. Desconto do plano, piso de custo,
 * Corporativo e escada são os do R1 ({@see RelatorioPedidoService::aplicarPlano()}). Uma UF só, sem
 * adicional, e o relatório incluso do plano não cobre.
 */
class PrecoConhecer
{
    public function __construct(
        private ComposicaoEssencial $composicao,
        private ComposicaoConhecer $conhecer,
        private RelatorioPedidoService $pedidos,
    ) {}

    /** @return array<string, mixed> as chaves de `RelatorioPedidoService::precificar()`, mais `credito` */
    public function precificar(User $owner, string $tipoPessoa, ?string $uf, bool $credito, ?string $ufBase = null): array
    {
        // Sem a fonte de score não há o que cobrar pelo crédito: recusa antes, como o Completo.
        if ($credito && ! $this->composicao->scoreDisponivel($tipoPessoa)) {
            throw new \RuntimeException(RelatorioPedidoService::CREDITO_INDISPONIVEL);
        }
        $doCredito = $credito ? (float) config('relatorios.conhecer.precos.credito', 15.00) : 0.0;
        $bruto = round((float) config('relatorios.conhecer.precos.base', 39.00) + $doCredito, 2);
        // Na escada o piso reserva as páginas, como no R1.
        $custo = CustoRelatorio::somar($this->fontes($tipoPessoa, $uf, $credito, $ufBase), paginar: EscadaPlanos::ativa($owner));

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
     * processos da UF escolhida e da UF da sede, porque a execução pode cair em qualquer uma. A base
     * local não custa. Sem UF nenhuma, estima por SP, como o R1.
     *
     * @return list<string>
     */
    private function fontes(string $tipoPessoa, ?string $uf, bool $credito, ?string $ufBase): array
    {
        $uf = $uf ?: ($ufBase ?: 'SP');
        $pf = $tipoPessoa === 'PF';

        return array_values(array_unique(array_merge(
            $this->composicao->identificacao($tipoPessoa),
            $pf ? $this->composicao->confirmacaoPf() : [],
            $pf ? array_filter([$this->composicao->buscaPorNome()]) : [],
            $this->conhecer->principal($tipoPessoa, $credito),
            $this->conhecer->processos($uf, $tipoPessoa),
            $this->conhecer->processos($ufBase, $tipoPessoa),
        )));
    }
}

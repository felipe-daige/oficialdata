<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Support\Planos\EscadaPlanos;

/**
 * Preço do Conhecer (modelo do R1): R$ 39, mais R$ 15 com crédito. Desconto do plano, piso de custo,
 * Corporativo e escada são os do R1 ({@see RelatorioPedidoService::aplicarPlano()}). Uma UF só, sem
 * adicional, e o relatório incluso do plano não cobre.
 */
class PrecoConhecer
{
    public function __construct(private ComposicaoEssencial $composicao, private RelatorioPedidoService $pedidos) {}

    /** @return array<string, mixed> as mesmas chaves de `RelatorioPedidoService::precificar()` */
    public function precificar(User $owner, string $tipoPessoa, ?string $uf, bool $credito): array
    {
        // Sem a fonte de score não há o que cobrar pelo crédito: recusa antes, como o Completo.
        if ($credito && ! $this->composicao->scoreDisponivel($tipoPessoa)) {
            throw new \RuntimeException(RelatorioPedidoService::CREDITO_INDISPONIVEL);
        }
        $bruto = round((float) config('relatorios.conhecer.precos.base', 39.00)
            + ($credito ? (float) config('relatorios.conhecer.precos.credito', 15.00) : 0), 2);
        // Na escada o piso reserva as páginas, como no R1.
        $custo = CustoRelatorio::somar($this->fontes($tipoPessoa, $uf, $credito), paginar: EscadaPlanos::ativa($owner));

        return $this->pedidos->aplicarPlano($owner, $bruto, $custo, 'essencial') + [
            'cortesia_plano' => false,
            'aprofundamento' => null,
            'bruto' => $bruto,
            'ufs' => 1,
            'chamadas_estimadas' => null,
            'limites_estimativa' => null,
        ];
    }

    /**
     * Fontes do custo estimado. Hoje as do Essencial mais as de crédito; a composição própria do
     * Conhecer troca só este método.
     *
     * @return list<string>
     */
    private function fontes(string $tipoPessoa, ?string $uf, bool $credito): array
    {
        $uf = $uf ?: 'SP';
        $fontes = $this->composicao->todasDoPedido($tipoPessoa, $uf, [$uf]);

        return $credito ? array_merge($fontes, (array) config('relatorios.conhecer.credito.'.$tipoPessoa, [])) : $fontes;
    }
}

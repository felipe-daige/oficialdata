<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Models\User;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDaTelaPropria;

/**
 * Só a PORTA da vitrine de um produto do RI Digital pedido pela tela própria (pesquisa nacional, monitor registral,
 * e-Protocolo): o card do catálogo leva à tela quando o portão abre; quem cota, cobra e pede é o serviço da tela.
 * `aplicavelPara()` = false: nunca entra no carrinho genérico. O portão é `consultas.registradores.<portao>`.
 */
class PortaTelaPropriaFonte implements Fonte, FonteDaTelaPropria
{
    /** @param  callable(?User): bool  $habilitada */
    public function __construct(
        private readonly string $chaveProduto,
        private readonly string $portao,
        private readonly string $rota,
        private $habilitada,
        private readonly string $motivo,
    ) {}

    public function chave(): string
    {
        return $this->chaveProduto;
    }

    public function fornece(): array
    {
        return [];
    }

    public function provider(): string
    {
        // O nó do ONR: execução nossa, cartórios faturam à parte (classificado em `api.provedores_pagos`).
        return 'rpa_onr';
    }

    public function slug(): string
    {
        return 'onr/tela/'.$this->chaveProduto;
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        return [];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return [];
    }

    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function pronta(): bool
    {
        return (bool) config("consultas.registradores.{$this->portao}.habilitado", false);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return false;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->motivo;
    }

    public function habilitadaPara(?User $usuario): bool
    {
        if ($usuario === null) {
            return $this->pronta() && ! config("consultas.registradores.{$this->portao}.somente_admin", true);
        }

        return $this->pronta() && ($this->habilitada)($usuario);
    }

    public function rotaDaTela(): string
    {
        return $this->rota;
    }
}

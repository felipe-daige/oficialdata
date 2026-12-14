<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Cartorio\PesquisaQualificada;
use App\Services\Consultas\Contracts\Fonte;

/**
 * Pesquisa qualificada do RI Digital: só a PORTA da vitrine. Quem cota, cobra, pede e reconcilia é
 * {@see PesquisaQualificada} pela tela própria (`/app/consultas/pesquisa-qualificada`); nunca o carrinho genérico
 * (`aplicavelPara()` = false). Existe para o card do catálogo levar à tela quando o portão abre, como as certidões
 * por tipo ({@see RegistradoresCertidaoTipoFonte}). Contrato: docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md.
 */
class RegistradoresPesquisaQualificadaFonte implements \App\Services\Consultas\Contracts\FonteDaTelaPropria, Fonte
{
    public function habilitadaPara(?\App\Models\User $usuario): bool
    {
        if (! $this->pronta()) {
            return false;
        }

        return $usuario === null ? ! config('consultas.registradores.qualificada.somente_admin', true) : PesquisaQualificada::habilitadaPara($usuario);
    }

    public function rotaDaTela(): string
    {
        return 'app.consulta.pesquisa-qualificada';
    }

    public function chave(): string
    {
        return PesquisaQualificada::TIPO;
    }

    public function fornece(): array
    {
        return [];
    }

    public function provider(): string
    {
        // O mesmo nó do ONR da pesquisa prévia: execução nossa, cartórios faturam à parte. Classificado em
        // `api.provedores_pagos`; sem isso a `FaixaPrecoApi` estoura para o card "em breve" da API.
        return 'rpa_onr';
    }

    public function slug(): string
    {
        return 'onr/ce/pedido';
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
        return (bool) config('consultas.registradores.qualificada.habilitado', false);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return false;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A pesquisa qualificada é pedida pela tela própria, com o preço dos cartórios antes da cobrança.';
    }
}

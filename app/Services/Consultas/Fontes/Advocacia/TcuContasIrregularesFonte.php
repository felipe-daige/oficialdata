<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TCU — Certidão de Contas Julgadas Irregulares, por CPF ou CNPJ (2026-09-29).
 *
 * Fonte NOVA, sem par na revenda: diz se o alvo teve contas julgadas irregulares pelo TCU (a lista
 * pública tem ~48 mil registros). Positiva aqui é irregular de verdade — medido na SISTAL, que
 * consta da lista. Ver {@see TcuCertidaoEmitidaFonteBase}.
 */
class TcuContasIrregularesFonte extends TcuCertidaoEmitidaFonteBase
{
    public function chave(): string
    {
        return 'tcu_contas_irregulares';
    }

    public function slug(): string
    {
        return 'tcu/contas-irregulares';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }
}

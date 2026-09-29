<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TCU — Certidão de Contas Julgadas Irregulares com implicação eleitoral, só CPF (2026-09-29).
 *
 * É o recorte que o TCU envia à Justiça Eleitoral (base de inelegibilidade): só pessoa física, e o
 * portal só expõe a rota de CPF. Fonte NOVA, sem par na revenda. Ver
 * {@see TcuCertidaoEmitidaFonteBase}.
 */
class TcuContasIrregularesEleitoralFonte extends TcuCertidaoEmitidaFonteBase
{
    public function chave(): string
    {
        return 'tcu_contas_irregulares_eleitoral';
    }

    public function slug(): string
    {
        return 'tcu/contas-irregulares-eleitoral';
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }
}

<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TCU — Certidão de Processos (a "Negativa de Processo" da revenda), por CPF ou CNPJ.
 *
 * Caminho próprio desde 2026-09-29 (família `processos` do portal do TCU, R$ 0). A revenda volta
 * sem deploy com `CONSULTAS_TCU_CNP_PROVIDER=infosimples`. Ver {@see TcuCertidaoEmitidaFonteBase}.
 */
class TcuCnpFonte extends TcuCertidaoEmitidaFonteBase
{
    public function chave(): string
    {
        return 'tcu_cnp';
    }

    public function slug(): string
    {
        return 'tcu/cnp';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }
}

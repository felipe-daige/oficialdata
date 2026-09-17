<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJBA · Certidão Criminal e de Execução Penal de 1º grau (`modeloCertidao` `2`).
 *
 * O portal declara que a criminal do 1º grau inclui os processos de **Execuções Penais e Auditoria
 * Militar**. Medida em 2026-09-17: 0,7 s, negativa com a relação criminal vindo como lista vazia
 * (e não `null`), o que confirma que o acervo foi pesquisado.
 */
class TjbaCriminalFonte extends TjbaDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjba_criminal';
    }

    protected function modelo(): string
    {
        return '2';
    }

    protected function instancia(): string
    {
        return 'primeiro_grau';
    }

    protected function objeto(): string
    {
        return 'ações criminais e execuções penais';
    }
}

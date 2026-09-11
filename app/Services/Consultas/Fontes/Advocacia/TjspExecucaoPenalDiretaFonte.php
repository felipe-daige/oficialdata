<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Caminho direto da `certidao_tjsp_execucao_penal`: CERTIDÃO DE EXECUÇÃO CRIMINAL (modelo 94).
 */
class TjspExecucaoPenalDiretaFonte extends TjspDistribuicaoDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_execucao_penal_direta';
    }

    protected function modelo(): string
    {
        return '94';
    }

    protected function natureza(): string
    {
        return '/^EXECU\\S+ES CRIMINAIS/u';
    }

    /**
     * O modelo 94 é dos dois que o TJSP declara como criminais: além do RG, exige gênero, filiação
     * materna e nascimento; o nome do pai ele aceita sem exigir. É também o único par de modelos
     * onde `dtNascimento` PODE ser enviado — nos demais o tribunal recusa nascimento anterior a
     * 01/01/1968 (medido em `validarDataNascimento.do`).
     *
     * @return array<string, bool>
     */
    protected function camposPfDoModelo(): array
    {
        return ['rg' => true, 'genero' => true, 'nome_mae' => true, 'nome_pai' => false, 'birthdate' => true];
    }
}

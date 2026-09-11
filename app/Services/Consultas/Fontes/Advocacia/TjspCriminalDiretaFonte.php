<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Caminho direto da `certidao_tjsp_criminal`: CERTIDÃO DE DISTRIBUIÇÃO DE AÇÕES CRIMINAIS (modelo 6).
 */
class TjspCriminalDiretaFonte extends TjspDistribuicaoDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_criminal_direta';
    }

    protected function modelo(): string
    {
        return '6';
    }

    protected function natureza(): string
    {
        return '/^A\\S+ES CRIMINAIS/u';
    }

    /**
     * O modelo 6 é dos dois que o TJSP declara como criminais: além do RG, exige gênero, filiação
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

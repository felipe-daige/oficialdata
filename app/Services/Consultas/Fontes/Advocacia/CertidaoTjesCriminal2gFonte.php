<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão do TJES, **2ª instância** (Tribunal), natureza `5` — Criminal.
 *
 * ⚠️ Não cobre execução penal (SEEU) nem o 1º grau. Cobertura criminal integral do estado exige
 * esta chave MAIS a de 1ª instância.
 */
class CertidaoTjesCriminal2gFonte extends CertidaoTjesFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjes_criminal_2g';
    }

    protected function instancia(): string
    {
        return '2';
    }

    protected function natureza(): string
    {
        return '5';
    }
}

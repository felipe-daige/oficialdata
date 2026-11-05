<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão do TJES, **2ª instância** (Tribunal), natureza `1` — Cível.
 *
 * ⚠️ O 2º grau do ES não tem a opção "todas": são duas emissões, cível e criminal, e esta é uma
 * delas. A negativa de 1ª instância não cobre o Tribunal, nem o contrário.
 */
class CertidaoTjesCivel2gFonte extends CertidaoTjesFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjes_civel_2g';
    }

    protected function instancia(): string
    {
        return '2';
    }

    protected function natureza(): string
    {
        return '1';
    }
}

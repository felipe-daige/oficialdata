<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Caminho direto da {@see CertidaoTrf6CivelFonte}. Contrato: {@see CertidaoTrf6DiretaFonteBase}. */
class CertidaoTrf6CivelDiretaFonte extends CertidaoTrf6DiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_trf6_civel_direta';
    }

    protected function tipo(): string
    {
        return 'civel';
    }

    protected function chaveVendida(): string
    {
        return 'certidao_trf6_civel';
    }
}

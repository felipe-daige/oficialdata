<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Caminho direto da {@see CertidaoTrf6CriminalFonte}. Contrato: {@see CertidaoTrf6DiretaFonteBase}. */
class CertidaoTrf6CriminalDiretaFonte extends CertidaoTrf6DiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_trf6_criminal_direta';
    }

    protected function tipo(): string
    {
        return 'criminal';
    }

    protected function chaveVendida(): string
    {
        return 'certidao_trf6_criminal';
    }
}

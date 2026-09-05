<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão CÍVEL da Justiça Federal da 6ª Região (Minas Gerais).
 *
 * Par comercial da `certidao_trf6_criminal`: mesma origem e mesmo slug, mas `tipo_certidao` é
 * escalar e cada tipo é uma chamada paga. Contrato e o porquê de MG depender disto:
 * {@see CertidaoTrf6FonteBase}.
 */
class CertidaoTrf6CivelFonte extends CertidaoTrf6FonteBase
{
    public function chave(): string
    {
        return 'certidao_trf6_civel';
    }

    protected function tipoCertidao(): string
    {
        return 'CIVEL';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_trf6_civel', 1.00);
    }
}

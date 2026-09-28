<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Caminho direto da `certidao_trf_criminal` — Certidão Unificada CRIMINAL (CJF, `tipo=CRIM`).
 *
 * Provada em 2026-09-27 no CNPJ próprio (pedido 4404999/2026): 5 regiões, "CERTIDÃO JUDICIAL
 * CRIMINAL NEGATIVA … NÃO CONSTAM … PROCESSOS de classes CRIMINAIS", PDF pelo SSE em 10 s.
 */
class CertidaoTrfCriminalDiretaFonte extends CertidaoTrfDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_trf_criminal_direta';
    }

    protected function chaveVendida(): string
    {
        return 'certidao_trf_criminal';
    }

    protected function tipo(): string
    {
        return 'CRIM';
    }

    protected function classeNoPdf(): string
    {
        return 'CERTIDÃO JUDICIAL CRIMINAL';
    }
}

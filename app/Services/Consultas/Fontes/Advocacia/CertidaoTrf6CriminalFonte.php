<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão CRIMINAL da Justiça Federal da 6ª Região (Minas Gerais).
 *
 * Vale para PF e PJ: ao contrário do antecedente criminal de pessoa (`antecedentes_pf`,
 * `antecedentes_sp`), esta é certidão de DISTRIBUIÇÃO — atesta se há feito criminal distribuído
 * contra o consultado na Justiça Federal mineira, e pessoa jurídica pode figurar em ação penal
 * ambiental. Por isso NÃO é fonte sensível LGPD e não exige declaração de finalidade.
 *
 * Contrato: {@see CertidaoTrf6FonteBase}.
 */
class CertidaoTrf6CriminalFonte extends CertidaoTrf6FonteBase
{
    public function chave(): string
    {
        return 'certidao_trf6_criminal';
    }

    protected function tipoCertidao(): string
    {
        return 'CRIMINAL';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.certidao_trf6_criminal', 1.00);
    }
}

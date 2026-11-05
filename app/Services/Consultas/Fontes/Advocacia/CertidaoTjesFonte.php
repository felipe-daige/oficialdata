<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão do TJES, **1ª instância**, natureza `99` — "Todas (exceto família)".
 *
 * 🔴 É UMA emissão que cobre CINCO naturezas: cível, criminal, auditoria militar, execuções
 * fiscais e recuperação judicial/extrajudicial (falência e concordata). Vender as cinco separadas
 * cobraria cinco vezes pelo mesmo documento — decisão do Felipe em 2026-11-05.
 *
 * Fora dela: **família** (natureza própria, dado sensível, não publicada) e tudo de 2ª instância,
 * que tem chaves próprias ({@see CertidaoTjesCivel2gFonte}, {@see CertidaoTjesCriminal2gFonte}).
 */
class CertidaoTjesFonte extends CertidaoTjesFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjes';
    }

    protected function instancia(): string
    {
        return '1';
    }

    protected function natureza(): string
    {
        return '99';
    }
}

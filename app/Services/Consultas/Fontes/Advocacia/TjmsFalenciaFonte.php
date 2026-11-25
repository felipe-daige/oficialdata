<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS, certidão de recuperação judicial, extrajudicial e falência (`modelo[]` 4).
 *
 * Até 23/11/2026 saía pelo SAJ (modelo 93), que o tribunal retirou; hoje sai pelo portal eproc
 * ({@see TjmsEprocDistribuicaoFonteBase}). Sem slug `tribunal/tjms/*` de falência na InfoSimples, então a
 * chave não entra em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`. Grafia lida no PDF 13765.
 */
class TjmsFalenciaFonte extends TjmsEprocDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjms_falencia';
    }

    protected function modeloFormulario(): string
    {
        return '4';
    }

    protected function natureza(): ?string
    {
        return '/FAL[EÊ]NCIA/iu';
    }
}

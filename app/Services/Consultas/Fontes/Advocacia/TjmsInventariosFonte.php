<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS, certidão de inventários e arrolamentos (`modelo[]` 7).
 *
 * Até 23/11/2026 saía pelo SAJ (modelo 95), que o tribunal retirou; hoje sai pelo portal eproc
 * ({@see TjmsEprocDistribuicaoFonteBase}). Sem slug `tribunal/tjms/*` de inventário na InfoSimples, então
 * a chave não entra em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`. Ao contrário do gêmeo 54 do TJSP, aceita
 * PJ (pedido 155). Grafia lida no PDF 13767.
 */
class TjmsInventariosFonte extends TjmsEprocDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjms_inventarios';
    }

    protected function modeloFormulario(): string
    {
        return '7';
    }

    protected function natureza(): ?string
    {
        return '/INVENT[AÁ]RIOS/iu';
    }
}

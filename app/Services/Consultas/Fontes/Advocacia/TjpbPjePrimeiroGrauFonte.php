<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJPB pelo PJe 1.x, 1º grau (16/11/2026): atrás do desafio do Cloudflare, pela ponte do navegador que
 * devolve o desafio ao Laravel para resolver (2Captcha, ~US$ 0,0075 quando aparece). Só CNPJ: a ficha
 * imprime CPF de advogado, não das partes. Base: {@see PjeLegadoPortalFonteBase}.
 */
class TjpbPjePrimeiroGrauFonte extends PjeLegadoPortalFonteBase
{
    protected function tribunal(): string
    {
        return 'tjpb';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'da Paraíba';
    }
}

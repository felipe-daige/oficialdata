<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRT2 — São Paulo — capital e Grande São Paulo, 1º grau, pela API pública do `pjekz`.
 *
 * ✅ **Ficha completa provada** em 2026-09-02: `1001619-12.2026.5.02.0371, 16 eventos` — a volta inteira,
 * incluindo o captcha resolvido e aceito.
 *
 * Contrato da família e o custo (~R$ 0,015 de 2Captcha por processo):
 * {@see PjeConsultaApiProcessosFonteBase}.
 */
class Trt2PjeConsultaApiPrimeiroGrauFonte extends PjeConsultaApiProcessosFonteBase
{
    public function chave(): string
    {
        return 'trt2_pje_consulta_api_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'trt2';
    }

    protected function regiaoPorExtenso(): string
    {
        return 'da 2ª Região (São Paulo — capital e Grande São Paulo)';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** Segmento `J.TR` do CNJ: `5` = Justiça do Trabalho, `02` = 2ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['5.02'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}

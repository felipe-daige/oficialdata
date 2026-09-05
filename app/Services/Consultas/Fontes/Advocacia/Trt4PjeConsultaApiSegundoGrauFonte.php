<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRT4 — Rio Grande do Sul, 2º grau, pela API pública do `pjekz`.
 *
 * ✅ **Ficha completa provada** em 2026-09-02: `0024366-62.2026.5.04.0000, 64 eventos` — a volta inteira,
 * incluindo o captcha resolvido e aceito.
 *
 * Contrato da família e o custo (~R$ 0,015 de 2Captcha por processo):
 * {@see PjeConsultaApiProcessosFonteBase}.
 */
class Trt4PjeConsultaApiSegundoGrauFonte extends PjeConsultaApiProcessosFonteBase
{
    public function chave(): string
    {
        return 'trt4_pje_consulta_api_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'trt4';
    }

    protected function regiaoPorExtenso(): string
    {
        return 'da 4ª Região (Rio Grande do Sul)';
    }

    protected function grau(): int
    {
        return 2;
    }

    /** Segmento `J.TR` do CNJ: `5` = Justiça do Trabalho, `04` = 4ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['5.04'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}

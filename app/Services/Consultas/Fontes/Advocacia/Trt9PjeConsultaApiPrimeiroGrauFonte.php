<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRT9 — Paraná, 1º grau, pela API pública do `pjekz`.
 *
 * ✅ **Ficha completa provada** em 2026-09-02: `0001270-53.2026.5.09.0008, 8 eventos` — a volta inteira,
 * incluindo o captcha resolvido e aceito.
 *
 * Contrato da família e o custo (~R$ 0,015 de 2Captcha por processo):
 * {@see PjeConsultaApiProcessosFonteBase}.
 */
class Trt9PjeConsultaApiPrimeiroGrauFonte extends PjeConsultaApiProcessosFonteBase
{
    public function chave(): string
    {
        return 'trt9_pje_consulta_api_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'trt9';
    }

    protected function regiaoPorExtenso(): string
    {
        return 'da 9ª Região (Paraná)';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** Segmento `J.TR` do CNJ: `5` = Justiça do Trabalho, `09` = 9ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['5.09'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}

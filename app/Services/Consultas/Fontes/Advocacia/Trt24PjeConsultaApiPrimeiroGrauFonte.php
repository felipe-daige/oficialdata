<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRT24 — Mato Grosso do Sul, 1º grau, pela API pública do `pjekz`.
 *
 * ✅ **Ficha completa provada** em 2026-09-02: `0024067-19.2020.5.24.0007, 215 eventos` — a volta inteira,
 * incluindo o captcha resolvido e aceito.
 *
 * Contrato da família e o custo (~R$ 0,015 de 2Captcha por processo):
 * {@see PjeConsultaApiProcessosFonteBase}.
 */
class Trt24PjeConsultaApiPrimeiroGrauFonte extends PjeConsultaApiProcessosFonteBase
{
    public function chave(): string
    {
        return 'trt24_pje_consulta_api_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'trt24';
    }

    protected function regiaoPorExtenso(): string
    {
        return 'da 24ª Região (Mato Grosso do Sul)';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** Segmento `J.TR` do CNJ: `5` = Justiça do Trabalho, `24` = 24ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['5.24'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}

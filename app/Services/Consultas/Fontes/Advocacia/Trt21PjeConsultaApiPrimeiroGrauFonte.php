<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRT21 — Rio Grande do Norte, 1º grau, pela API pública do `pjekz`.
 *
 * ✅ **Ficha completa provada** em 2026-09-02: `0001340-71.2025.5.21.0008, 57 eventos` — a volta inteira,
 * incluindo o captcha resolvido e aceito.
 *
 * Contrato da família e o custo (~R$ 0,015 de 2Captcha por processo):
 * {@see PjeConsultaApiProcessosFonteBase}.
 */
class Trt21PjeConsultaApiPrimeiroGrauFonte extends PjeConsultaApiProcessosFonteBase
{
    public function chave(): string
    {
        return 'trt21_pje_consulta_api_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'trt21';
    }

    protected function regiaoPorExtenso(): string
    {
        return 'da 21ª Região (Rio Grande do Norte)';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** Segmento `J.TR` do CNJ: `5` = Justiça do Trabalho, `21` = 21ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['5.21'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}

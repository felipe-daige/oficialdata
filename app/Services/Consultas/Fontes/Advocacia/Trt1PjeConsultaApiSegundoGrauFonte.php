<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRT1 — Rio de Janeiro, 2º grau, pela API pública do `pjekz`.
 *
 * ✅ **Ficha completa provada** em 2026-09-02: `0100853-87.2025.5.01.0066, 28 eventos` — a volta inteira,
 * incluindo o captcha resolvido e aceito.
 *
 * Contrato da família e o custo (~R$ 0,015 de 2Captcha por processo):
 * {@see PjeConsultaApiProcessosFonteBase}.
 */
class Trt1PjeConsultaApiSegundoGrauFonte extends PjeConsultaApiProcessosFonteBase
{
    public function chave(): string
    {
        return 'trt1_pje_consulta_api_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'trt1';
    }

    protected function regiaoPorExtenso(): string
    {
        return 'da 1ª Região (Rio de Janeiro)';
    }

    protected function grau(): int
    {
        return 2;
    }

    /** Segmento `J.TR` do CNJ: `5` = Justiça do Trabalho, `01` = 1ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['5.01'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}

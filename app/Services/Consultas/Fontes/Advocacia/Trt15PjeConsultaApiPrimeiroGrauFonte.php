<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRT15 — São Paulo — Campinas e interior, 1º grau, pela API pública do `pjekz`.
 *
 * ✅ **Ficha completa provada** em 2026-09-02: `0000548-71.2013.5.15.0084, 151 eventos` — a volta inteira,
 * incluindo o captcha resolvido e aceito.
 *
 * Contrato da família e o custo (~R$ 0,015 de 2Captcha por processo):
 * {@see PjeConsultaApiProcessosFonteBase}.
 */
class Trt15PjeConsultaApiPrimeiroGrauFonte extends PjeConsultaApiProcessosFonteBase
{
    public function chave(): string
    {
        return 'trt15_pje_consulta_api_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'trt15';
    }

    protected function regiaoPorExtenso(): string
    {
        return 'da 15ª Região (São Paulo — Campinas e interior)';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** Segmento `J.TR` do CNJ: `5` = Justiça do Trabalho, `15` = 15ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['5.15'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}

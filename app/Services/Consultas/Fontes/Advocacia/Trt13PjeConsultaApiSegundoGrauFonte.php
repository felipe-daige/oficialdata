<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRT13 — Paraíba, 2º grau, pela API pública do `pjekz`.
 *
 * ✅ **Ficha completa provada** em 2026-09-02: `0000297-24.2026.5.13.0029, 14 eventos` — a volta inteira,
 * incluindo o captcha resolvido e aceito.
 *
 * Contrato da família e o custo (~R$ 0,015 de 2Captcha por processo):
 * {@see PjeConsultaApiProcessosFonteBase}.
 */
class Trt13PjeConsultaApiSegundoGrauFonte extends PjeConsultaApiProcessosFonteBase
{
    public function chave(): string
    {
        return 'trt13_pje_consulta_api_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'trt13';
    }

    protected function regiaoPorExtenso(): string
    {
        return 'da 13ª Região (Paraíba)';
    }

    protected function grau(): int
    {
        return 2;
    }

    /** Segmento `J.TR` do CNJ: `5` = Justiça do Trabalho, `13` = 13ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['5.13'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}

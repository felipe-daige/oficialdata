<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRT14 — Rondônia e Acre, 1º grau, pela API pública do `pjekz`.
 *
 * ⚠️ **Medido no `dadosbasicos`**, com número real do DJEN: a origem devolveu `200` e o `id`
 * da ficha para este par tribunal+grau em 2026-09-02. A volta completa do captcha foi provada
 * em 8 outros pares da família, que compartilham o MESMO bundle byte a byte — o passo que
 * falta aqui é o mesmo código, não outro contrato. Falha nele devolve `retry`, nunca
 * `nao_encontrado`: ver `PjeConsultaApiProvider::desafioPendente()`.
 *
 * Contrato da família e o custo (~R$ 0,015 de 2Captcha por processo):
 * {@see PjeConsultaApiProcessosFonteBase}.
 */
class Trt14PjeConsultaApiPrimeiroGrauFonte extends PjeConsultaApiProcessosFonteBase
{
    public function chave(): string
    {
        return 'trt14_pje_consulta_api_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'trt14';
    }

    protected function regiaoPorExtenso(): string
    {
        return 'da 14ª Região (Rondônia e Acre)';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** Segmento `J.TR` do CNJ: `5` = Justiça do Trabalho, `14` = 14ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['5.14'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}

<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRT12 — Santa Catarina, 1º grau, pela API pública do `pjekz` — atrás de AWS WAF.
 *
 * 🔴 Ficou fora da família de 03/09 a 13/11/2026 por um `403` do CloudFront que parecia rota
 * bloqueada. Remedido em 13/11: a API exige o `aws-waf-token` do desafio JavaScript silencioso, e o
 * token é PRESO AO IP. O Chrome honesto do nó `rpa-tjes` tira o token numa sessão residencial
 * escolhida pelo Laravel e o provider faz as três chamadas pela MESMA sessão — ver
 * {@see \App\Services\Consultas\AwsWaf\PassaporteAwsWaf} e docs/provedores/trt12/README.md.
 *
 * Fora isso, é o contrato da família ({@see PjeConsultaApiProcessosFonteBase}): só por número,
 * ~R$ 0,015 de 2Captcha por processo. O passaporte não cobra captcha: custa ~10 s de Chrome e
 * ~0,6 MB de proxy a cada 20 min de uso.
 */
class Trt12PjeConsultaApiPrimeiroGrauFonte extends PjeConsultaApiProcessosFonteBase
{
    public function chave(): string
    {
        return 'trt12_pje_consulta_api_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'trt12';
    }

    protected function regiaoPorExtenso(): string
    {
        return 'da 12ª Região (Santa Catarina)';
    }

    protected function grau(): int
    {
        return 1;
    }

    /** Segmento `J.TR` do CNJ: `5` = Justiça do Trabalho, `12` = 12ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['5.12'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}

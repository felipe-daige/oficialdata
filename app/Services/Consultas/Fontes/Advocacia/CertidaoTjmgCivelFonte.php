<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão CÍVEL do TJMG, 1ª instância, por comarca.
 *
 * Cível e criminal são DUAS fontes e não uma com parâmetro, pelo mesmo motivo do
 * `certidao_trf6_civel`/`certidao_trf6_criminal`: `tipoNaturezaCertidao` é escalar na origem, e o
 * cliente compra uma, a outra, ou as duas — cada qual é um pedido e um documento.
 *
 * Esta é a que foi PROVADA em produção (2026-08-27): solicitação `202608270035507109`, "CERTIDÃO
 * CÍVEL NEGATIVA" liberada no mesmo minuto.
 */
class CertidaoTjmgCivelFonte extends CertidaoTjmgFonte
{
    public const CHAVE = 'certidao_tjmg_civel';

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function natureza(): string
    {
        return 'CIVEL';
    }
}

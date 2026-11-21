<?php

namespace App\Services\Api;

/**
 * CND Estadual de Maranhão — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_ma` — **fechado**: a emissão não foi medida.
 *
 * Portal JSF/RichFaces. A origem não serve o emissor do próprio certificado, e o elo vem do AIA com
 * verificação **estrita** (`App\Support\Egresso\CadeiaIncompleta`) — nunca `verify => false`.
 * Captcha de imagem de 4 caracteres por OCR comprado, ~R$ 0,015 por tentativa.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMaFonte}.
 */
class EspecificacaoCndEstadualMa extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'MA';

    protected const ORGAO = 'SEFAZ-MA';

    protected const ESTADO = 'Maranhão';
}

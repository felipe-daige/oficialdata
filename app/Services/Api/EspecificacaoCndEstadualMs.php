<?php

namespace App\Services\Api;

/**
 * CND Estadual de Mato Grosso do Sul — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_ms` — **fechado** só porque a virada das CND estaduais é conjunta
 * (decisão do Felipe em 30/10/2026).
 *
 * Portal PNDFIS, captcha de imagem resolvido por OCR comprado (~R$ 0,01–0,02 por tentativa) — ~16×
 * mais barato que os ~R$ 0,24 da revenda.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMsFonte}.
 */
class EspecificacaoCndEstadualMs extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'MS';

    protected const ORGAO = 'SEFAZ-MS';

    protected const ESTADO = 'Mato Grosso do Sul';
}

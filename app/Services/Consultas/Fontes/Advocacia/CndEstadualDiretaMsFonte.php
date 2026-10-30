<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * CND estadual de MATO GROSSO DO SUL emitida DIRETO no portal público da SEFAZ-MS (PNDFIS).
 *
 * Mesma chave vendida (`cnd_estadual`), outro provider — ver
 * [`CndEstadualDiretaPortalFonteBase`](CndEstadualDiretaPortalFonteBase.php) para o desenho, os
 * três desfechos e por que a classe fica fora do `FonteRegistry`.
 *
 * Gate: `cnd_estadual_direta_ms` em `advocacia.fontes_publicas_liberadas` — **nasce fechado**.
 *
 * ⚠️ Única das três primeiras UFs próprias que **custa**: o captcha de imagem é resolvido por OCR
 * comprado (~R$ 0,01–0,02 por tentativa). Ainda assim é ~16× mais barato que os ~R$ 0,24 da revenda,
 * e MS tem volume (5 consultas em 30 dias quando a frente foi aberta).
 * Contrato: `docs/provedores/sefaz-ms/certidao-debitos.md`.
 */
class CndEstadualDiretaMsFonte extends CndEstadualDiretaPortalFonteBase
{
    public const UF = 'MS';

    public const GATE = 'cnd_estadual_direta_ms';

    public function provider(): string
    {
        return 'sefaz_ms_pndfis';
    }

    public function slug(): string
    {
        return 'sefaz-ms/certidao-debitos';
    }

    protected function orgao(): string
    {
        return 'SEFAZ-MS';
    }

    protected function estado(): string
    {
        return 'Mato Grosso do Sul';
    }

    protected function estadoRegido(): string
    {
        return 'do Mato Grosso do Sul';
    }
}

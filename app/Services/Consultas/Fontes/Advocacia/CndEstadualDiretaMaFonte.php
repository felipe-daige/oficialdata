<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * CND estadual do MARANHÃO emitida DIRETO no portal público da SEFAZ-MA (JSF/RichFaces).
 *
 * Mesma chave vendida (`cnd_estadual`), outro provider — ver
 * [`CndEstadualDiretaPortalFonteBase`](CndEstadualDiretaPortalFonteBase.php) para o desenho, os
 * três desfechos e por que a classe fica fora do `FonteRegistry`.
 *
 * Gate: `cnd_estadual_direta_ma` em `advocacia.fontes_publicas_liberadas` — **nasce fechado**.
 *
 * 🔴 **O MA constava como "não medido" por cadeia TLS, e a culpa era da origem, não nossa**: o
 * servidor não serve o emissor da própria folha. O elo vem do AIA do certificado e mora em
 * `App\Support\Egresso\CadeiaIncompleta`, com verificação **estrita**.
 *
 * ⚠️ Custa como o MS: captcha de imagem de 4 caracteres resolvido por OCR comprado (~R$ 0,015 por
 * tentativa), ~16× mais barato que os ~R$ 0,24 da revenda — dentro da regra de 31/10/2026, que
 * autoriza pagar solucionador sempre que o ato sair abaixo da revenda.
 * Contrato: `docs/provedores/sefaz-ma/certidao-debitos.md`.
 */
class CndEstadualDiretaMaFonte extends CndEstadualDiretaPortalFonteBase
{
    public const UF = 'MA';

    public const GATE = 'cnd_estadual_direta_ma';

    public function provider(): string
    {
        return 'sefaz_ma_cnd';
    }

    public function slug(): string
    {
        return 'sefaz-ma/certidao-debitos';
    }

    protected function orgao(): string
    {
        return 'SEFAZ-MA';
    }

    protected function estado(): string
    {
        return 'Maranhão';
    }

    protected function estadoRegido(): string
    {
        return 'do Maranhão';
    }
}

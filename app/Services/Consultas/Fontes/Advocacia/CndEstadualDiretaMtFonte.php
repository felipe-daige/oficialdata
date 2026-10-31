<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * CND estadual de MATO GROSSO emitida DIRETO no portal público da SEFAZ-MT.
 *
 * Mesma chave vendida (`cnd_estadual`), outro provider — ver
 * [`CndEstadualDiretaPortalFonteBase`](CndEstadualDiretaPortalFonteBase.php) para o desenho, os
 * três desfechos e por que a classe fica fora do `FonteRegistry`.
 *
 * Gate: `cnd_estadual_direta_mt` em `advocacia.fontes_publicas_liberadas` — **nasce fechado**.
 *
 * 🟢 **A única UF com captcha que sai de graça.** O portal fica atrás de um gate que, no navegador,
 * roda Cloudflare Turnstile e reCAPTCHA v3; o mesmo serviço aceita **Altcha**, que é prova de
 * trabalho, e aí quem paga é a nossa CPU (~100 ms), não um solver.
 * Contrato: `docs/provedores/sefaz-mt/certidao-debitos.md`.
 */
class CndEstadualDiretaMtFonte extends CndEstadualDiretaPortalFonteBase
{
    public const UF = 'MT';

    public const GATE = 'cnd_estadual_direta_mt';

    public function provider(): string
    {
        return 'sefaz_mt_cnd';
    }

    public function slug(): string
    {
        return 'sefaz-mt/certidao-debitos';
    }

    protected function orgao(): string
    {
        return 'SEFAZ-MT';
    }

    protected function estado(): string
    {
        return 'Mato Grosso';
    }

    protected function estadoRegido(): string
    {
        return 'do Mato Grosso';
    }
}

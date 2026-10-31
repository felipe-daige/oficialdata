<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * CND estadual do PARANÁ emitida DIRETO no portal CDW da SEFA-PR.
 *
 * Mesma chave vendida (`cnd_estadual`), outro provider — ver
 * [`CndEstadualDiretaPortalFonteBase`](CndEstadualDiretaPortalFonteBase.php) para o desenho, os
 * três desfechos e por que a classe fica fora do `FonteRegistry`.
 *
 * Gate: `cnd_estadual_direta_pr` em `advocacia.fontes_publicas_liberadas` — **nasce fechado**.
 *
 * 🔴 **A UF mais CARA das próprias, e a única que depende de infraestrutura de egresso.** O captcha
 * é reCAPTCHA Enterprise v3 por score (~R$ 0,02 o token) e só é aceito pela **saída residencial**:
 * do IP de datacenter a origem reprova a reputação do egresso, lição medida no Projudi do TJPR, o
 * mesmo estado. Ainda assim fica bem abaixo dos ~R$ 0,24 da revenda, o que cabe na decisão de
 * 31/10/2026 — pagar solucionador quando o ato sai mais barato que revender.
 *
 * 🟢 Em troca, a API é a melhor de todas as UFs: JSON com envelope `ack`, dedup por booleano,
 * endpoint próprio para a Positiva e `429` com `x-ratelimit-reset`.
 * Contrato: `docs/provedores/sefaz-pr/certidao-debitos.md`.
 */
class CndEstadualDiretaPrFonte extends CndEstadualDiretaPortalFonteBase
{
    public const UF = 'PR';

    public const GATE = 'cnd_estadual_direta_pr';

    public function provider(): string
    {
        return 'sefaz_pr_cnd';
    }

    public function slug(): string
    {
        return 'sefaz-pr/certidao-debitos';
    }

    protected function orgao(): string
    {
        return 'SEFA-PR';
    }

    protected function estado(): string
    {
        return 'Paraná';
    }

    protected function estadoRegido(): string
    {
        return 'do Paraná';
    }
}

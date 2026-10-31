<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteNaoIdempotente;

/**
 * CND estadual do PARANÁ emitida DIRETO no portal CDW da SEFA-PR.
 *
 * Mesma chave vendida (`cnd_estadual`), outro provider — ver
 * [`CndEstadualDiretaPortalFonteBase`](CndEstadualDiretaPortalFonteBase.php) para o desenho, os
 * três desfechos e por que a classe fica fora do `FonteRegistry`.
 *
 * Gate: `cnd_estadual_direta_pr` em `advocacia.fontes_publicas_liberadas` — **nasce fechado**.
 *
 * reCAPTCHA Enterprise v3 (~R$ 0,02/token). O primeiro ato aceitou token SEM proxy, contrariando
 * a hipótese inicial de saída residencial obrigatória. Após recusa explícita no terceiro ato,
 * a frente foi congelada; repetir é decisão humana, nunca reteste automático de emissão/token.
 *
 * 🟢 Em troca, a API é a melhor de todas as UFs: JSON com envelope `ack`, dedup por booleano,
 * endpoint próprio para a Positiva e `429` com `x-ratelimit-reset`.
 * Contrato: `docs/provedores/sefaz-pr/certidao-debitos.md`.
 */
class CndEstadualDiretaPrFonte extends CndEstadualDiretaPortalFonteBase implements FonteNaoIdempotente
{
    public const UF = 'PR';

    public const GATE = 'cnd_estadual_direta_pr';

    public function motivoSemReteste(): string
    {
        return 'A SEFA-PR não entregou o documento. Não repetimos automaticamente: o pedido pode '
            .'ter sido processado e uma nova tentativa consumiria outro token. Confira o pedido '
            .'na origem antes de autorizar nova emissão. O valor desta consulta será devolvido.';
    }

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

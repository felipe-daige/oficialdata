<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * CND estadual da BAHIA emitida DIRETO no portal público da SEFAZ-BA (DSCRE).
 *
 * Mesma chave vendida (`cnd_estadual`), outro provider — ver
 * [`CndEstadualDiretaPortalFonteBase`](CndEstadualDiretaPortalFonteBase.php) para o desenho, os
 * três desfechos e por que a classe fica fora do `FonteRegistry`.
 *
 * Gate: `cnd_estadual_direta_ba` em `advocacia.fontes_publicas_liberadas` — **nasce fechado**. Sem
 * ele, a BA segue pela InfoSimples (`sefaz/ba/certidao-debitos`), sem deploy.
 *
 * A abrangência é a que o documento real declara (medida num documento público de 27/01/2025):
 * engloba todos os estabelecimentos, inclusive o inscrito em Dívida Ativa da PGE.
 * Contrato: `docs/provedores/sefaz-ba/certidao-debitos.md`.
 */
class CndEstadualDiretaBaFonte extends CndEstadualDiretaPortalFonteBase
{
    public const UF = 'BA';

    public const GATE = 'cnd_estadual_direta_ba';

    public function provider(): string
    {
        return 'sefaz_ba_dscre';
    }

    public function slug(): string
    {
        return 'sefaz-ba/certidao-debitos';
    }

    protected function orgao(): string
    {
        return 'SEFAZ-BA';
    }

    protected function estado(): string
    {
        return 'Bahia';
    }

    protected function estadoRegido(): string
    {
        return 'da Bahia';
    }

    protected function abrangencia(): string
    {
        return 'Engloba todos os estabelecimentos, inclusive os débitos inscritos na Dívida Ativa '
            .'da Procuradoria Geral do Estado.';
    }
}

<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * CND estadual de GOIÁS emitida DIRETO no portal público da SEFAZ-GO.
 *
 * Mesma chave vendida (`cnd_estadual`), outro provider — ver
 * [`CndEstadualDiretaPortalFonteBase`](CndEstadualDiretaPortalFonteBase.php) para o desenho, os
 * três desfechos e por que a classe fica fora do `FonteRegistry`.
 *
 * Gate: `cnd_estadual_direta_go` em `advocacia.fontes_publicas_liberadas` — **nasce fechado**. Sem
 * ele, GO segue pela InfoSimples (`sefaz/go/certidao-debitos`), sem deploy.
 *
 * ⚠️ O portal emite a certidão do **tipo 01, Dívida Ativa** (é a única opção do formulário, e o que
 * a IN GSF 405/1999 chama de Certidão de Débito Inscrito em Dívida Ativa). Conferir contra o que a
 * revenda entrega para GO antes de abrir o gate: se o escopo do documento for menor, o cliente
 * compraria a mesma `cnd_estadual` e receberia menos.
 * Contrato: `docs/provedores/sefaz-go/certidao-debitos.md`.
 */
class CndEstadualDiretaGoFonte extends CndEstadualDiretaPortalFonteBase
{
    public const UF = 'GO';

    public const GATE = 'cnd_estadual_direta_go';

    public function provider(): string
    {
        return 'sefaz_go_certidao';
    }

    public function slug(): string
    {
        return 'sefaz-go/certidao-debitos';
    }

    protected function orgao(): string
    {
        return 'SEFAZ-GO';
    }

    protected function estado(): string
    {
        return 'Goiás';
    }
}

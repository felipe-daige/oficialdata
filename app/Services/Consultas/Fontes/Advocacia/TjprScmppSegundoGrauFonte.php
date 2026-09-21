<?php

namespace App\Services\Consultas\Fontes\Advocacia;

class TjprScmppSegundoGrauFonte extends TjprScmppProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjpr_scmpp_segundo_grau';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}

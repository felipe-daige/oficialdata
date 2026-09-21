<?php

namespace App\Services\Consultas\Fontes\Advocacia;

class TjprScmppPrimeiroGrauFonte extends TjprScmppProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjpr_scmpp_primeiro_grau';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}

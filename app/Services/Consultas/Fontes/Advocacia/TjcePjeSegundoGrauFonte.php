<?php

namespace App\Services\Consultas\Fontes\Advocacia;

class TjcePjeSegundoGrauFonte extends TjcePjeFonteBase
{
    public function chave(): string
    {
        return 'tjce_pje_segundo_grau';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }
}

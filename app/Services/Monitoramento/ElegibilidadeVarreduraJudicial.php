<?php

namespace App\Services\Monitoramento;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteProcessual;

/** Prova histórica do kit; disponibilidade, preço e requisitos continuam no catálogo. */
class ElegibilidadeVarreduraJudicial
{
    public function evidencia(Fonte $fonte, string $tipoPessoa): ?array
    {
        $tipoPessoa = strtoupper($tipoPessoa);
        if (! in_array($tipoPessoa, config('varredura_judicial.pessoas_lancamento', ['PJ']), true)) {
            return null;
        }

        if (! $fonte instanceof FonteProcessual || ! $fonte->aceitaBuscaPorDocumento()) {
            return null;
        }

        $prova = config('varredura_judicial.fontes.'.$fonte->chave());
        if (! is_array($prova)
            || ! in_array($tipoPessoa, $prova['pessoas'] ?? [], true)
            || ! in_array($tipoPessoa, $fonte->aceitaPessoa(), true)
            || empty($prova['evidencia'])
            || empty($prova['limite'])) {
            return null;
        }

        return $prova;
    }
}

<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRF1 com os dois graus numa consulta: a forma anterior à separação por grau (01/12/2026).
 *
 * @deprecated FORA do registro. Fica até o deploy seguinte reiniciar os workers e então é apagada
 *             (rito de remover fonte: tirar do registro antes de apagar a classe).
 */
class Trf1PjeProcessosFonte extends Trf1PjeFonteBase
{
    public function chave(): string
    {
        return 'trf1_pje_processos';
    }

    public function slug(): string
    {
        return 'trf1-pje/processos';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    public function grausAtendidos(): array
    {
        return [1, 2];
    }
}

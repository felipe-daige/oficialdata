<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS, certidão de distribuições CÍVEIS (`modelo[]` 1): caminho de execução da `certidao_tjms`.
 *
 * Até 23/11/2026 saía pelo SAJ (modelo 91), que o tribunal retirou; hoje sai pelo portal eproc
 * ({@see TjmsEprocDistribuicaoFonteBase}). Grafia lida no PDF: "registros de distribuições de AÇÕES
 * CÍVEIS nos sistemas EPROC/SAJ" (13763).
 *
 * A certidão não aponta processos em que a pessoa figura como autora (frase do próprio documento).
 */
class TjmsCivelDiretaFonte extends TjmsEprocDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjms_direta';
    }

    protected function modeloFormulario(): string
    {
        return '1';
    }

    protected function natureza(): ?string
    {
        return '/C[IÍ]VE(?:IS|L)/iu';
    }
}

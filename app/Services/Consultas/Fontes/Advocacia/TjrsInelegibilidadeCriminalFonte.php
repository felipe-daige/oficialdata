<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Certidão Judicial de Distribuição Criminal de 2º Grau para os efeitos de verificação de
 * enquadramento na Lei Complementar 135/2010" (`tipoDocumento` 1).
 *
 * Emitida em 2026-09-21 (código `f42f4ee0c0cf0f653489d783700e2e04`): *"certifico que não foram
 * localizados feitos criminais relativamente à parte"*.
 *
 * ⚠️ Ao contrário da gêmea cível, esta ECOOU o nome que enviamos na medição — o que não garante
 * nada: um alvo só não distingue "o tribunal ecoa" de "o cadastro dele tem este mesmo nome".
 * A conferência por RG protege os dois casos.
 */
class TjrsInelegibilidadeCriminalFonte extends TjrsInelegibilidadeFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_inelegibilidade_criminal';
    }

    protected function tipoDocumento(): string
    {
        return '1';
    }

    protected function natureza(): string
    {
        return '/feitos criminais/iu';
    }

    protected function objeto(): string
    {
        return 'feitos criminais';
    }
}

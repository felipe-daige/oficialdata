<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Certidão Judicial NEGATIVA de Distribuição Cível de 2º Grau para os efeitos de
 * verificação de enquadramento na Lei Complementar nº 135/2010" (`tipoDocumento` 10).
 *
 * Emitida em 2026-09-21 (código `e608535c2980dd340da09a92d1aff1aa`): *"certifico que não foram
 * localizados feitos cíveis relativamente à parte"*.
 *
 * ⚠️ Além das ressalvas da base, esta declara mais uma exclusão: *"A consulta não considerou
 * processos de classes incidentais e as classes processuais das Vice-Presidências."*
 */
class TjrsInelegibilidadeCivelFonte extends TjrsInelegibilidadeFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_inelegibilidade_civel';
    }

    protected function tipoDocumento(): string
    {
        return '10';
    }

    protected function natureza(): string
    {
        return '/feitos c[íi]veis/iu';
    }

    protected function objeto(): string
    {
        return 'feitos cíveis';
    }
}

<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJCE pelo PJe 1.x — só por NÚMERO, 1º e 2º grau (2026-10-23).
 *
 * Divide o tribunal com o e-SAJ ({@see TjceEsajPrimeiroGrauFonte}). Censo no DJEN de 20–21/10/2026:
 * o PJe publica `3…` (1º e 2º grau) e também `0…` migrados do e-SAJ com o mesmo número; o e-SAJ só
 * `0…`. Por isso esta fonte reconhece o `3…` e quem está marcado `pje`: o `0…` segue no e-SAJ, que
 * declara a migração ("Migrado para o PJe", `MigracaoDeSistema`) ou, sem achar o número, devolve a
 * vez ao PJe (`TribunalRouter::outrosSistemas`).
 *
 * Os dois graus são irmãs do mesmo provider: a varredura lê o outro grau toda vez (sem custo) e
 * acompanha o recurso, que mantém o número. Contrato: docs/provedores/tjce/pje.md.
 */
abstract class TjcePjeFonteBase extends PjeLegadoNumeroFonteBase
{
    public function provider(): string
    {
        return 'tjce_pje';
    }

    public function slug(): string
    {
        return 'tjce-pje/'.$this->caderno();
    }

    protected function tribunal(): string
    {
        return 'tjce';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Ceará';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.06'];
    }

    public function grausAtendidos(): array
    {
        return [$this->caderno() === 'primeiro-grau' ? 1 : 2];
    }

    protected function prefixosDoSequencial(): array
    {
        return ['3'];
    }

    protected function chaveConfig(): string
    {
        return 'tjce_pje';
    }
}

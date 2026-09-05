<?php

namespace App\Support\Consultas;

use App\Services\Consultas\Contracts\FonteAutoDescrita;
use App\Services\Consultas\FonteRegistry;

/**
 * Grupo, sigla e nome de origem de uma fonte — perguntando à PRÓPRIA fonte quando ela sabe
 * responder, em vez de procurar a chave em listas paralelas.
 *
 * ## O defeito que isto fecha
 *
 * As listas por chave (`consultas.fonte_etapa`, os arrays do `ResultadoDetalhePresenter`) precisam
 * ser editadas a cada fonte nova, e quem esquece não recebe erro nenhum: a fonte simplesmente cai
 * no default. Foi o que aconteceu com as três fontes e-SAJ, ausentes de `consultas.fonte_etapa`
 * desde que nasceram — classificadas como `cadastrais` sendo processuais, o que lhes tirava o chip
 * "Não é certidão" na vitrine, no Clearance e no progresso do job.
 *
 * ## A ordem de precedência, e por que ela é esta
 *
 * 1. **Config** (`consultas.fonte_etapa`) — vence sempre. É editável sem deploy, e é por onde se
 *    corrige um grupo errado às pressas. Tirar isso transformaria um ajuste de minutos em release.
 * 2. **A fonte** (`FonteAutoDescrita`) — a resposta quando ninguém sobrescreveu.
 * 3. **O default** — `cadastrais`, o mesmo de antes, para as fontes que não implementam o contrato.
 *
 * ⚠️ **Não cacheia.** A resolução é um `match` sobre um objeto já instanciado no registry; memoizar
 * traria o risco clássico de responder com o grupo velho depois de um `config:cache` — e o custo
 * que se pouparia é uma chamada de método.
 */
final class MetadadosFonte
{
    /** Grupo da vitrine/etapa. Mesmo default de antes: fonte desconhecida é `cadastrais`. */
    public static function grupo(string $chave, string $default = 'cadastrais'): string
    {
        $doConfig = config("consultas.fonte_etapa.{$chave}");

        if (is_string($doConfig) && $doConfig !== '') {
            return $doConfig;
        }

        $fonte = self::fonte($chave);

        return $fonte instanceof FonteAutoDescrita ? $fonte->grupoDaVitrine() : $default;
    }

    /** Sigla curta do chip, ou null quando ninguém sabe responder. */
    public static function sigla(string $chave): ?string
    {
        $fonte = self::fonte($chave);

        return $fonte instanceof FonteAutoDescrita ? $fonte->siglaCurta() : null;
    }

    /** Origem por extenso, como frase, ou null quando ninguém sabe responder. */
    public static function origem(string $chave): ?string
    {
        $fonte = self::fonte($chave);

        return $fonte instanceof FonteAutoDescrita ? $fonte->origemPorExtenso() : null;
    }

    /** A fonte pertence a este grupo? Atalho de leitura para os allowlists por grupo. */
    public static function ehDoGrupo(string $chave, string $grupo): bool
    {
        return self::grupo($chave) === $grupo;
    }

    /**
     * Registry pode não estar disponível (config carregada fora do container, teste que não
     * registrou nada). Nesse caso a resposta é "não sei" — nunca uma exceção que derrube a tela.
     */
    private static function fonte(string $chave): ?object
    {
        try {
            return app(FonteRegistry::class)->get($chave);
        } catch (\Throwable) {
            return null;
        }
    }
}

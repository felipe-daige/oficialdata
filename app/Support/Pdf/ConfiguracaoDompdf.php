<?php

namespace App\Support\Pdf;

/**
 * Devolve a configuração do PHP que o Dompdf muda enquanto renderiza.
 *
 * O `Dompdf::render()` desliga o `pcre.jit` no começo e só o religa no fim, sem `finally`: quando a
 * renderização lança exceção (tabela malformada da guia da PBH, "Parent table not found for table
 * cell"), o JIT fica desligado no PROCESSO. Num worker da fila isso dura até o restart, e as
 * expressões já compiladas com JIT passam a falhar com "JIT stack limit exhausted": a leitura do PDF
 * da CND estadual (`TextoPdf::identityH`) volta vazia e a emissão cai em `retry`, devolvendo o valor.
 * Medido em 30/11/2026 na suíte (guia da PBH seguida da CND estadual de GO, BA, MS e MT).
 *
 * `ini_restore` volta ao valor do php.ini; no FPM o PHP já faz isso ao fim de cada requisição.
 */
final class ConfiguracaoDompdf
{
    public static function restaurar(): void
    {
        if (function_exists('ini_restore')) {
            @ini_restore('pcre.jit');
        }
    }
}

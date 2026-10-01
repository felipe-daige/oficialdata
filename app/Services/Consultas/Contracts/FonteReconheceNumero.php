<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte processual que divide o tribunal+grau com OUTRO sistema e reconhece, pelo número, o que é dela.
 *
 * TJAC e TJMS rodam e-SAJ e eproc ao mesmo tempo, com acervos diferentes. O `TribunalRouter`
 * devolve UMA fonte por tribunal+grau, e sem este contrato quem decidia era a ordem de registro:
 * metade dos processos ia ao sistema errado e voltava "não localizado", sem erro nenhum.
 *
 * Quem declara o contrato vai à frente para os números que reconhece e SAI da disputa pelos que não
 * reconhece. Quem não declara (e-SAJ) fica com o resto — inclusive quando a fonte que reconheceria
 * estiver desligada, que é o comportamento de antes da expansão.
 *
 * `$sistema` é o destino de migração já detectado no processo (`extras.migrado_para`): o processo
 * migrado do e-SAJ conserva o número (`0…`) e passa a ser lido no eproc. Ver `MigracaoDeSistema`.
 *
 * Spec: docs/produtos/monitoramento-processos/eproc-expansao-2026-10.md §decisão central.
 */
interface FonteReconheceNumero
{
    /** O sistema desta fonte, na grafia de `MigracaoDeSistema` (`eproc`). */
    public function sistema(): string;

    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool;
}

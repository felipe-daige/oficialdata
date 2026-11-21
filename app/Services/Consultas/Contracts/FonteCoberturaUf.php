<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que sabe declarar, estado por estado, se atende — sem sair da máquina e sem gastar nada.
 *
 * Existe porque "disponível" é uma palavra só para um mapa de 27 respostas diferentes. A `cnd
 * estadual própria` emite hoje em 12 UFs, tem documento obtido e emissão ainda não autônoma em 4,
 * e nem começou em 11; o card dizia só "Disponível", e o usuário descobria o resto no resultado.
 *
 * 🔴 **É a MESMA tabela que o gate de execução consulta.** Quem implementa deriva daqui o seu
 * `aplicavelPara()`/`pronta()` por UF, nunca mantém duas listas: um mapa que promete um estado que
 * o gate recusa é pior que mapa nenhum — vende o que não entrega.
 *
 * ⚠️ UF ausente do array é UF NÃO COBERTA. O contrato não exige as 27 linhas; exige que o que
 * estiver lá seja verdade.
 */
interface FonteCoberturaUf
{
    /** A fonte atende e emite hoje. */
    public const DISPONIVEL = 'disponivel';

    /**
     * O caminho existe e já devolveu documento, mas a emissão autônoma ainda não fecha — depende
     * de passo manual, de equivalência parcial ou de sessão que não se sustenta sozinha. Não se
     * vende como disponível, e também não é "não existe".
     */
    public const HOMOLOGACAO = 'homologacao';

    /** Sem caminho concluído. */
    public const INDISPONIVEL = 'indisponivel';

    /**
     * UF => estado, opcionalmente com o motivo.
     *
     * A nota é o que o usuário lê ao tocar no estado no mapa, então ela diz o que FALTA ("emissão
     * autônoma pendente"), não um código interno.
     *
     * @return array<string, array{estado: string, nota?: ?string}>
     */
    public function coberturaPorUf(): array;
}

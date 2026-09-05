<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * CGU — Certidão Negativa Correcional de ENTES PRIVADOS (`cgu/cnc-tipo1`).
 *
 * Consolida numa ÚNICA chamada as cinco bases correcionais que o produto vende separadas:
 * CEIS, CEPIM, CNEP, CGU-PJ e ePAD (nomes confirmados no smoke pago de 2026-07-29, R$ 0,24).
 *
 * A origem aceita CPF além de CNPJ (`cnpj`/`cpf` são um-de), mas a execução nasce PJ-only:
 * PF só depois de smoke próprio (`tiposPessoaComPfValidado`). Para agentes públicos existe a
 * fonte irmã `cgu_cnc_agente_publico` (`cgu/cnc-tipo2`), essa sim PF por contrato.
 */
class CguCncFonte extends CguCncFonteBase
{
    public function chave(): string
    {
        return 'cgu_cnc';
    }

    public function slug(): string
    {
        // Grafia da URL do POST. O exemplo de 2022 ecoava `cgu/cnc-tipo-1` em `header.service`,
        // mas o smoke real (2026, api 2.2.38) ecoa `cgu/cnc-tipo1` — não "corrigir" pelo eco.
        return 'cgu/cnc-tipo1';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cgu_cnc', 1.00);
    }

    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }
}

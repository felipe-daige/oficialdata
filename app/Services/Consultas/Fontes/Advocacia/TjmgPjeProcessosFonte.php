<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMG pelo PJe 1.x — só por NÚMERO, só 1º grau: o acervo `5…` que ainda não migrou para o eproc.
 *
 * Volta em 2026-10-23 por outro caminho e com outro escopo. A leitura antiga (`tjmg_pje_processos`
 * pelo robô) saiu do projeto em 2026-09-14 porque a relação por CPF/CNPJ para em 30 processos; isso
 * não atinge a busca por número, que é a do monitoramento.
 *
 * Divide o tribunal com o eproc ({@see TjmgEprocPrimeiroGrauFonte}): o PJe numera `5…`, o eproc `1…`,
 * e o TJMG migra o `5…` para o eproc com o MESMO número. Esta fonte reconhece o `5…` e quem já está
 * marcado como `pje`; o migrado (`extras.migrado_para = eproc`) e o resto ficam com o eproc.
 *
 * Regras comuns: {@see PjeLegadoNumeroFonteBase}. Contrato: docs/provedores/tjmg/pje.md.
 */
class TjmgPjeProcessosFonte extends PjeLegadoNumeroFonteBase
{
    public function chave(): string
    {
        return 'tjmg_pje_processos';
    }

    public function provider(): string
    {
        return 'tjmg_pje';
    }

    public function slug(): string
    {
        return 'tjmg-pje/primeiro-grau';
    }

    protected function tribunal(): string
    {
        return 'tjmg';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Minas Gerais';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.13'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    protected function prefixosDoSequencial(): array
    {
        return ['5'];
    }

    protected function chaveConfig(): string
    {
        return 'tjmg_pje';
    }
}

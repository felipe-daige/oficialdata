<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Certidão Judicial Cível Negativa de 1º Grau - Família e Sucessões" (`tipoDocumento` 4,
 * classe `cciv1fs`).
 *
 * A natureza sai do PDF real emitido em 2026-09-21 (código `7b5e137b1b5c00251ba085d1d2e897a1`):
 * *"por não constar distribuição de ação de família e sucessão em tramitação"*. O gerador cola a
 * palavra na quebra de linha ("ação defamília"), e por isso o padrão não ancora na frase inteira.
 *
 * ⚠️ O documento é de natureza PF, mas o formulário do tribunal o oferece para PJ e o emitiu para
 * um CNPJ na medição — inventário e arrolamento alcançam a empresa quando ela é parte. O card diz
 * o que a certidão diz; quem decide se vale a pena é quem compra.
 */
class TjrsFamiliaFonte extends TjrsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_familia';
    }

    protected function tipoDocumento(): string
    {
        return '4';
    }

    protected function natureza(): string
    {
        return '/fam[íi]lia e sucess/iu';
    }

    protected function objeto(): string
    {
        return 'ação de família e sucessão';
    }
}

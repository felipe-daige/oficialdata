<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Certidão Judicial Cível Negativa de 1º Grau - Insolvência civil" (`tipoDocumento` 6,
 * classe `cciv1ic`).
 *
 * A natureza sai do PDF real emitido em 2026-09-21 (código `88a722502abad24c2b5b6f7155b2be05`):
 * *"por não constar distribuição de ação de insolvência civil em tramitação"*.
 *
 * ⚠️ **Não é a falência, e não substitui a `certidao_tjrs_falencia`.** Insolvência civil é o
 * regime do devedor NÃO empresário; falência, concordata e recuperação são do empresário, e no
 * TJRS saem em documento separado (tipo 7). 🔴 No TJBA as duas consultas devolveram a MESMA
 * ocorrência e a insolvência ficou de fora por isso — aqui são documentos distintos, com frases
 * distintas no corpo, e a conferência de natureza é o que garante que continuem sendo.
 */
class TjrsInsolvenciaFonte extends TjrsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_insolvencia';
    }

    protected function tipoDocumento(): string
    {
        return '6';
    }

    protected function natureza(): string
    {
        return '/insolv[êe]ncia/iu';
    }

    protected function objeto(): string
    {
        return 'ação de insolvência civil';
    }
}

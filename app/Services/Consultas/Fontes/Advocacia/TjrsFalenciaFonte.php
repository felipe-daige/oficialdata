<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Certidão Judicial Cível Negativa de 1º Grau - Falência" (`tipoDocumento` 7, classe `cciv1f`).
 *
 * A natureza sai do PDF real emitido em 2026-09-14 (código `41c1585f5193a7521dc14d9074b19a1c`):
 * *"por não constar distribuição de ação falimentar, concordatária, recuperação judicial e
 * extrajudicial em tramitação"*. O gerador cola a palavra na quebra de linha ("açãofalimentar"),
 * e é por isso que o padrão ancora em `falimentar` e não na frase inteira.
 *
 * ⚠️ O nome do item no menu diz só "Falência", mas o documento cobre também concordata e
 * recuperação judicial e extrajudicial — o card fala pelo DOCUMENTO.
 */
class TjrsFalenciaFonte extends TjrsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_falencia';
    }

    protected function tipoDocumento(): string
    {
        return '7';
    }

    protected function natureza(): string
    {
        return '/falimentar/iu';
    }

    protected function objeto(): string
    {
        return 'ação falimentar, concordatária, de recuperação judicial ou extrajudicial';
    }
}

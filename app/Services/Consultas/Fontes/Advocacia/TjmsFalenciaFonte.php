<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS · WEB - Falência, Concordata, Recuperação Judicial e Extrajudicial (modelo 93), pelo SAJ
 * lido por nós.
 *
 * Produto NOVO — sem slug `tribunal/tjms/*` de falência no catálogo da InfoSimples, então esta
 * chave não entra em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`.
 *
 * `natureza()` continua `null`: nenhum PDF desta certidão foi aberto ainda. Entra com a primeira
 * certidão real na mão.
 */
class TjmsFalenciaFonte extends TjmsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjms_falencia';
    }

    protected function modelo(): string
    {
        return '93';
    }
}

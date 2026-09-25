<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS · WEB - Inventários e Arrolamento (modelo 95), pelo SAJ lido por nós.
 *
 * Produto NOVO — sem slug `tribunal/tjms/*` de inventário no catálogo da InfoSimples, então esta
 * chave não entra em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`.
 *
 * 🔴 **Diferente do gêmeo `54` do TJSP (PF-only): o modelo 95 do TJMS DECLARA `nuCNPJ`**
 * (`consultarCamposPorModeloSelecionado.do?cdModelo=95`, medido em 2026-09-22) — `modeloAceitaPj()`
 * fica no default (`true`) de propósito. Não presumir simetria entre tribunais na taxonomia de
 * "inventário é PF-only": aceitação real de PJ só se confirma com um envio, que ainda não houve.
 *
 * `natureza()` continua `null`: nenhum PDF desta certidão foi aberto ainda. Entra com a primeira
 * certidão real na mão.
 */
class TjmsInventariosFonte extends TjmsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjms_inventarios';
    }

    protected function modelo(): string
    {
        return '95';
    }
}

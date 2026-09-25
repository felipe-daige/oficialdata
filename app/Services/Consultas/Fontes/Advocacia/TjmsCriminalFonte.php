<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS · WEB - Ação Criminal (modelo 92), pelo SAJ lido por nós.
 *
 * Produto NOVO — não há slug `tribunal/tjms/*` para criminal no catálogo da InfoSimples (só o
 * cível é revendido), então esta chave não entra em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`.
 *
 * `natureza()` continua `null`: nenhum PDF desta certidão foi aberto ainda, e inventar a frase
 * faria TODA certidão do modelo voltar INDETERMINADO. Entra com a primeira certidão real na mão.
 */
class TjmsCriminalFonte extends TjmsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjms_criminal';
    }

    protected function modelo(): string
    {
        return '92';
    }

    /**
     * Medido em `consultarCamposPorModeloSelecionado.do?cdModelo=92` (2026-09-22): mãe, pai e
     * nascimento são obrigatórios — mesma separação que o TJSP faz entre os modelos criminais
     * (`6`/`94`) e os cíveis (`58`/`54`/`52`).
     *
     * @return array<string, bool>
     */
    protected function camposPfDoModelo(): array
    {
        return parent::camposPfDoModelo() + ['nome_mae' => true, 'nome_pai' => true, 'birthdate' => true];
    }
}

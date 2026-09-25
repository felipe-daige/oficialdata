<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMS · WEB - Ação de Crime Militar (modelo 94), pelo SAJ lido por nós.
 *
 * Produto NOVO — sem slug `tribunal/tjms/*` de crime militar no catálogo da InfoSimples, então
 * esta chave não entra em `CaminhoDiretoResolver::CAMINHOS_DIRETOS`.
 *
 * `natureza()` continua `null`: nenhum PDF desta certidão foi aberto ainda. Entra com a primeira
 * certidão real na mão.
 */
class TjmsCrimeMilitarFonte extends TjmsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjms_crime_militar';
    }

    protected function modelo(): string
    {
        return '94';
    }

    /**
     * Medido em `consultarCamposPorModeloSelecionado.do?cdModelo=94` (2026-09-22): mãe, pai e
     * nascimento são obrigatórios — mesmo padrão do modelo criminal (92).
     *
     * @return array<string, bool>
     */
    protected function camposPfDoModelo(): array
    {
        return parent::camposPfDoModelo() + ['nome_mae' => true, 'nome_pai' => true, 'birthdate' => true];
    }
}

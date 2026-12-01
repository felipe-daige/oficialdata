<?php

namespace App\Services\Api;

/**
 * Certidão de documento arquivado no registro de imóveis, pelo RI Digital (em breve): cópia do
 * título que deu origem a um ato (escritura, contrato, formal de partilha, planta, memorial).
 */
class EspecificacaoCertidaoDocumentoArquivado extends EspecificacaoOnrEmBreve
{
    public function slug(): string
    {
        return 'certidao-documento-arquivado';
    }

    public function chaveFonte(): ?string
    {
        return 'registradores_documento_arquivado';
    }

    public function nome(): string
    {
        return 'Certidão de Documento Arquivado';
    }

    public function resumo(): string
    {
        return 'Cópia certificada de um documento guardado no cartório, como a escritura, o contrato ou a planta do imóvel.';
    }

    protected function artigoNome(): string
    {
        return 'a certidão';
    }

    protected function servicoTabela(): string
    {
        return 'certidao_documento_arquivado';
    }

    public function descricao(): array
    {
        return [
            'Todo registro na matrícula nasce de um documento que fica arquivado no cartório: escritura, contrato de '
                .'financiamento, formal de partilha, planta, memorial de incorporação. Esta certidão devolve a cópia certificada dele.',
            'Pode ser pedida pela matrícula, pelo número do protocolo ou pelo registro no Livro 3.',
        ];
    }

    public function parametros(): array
    {
        return array_merge($this->parametrosDoImovel(), [[
            'nome' => 'documento_ato', 'tipo' => 'string', 'obrigatorio' => false,
            'descricao' => 'O ato da matrícula cujo título você quer (ex.: `R.5`, `AV.3`).',
            'exemplo' => 'R.5',
        ]]);
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197', 'imovel_matricula' => '21916', 'imovel_cartorio' => 1, 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP', 'documento_ato' => 'R.5'];
    }
}

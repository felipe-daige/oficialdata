<?php

namespace App\Services\Api;

/**
 * Certidão de transcrição, pelo RI Digital (em breve): o registro de imóvel anterior à matrícula.
 *
 * Imóvel que não mudou de dono desde antes de 1976 (Lei 6.015/1973) ainda está numa transcrição do
 * livro antigo, sem matrícula. A Pesquisa Prévia não alcança esse acervo.
 */
class EspecificacaoCertidaoTranscricao extends EspecificacaoOnrEmBreve
{
    public function slug(): string
    {
        return 'certidao-transcricao';
    }

    public function chaveFonte(): ?string
    {
        return 'registradores_certidao_transcricao';
    }

    public function nome(): string
    {
        return 'Certidão de Transcrição';
    }

    public function resumo(): string
    {
        return 'A certidão de imóvel registrado no sistema antigo, antes de 1976, que ainda não tem matrícula.';
    }

    protected function artigoNome(): string
    {
        return 'a certidão';
    }

    protected function servicoTabela(): string
    {
        return 'certidao_transcricao';
    }

    public function descricao(): array
    {
        return [
            'Até 1976 os imóveis eram registrados em livros de transcrição, e não em matrícula. Imóvel que não mudou '
                .'de dono desde então continua nesse livro, e a certidão sai pelo número da transcrição.',
            'Documento com fé pública e assinatura digital do cartório. A Pesquisa Prévia não alcança este acervo.',
        ];
    }

    public function parametros(): array
    {
        $parametros = array_values(array_filter(
            $this->parametrosDoImovel(),
            fn (array $p) => $p['nome'] !== 'imovel_matricula',
        ));
        array_splice($parametros, 1, 0, [[
            'nome' => 'imovel_transcricao', 'tipo' => 'string', 'obrigatorio' => true,
            'descricao' => 'Número da transcrição, como consta no título ou na certidão antiga.',
            'exemplo' => '12345',
        ]]);

        return $parametros;
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197', 'imovel_transcricao' => '12345', 'imovel_cartorio' => 1, 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP'];
    }
}

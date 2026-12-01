<?php

namespace App\Services\Api;

/**
 * Certidão vintenária do imóvel, pelo RI Digital (em breve): os atos dos últimos 20 anos.
 *
 * Em parte dos cartórios o valor não é tabelado ("cálculo do cartório" na tabela pública), e o
 * fluxo será o de orçamento e aprovação da {@see EspecificacaoRegistradoresCadeiaDominial}.
 */
class EspecificacaoCertidaoVintenaria extends EspecificacaoOnrEmBreve
{
    public function slug(): string
    {
        return 'certidao-vintenaria';
    }

    public function chaveFonte(): ?string
    {
        return 'registradores_certidao_vintenaria';
    }

    public function nome(): string
    {
        return 'Certidão Vintenária';
    }

    public function resumo(): string
    {
        return 'O histórico de 20 anos do imóvel: titulares, transmissões e ônus, com fé pública.';
    }

    protected function artigoNome(): string
    {
        return 'a certidão';
    }

    protected function servicoTabela(): string
    {
        return 'certidao_vintenaria';
    }

    public function descricao(): array
    {
        return [
            'Certidão que reúne os atos praticados sobre o imóvel nos últimos 20 anos: quem foi dono, como o imóvel '
                .'passou de um para outro e os ônus do período. Pode ser pedida pela matrícula, pela transcrição ou pelo endereço.',
            'Usada em compra e venda para afastar risco de quem foi dono antes do vendedor, e em usucapião e inventário.',
            'Na maioria dos cartórios consultados o valor não é tabelado: o cartório informa depois do pedido, e nada é cobrado antes da sua aprovação.',
        ];
    }

    public function parametros(): array
    {
        return $this->parametrosDoImovel();
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197', 'imovel_matricula' => '21916', 'imovel_cartorio' => 1, 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP'];
    }
}

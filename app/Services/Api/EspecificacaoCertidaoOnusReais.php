<?php

namespace App\Services\Api;

/**
 * Certidão de ônus da matrícula, pelo RI Digital (em breve).
 *
 * É a certidão que o tabelião exige para lavrar a escritura (Decreto 93.240/1986, art. 1º, IV, com
 * validade de 30 dias). O portal tem quatro tipos parecidos ("Ônus e Alienações", "Ônus Reais e Ações
 * Reipersecutórias", "Inteiro Teor, Ônus e Ações" e "Propriedade, Ônus e Alienações") e cada cartório
 * ativa só parte deles. A escolha do tipo fica para a abertura, depois de medido o documento.
 */
class EspecificacaoCertidaoOnusReais extends EspecificacaoOnrEmBreve
{
    public function slug(): string
    {
        return 'certidao-onus-reais';
    }

    public function chaveFonte(): ?string
    {
        return 'registradores_certidao_onus';
    }

    public function nome(): string
    {
        return 'Certidão de Ônus Reais';
    }

    public function resumo(): string
    {
        return 'Diz, com fé pública, se a matrícula tem hipoteca, alienação fiduciária, penhora, usufruto ou ação sobre o imóvel.';
    }

    protected function artigoNome(): string
    {
        return 'a certidão';
    }

    protected function servicoTabela(): string
    {
        return 'certidao_onus';
    }

    public function descricao(): array
    {
        return [
            'Certidão do registro de imóveis que informa os ônus em vigor sobre o imóvel (hipoteca, alienação '
                .'fiduciária, penhora, usufruto, indisponibilidade) e as ações reais ou reipersecutórias registradas.',
            'É a certidão que o tabelião pede para lavrar a escritura de compra e venda, com validade de 30 dias '
                .'(Decreto 93.240/1986). Sai com fé pública e assinatura digital do cartório.',
            'Os cartórios oferecem tipos diferentes desta certidão (com ou sem as ações, com ou sem o inteiro teor), e '
                .'nem todos oferecem os quatro. O tipo disponível aparece antes da confirmação.',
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

<?php

namespace App\Services\Api;

/**
 * Pesquisa Qualificada do RI Digital do ONR (em breve): CONFIRMA, nos cartórios escolhidos, se o
 * CPF/CNPJ tem direito ativo sobre imóvel e quais ônus pesam sobre ele.
 *
 * É o passo seguinte da Pesquisa Prévia, que só DESCOBRE (indício). Hoje quem confirma é a
 * matrícula, a ~R$ 60 por imóvel; a qualificada faz isso por cartório, sem pagar cada matrícula.
 * Assíncrona de dias quando há ocorrência: `docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md` §4.
 */
class EspecificacaoPesquisaQualificada extends EspecificacaoOnrEmBreve
{
    public function slug(): string
    {
        return 'pesquisa-qualificada';
    }

    public function chaveFonte(): ?string
    {
        return 'registradores_pesquisa_qualificada';
    }

    public function nome(): string
    {
        return 'Pesquisa Qualificada';
    }

    public function resumo(): string
    {
        return 'Confirma, nos cartórios escolhidos, os imóveis em que o CPF/CNPJ tem direito ativo e os ônus de cada um.';
    }

    protected function artigoNome(): string
    {
        return 'a pesquisa';
    }

    protected function servicoTabela(): string
    {
        return 'pesquisa_qualificada';
    }

    public function descricao(): array
    {
        return [
            'Pergunta aos cartórios de registro de imóveis escolhidos se a pessoa tem direito ativo sobre algum '
                .'imóvel (propriedade, usufruto, garantia) e quais ônus existem sobre ele.',
            'Complementa a Pesquisa Prévia de Bens: a prévia diz em que matrículas o documento aparece, sem dizer a '
                .'que título; a qualificada confirma. É serviço de conferência, não certidão.',
            'Quando nada consta, a resposta é imediata. Com ocorrência, o cartório responde em até 5 dias úteis.',
        ];
    }

    public function parametros(): array
    {
        return [
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'CPF ou CNPJ da pessoa pesquisada. Aceita com ou sem máscara.', 'exemplo' => '19131243000197'],
            ['nome' => 'uf', 'tipo' => 'string(2)', 'obrigatorio' => true, 'descricao' => 'Estado dos cartórios.', 'exemplo' => 'SP'],
            ['nome' => 'municipio', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'Município dos cartórios, na grafia de `GET /v1/cartorios`.', 'exemplo' => 'Taquaritinga'],
            ['nome' => 'cartorios_cns', 'tipo' => 'array<string>', 'obrigatorio' => false, 'descricao' => 'CNS das serventias a consultar. Sem a lista, todas as serventias do município. Cada serventia é um emolumento.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197', 'uf' => 'SP', 'municipio' => 'Taquaritinga'];
    }
}

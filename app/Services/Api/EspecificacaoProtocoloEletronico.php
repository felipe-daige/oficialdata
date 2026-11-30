<?php

namespace App\Services\Api;

/**
 * e-Protocolo do RI Digital (em breve): envia o título (escritura, contrato) para registro no
 * cartório e acompanha até o registro ou a exigência.
 *
 * O emolumento do REGISTRO é calculado pelo cartório sobre o valor do negócio, então não há preço
 * de tabela: o fluxo será de orçamento e depósito prévio, como a cadeia dominial.
 */
class EspecificacaoProtocoloEletronico extends EspecificacaoOnrEmBreve
{
    public function slug(): string
    {
        return 'protocolo-eletronico';
    }

    public function chaveFonte(): ?string
    {
        return 'registradores_eprotocolo';
    }

    public function nome(): string
    {
        return 'Protocolo Eletrônico de Títulos';
    }

    public function resumo(): string
    {
        return 'Envia a escritura ou o contrato para registro no cartório de imóveis e acompanha até o registro.';
    }

    protected function artigoNome(): string
    {
        return 'o protocolo';
    }

    protected function servicoTabela(): string
    {
        return 'eprotocolo';
    }

    public function descricao(): array
    {
        return [
            'Protocola no registro de imóveis um título assinado digitalmente (escritura, contrato de financiamento, '
                .'formal de partilha) sem ir ao balcão, e acompanha o andamento: prenotação, exigências e registro.',
            'O emolumento do registro é calculado pelo cartório sobre o valor do negócio. Você vê o valor e aprova o '
                .'depósito antes de qualquer cobrança.',
        ];
    }

    public function parametros(): array
    {
        return [
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'CPF ou CNPJ do apresentante do título.', 'exemplo' => '19131243000197'],
            ['nome' => 'imovel_cns', 'tipo' => 'string(6)', 'obrigatorio' => true, 'descricao' => 'CNS do cartório de destino, de `GET /v1/cartorios`.'],
            ['nome' => 'titulo_pdf', 'tipo' => 'string (base64)', 'obrigatorio' => true, 'descricao' => 'O título em PDF assinado digitalmente (ICP-Brasil).'],
            ['nome' => 'tipo_titulo', 'tipo' => 'string', 'obrigatorio' => true, 'descricao' => 'Natureza do título: `escritura`, `contrato`, `formal_partilha`, `mandado`.', 'exemplo' => 'escritura'],
            ['nome' => 'imovel_matricula', 'tipo' => 'string', 'obrigatorio' => false, 'descricao' => 'Matrícula atingida pelo título, quando houver.', 'exemplo' => '21916'],
        ];
    }

    public function camposResposta(): array
    {
        return array_merge(parent::camposResposta(), [
            ['caminho' => 'registro.prenotacao', 'tipo' => 'string', 'descricao' => 'Número da prenotação no cartório.', 'nulo' => true],
            ['caminho' => 'registro.exigencias', 'tipo' => 'array<string>', 'descricao' => 'Exigências do cartório, quando houver.', 'nulo' => true],
            ['caminho' => 'orcamento', 'tipo' => 'object', 'descricao' => 'Emolumento do registro, taxa e total, para aprovação.', 'nulo' => true],
        ]);
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '19131243000197', 'imovel_cns' => '062661', 'tipo_titulo' => 'escritura', 'titulo_pdf' => 'JVBERi0xLjcK...'];
    }
}

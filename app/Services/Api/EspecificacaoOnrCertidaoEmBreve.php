<?php

namespace App\Services\Api;

/**
 * Certidões do RI Digital do ONR ainda sem integração (em breve), uma linha por tipo.
 *
 * Uma classe por certidão seria dez vezes o mesmo código: só mudam o texto e os campos, e os campos
 * vêm do contrato público do serviço (`certidoes.asmx`, lido sem chamar método). Quem abrir um tipo
 * tira a linha daqui e ganha a própria spec com contrato medido, como a cadeia dominial.
 *
 * As instâncias saem de {@see CatalogoApisProprias::todas()} por {@see comTipo()}.
 */
class EspecificacaoOnrCertidaoEmBreve extends EspecificacaoOnrEmBreve
{
    /**
     * slug => linha. `parametros`: nome, tipo, obrigatório, descrição, exemplo.
     *
     * @var array<string, array{chave: string, servico: string, pedido_por: string, nome: string, resumo: string, descricao: list<string>, parametros: list<array{0: string, 1: string, 2: bool, 3: string, 4: string|null}>}>
     */
    public const TIPOS = [
        'certidao-propriedade' => [
            'chave' => 'registradores_certidao_propriedade',
            'servico' => 'certidao_propriedade',
            'pedido_por' => 'nome e CPF/CNPJ',
            'nome' => 'Certidão de Propriedade',
            'resumo' => 'Certifica se a pessoa tem ou não imóvel registrado em seu nome no cartório.',
            'descricao' => [
                'Certidão do registro de imóveis que diz se a pessoa é proprietária de algum imóvel na área daquele cartório. Positiva quando há imóvel, negativa quando não há.',
                'A resposta vale só para o cartório consultado: para uma cidade com vários, é um pedido por cartório.',
            ],
            'parametros' => [
                ['pessoa_nome', 'string', true, 'Nome completo ou razão social da pessoa pesquisada.', 'Empresa Exemplo Ltda'],
                ['pessoa_documento', 'string', true, 'CPF ou CNPJ da pessoa pesquisada.', '19131243000197'],
            ],
        ],
        'certidao-pacto-antenupcial' => [
            'chave' => 'registradores_certidao_pacto',
            'servico' => 'certidao_pacto',
            'pedido_por' => 'nome dos cônjuges',
            'nome' => 'Certidão de Pacto Antenupcial',
            'resumo' => 'O pacto que define o regime de bens do casal, registrado no cartório de imóveis.',
            'descricao' => [
                'Certidão do pacto antenupcial registrado no Livro 3. Mostra o regime de bens combinado pelo casal, que define quem precisa assinar a venda do imóvel.',
                'Pode ser pedida pelos nomes dos cônjuges ou pelo número do registro.',
            ],
            'parametros' => [
                ['conjuge1_nome', 'string', true, 'Nome de um dos cônjuges.', 'Maria Exemplo'],
                ['conjuge1_cpf', 'string', false, 'CPF desse cônjuge.', null],
                ['conjuge2_nome', 'string', true, 'Nome do outro cônjuge.', 'João Exemplo'],
                ['conjuge2_cpf', 'string', false, 'CPF do outro cônjuge.', null],
                ['data_casamento', 'string (data)', false, 'Data do casamento, `AAAA-MM-DD`.', '2015-05-20'],
                ['registro_livro3', 'string', false, 'Número do registro no Livro 3, quando você já o tem.', '1234'],
            ],
        ],
        'certidao-convencao-condominio' => [
            'chave' => 'registradores_certidao_condominio',
            'servico' => 'certidao_condominio',
            'pedido_por' => 'nome do condomínio',
            'nome' => 'Certidão de Convenção de Condomínio',
            'resumo' => 'A convenção registrada do condomínio, com as regras do prédio ou do loteamento.',
            'descricao' => [
                'Certidão da convenção de condomínio registrada no Livro 3: frações ideais, uso das áreas e regras que o comprador passa a seguir.',
                'Pode ser pedida pelo nome do condomínio, pelo endereço ou pelo número do registro.',
            ],
            'parametros' => [
                ['condominio_nome', 'string', true, 'Nome do condomínio.', 'Edifício Exemplo'],
                ['condominio_endereco', 'string', false, 'Endereço, quando o nome não basta.', null],
                ['registro_livro3', 'string', false, 'Número do registro no Livro 3, quando você já o tem.', '1234'],
            ],
        ],
        'certidao-livro3-garantias' => [
            'chave' => 'registradores_certidao_livro3_garantias',
            'servico' => 'certidao_livro3_garantias',
            'pedido_por' => 'nome e CPF/CNPJ',
            'nome' => 'Certidão de Garantias do Livro 3',
            'resumo' => 'As garantias registradas em nome da pessoa no Livro 3 do cartório de imóveis.',
            'descricao' => [
                'Certidão das garantias registradas no Livro 3, o registro auxiliar do cartório de imóveis, em nome da pessoa pesquisada.',
                'Pode ser pedida pela pessoa ou pelo número do registro.',
            ],
            'parametros' => [
                ['pessoa_nome', 'string', true, 'Nome completo ou razão social da pessoa pesquisada.', 'Empresa Exemplo Ltda'],
                ['pessoa_documento', 'string', true, 'CPF ou CNPJ da pessoa pesquisada.', '19131243000197'],
                ['registro_livro3', 'string', false, 'Número do registro no Livro 3, quando você já o tem.', '1234'],
            ],
        ],
        'certidao-livro3-auxiliar' => [
            'chave' => 'registradores_certidao_livro3_auxiliar',
            'servico' => 'certidao_livro3_auxiliar',
            'pedido_por' => 'nome e CPF/CNPJ',
            'nome' => 'Certidão de Outros Registros do Livro 3',
            'resumo' => 'Os demais atos do Livro 3, o registro auxiliar do cartório, em nome da pessoa.',
            'descricao' => [
                'Certidão dos atos do Livro 3 que não são garantia, em nome da pessoa pesquisada.',
                'Pode ser pedida pela pessoa ou pelo número do registro.',
            ],
            'parametros' => [
                ['pessoa_nome', 'string', true, 'Nome completo ou razão social da pessoa pesquisada.', 'Empresa Exemplo Ltda'],
                ['pessoa_documento', 'string', true, 'CPF ou CNPJ da pessoa pesquisada.', '19131243000197'],
                ['registro_livro3', 'string', false, 'Número do registro no Livro 3, quando você já o tem.', '1234'],
            ],
        ],
        'certidao-agronegocio' => [
            'chave' => 'registradores_certidao_agronegocio',
            'servico' => 'certidao_agronegocio',
            'pedido_por' => 'busca de garantias',
            'nome' => 'Certidão do Agronegócio',
            'resumo' => 'As garantias rurais registradas em nome do produtor, por safra e produto.',
            'descricao' => [
                'Certidão das garantias do agronegócio registradas no Livro 3 em nome do devedor, com busca por safra e produto.',
                'Pode ser pedida pela busca de garantias ou pelo número do registro.',
            ],
            'parametros' => [
                ['devedor_nome', 'string', true, 'Nome do devedor.', 'Produtor Exemplo'],
                ['devedor_documento', 'string', true, 'CPF ou CNPJ do devedor.', '19131243000197'],
                ['safra', 'string', false, 'Safra, por exemplo `2026/2027`.', '2026/2027'],
                ['produto', 'string', false, 'Produto dado em garantia.', 'soja'],
                ['registro_livro3', 'string', false, 'Número do registro no Livro 3, quando você já o tem.', '1234'],
            ],
        ],
        'certidao-por-quesitos' => [
            'chave' => 'registradores_certidao_quesitos',
            'servico' => 'certidao_quesitos',
            'pedido_por' => 'matrícula',
            'nome' => 'Certidão por Quesitos',
            'resumo' => 'O cartório responde, com fé pública, às perguntas que você fizer sobre o imóvel.',
            'descricao' => [
                'Em vez da matrícula inteira, o cartório certifica a resposta às perguntas feitas no pedido.',
                'Pode ser pedida por matrícula, transcrição, endereço ou registro no Livro 3.',
            ],
            'parametros' => [
                ['imovel_matricula', 'string', true, 'Número da matrícula.', '21916'],
                ['observacoes', 'string', true, 'As perguntas (quesitos) que o cartório deve responder.', null],
            ],
        ],
        'certidao-negativa-penhor' => [
            'chave' => 'registradores_certidao_negativa_penhor',
            'servico' => 'certidao_negativa_penhor',
            'pedido_por' => 'nome e CPF/CNPJ',
            'nome' => 'Certidão Negativa de Penhor',
            'resumo' => 'Certifica se há penhor registrado em nome da pessoa no cartório.',
            'descricao' => [
                'Certidão que diz se existe penhor registrado em nome da pessoa pesquisada naquele cartório.',
                'Pode ser pedida pela pessoa ou pelo número do registro.',
            ],
            'parametros' => [
                ['pessoa_nome', 'string', true, 'Nome completo ou razão social da pessoa pesquisada.', 'Empresa Exemplo Ltda'],
                ['pessoa_documento', 'string', true, 'CPF ou CNPJ da pessoa pesquisada.', '19131243000197'],
                ['registro_livro3', 'string', false, 'Número do registro no Livro 3, quando você já o tem.', '1234'],
            ],
        ],
        'certidao-usucapiao' => [
            'chave' => 'registradores_certidao_usucapiao',
            'servico' => 'certidao_usucapiao',
            'pedido_por' => 'para fins de usucapião',
            'nome' => 'Certidão para Usucapião',
            'resumo' => 'A certidão do cartório de imóveis usada para instruir o pedido de usucapião.',
            'descricao' => [
                'Certidão emitida para instruir o pedido de usucapião, judicial ou no cartório.',
            ],
            'parametros' => [
                ['imovel_descricao', 'string', true, 'Endereço e descrição do imóvel pretendido.', 'Rua Exemplo, 100, Centro'],
                ['observacoes', 'string', false, 'Detalhes que ajudem o cartório a localizar o imóvel.', null],
            ],
        ],
        'certidao-situacao-juridica' => [
            'chave' => 'registradores_certidao_situacao_juridica',
            'servico' => 'certidao_situacao_juridica',
            'pedido_por' => 'matrícula',
            'nome' => 'Certidão da Situação Jurídica do Imóvel',
            'resumo' => 'O retrato atual do imóvel: descrição, proprietário, direitos, ônus e restrições em vigor.',
            'descricao' => [
                'Certidão que reúne só o que está em vigor: descrição do imóvel, proprietário, direitos, ônus e restrições judiciais e administrativas, sem o histórico (Lei 6.015/1973, art. 19, § 9º).',
                'Pode ser pedida pela matrícula ou pelo endereço.',
            ],
            'parametros' => [
                ['imovel_matricula', 'string', true, 'Número da matrícula.', '21916'],
            ],
        ],
    ];

    private string $tipo = 'certidao-propriedade';

    public function comTipo(string $slug): static
    {
        if (! isset(self::TIPOS[$slug])) {
            throw new \LogicException("Certidão em breve desconhecida: \"{$slug}\".");
        }
        $this->tipo = $slug;

        return $this;
    }

    public function slug(): string
    {
        return $this->tipo;
    }

    public function chaveFonte(): ?string
    {
        return self::TIPOS[$this->tipo]['chave'];
    }

    public function nome(): string
    {
        return self::TIPOS[$this->tipo]['nome'];
    }

    public function resumo(): string
    {
        return self::TIPOS[$this->tipo]['resumo'];
    }

    protected function artigoNome(): string
    {
        return 'a certidão';
    }

    protected function servicoTabela(): string
    {
        return self::TIPOS[$this->tipo]['servico'];
    }

    public function descricao(): array
    {
        return self::TIPOS[$this->tipo]['descricao'];
    }

    public function parametros(): array
    {
        // O endereçamento do cartório é o das irmãs; a matrícula entra só no tipo que é pedido por ela.
        $cartorio = array_values(array_filter(
            $this->parametrosDoImovel(),
            fn (array $p): bool => $p['nome'] !== 'imovel_matricula',
        ));
        $proprios = array_map(fn (array $p): array => array_filter([
            'nome' => $p[0], 'tipo' => $p[1], 'obrigatorio' => $p[2], 'descricao' => $p[3], 'exemplo' => $p[4],
        ], fn ($v): bool => $v !== null), self::TIPOS[$this->tipo]['parametros']);
        array_splice($cartorio, 1, 0, $proprios);

        return $cartorio;
    }

    public function exemploRequisicao(): array
    {
        $exemplo = ['cpf_cnpj' => '19131243000197'];
        foreach (self::TIPOS[$this->tipo]['parametros'] as [$nome, , $obrigatorio, , $valor]) {
            if ($obrigatorio) {
                $exemplo[$nome] = $valor ?? 'Texto do pedido';
            }
        }

        return $exemplo + ['imovel_cartorio' => 1, 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP'];
    }

    protected function notasProprias(): array
    {
        return [[
            'titulo' => 'Como a tabela acima foi lida',
            'nivel' => 'info',
            'paragrafos' => ['Valor e prazo do pedido por '.self::TIPOS[$this->tipo]['pedido_por'].'. Outra forma de pedir pode ter outro prazo.'],
        ]];
    }
}

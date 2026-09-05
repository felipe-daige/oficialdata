<?php

namespace App\Services\Api;

/**
 * Ficha investigativa de pessoa física a partir do CPF.
 *
 * Devolve o que as fontes oficiais não abrem: endereços conhecidos, telefones com operadora,
 * parentes, filiação e e-mails. É o que transforma um sócio identificado numa rede de contato e
 * localização.
 *
 * 🔴 **Vizinhos são descartados.** A origem devolve nome e CPF de vizinhos — dado pessoal de gente
 * sem ligação nenhuma com o caso. Não entra na estrutura, não entra no banco, não sai na API.
 */
class EspecificacaoInvestigativaCpf extends EspecificacaoSkynetBase
{
    public function slug(): string
    {
        return 'ficha-investigativa-cpf';
    }

    public function chaveFonte(): ?string
    {
        return 'investigativa_cpf';
    }

    public function nome(): string
    {
        return 'Ficha investigativa por CPF';
    }

    public function resumo(): string
    {
        return 'Endereços, telefones, e-mails, filiação e parentes de uma pessoa física a partir do CPF.';
    }

    public function descricao(): array
    {
        return [
            'Responde "quem é e onde encontro": a ficha cadastral agregada de um CPF, com os endereços '
                .'conhecidos, os telefones com operadora, os e-mails, a filiação e os parentes.',
            'É a consulta que fecha a lacuna entre identificar alguém e conseguir alcançá-lo — citação, '
                .'intimação, penhora, notificação extrajudicial.',
            '🔴 Nada aqui tem fé pública, e nada aqui vira documento. Leia as notas antes de integrar.',
        ];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'CPF (11 dígitos) da pessoa investigada. Com ou sem máscara.',
                'exemplo' => '12345678909',
            ],
            [
                'nome' => 'finalidade',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 Fonte sensível: mínimo 10 caracteres, exigida em TODA chamada, gravada na trilha.',
                'exemplo' => 'Localização de réu para citação no processo 0000000-00.2026.8.13.0024',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` ou `INDISPONIVEL`. CPF sem ficha é resposta, não falha — e não se cobra de novo pela mesma pergunta já respondida.'],
            ['caminho' => 'nome', 'tipo' => 'string', 'descricao' => 'Nome na base agregada. Compare com o nome que você já tem: divergência é o primeiro sinal de ficha errada.', 'nulo' => true],
            ['caminho' => 'nascimento', 'tipo' => 'date', 'descricao' => 'Data de nascimento.', 'nulo' => true],
            ['caminho' => 'idade', 'tipo' => 'integer', 'descricao' => 'Idade calculada.', 'nulo' => true],
            ['caminho' => 'sexo', 'tipo' => 'string', 'descricao' => 'Sexo como consta na base.', 'nulo' => true],
            ['caminho' => 'mae', 'tipo' => 'string', 'descricao' => 'Nome da mãe — o desempatador clássico de homônimo.', 'nulo' => true],
            ['caminho' => 'pai', 'tipo' => 'string', 'descricao' => 'Nome do pai.', 'nulo' => true],
            ['caminho' => 'estado_civil', 'tipo' => 'string', 'descricao' => 'Estado civil declarado na base.', 'nulo' => true],
            ['caminho' => 'nacionalidade', 'tipo' => 'string', 'descricao' => 'Nacionalidade.', 'nulo' => true],
            ['caminho' => 'escolaridade', 'tipo' => 'string', 'descricao' => 'Escolaridade.', 'nulo' => true],
            ['caminho' => 'profissao', 'tipo' => 'string', 'descricao' => 'Profissão.', 'nulo' => true],
            ['caminho' => 'titulo_eleitoral', 'tipo' => 'string', 'descricao' => 'Título de eleitor.', 'nulo' => true],
            ['caminho' => 'pis', 'tipo' => 'string', 'descricao' => 'PIS/PASEP.', 'nulo' => true],
            ['caminho' => 'status_receita', 'tipo' => 'string', 'descricao' => 'Situação do CPF como a base registra. Não substitui a consulta oficial da Receita.', 'nulo' => true],
            ['caminho' => 'enderecos[]', 'tipo' => 'array', 'descricao' => 'Endereços conhecidos, do mais recente ao mais antigo segundo a base. Não há garantia de que o primeiro seja o atual.'],
            ['caminho' => 'telefones[]', 'tipo' => 'array', 'descricao' => 'Telefones com operadora quando a base informa.'],
            ['caminho' => 'emails[]', 'tipo' => 'array', 'descricao' => 'E-mails vinculados.'],
            ['caminho' => 'parentes[]', 'tipo' => 'array', 'descricao' => 'Parentes com grau de parentesco. 🔴 São terceiros que não são parte — trate com o mesmo cuidado do alvo.'],
            ['caminho' => 'societario[]', 'tipo' => 'array', 'descricao' => 'Vínculos societários que a base conhece. Para o quadro da Receita, use a API de participação societária.'],
            ['caminho' => 'total_enderecos', 'tipo' => 'integer', 'descricao' => 'Quantidade de endereços devolvidos.'],
            ['caminho' => 'total_telefones', 'tipo' => 'integer', 'descricao' => 'Quantidade de telefones devolvidos.'],
            ['caminho' => 'total_parentes', 'tipo' => 'integer', 'descricao' => 'Quantidade de parentes devolvidos.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678909',
            'finalidade' => 'Localização de réu para citação no processo 0000000-00.2026.8.13.0024',
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'nome' => 'MARIA DE SOUZA LIMA',
            'nascimento' => '1979-04-02',
            'idade' => 47,
            'mae' => 'ANA DE SOUZA',
            'enderecos' => [
                ['logradouro' => 'RUA EXEMPLO, 100', 'bairro' => 'Centro', 'municipio' => 'Belo Horizonte', 'uf' => 'MG', 'cep' => '30000000'],
            ],
            'telefones' => [['numero' => '31900000000', 'operadora' => 'VIVO']],
            'emails' => ['maria@exemplo.com.br'],
            'parentes' => [['nome' => 'ANA DE SOUZA', 'parentesco' => 'MÃE']],
            'total_enderecos' => 1,
            'total_telefones' => 1,
            'total_parentes' => 1,
        ];
    }

    public function notas(): array
    {
        return array_merge($this->notasDaPonte(), [
            [
                'titulo' => 'O endereço mais recente não é necessariamente o atual',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A base ordena por recência do CADASTRO, não por mudança real. Um endereço de dez anos '
                        .'atrás recadastrado ontem sobe para o topo.',
                    'Quando o objetivo é diligência de citação, vale mandar mais de um endereço no mandado — é '
                        .'para isso que a lista completa volta, e não só o primeiro item.',
                ],
            ],
            [
                'titulo' => 'Parentes são terceiros',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A lista de parentes é dado pessoal de gente que não é parte no seu caso. Ela existe porque '
                        .'desempata homônimo e localiza quem se mudou — não para virar lista de contatos.',
                    'Vizinhos, que a origem também devolve, são descartados por nós antes de chegar aqui.',
                ],
            ],
        ]);
    }
}

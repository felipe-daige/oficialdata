<?php

namespace App\Services\Api;

/**
 * De quem é o veículo HOJE, a partir da PLACA.
 *
 * 🔴 **Existe porque a descoberta por CPF não responde a pergunta que o produto promete.** A
 * consulta de histórico veicular (entrada por CPF) devolve um retrato ANUAL sem data de aquisição
 * e sem status: o carro vendido em 2019 chega na mesma relação do que o alvo dirige hoje. Medido
 * em 2026-08-27 num alvo real: os três veículos que a base ligou ao CPF estavam, os três, em nome
 * de terceiros na consulta por placa.
 *
 * A cadeia é: histórico veicular descobre a PLACA (por CPF) → esta diz de quem ela é agora (por
 * placa). Cada seta é um pedido e um preço.
 */
class EspecificacaoConfirmacaoVeicular extends EspecificacaoSkynetBase
{
    public function slug(): string
    {
        return 'confirmacao-veicular';
    }

    public function chaveFonte(): ?string
    {
        return 'confirmacao_veicular';
    }

    public function nome(): string
    {
        return 'Confirmação veicular por placa';
    }

    public function resumo(): string
    {
        return 'Proprietário atual, dados e restrições de um veículo a partir da placa.';
    }

    public function descricao(): array
    {
        return [
            'Recebe uma placa e devolve quem consta como proprietário e como possuidor hoje, mais os dados '
                .'do veículo (chassi, RENAVAM, marca/modelo, ano, município de emplacamento) e as restrições '
                .'registradas.',
            'É o passo que transforma uma lista de placas em patrimônio: sem ele, uma relação de veículos '
                .'ligada a um CPF é uma lista de carros que a pessoa JÁ TEVE, misturada com os que ainda tem.',
            '🔴 Nomeia o proprietário atual, que pode ser um terceiro sem relação com a investigação.',
        ];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Documento do alvo da investigação — a quem o resultado fica associado e quem é cobrado. NÃO é o que se pesquisa.',
                'exemplo' => '12345678909',
            ],
            [
                'nome' => 'placa',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 A placa pesquisada, no padrão antigo ou Mercosul. É este campo que vai à origem.',
                'exemplo' => 'ABC1D23',
            ],
            [
                'nome' => 'finalidade',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 Fonte sensível: mínimo 10 caracteres, exigida em TODA chamada, gravada na trilha.',
                'exemplo' => 'Verificação de titularidade de veículo indicado para penhora',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` ou `INDISPONIVEL`.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` quando a placa não retorna veículo.'],
            ['caminho' => 'placa', 'tipo' => 'string', 'descricao' => 'A placa como a origem devolveu.', 'nulo' => true],
            ['caminho' => 'situacao', 'tipo' => 'string', 'descricao' => 'Situação do veículo na base.', 'nulo' => true],
            ['caminho' => 'proprietario_nome', 'tipo' => 'string', 'descricao' => '🔴 Quem consta como PROPRIETÁRIO hoje. Pode ser um terceiro — leia a nota.', 'nulo' => true],
            ['caminho' => 'proprietario_documento', 'tipo' => 'string', 'descricao' => 'Documento do proprietário.', 'nulo' => true],
            ['caminho' => 'possuidor_nome', 'tipo' => 'string', 'descricao' => 'Possuidor, quando difere do proprietário — o caso do arrendamento e da alienação fiduciária.', 'nulo' => true],
            ['caminho' => 'possuidor_documento', 'tipo' => 'string', 'descricao' => 'Documento do possuidor.', 'nulo' => true],
            ['caminho' => 'emissao_ultimo_crv', 'tipo' => 'date', 'descricao' => '🔴 A data-teto da informação: quando o último CRV foi emitido. Uma transferência posterior a ela pode não estar refletida.', 'nulo' => true],
            ['caminho' => 'atualizado_em', 'tipo' => 'date', 'descricao' => 'Atualização declarada pela base.', 'nulo' => true],
            ['caminho' => 'chassi', 'tipo' => 'string', 'descricao' => 'Chassi.', 'nulo' => true],
            ['caminho' => 'renavam', 'tipo' => 'string', 'descricao' => 'RENAVAM.', 'nulo' => true],
            ['caminho' => 'marca_modelo', 'tipo' => 'string', 'descricao' => 'Marca e modelo.', 'nulo' => true],
            ['caminho' => 'cor', 'tipo' => 'string', 'descricao' => 'Cor predominante.', 'nulo' => true],
            ['caminho' => 'ano_fabricacao', 'tipo' => 'integer', 'descricao' => 'Ano de fabricação.', 'nulo' => true],
            ['caminho' => 'ano_modelo', 'tipo' => 'integer', 'descricao' => 'Ano do modelo.', 'nulo' => true],
            ['caminho' => 'municipio', 'tipo' => 'string', 'descricao' => 'Município de emplacamento.', 'nulo' => true],
            ['caminho' => 'uf', 'tipo' => 'string(2)', 'descricao' => 'UF de emplacamento.', 'nulo' => true],
            ['caminho' => 'tipo_veiculo', 'tipo' => 'string', 'descricao' => 'Tipo.', 'nulo' => true],
            ['caminho' => 'especie', 'tipo' => 'string', 'descricao' => 'Espécie.', 'nulo' => true],
            ['caminho' => 'combustivel', 'tipo' => 'string', 'descricao' => 'Combustível.', 'nulo' => true],
            ['caminho' => 'origem', 'tipo' => 'string', 'descricao' => 'Origem (nacional ou importado).', 'nulo' => true],
            ['caminho' => 'restricoes[]', 'tipo' => 'array', 'descricao' => 'Restrições registradas — alienação, roubo/furto, judicial, administrativa. É o que decide se o bem serve de garantia.'],
            ['caminho' => 'total_restricoes', 'tipo' => 'integer', 'descricao' => 'Quantidade de restrições.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678909',
            'placa' => 'ABC1D23',
            'finalidade' => 'Verificação de titularidade de veículo indicado para penhora',
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'nada_consta' => false,
            'placa' => 'ABC1D23',
            'situacao' => 'Circulação',
            'proprietario_nome' => 'MARIA DE SOUZA LIMA',
            'proprietario_documento' => '12345678909',
            'possuidor_nome' => null,
            'emissao_ultimo_crv' => '2024-06-11',
            'marca_modelo' => 'VW/GOL 1.0',
            'ano_fabricacao' => 2019,
            'ano_modelo' => 2020,
            'municipio' => 'Belo Horizonte',
            'uf' => 'MG',
            'restricoes' => [],
            'total_restricoes' => 0,
            'mensagem' => 'Veículo localizado. Proprietário atual identificado.',
        ];
    }

    public function notas(): array
    {
        return array_merge($this->notasDaPonte(), [
            [
                'titulo' => 'A resposta nomeia um TERCEIRO com frequência',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A pergunta é sobre a placa, não sobre o alvo. Se o veículo foi vendido, quem volta é o '
                        .'comprador — alguém que não tem relação nenhuma com a sua investigação e que não '
                        .'pediu nada a ninguém.',
                    'Medido em 2026-08-27: dos três veículos que a base ligou ao CPF de um alvo real, os três '
                        .'estavam em nome de outras pessoas. Esse é o caso NORMAL, não a exceção.',
                ],
            ],
            [
                'titulo' => 'A data-teto é a emissão do último CRV',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A informação de propriedade é tão nova quanto `emissao_ultimo_crv`. Uma transferência '
                        .'feita depois dessa data pode não estar refletida.',
                    'Antes de afirmar "o veículo é de fulano hoje", olhe esse campo. Ele é a diferença entre um '
                        .'indício datado e uma afirmação que não se sustenta.',
                ],
            ],
            [
                'titulo' => 'Restrição decide se o bem serve',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Um veículo com alienação fiduciária ativa está em nome do devedor mas garante a dívida de '
                        .'outro. Para penhora, `restricoes[]` importa tanto quanto o nome do proprietário.',
                ],
            ],
        ]);
    }
}

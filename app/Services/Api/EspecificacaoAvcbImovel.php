<?php

namespace App\Services\Api;

/**
 * AVCB/CLCB do Corpo de Bombeiros de SP pelo endereço do imóvel (07/12/2026).
 *
 * Fonte `avcb_imovel`: caminho próprio `bombeiros_sp` (Via Fácil da PM-SP), R$ 0 de origem mais o
 * captcha de imagem. O endereço vem DIGITADO nos parâmetros, nunca do cadastro do CNPJ: para quem
 * administra imóveis, o imóvel quase nunca é a sede. Contrato da origem:
 * `docs/provedores/bombeiros-sp/bombeiros-sp.md`.
 *
 * Aberta em 07/12/2026 depois da prova real pelo driver em produção: RUA ALFREDO PUJOL, 930, São
 * Paulo (AVCB 830671 vigente, 16,6 s, captcha R$ 0,01) e rua inexistente (`fatal` com estorno, sem
 * captcha, R$ 0). `docs/provedores/bombeiros-sp/smokes.md`.
 */
class EspecificacaoAvcbImovel extends EspecificacaoApiBase
{
    public function integravel(): bool
    {
        return true;
    }

    public function slug(): string
    {
        return 'avcb-imovel-sp';
    }

    public function chaveFonte(): ?string
    {
        return 'avcb_imovel';
    }

    public function nome(): string
    {
        return 'AVCB do imóvel: São Paulo';
    }

    public function resumo(): string
    {
        return 'Consulta a licença do Corpo de Bombeiros (AVCB/CLCB) pelo endereço do imóvel, em qualquer município de SP.';
    }

    public function descricao(): array
    {
        return [
            'Responde "este imóvel tem licença do Corpo de Bombeiros, e ela está vigente?", pelo '
                .'endereço, para qualquer município do estado de São Paulo.',
            'A resposta traz o número e o tipo da licença (AVCB ou CLCB), a situação e a ocupação '
                .'declarada, que é o que diz se a licença cobre o uso atual do imóvel.',
            'É dado, não certidão: a exigência de AVCB depende da ocupação e da área do imóvel, então '
                .'a ausência de licença não é, por si, irregularidade.',
        ];
    }

    protected function jurisdicao(): array
    {
        return ['SP'];
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Identifica o alvo do pedido (a quem o resultado fica associado). O '
                    .'documento NÃO é usado na busca: a licença é do imóvel.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'imovel_logradouro',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Logradouro do imóvel, com ou sem o tipo ("Rua", "Avenida"): a busca usa '
                    .'só o nome.',
                'exemplo' => 'Rua Alfredo Pujol',
            ],
            [
                'nome' => 'imovel_numero',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Número do imóvel, só dígitos.',
                'exemplo' => '930',
            ],
            [
                'nome' => 'imovel_cidade',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Município do imóvel, no estado de São Paulo. Município de outra UF é '
                    .'recusado sem cobrar.',
                'exemplo' => 'São Paulo',
            ],
        ];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`SUCESSO`, `NAO_ENCONTRADO` ou `INDISPONIVEL`. Endereço sem licença é resposta, não falha.'],
            ['caminho' => 'identificadores.numero_licenca', 'tipo' => 'string', 'descricao' => 'Número da licença, sem o prefixo "Nº".'],
            ['caminho' => 'identificadores.tipo_licenca', 'tipo' => 'string', 'descricao' => '`AVCB` ou `CLCB`.'],
            ['caminho' => 'dados.situacao', 'tipo' => 'string', 'descricao' => 'Situação da licença como a origem escreve, por exemplo "AVCB Vigente".'],
            ['caminho' => 'dados.ocupacao', 'tipo' => 'string', 'descricao' => 'Ocupação declarada na licença (classe e divisão).'],
            ['caminho' => 'dados.endereco', 'tipo' => 'object', 'descricao' => 'Endereço da licença como a origem registra (logradouro, bairro, município).'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return [
            'cpf_cnpj' => '12345678000190',
            'imovel_logradouro' => 'Rua Alfredo Pujol',
            'imovel_numero' => '930',
            'imovel_cidade' => 'São Paulo',
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status_consulta' => 'SUCESSO',
            'identificadores' => ['numero_licenca' => '830671', 'tipo_licenca' => 'AVCB'],
            'dados' => [
                'situacao' => 'AVCB Vigente',
                'ocupacao' => 'Residencial (A - 1)',
                'endereco' => ['endereco' => 'RUA ALFREDO PUJOL, 930', 'bairro' => 'SANTANA', 'municipio' => 'SAO PAULO'],
            ],
            'mensagem' => 'Licença do Corpo de Bombeiros neste endereço: AVCB Vigente.',
        ];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'É dado, não certidão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'A resposta é a licença que o Corpo de Bombeiros tem para o endereço. Quem precisa de '
                        .'AVCB depende da ocupação e da área do imóvel, que a consulta não alcança.',
                    '`NAO_ENCONTRADO` significa que a consulta pública do Corpo de Bombeiros não mostra licença '
                        .'vigente para aquele número, não que o imóvel esteja irregular nem que nunca teve licença: '
                        .'a consulta lista licenças vigentes, e a vencida pode não aparecer. A mensagem cita as '
                        .'licenças vigentes mais próximas do mesmo lado da via.',
                    'Licença registrada com faixa de números (por exemplo "1082, complemento 1090") é encontrada '
                        .'por qualquer número da faixa, e a mensagem diz em que número ela está registrada.',
                ],
            ],
            [
                'titulo' => 'Nome e tipo do logradouro exatos',
                'nivel' => 'aviso',
                'paragrafos' => [
                    'O nome precisa ser o da base do Corpo de Bombeiros; acento e caixa não importam. '
                        .'"Alfredo Pujol" não é "Doutor Alfredo Pujol Filho". Nome com grafia diferente volta '
                        .'sem resultado, com o valor devolvido e até 3 nomes parecidos da base na mensagem '
                        .'(por exemplo "AVENIDA MIGUEL ESTÉFANO" para "Avenida Miguel Estéfno").',
                    'Informe o tipo (Rua, Avenida, Alameda...): só vias daquele tipo são aceitas, e a '
                        .'abreviação vale ("Av."). Sem o tipo, se a cidade tiver Rua e Avenida com o mesmo '
                        .'nome, a resposta lista as duas e não cobra, em vez de trazer a licença de outro imóvel.',
                ],
            ],
            [
                'titulo' => 'Só São Paulo',
                'nivel' => 'info',
                'paragrafos' => [
                    'A base é a do Corpo de Bombeiros do estado de São Paulo. Município de outra UF é '
                        .'recusado antes de chamar a origem, sem cobrar.',
                ],
            ],
        ];
    }
}

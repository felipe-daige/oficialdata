<?php

namespace App\Support\Landing;

use InvalidArgumentException;

final class FichaFechamento
{
    private const CONSULTADO_EM = '10/12/2026, 14:32';

    private const FICHAS = [
        'home' => [
            'titulo' => 'O que o CPF de',
            'destaque' => 'Maria revela?',
            'apoio' => 'O CPF liga Maria à Alfa Logística, a dois imóveis e a três ações cíveis.',
            'historia' => 'Ficha de investigação',
            'secao' => 'Patrimônio e vínculos',
            'linhas' => [
                'cpf' => ['icone' => 'escudo', 'rotulo' => 'Situação do CPF', 'valor' => 'Regular', 'origem' => 'Receita Federal'],
                'renda' => ['icone' => 'dinheiro', 'rotulo' => 'Renda presumida', 'valor' => 'R$ 4 a 6 mil', 'origem' => 'Estimativa'],
                'telefone' => ['icone' => 'telefone', 'rotulo' => 'Telefone', 'valor' => '(11) 9••••-4821', 'origem' => 'Localização'],
                'endereco' => ['icone' => 'local', 'rotulo' => 'Endereço', 'valor' => 'Rua das ••••, 120', 'origem' => 'Localização'],
                'imoveis' => ['icone' => 'imovel', 'rotulo' => 'Imóveis', 'valor' => '2 matrículas', 'origem' => 'Registro de Imóveis'],
                'veiculo' => ['icone' => 'veiculo', 'rotulo' => 'Veículo', 'valor' => 'ABC•D23, 2021', 'origem' => 'Renajud'],
                'empresa' => ['icone' => 'empresa', 'rotulo' => 'Empresa', 'valor' => 'Alfa Logística', 'origem' => 'Receita Federal'],
                'vinculo' => ['icone' => 'pessoa', 'rotulo' => 'Vínculo', 'valor' => 'Sócia', 'origem' => 'Receita Federal'],
            ],
            'atencao' => [
                'processos' => ['icone' => 'juridico', 'rotulo' => 'Processos', 'origem' => 'TJSP e TRF3', 'valor' => '3 ações cíveis'],
                'protestos' => ['icone' => 'divida', 'rotulo' => 'Protestos', 'origem' => 'Cartórios de protesto', 'valor' => 'R$ 4.380,00'],
            ],
            'sem_ocorrencias' => ['Dívida ativa', 'Sanções', 'Óbito'],
            'achados' => [
                'empresas' => [
                    'rotulo' => 'Empresas',
                    'valor' => 'Sócia da Alfa Logística',
                    'origem' => 'Receita Federal',
                    'selo' => 'Ativa',
                    'campos' => [
                        'CNPJ' => '00.000.000/0001-00',
                        'Cargo' => 'Sócia-administradora',
                        'Participação' => '50% do capital',
                        'Desde' => 'Março de 2018',
                    ],
                    'comprovante' => 'Comprovante de inscrição (PDF)',
                ],
                'imoveis' => [
                    'rotulo' => 'Imóveis',
                    'mais' => 1,
                    'valor' => 'Apartamento em Moema, SP',
                    'origem' => 'Registro de Imóveis',
                    'selo' => 'Sem ônus',
                    'campos' => [
                        'Matrícula' => '45.210',
                        'Cartório' => '14º RI de São Paulo',
                        'Área' => '82 m²',
                        'Outro imóvel' => 'Casa em Atibaia, SP',
                    ],
                    'comprovante' => 'Visualização da matrícula (PDF)',
                ],
                'juridico' => [
                    'rotulo' => 'Processos',
                    'mais' => 2,
                    'valor' => 'Execução de R$ 38.200,00',
                    'origem' => 'TJSP e TRF3',
                    'selo' => 'Em andamento',
                    'alerta' => true,
                    'campos' => [
                        'Ação' => 'Execução de título',
                        'Vara' => '2ª Vara Cível de SP',
                        'Papel de Maria' => 'Executada',
                        'Outras' => '2 ações cíveis no TRF3',
                    ],
                    'comprovante' => 'Consulta processual (PDF)',
                ],
                'dividas' => [
                    'rotulo' => 'Protestos',
                    'valor' => 'R$ 4.380,00 em 2 títulos',
                    'origem' => 'Cartórios de protesto',
                    'selo' => 'Em aberto',
                    'alerta' => true,
                    'campos' => [
                        'Títulos' => '2 duplicatas',
                        'Cartório' => '3º Tabelião de SP',
                        'Primeiro protesto' => 'Março de 2025',
                        'Credor' => 'Fornecedora Beta',
                    ],
                    'comprovante' => 'Certidão de protesto (PDF)',
                ],
                'nada-consta' => [
                    'rotulo' => 'Nada consta',
                    'origem' => 'PGFN, CGU e Receita Federal',
                    'campos' => [
                        'Dívida ativa' => 'Nada consta na PGFN',
                        'Sanções' => 'Nada consta no CEIS e no CNEP',
                        'Óbito' => 'Sem registro',
                        'Consultado em' => self::CONSULTADO_EM,
                    ],
                    'comprovante' => 'Certidões negativas (PDF)',
                ],
            ],
        ],
        'advocacia' => [
            'titulo' => 'Antes de entrar com a ação,',
            'apoio' => 'Bens que dá para penhorar, processos e dívidas do devedor. Cada achado com a origem oficial.',
            'historia' => 'O resultado da investigação do José, pronto em PDF.',
            'secao' => 'Bens e vínculos',
            'linhas' => [
                ['icone' => 'escudo', 'rotulo' => 'Situação do CPF', 'valor' => 'Regular', 'origem' => 'Receita Federal'],
                ['icone' => 'dinheiro', 'rotulo' => 'Renda presumida', 'valor' => 'R$ 8 a 10 mil', 'origem' => 'Estimativa'],
                ['icone' => 'telefone', 'rotulo' => 'Telefone', 'valor' => '(19) 9••••-2210', 'origem' => 'Localização'],
                ['icone' => 'local', 'rotulo' => 'Endereço', 'valor' => 'Rua dos ••••, 455', 'origem' => 'Localização'],
                ['icone' => 'imovel', 'rotulo' => 'Imóveis', 'valor' => '3 matrículas', 'origem' => 'Registro de Imóveis'],
                ['icone' => 'veiculo', 'rotulo' => 'Veículos', 'valor' => '2 veículos', 'origem' => 'Histórico nacional por CPF'],
                ['icone' => 'empresa', 'rotulo' => 'Empresas', 'valor' => 'Sócio de 2', 'origem' => 'Receita Federal'],
                ['icone' => 'doc', 'rotulo' => 'Matrícula', 'valor' => 'Sem penhora', 'origem' => 'Registro de Imóveis'],
            ],
            'atencao' => [
                ['rotulo' => 'Processos', 'origem' => 'Busca nacional', 'valor' => '7, 2 execuções'],
                ['rotulo' => 'Protestos', 'origem' => 'Cartórios de protesto', 'valor' => 'R$ 12.400,00'],
            ],
            'nada' => 'Nada consta: falência e óbito',
        ],
        'imobiliarias' => [
            'titulo' => 'Antes da escritura,',
            'apoio' => 'Matrícula, ônus, IPTU e processos de quem vende. Cada achado com a origem oficial.',
            'historia' => 'O resultado da investigação da Marta, pronto em PDF.',
            'secao' => 'Imóvel e vínculos',
            'linhas' => [
                ['icone' => 'escudo', 'rotulo' => 'Situação do CPF', 'valor' => 'Regular', 'origem' => 'Receita Federal'],
                ['icone' => 'doc', 'rotulo' => 'Matrícula 45.210', 'valor' => 'Sem ônus', 'origem' => 'Registro de Imóveis'],
                ['icone' => 'imovel', 'rotulo' => 'Imóveis', 'valor' => '2 matrículas', 'origem' => 'Pesquisa por CPF'],
                ['icone' => 'dinheiro', 'rotulo' => 'IPTU', 'valor' => 'Sem débito', 'origem' => 'Prefeitura'],
                ['icone' => 'empresa', 'rotulo' => 'Empresas', 'valor' => 'Sócia de 1', 'origem' => 'Receita Federal'],
                ['icone' => 'dinheiro', 'rotulo' => 'Renda presumida', 'valor' => 'R$ 6 a 8 mil', 'origem' => 'Estimativa'],
                ['icone' => 'telefone', 'rotulo' => 'Telefone', 'valor' => '(11) 9••••-5520', 'origem' => 'Localização'],
                ['icone' => 'local', 'rotulo' => 'Endereço', 'valor' => 'Rua ••••, 88', 'origem' => 'Localização'],
            ],
            'atencao' => [
                ['rotulo' => 'Processos', 'origem' => 'Busca nacional', 'valor' => '1 execução fiscal'],
            ],
            'nada' => 'Nada consta: protestos e dívida ativa',
        ],
        'credito-e-cobranca' => [
            'titulo' => 'Antes de conceder crédito,',
            'apoio' => 'Dívidas, restrições e patrimônio de quem vai pagar. Cada achado com a origem oficial.',
            'historia' => 'O resultado da investigação do Carlos, pronto em PDF.',
            'secao' => 'Renda e patrimônio',
            'linhas' => [
                ['icone' => 'escudo', 'rotulo' => 'Situação do CPF', 'valor' => 'Regular', 'origem' => 'Receita Federal'],
                ['icone' => 'dinheiro', 'rotulo' => 'Renda presumida', 'valor' => 'R$ 4 a 6 mil', 'origem' => 'Estimativa'],
                ['icone' => 'telefone', 'rotulo' => 'Telefone', 'valor' => '(31) 9••••-4471', 'origem' => 'Localização'],
                ['icone' => 'local', 'rotulo' => 'Endereço', 'valor' => 'Rua ••••, 310', 'origem' => 'Localização'],
                ['icone' => 'imovel', 'rotulo' => 'Imóveis', 'valor' => '1 matrícula', 'origem' => 'Registro de Imóveis'],
                ['icone' => 'veiculo', 'rotulo' => 'Veículos', 'valor' => '1 veículo', 'origem' => 'Histórico nacional por CPF'],
                ['icone' => 'local', 'rotulo' => 'Cidade', 'valor' => 'Belo Horizonte, MG', 'origem' => 'Localização'],
                ['icone' => 'empresa', 'rotulo' => 'Empresas', 'valor' => 'Sócio de 1', 'origem' => 'Receita Federal'],
            ],
            'atencao' => [
                ['rotulo' => 'Protestos', 'origem' => 'Cartórios de protesto', 'valor' => 'R$ 8.900,00'],
                ['rotulo' => 'Dívida ativa', 'origem' => 'PGFN', 'valor' => 'R$ 2.140,00'],
            ],
            'nada' => 'Nada consta: sanções e óbito',
        ],
        'empresas' => [
            'titulo' => 'Antes de contratar,',
            'apoio' => 'Sócios, certidões e restrições do fornecedor. Cada achado com a origem oficial.',
            'historia' => 'O resultado da investigação da Alfa Logística, pronto em PDF.',
            'secao' => 'Cadastro e certidões',
            'linhas' => [
                ['icone' => 'empresa', 'rotulo' => 'Situação', 'valor' => 'Ativa', 'origem' => 'Receita Federal'],
                ['icone' => 'doc', 'rotulo' => 'Abertura', 'valor' => '2018', 'origem' => 'Receita Federal'],
                ['icone' => 'pessoa', 'rotulo' => 'Sócios', 'valor' => '3 sócios', 'origem' => 'Receita Federal'],
                ['icone' => 'dinheiro', 'rotulo' => 'Capital social', 'valor' => 'R$ 100 mil', 'origem' => 'Receita Federal'],
                ['icone' => 'doc', 'rotulo' => 'Certidões federais', 'valor' => 'Regular', 'origem' => 'Receita Federal e PGFN'],
                ['icone' => 'doc', 'rotulo' => 'CND estadual', 'valor' => 'Negativa', 'origem' => 'Sefaz'],
                ['icone' => 'doc', 'rotulo' => 'FGTS', 'valor' => 'Regular', 'origem' => 'Caixa'],
                ['icone' => 'imovel', 'rotulo' => 'Imóveis', 'valor' => '1 matrícula', 'origem' => 'Registro de Imóveis'],
            ],
            'atencao' => [
                ['rotulo' => 'Processos', 'origem' => 'Busca nacional', 'valor' => '4 em curso'],
                ['rotulo' => 'Protestos', 'origem' => 'Cartórios de protesto', 'valor' => 'R$ 3.200,00'],
            ],
            'nada' => 'Nada consta: sanções e trabalho escravo',
        ],
    ];

    public static function para(string $chave): array
    {
        $ficha = self::FICHAS[$chave] ?? throw new InvalidArgumentException("Fechamento desconhecido: {$chave}");
        $pessoa = $chave === 'home'
            ? ['iniciais' => 'MS', 'nome' => 'Maria A. Souza']
            : PaginasPublico::find($chave)['ficha'];
        $empresa = $chave === 'empresas';

        return $ficha + [
            'destaque' => 'investigue.',
            'iniciais' => $pessoa['iniciais'],
            'nome' => $pessoa['nome'],
            'documento' => $empresa ? 'CNPJ 00.000.000/0001-00' : 'CPF 000.000.000-00',
            'empresa' => $empresa,
            'consultado_em' => self::CONSULTADO_EM,
            'pdf' => self::exemploPdfUrl($chave),
        ];
    }

    /**
     * PDF de exemplo da ficha (dados fictícios), um por fechamento, ou null sem o arquivo.
     * Mora em `public/binary_files/`, que é bind-mount nos contêineres: `public/exemplos` não chegaria
     * à produção. Os PDFs são gerados a partir de `para()`; a receita fica em
     * `assets-privados/criativos/landing-home-2026-12/pdf-exemplo/`.
     */
    public static function exemploPdfUrl(string $chave): ?string
    {
        $caminho = "binary_files/exemplos/relatorio-exemplo-{$chave}.pdf";

        return isset(self::FICHAS[$chave]) && is_file(public_path($caminho)) ? asset($caminho) : null;
    }
}

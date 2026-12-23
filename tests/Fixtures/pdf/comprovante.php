<?php

use Carbon\CarbonImmutable;

// Respostas fictícias, sem consulta a serviços externos.
return static function (string $caso, int $n = 1): array {
    if ($caso === 'processos') {
        // Fonte nacional fictícia do desenho. A marca é carregada do acervo local como em uma fonte real.
        config(['orgaos.por_fonte.processos' => 'cnj', 'consultas.fonte_nome.processos' => 'Processos em Todos os Tribunais']);
    }
    $base = [
        'alvo_nome' => 'MARINA ALBUQUERQUE TELES',
        'documento' => '12345678909',
        'consultado_em' => '2026-12-22T17:31:00Z',
        'emitido_em' => CarbonImmutable::parse('2026-12-22T14:32:00-03:00'),
    ];

    [$chave, $dados] = match ($caso) {
        'pgfn' => ['pgfn_devedores', [
            'registros' => array_slice([
                ['inscricao' => '12 6 26 004512-07', 'natureza' => 'Não Previdenciária', 'situacao' => 'Em Cobrança', 'inscrita_em' => '2025-03-14', 'valor' => 48217.33],
                ['inscricao' => '12 1 25 011873-40', 'natureza' => 'Previdenciária', 'situacao' => 'Ajuizada', 'inscrita_em' => '2024-09-02', 'valor' => 12904.10],
            ], 0, $n),
            'procedencia' => [['url' => 'https://listadevedores.pgfn.gov.br/consulta?token=oculto', 'sha256' => hash('sha256', 'Página fictícia da PGFN')]],
        ]],
        'processos' => ['processos', [
            'alvo_nome' => 'REDE PRADO SUPERMERCADOS S.A.',
            'documento' => '45987321000160',
            'registros' => array_map(static fn ($i) => [
                'processo' => sprintf('%07d-01.2026.8.26.0100', 1000000 + $i),
                'classe' => ['Procedimento Comum Cível', 'Cobrança', 'Indenização', 'Execução de Título'][$i % 4],
                'tribunal' => ['TJSP', 'TJMG', 'TRT2', 'TRF3', 'TJPR', 'TJMS', 'TJSC', 'TJMT', 'TRF4'][$i % ($n === 7 ? 3 : 9)],
                'area' => ['Cível', 'Trabalhista', 'Fiscal', 'Consumidor', 'Criminal'][$i % 5],
                'polo' => $i % 3 ? 'Ré' : 'Autora',
                'situacao' => $i % 4 ? 'Ativo' : 'Arquivado',
                'distribuicao' => sprintf('2026-11-%02d', 28 - $i % 28),
                'valor_acao' => $i % 11 === 0 ? 125000 + $i : null,
                'ressalva' => $i % 17 === 0 ? "Confira o nome da parte no registro {$i}." : null,
            ], range(1, $n)),
        ]],
        'ficha' => ['cadastro', [
            'alvo_nome' => 'TELES & PRADO COMÉRCIO LTDA', 'documento' => '12345678000195',
            'situacao_cadastral' => 'ATIVA', 'nome_fantasia' => 'TELES PRADO UTILIDADES',
            'data_inicio_atividade' => '2015-03-14', 'capital_social' => 150000,
            'natureza_juridica' => 'Sociedade Limitada', 'porte' => 'Empresa de Pequeno Porte',
            'telefone' => '(19) 3232-4410', 'cnae_fiscal_descricao' => '4789-0/99, Comércio Varejista de Outros Produtos',
            'endereco' => 'Rua Barão de Jaguara, 1.200, Sala 4, Centro, Campinas, SP, 13015-002',
            'qsa' => [['nome_socio' => 'MARINA ALBUQUERQUE TELES', 'qualificacao' => 'Sócia Administradora'], ['nome_socio' => 'PEDRO DA SILVA', 'qualificacao' => 'Sócio']],
        ]],
        'imoveis' => ['pesquisa_previa_bens', [
            'solicitante' => 'Pessoa Sigilosa', 'requerente' => 'Nome Reservado',
            'ufs_pesquisadas' => ['SP', 'MG', 'PR'], 'protocolo' => 'DEM-000123', 'ocorrencia' => true,
            'imoveis' => array_map(static fn ($i) => [
                'matricula' => 'MAT-'.(48000 + $i), 'cartorio' => ($i % 3 + 1).'º Registro de Imóveis',
                'cns' => '11.14'.($i % 3).'-3', 'cidade' => ['Campinas', 'Uberaba', 'Curitiba'][$i % 3],
                'uf' => ['SP', 'MG', 'PR'][$i % 3], 'tipo' => $i % 2 ? 'Apartamento' : 'Casa', 'papel' => 'Proprietária',
                'restricoes' => $i === 2 ? 'Penhora' : null,
            ], range(1, $n)),
        ]],
        'sem' => ['cnd_federal', ['sem_emissao' => true, 'mensagem' => 'As informações disponíveis sobre o contribuinte são insuficientes para a emissão pela internet.']],
        'comercial' => ['veicular_renajud', [
            'provedor' => 'Fornecedor Demonstração', 'mensagem' => 'Imagem de Fornecedor Demonstração',
            'registros' => array_map(static fn ($i) => [
                'placa' => 'ABC'.(1100 + $i), 'marca_modelo' => 'Modelo '.$i, 'ano' => '2021/2022',
                'renajud' => $i === 1 ? 'Circulação Bloqueada' : null,
                'restricoes' => $i === 2 ? 'Alienação Fiduciária' : 'Sem Restrição',
                'valor_fipe' => 128000.19,
            ], range(1, $n)),
            'procedencia' => [['url' => 'https://provedor.test/consulta', 'sha256' => str_repeat('c', 64)]],
        ]],
        'protesto' => ['protestos', [
            'registros' => [
                ['cidade' => 'Campinas', 'cartorio' => '1º Tabelionato', 'uf' => 'SP', 'valor_protestado' => '12,40', 'data_protesto' => '05/09/2024'],
                ['cidade' => 'Campinas', 'cartorio' => '1º Tabelionato', 'uf' => 'SP', 'valor_protestado' => '1.980,75', 'data_protesto' => '2026-04-18'],
            ],
        ]],
        'enderecos' => ['enderecos', ['status_consulta' => 'SUCESSO', 'enderecos' => array_map(static fn ($i) => [
            'endereco' => "Rua de Exemplo, {$i}, Centro, Campinas, SP", 'desde' => 2025 - $i, 'ate' => 2026 - $i,
        ], range(1, $n))]],
        'partes' => ['tjsp_esaj_primeiro_grau', [
            'alvo_nome' => 'COOPERATIVA DE TRANSPORTE E DE SERVIÇOS DE CAMPINAS E REGIÃO LTDA',
            'documento' => '00ABCDEF000195',
            'registros' => [
                ['processo' => '1234567-10.2026.8.26.0114', 'tribunal' => 'TJSP', 'polo' => 'Autora',
                    'classe' => 'Procedimento para demonstrar que toda a descrição se mantém na largura completa do documento',
                    'partes' => ['Autora' => ['BIA DE SOUSA', 'JUÇARA SILVA'], 'Ré' => [
                        ['nome' => 'FUNDIÇÃO DO VALE S.A.', 'cpf_cnpj' => '00ABCDEF000195'], 'AGROPECUÁRIA EIRELI', 'FERRAGENS ME',
                    ]]],
                ['processo' => '1234568-10.2026.8.26.0114', 'tribunal' => 'TJSP',
                    'partes' => 'Autora: BRUNA LIMA; Ré: COMÉRCIO EPP'],
            ],
        ]],
        'identificadores' => ['titular_email', [
            'busca' => ['tipo' => 'E-MAIL', 'termo' => 'responsavel.pelo.cadastro.de.colaboradores@empresa-exemplo.com.br'],
            'registros' => [
                ['nome' => 'CRISTINA DE SOUZA', 'ip' => '2001:0db8:85a3:0000:0000:8a2e:0370:7334', 'valor' => '-12.345.678.901,23'],
                ['nome' => 'MADALENA MOREIRA LTDA', 'ip' => '192.0.2.1', 'valor' => '0,00'],
            ],
        ]],
        'tela' => ['pgfn_devedores', [
            'nada_consta' => true,
            'procedencia' => [['url' => 'https://listadevedores.pgfn.gov.br/consulta', 'sha256' => hash('sha256', 'Tela de exemplo')]],
            'capturas' => [[
                'titulo' => 'Tela de exemplo da consulta',
                'imagens' => ['data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/orgaos/pgfn.png')))],
            ]],
        ]],
        'societaria' => ['participacao_societaria', [
            'competencia_br' => '11/2026', 'criterio' => 'CPF', 'confianca' => 'Alta',
            'participacoes' => [['cnpj' => '00ABCDEF000195']],
            'encerradas' => [['cnpj' => '12345678000195']],
            'registros' => [
                ['cnpj' => '00ABCDEF000195', 'razao_social' => 'TELES & PRADO COMÉRCIO LTDA', 'grupo' => 'Participações Atuais', 'qualificacao' => 'Sócia', 'data_entrada' => '2024-02-13'],
                ['cnpj' => '12345678000195', 'razao_social' => 'PAPELARIA DO VALE ME', 'grupo' => 'Participações Encerradas', 'qualificacao' => 'Sócia', 'saida_detectada_em' => '2025-01-11'],
            ],
        ]],
        'certidao' => ['cnd_federal', [
            'status' => 'Negativa', 'validade' => '2027-06-20', 'data_emissao' => '2026-12-22', 'codigo_controle' => 'A1B2.C3D4.E5F6.7A8B',
        ]],
    };

    return [$chave, $dados + $base];
};

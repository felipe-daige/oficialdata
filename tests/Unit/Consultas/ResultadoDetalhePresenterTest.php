<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\ResultadoDetalhePresenter;

function resultadoComDados(array $dados): ConsultaResultado
{
    $r = new ConsultaResultado;
    $r->status = ConsultaResultado::STATUS_SUCESSO;
    $r->resultado_dados = $dados;

    return $r;
}

it('prefere a rota local do comprovante e mantém a URL original como fallback', function () {
    $comArquivo = resultadoComDados([
        'cnd_federal' => [
            'status' => 'Negativa',
            'comprovante' => 'https://origem.example/cnd.pdf',
            'comprovante_arquivo' => 'comprovantes/1/2026/07/cnd.pdf',
        ],
    ]);
    $comArquivo->id = 123;
    $semArquivo = resultadoComDados([
        'cnd_federal' => [
            'status' => 'Negativa',
            'comprovante' => 'https://origem.example/cnd.pdf',
        ],
    ]);

    $presenter = new ResultadoDetalhePresenter;
    expect(bloco($presenter->blocos($comArquivo), 'cnd_federal')['comprovante_url'])
        ->toBe(route('app.consulta.comprovante', [123, 'cnd_federal']))
        ->and(bloco($presenter->blocos($semArquivo), 'cnd_federal')['comprovante_url'])
        ->toBe('https://origem.example/cnd.pdf');
});

function bloco(array $blocos, string $chave): ?array
{
    foreach ($blocos as $b) {
        if (($b['chave'] ?? null) === $chave) {
            return $b;
        }
    }

    return null;
}

it('lida com _fontes_erro no shape objeto (retry) sem TypeError', function () {
    $resultado = resultadoComDados([
        'razao_social' => 'ACME LTDA',
        'situacao_cadastral' => 'ATIVA',
        '_fontes_erro' => [
            'cnd_federal' => ['codigo' => 615, 'origem' => 'integracao', 'status' => 'retry', 'tentativas' => 0],
            'sintegra' => ['codigo' => 609, 'origem' => 'interno', 'status' => 'erro', 'tentativas' => 0],
        ],
    ]);
    $presenter = new ResultadoDetalhePresenter;

    // blocos(): cnd_federal pedido mas ausente → card de falha; status retry/615 = órgão fora do ar
    $cnd = bloco($presenter->blocos($resultado, ['cnd_federal', 'sintegra']), 'cnd_federal');
    expect($cnd)->not->toBeNull();
    expect($cnd['badge']['label'])->toBe('Órgão fora do ar');

    // certidoes() strip: sintegra origem interno → erro interno
    $strip = collect($presenter->certidoes($resultado, ['cnd_federal', 'sintegra']));
    expect($strip->firstWhere('chave', 'sintegra')['label'])->toBe('Erro interno');
});

it('monta bloco de dados cadastrais com itens e listas (CNAEs/QSA)', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'razao_social' => 'ACME LTDA',
        'nome_fantasia' => 'Acme',
        'situacao_cadastral' => 'ATIVA',
        'motivo_situacao_cadastral' => 'SEM MOTIVO',
        'natureza_juridica' => 'LTDA',
        'porte' => 'DEMAIS',
        'capital_social' => 100000,
        'data_inicio_atividade' => '2010-01-01',
        'regime_tributario' => 'Lucro Presumido',
        'endereco' => ['logradouro' => 'Rua X', 'numero' => '10', 'municipio' => 'Dourados', 'uf' => 'MS'],
        'cnaes' => [['codigo' => '6201-5/01', 'descricao' => 'Software', 'principal' => true]],
        'qsa' => [['nome' => 'João', 'qualificacao' => 'Sócio', 'data_entrada' => '2010-01-01']],
    ]));

    $cad = bloco($blocos, 'cadastro');
    expect($cad)->not->toBeNull();
    expect($cad['titulo'])->toBe('Dados cadastrais');

    $labels = array_column($cad['itens'], 'label');
    expect($labels)->toContain('Capital social')->toContain('Endereço')->toContain('Regime tributário');

    $tituloListas = array_column($cad['listas'], 'titulo');
    expect($tituloListas)->toContain('CNAEs')->toContain('Quadro societário (QSA)');
});

it('mostra cada parte do endereço do CNPJ em uma linha própria', function () {
    $itens = fn (mixed $endereco) => array_column(array_filter(
        (fn () => $this->itensEndereco($endereco))->call(app(ResultadoDetalhePresenter::class)), fn ($i) => $i['valor'] !== null), 'valor', 'label');

    expect($itens(['tipo_logradouro' => 'RUA', 'logradouro' => 'DAS FLORES', 'numero' => '10', 'complemento' => 'SALA 2', 'bairro' => 'CENTRO',
        'municipio' => 'DOURADOS', 'uf' => 'MS', 'cep' => '79800000']))->toBe(['Endereço' => 'RUA DAS FLORES, 10', 'Complemento' => 'SALA 2',
            'Bairro' => 'CENTRO', 'Cidade' => 'DOURADOS/MS', 'CEP' => '79800-000'])
        ->and($itens(['municipio' => 'DOURADOS', 'uf' => 'MS']))->toBe(['Endereço' => 'DOURADOS/MS'])
        ->and($itens('R DAS FLORES, 10 - AP 1 - CENTRO, DOURADOS-MS 79800000')['Bairro'])->toBe('Centro')
        ->and($itens('Sítio sem número'))->toBe(['Endereço' => 'Sítio sem número'])
        ->and($itens(null))->toBe([]);
});

it('monta blocos ricos das fontes PF sem tratar cadastro como certidao generica', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'cadastro_pf' => [
            'status' => 'REGULAR',
            'situacao_cadastral' => 'REGULAR',
            'cpf' => '52998224725',
            'nome' => 'MARIA DA SILVA',
            'data_nascimento' => '10/05/1980',
            'certidao_codigo' => 'E585.4854.06FF.7A8F',
            'comprovante' => 'https://comprovante.example/cpf.pdf',
        ],
        'quitacao_eleitoral' => [
            'status' => 'Negativa',
            'nome' => 'MARIA DA SILVA',
            'titulo_eleitoral' => '123456789012',
            'biometria_coletada' => true,
            'certidao_codigo' => 'TSE-1',
            'domicilio_eleitoral' => ['municipio' => 'Dourados', 'uf' => 'MS', 'zona' => '18'],
        ],
        'mandado_prisao' => [
            'status' => 'Positiva',
            'total_registros' => 1,
            'registros' => [[
                'mandado' => 'M-1',
                'processo' => 'P-1',
                'situacao' => 'Aguardando cumprimento',
                'tribunal' => 'TJMS',
            ]],
        ],
    ]));

    $cadastro = bloco($blocos, 'cadastro_pf');
    $quitacao = bloco($blocos, 'quitacao_eleitoral');
    $mandado = bloco($blocos, 'mandado_prisao');

    expect(collect($cadastro['itens'])->keyBy('label')->get('CPF')['valor'])->toBe('529.982.247-25')
        ->and(collect($cadastro['itens'])->keyBy('label')->get('Código de controle')['valor'])
        ->toBe('E585.4854.06FF.7A8F')
        ->and($cadastro['comprovante_url'])->toBe('https://comprovante.example/cpf.pdf')
        ->and(collect(bloco((new ResultadoDetalhePresenter)->blocos(resultadoComDados([
            // Resultado legado (pré-fix): o código de controle está em `comprovante`.
            'cadastro_pf' => ['status' => 'REGULAR', 'comprovante' => 'E585.4854.06FF.7A8F'],
        ])), 'cadastro_pf')['itens'])->keyBy('label')->get('Código de controle')['valor'])
        ->toBe('E585.4854.06FF.7A8F')
        ->and(collect($quitacao['itens'])->keyBy('label')->get('Domicílio eleitoral')['valor'])
        ->toContain('Dourados')
        ->and($mandado['listas'][0]['linhas'][0])->toContain('Mandado: M-1')
        ->and($mandado['listas'][0]['linhas'][0])->toContain('Processo: P-1');
});

it('monta blocos das novas fontes públicas com registros e paginação', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'tcu_cni_inidoneo' => [
            'status' => 'Positiva',
            'certidao_codigo' => 'CNI-1',
            'total_processos' => 1,
            'processos' => [[
                'processo' => '1111111-11.1111.1.11.1111',
                'acordao' => '111/2026',
            ]],
        ],
        'inpi_marcas_titular' => [
            'status' => 'Positiva',
            'total_registros' => 8,
            'pagina_atual' => 1,
            'total_paginas' => 3,
            'tem_mais_paginas' => true,
            'registros' => [[
                'numero' => '123',
                'marca' => 'OficialData',
                'situacao' => 'Registro em vigor',
            ]],
        ],
        'bcb_valores_receber' => [
            'status' => 'Positiva',
            'possui_valores_receber' => true,
            'mensagem' => 'Há valores a receber.',
        ],
    ]));

    $tcu = bloco($blocos, 'tcu_cni_inidoneo');
    $inpi = bloco($blocos, 'inpi_marcas_titular');
    $bcb = bloco($blocos, 'bcb_valores_receber');

    expect($tcu['listas'][0]['linhas'][0])->toContain('Acórdão: 111/2026')
        ->and($inpi['listas'][0]['linhas'][0])->toContain('Marca: OficialData')
        ->and($inpi['nota'])->toContain('somente os registros recebidos')
        ->and(collect($bcb['itens'])->keyBy('label')->get('Possui valores a receber')['valor'])
        ->toBe('Sim');
});

/**
 * 🔴 Lote 628, o primeiro BCB positivo da base: o card saía com o acento teal de "fonte entregue"
 * — lido como verde — sobre um CPF com valores parados no Banco Central, e a linha "Situação
 * informada: Positiva" deixava o leitor adivinhar o que "positiva" queria dizer.
 */
it('BCB com valores a receber acende em vermelho; sem valores não ganha veredito', function () {
    $presenter = new ResultadoDetalhePresenter;

    $com = bloco($presenter->blocos(resultadoComDados([
        'bcb_valores_receber' => [
            'status' => 'Positiva',
            'possui_valores_receber' => true,
            'nada_consta' => false,
            'mensagem' => 'O CPF pesquisado tem valores a receber.',
        ],
    ])), 'bcb_valores_receber');

    $sem = bloco($presenter->blocos(resultadoComDados([
        'bcb_valores_receber' => [
            'status' => 'Negativa',
            'possui_valores_receber' => false,
            'nada_consta' => true,
        ],
    ])), 'bcb_valores_receber');

    expect($com['badge'])->toBe(['label' => 'Valores a receber', 'hex' => \App\Support\CertidaoBadge::HEX_IRREGULAR])
        ->and(collect($com['itens'])->pluck('label')->all())->not->toContain('Situação informada')
        ->and(collect($com['itens'])->keyBy('label')->get('Possui valores a receber')['valor'])->toBe('Sim')
        ->and($sem['badge'])->toBeNull()
        ->and(collect($sem['itens'])->pluck('label')->all())->not->toContain('Situação informada')
        ->and(collect($sem['itens'])->keyBy('label')->get('Possui valores a receber')['valor'])->toBe('Não');
});

it('renderiza todas as fontes SP em 200 611 e 612 com comprovante arquivado', function () {
    $fontesLista = [
        'sit_trabalho_escravo',
        'pref_sp_divida_ativa',
        'pref_sp_cadin',
        'mp_sp_inquerito_civil',
        'pge_sp_divida_ativa',
        'carf_processo',
        'comprot_processo',
        'cade_processos',
        'cvm_processo_administrativo',
        'cnj_seeu_processos',
        'ofac_sancoes',
        'onu_sancoes',
        'icij_offshore_leaks',
    ];
    $dados = array_fill_keys($fontesLista, [
        'status' => 'Negativa',
        'nada_consta' => true,
        'total_registros' => 0,
        'registros' => [],
        'mensagem' => 'Nada consta para este documento.',
    ]);
    $dados['mte_certidao_debitos'] = [
        'status' => 'Negativa',
        'certidao_codigo' => 'MTE-1',
        'conseguiu_emitir' => true,
    ];
    $dados['pge_sp_cndt'] = [
        'status' => 'Negativa',
        'certidao_codigo' => 'PGE-1',
        'conseguiu_emitir' => true,
    ];
    $dados['sit_trabalho_escravo'] = [
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 1,
        'registros' => [[
            'nome' => 'EMPREGADOR EXEMPLO',
            'ano_acao' => '2025',
            'trabalhadores_envolvidos' => 3,
        ]],
        'mensagem' => 'Consta um registro.',
    ];
    $dados['mp_sp_inquerito_civil'] = [
        'status' => 'INDETERMINADO',
        'mensagem' => 'A origem não conseguiu concluir a consulta.',
    ];
    $dados['pref_sp_cadin']['comprovante'] = 'https://origem.example/cadin';
    $dados['pref_sp_cadin']['comprovante_arquivo'] = 'comprovantes/1/2026/07/cadin.pdf';

    $resultado = resultadoComDados($dados);
    $resultado->id = 321;
    $presenter = new ResultadoDetalhePresenter;
    $blocos = $presenter->blocos($resultado);

    foreach (array_merge(['mte_certidao_debitos'], $fontesLista, ['pge_sp_cndt']) as $chave) {
        expect(bloco($blocos, $chave))->not->toBeNull();
    }

    expect(bloco($blocos, 'sit_trabalho_escravo')['badge']['label'])->toBe('Irregular')
        ->and(bloco($blocos, 'sit_trabalho_escravo')['listas'][0]['linhas'][0])
        ->toContain('EMPREGADOR EXEMPLO')
        ->and(bloco($blocos, 'mp_sp_inquerito_civil')['badge']['label'])->toBe('Indeterminada')
        ->and(bloco($blocos, 'pref_sp_cadin')['badge']['label'])->toBe('Regular')
        ->and(bloco($blocos, 'pref_sp_cadin')['comprovante_url'])
        ->toBe(route('app.consulta.comprovante', [321, 'pref_sp_cadin']));

    $strip = collect($presenter->certidoes($resultado, array_keys($dados)));
    expect($strip->firstWhere('chave', 'sit_trabalho_escravo')['sigla'])->toBe('SIT')
        ->and($strip->firstWhere('chave', 'pref_sp_cadin')['label'])->toBe('Regular')
        ->and($strip->firstWhere('chave', 'mp_sp_inquerito_civil')['label'])->toBe('Indeterminada');
});

it('mostra falha de integração das fontes SP com o nome do órgão oficial', function () {
    $resultado = resultadoComDados([
        '_fontes_erro' => [
            'comprot_processo' => [
                'codigo' => 615,
                'origem' => 'integracao',
                'status' => 'retry',
                'tentativas' => 2,
            ],
        ],
    ]);

    $bloco = bloco(
        (new ResultadoDetalhePresenter)->blocos($resultado, ['comprot_processo']),
        'comprot_processo',
    );

    expect($bloco['badge']['label'])->toBe('Órgão fora do ar')
        ->and($bloco['mensagem'])->toContain('COMPROT')
        ->and($bloco['mensagem'])->toContain('não no OficialData');
});

it('monta blocos de certidões com código, validade e mensagem oficial', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'cnd_federal' => [
            'status' => 'Positiva com efeitos de negativa',
            'mensagem' => 'CERTIDÃO POSITIVA COM EFEITOS DE NEGATIVA',
            'certidao_codigo' => 'A3E5.6BE2',
            'emissao_data' => '19/05/2026',
            'data_validade' => '15/11/2026',
            'debitos_rfb' => true,
            'debitos_pgfn' => false,
            'conseguiu_emitir' => true,
        ],
    ]));

    $b = bloco($blocos, 'cnd_federal');
    expect($b)->not->toBeNull();
    expect($b['badge']['label'])->toBe('Regular'); // Positiva com efeitos = regular
    expect($b['mensagem'])->toContain('CERTIDÃO POSITIVA');

    $itens = collect($b['itens'])->keyBy('label');
    expect($itens->get('Certidão nº')['valor'])->toBe('A3E5.6BE2');
    expect($itens->get('Validade')['valor'])->toBe('15/11/2026');
});

it('inclui CND Estadual e SINTEGRA que hoje não aparecem na tabela', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'cnd_estadual' => ['status' => 'Negativa', 'certidao_codigo' => '573628/2026', 'data_validade' => '04/08/2026'],
        'sintegra' => ['situacao' => 'HABILITADO', 'inscricao_estadual' => '28.368.441-0', 'atividade_economica' => 'C3314702'],
    ]));

    $est = bloco($blocos, 'cnd_estadual');
    expect($est)->not->toBeNull();
    expect($est['badge']['label'])->toBe('Regular');

    $sin = bloco($blocos, 'sintegra');
    expect($sin)->not->toBeNull();
    $itens = collect($sin['itens'])->keyBy('label');
    expect($itens->get('Inscrição estadual')['valor'])->toBe('28.368.441-0');
});

it('compõe linha-resumo para FGTS e SINTEGRA, que não trazem frase do provedor', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'endereco' => ['uf' => 'MS'],
        'crf_fgts' => ['status' => 'REGULAR', 'data_validade' => '16/07/2026'],
        'sintegra' => ['situacao' => 'HABILITADO', 'inscricao_estadual' => '28.337.553-1', 'uf' => null],
    ]));

    $fgts = bloco($blocos, 'crf_fgts');
    expect($fgts['mensagem'])->toContain('regular perante o FGTS');
    expect($fgts['mensagem'])->toContain('16/07/2026');

    $sin = bloco($blocos, 'sintegra');
    expect($sin['mensagem'])->toBe('Contribuinte HABILITADO no cadastro SINTEGRA-MS (IE 28.337.553-1).');
});

it('🔴 SINTEGRA sem cadastro na UF diz "Sem IE", não "Não encontrada" (lote 947)', function () {
    // A SEFAZ-SC respondeu que o CNPJ não tem IE lá — empresa de serviço, fora do ICMS. Isso é
    // resposta, não falha: "Não encontrada" + "Verifique o dado informado" da origem fazia o
    // usuário procurar o parâmetro errado.
    $resultado = resultadoComDados([
        'endereco' => ['uf' => 'SC'],
        '_alvo_contexto' => ['uf' => 'SC', 'tipo_pessoa' => 'PJ'],
        'sintegra' => [
            'situacao' => 'NAO_ENCONTRADA',
            'mensagem' => 'A consulta não retornou dados no site ou aplicativo de origem no qual a automação '
                .'foi executada. Não existe registro de Inscrição Estadual na Secretaria de Estado da Fazenda '
                .'de Santa Catarina para CNPJ 26.427.482/0001-54.',
        ],
    ]);
    $presenter = new ResultadoDetalhePresenter;

    $sin = bloco($presenter->blocos($resultado, ['sintegra']), 'sintegra');
    expect($sin['badge']['label'])->toBe('Sem IE')
        ->and(collect($sin['itens'])->keyBy('label')->get('Situação')['valor'])->toBe('Sem inscrição estadual')
        ->and($sin['mensagem'])->toBe('Este CNPJ não tem inscrição estadual em SC: não é contribuinte de ICMS '
            .'nesse estado, o que é comum em prestador de serviço.');

    $chip = collect($presenter->certidoes($resultado, ['sintegra']))->firstWhere('chave', 'sintegra');
    expect($chip['label'])->toBe('Sem IE');
});

it('FGTS irregular ganha linha-resumo de pendência', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'crf_fgts' => ['status' => 'IRREGULAR'],
    ]));

    $fgts = bloco($blocos, 'crf_fgts');
    expect($fgts['mensagem'])->toContain('sem Certificado de Regularidade');
});

it('completa a UF da CND Estadual a partir do endereço quando a resposta vem sem UF', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'endereco' => ['uf' => 'MS'],
        'cnd_estadual' => ['uf' => null, 'status' => 'Negativa', 'certidao_codigo' => '573628/2026'],
    ]));

    $est = bloco($blocos, 'cnd_estadual');
    expect($est['titulo'])->toBe('CND Estadual (SEFAZ-MS)');
    $itens = collect($est['itens'])->keyBy('label');
    expect($itens->get('UF')['valor'])->toBe('MS');
});

it('mostra CND Municipal INDISPONIVEL com mensagem em vez de sumir', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'cnd_municipal' => ['status' => 'INDISPONIVEL', 'mensagem' => 'CND Municipal não disponível para DOURADOS/MS.'],
    ]));

    $b = bloco($blocos, 'cnd_municipal');
    expect($b)->not->toBeNull();
    expect($b['badge']['label'])->toBe('Indisponível');
    expect($b['mensagem'])->toContain('DOURADOS/MS');
});

it('não cria bloco para fonte ausente', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'situacao_cadastral' => 'ATIVA',
    ]));

    expect(bloco($blocos, 'cndt'))->toBeNull();
    expect(bloco($blocos, 'sintegra'))->toBeNull();
});

it('gera resumo textual com situação cadastral e regularidade quando tudo OK', function () {
    $texto = (new ResultadoDetalhePresenter)->resumoTextual(resultadoComDados([
        'razao_social' => 'ACME LTDA',
        'situacao_cadastral' => 'ATIVA',
        'regime_tributario' => 'Simples Nacional',
        'cnd_federal' => ['status' => 'Negativa'],
        'cndt' => ['status' => 'Negativa'],
    ]));

    expect($texto)->toContain('ATIVA');
    expect(mb_strtolower($texto))->toContain('regular');
});

it('gera resumo textual sinalizando pendências e inatividade', function () {
    $texto = (new ResultadoDetalhePresenter)->resumoTextual(resultadoComDados([
        'situacao_cadastral' => 'BAIXADA',
        'cnd_federal' => ['status' => 'Positiva'],
    ]));

    $low = mb_strtolower($texto);
    expect($low)->toContain('baixada');
    expect($low)->toContain('pend'); // pendência/pendências
});

it('agrega a análise do lote por fonte e por CNPJ', function () {
    $presenter = new ResultadoDetalhePresenter;

    $rows = [
        ['detalhe_blocos' => $presenter->blocos(resultadoComDados([
            'situacao_cadastral' => 'ATIVA',
            'cnd_federal' => ['status' => 'Negativa'],
            'cndt' => ['status' => 'Negativa'],
        ]))],
        ['detalhe_blocos' => $presenter->blocos(resultadoComDados([
            'situacao_cadastral' => 'ATIVA',
            'cnd_federal' => ['status' => 'Positiva'],
            'cndt' => ['status' => 'Negativa'],
        ]))],
    ];

    $analise = $presenter->analiseLote($rows);

    expect($analise['total'])->toBe(2);

    $cndFederal = collect($analise['por_fonte'])->firstWhere('chave', 'cnd_federal');
    expect($cndFederal['regular'])->toBe(1);
    expect($cndFederal['atencao'])->toBe(1);

    expect($analise['cnpjs']['regular'])->toBe(1);
    expect($analise['cnpjs']['pendencia'])->toBe(1);
    expect($analise['texto'])->toBeString()->not->toBe('');
});

it('ordena cadastro primeiro e mantém ordem canônica das fontes', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'sintegra' => ['situacao' => 'Habilitado'],
        'cnd_federal' => ['status' => 'Negativa'],
        'razao_social' => 'ACME',
        'situacao_cadastral' => 'ATIVA',
    ]));

    $chaves = array_column($blocos, 'chave');
    expect($chaves[0])->toBe('cadastro');
    expect(array_search('cnd_federal', $chaves, true))->toBeLessThan(array_search('sintegra', $chaves, true));
});

// ── Strip de certidões (coluna agrupada) + estado "Falhou" ───────────────────

it('certidoes() classifica fontes presentes com sigla e badge', function () {
    $certs = (new ResultadoDetalhePresenter)->certidoes(resultadoComDados([
        'cnd_federal' => ['status' => 'Negativa'],
        'crf_fgts' => ['status' => 'Regular'],
        'cndt' => ['status' => 'Positiva'],
    ]), ['cnd_federal', 'crf_fgts', 'cndt']);

    $fed = collect($certs)->firstWhere('chave', 'cnd_federal');
    expect($fed['sigla'])->toBe('FED');
    expect($fed['hex'])->toBe(\App\Support\CertidaoBadge::HEX_REGULAR);
    expect($fed['estado'])->toBe('regular');

    $cndt = collect($certs)->firstWhere('chave', 'cndt');
    expect($cndt['hex'])->toBe(\App\Support\CertidaoBadge::HEX_IRREGULAR);
});

it('certidoes() separa "não consultada" (sem marcador) de erro do provedor (com marcador)', function () {
    // Semântica da migração escada→à la carte (4664d05): ESPERADA e ausente SEM `_fontes_erro`
    // não é falha — é consulta que nunca foi pedida. A tela de seleção passa "todas as consultas
    // possíveis" como esperadas, então tratar ausência como erro pintaria de vermelho tudo que o
    // usuário simplesmente não comprou.
    $naoConsultada = (new ResultadoDetalhePresenter)->certidoes(resultadoComDados([
        'crf_fgts' => ['status' => 'Regular'],
    ]), ['cnd_federal', 'crf_fgts']);

    $fed = collect($naoConsultada)->firstWhere('chave', 'cnd_federal');
    expect($fed)->not->toBeNull();
    expect($fed['estado'])->toBe('neutro');
    expect($fed['label'])->toBe('Não consultada');

    // COM marcador de erro (a fonte foi pedida e o provedor falhou) segue erro de integração.
    $comErro = (new ResultadoDetalhePresenter)->certidoes(resultadoComDados([
        'crf_fgts' => ['status' => 'Regular'],
        '_fontes_erro' => ['cnd_federal' => 'integracao'],
    ]), ['cnd_federal', 'crf_fgts']);

    $fed = collect($comErro)->firstWhere('chave', 'cnd_federal');
    expect($fed['estado'])->toBe('erro_integracao');
    expect($fed['label'])->toBe('Erro com o site de consultas do provedor');
    expect($fed['hex'])->toBe(\App\Support\CertidaoBadge::HEX_FALHOU);
    expect($fed['descricao'])->toBeString()->not->toBe('');
});

it('608 (dados recusados pela origem) tem label e orientação próprios, não "refaça"', function () {
    // Antecedentes PF: a origem recusa nome/mãe/nascimento que não batem com o cadastro do CPF.
    // 608 é billable e falha igual até corrigir o dado — a orientação não pode ser "tente de novo"
    // (lote 264: três 608 seguidos no mesmo CPF).
    $certs = (new ResultadoDetalhePresenter)->certidoes(resultadoComDados([
        'crf_fgts' => ['status' => 'Regular'],
        '_fontes_erro' => [
            'antecedentes_pf' => ['codigo' => 608, 'origem' => 'integracao', 'status' => 'erro_participante', 'tentativas' => 0],
        ],
    ]), ['antecedentes_pf', 'crf_fgts']);

    $ant = collect($certs)->firstWhere('chave', 'antecedentes_pf');
    expect($ant['label'])->toBe('Dados recusados pela origem')
        ->and($ant['estado'])->toBe('erro_integracao')
        ->and($ant['descricao'])->toContain('cadastro oficial');
});

it('certidoes() separa "Erro interno" quando o marcador _fontes_erro aponta interno', function () {
    $certs = (new ResultadoDetalhePresenter)->certidoes(resultadoComDados([
        'crf_fgts' => ['status' => 'Regular'],
        '_fontes_erro' => ['cnd_federal' => 'interno'],
    ]), ['cnd_federal', 'crf_fgts']);

    $fed = collect($certs)->firstWhere('chave', 'cnd_federal');
    expect($fed['estado'])->toBe('erro_interno');
    expect($fed['label'])->toBe('Erro interno');
    expect($fed['hex'])->toBe(\App\Support\CertidaoBadge::HEX_ERRO_INTERNO);
});

it('certidoes() omite fonte fora do plano e ausente', function () {
    $certs = (new ResultadoDetalhePresenter)->certidoes(resultadoComDados([
        'cnd_federal' => ['status' => 'Negativa'],
    ]), ['cnd_federal']); // plano só inclui federal

    $chaves = array_column($certs, 'chave');
    expect($chaves)->toContain('cnd_federal');
    expect($chaves)->not->toContain('cnd_estadual');
    expect($chaves)->not->toContain('sintegra');
});

it('blocos() injeta placeholder "Falhou" só com marcador de erro; sem ele é "não consultada"', function () {
    $presenter = new ResultadoDetalhePresenter;
    $dados = ['situacao_cadastral' => 'ATIVA', 'crf_fgts' => ['status' => 'Regular']];

    // Esperada + ausente + COM `_fontes_erro` → placeholder de falha.
    $comErro = $presenter->blocos(
        resultadoComDados($dados + ['_fontes_erro' => ['cnd_federal' => 'integracao']]),
        ['cnd_federal', 'crf_fgts']
    );
    $fed = bloco($comErro, 'cnd_federal');
    expect($fed)->not->toBeNull();
    expect($fed['badge']['label'])->toBe('Erro com o site de consultas do provedor');

    // Sem marcador → card neutro "não consultada" (a fonte nunca chegou a ser pedida).
    $semErro = $presenter->blocos(resultadoComDados($dados), ['cnd_federal', 'crf_fgts']);
    expect(bloco($semErro, 'cnd_federal'))->not->toBeNull();

    // back-compat: sem esperadas não inventa bloco nenhum
    $semEsperadas = $presenter->blocos(resultadoComDados($dados));
    expect(bloco($semEsperadas, 'cnd_federal'))->toBeNull();
});

it('analiseLote conta fonte que falhou no bucket falha (distinto de não consultado)', function () {
    $presenter = new ResultadoDetalhePresenter;
    $rows = [
        ['detalhe_blocos' => $presenter->blocos(resultadoComDados([
            'situacao_cadastral' => 'ATIVA',
            'crf_fgts' => ['status' => 'Regular'],
            // O marcador é o que distingue FALHA de "nunca consultada" — sem ele o bucket certo
            // passa a ser `neutro` (semântica da migração à la carte).
            '_fontes_erro' => ['cnd_federal' => 'integracao'],
        ]), ['cnd_federal', 'crf_fgts'])],
    ];

    $analise = $presenter->analiseLote($rows);
    $fed = collect($analise['por_fonte'])->firstWhere('chave', 'cnd_federal');
    expect($fed)->not->toBeNull();
    expect($fed['falha'])->toBe(1);
    expect($fed['neutro'])->toBe(0);
    expect($analise['falhas'])->toBe(1);
});

it('analiseLote cobre fonte de DADO: entra em por_fonte e não vira "sem fontes de regularidade"', function () {
    // Regressão do lote 275 (2026-07-30): lote comprado só de JUCESP exibia a "Análise da Consulta"
    // vazia e a frase "1 sem fontes de regularidade" — a fonte paga não aparecia em nenhum resumo.
    $presenter = new ResultadoDetalhePresenter;
    $rows = [
        ['detalhe_blocos' => $presenter->blocos(resultadoComDados([
            'jucesp_ficha' => [
                'status_consulta' => 'SUCESSO',
                'identificadores' => ['nire' => '35219661994'],
                'dados' => ['tipo_societario' => 'SOCIEDADE LIMITADA'],
            ],
        ]), ['jucesp_ficha'])],
    ];

    $analise = $presenter->analiseLote($rows);
    $jucesp = collect($analise['por_fonte'])->firstWhere('chave', 'jucesp_ficha');

    expect($jucesp)->not->toBeNull();
    expect($jucesp['dados'])->toBe(1);
    // Fonte cadastral NÃO afirma regularidade: nem "regular" nem "não consultada".
    expect($jucesp['regular'])->toBe(0);
    expect($jucesp['neutro'])->toBe(0);
    expect($analise['cnpjs']['dados'])->toBe(1);
    expect($analise['cnpjs']['sem_info'])->toBe(0);
    expect($analise['texto'])->toContain('dados cadastrais');
});

it('JUCESP que não emitiu a ficha NÃO vira veredito de regularidade', function () {
    // `status_consulta = INDETERMINADO` é o retorno MAJORITÁRIO da JUCESP (a Junta acha a empresa e
    // só emite a ficha endereçada por NIRE — 3 de 4 CNPJs medidos em 2026-07-30). Roteá-lo para o
    // bucket `indeterminado` fazia o lote anunciar "1 indeterminado": veredito de regularidade
    // saindo de uma consulta cadastral, exatamente o que o bucket `dados` existe para evitar.
    $presenter = new ResultadoDetalhePresenter;
    $rows = [
        ['detalhe_blocos' => $presenter->blocos(resultadoComDados([
            'jucesp_ficha' => [
                'status_consulta' => 'INDETERMINADO',
                'identificadores' => ['nome' => 'ACME LTDA', 'nire' => '35300000001'],
                'mensagem' => 'A JUCESP localizou a empresa mas não emitiu a ficha cadastral.',
            ],
        ]), ['jucesp_ficha'])],
    ];

    $analise = $presenter->analiseLote($rows);

    expect($analise['cnpjs']['indeterminado'])->toBe(0);
    expect($analise['cnpjs']['dados'])->toBe(1);
    expect($analise['texto'])->not->toContain('indeterminado');
    // Na tabela por fonte ela aparece como consultada — rodou, foi cobrada e entregou os NIREs.
    $jucesp = collect($analise['por_fonte'])->firstWhere('chave', 'jucesp_ficha');
    expect($jucesp['dados'])->toBe(1);
    expect($jucesp['indeterminado'])->toBe(0);
});

it('fonte de dado PEDIDA que falhou aparece na fita, não desaparece', function () {
    // Espelho do ramo que já existia para certidão. Sem ele, fonte cadastral paga que voltou com
    // erro de integração deixava a coluna da linha VAZIA — a falha silenciosa que a fita corrige.
    $presenter = new ResultadoDetalhePresenter;

    $comErro = $presenter->certidoes(
        resultadoComDados(['situacao_cadastral' => 'ATIVA', '_fontes_erro' => ['jucesp_ficha' => 'integracao']]),
        ['jucesp_ficha'],
    );
    expect($comErro)->toHaveCount(1);
    expect($comErro[0]['chave'])->toBe('jucesp_ficha');
    // O chip perdeu o glifo (cor + tooltip carregam o estado). O que precisa continuar distinguindo
    // falha de "não consultada" é o `estado` e o TEXTO — que agora sai pronto do presenter, igual
    // para as duas telas, e alimenta também o `aria-label`.
    expect($comErro[0]['estado'])->toBe('erro_integracao')
        ->and($comErro[0]['tooltip'])->toContain('Erro com o site de consultas do provedor')
        ->and($comErro[0]['tooltip'])->toContain('Refaça a consulta.');

    // Pedida e simplesmente ausente (lote interrompido): neutra, não falha.
    $semErro = $presenter->certidoes(
        resultadoComDados(['situacao_cadastral' => 'ATIVA']),
        ['jucesp_ficha'],
    );
    expect($semErro)->toHaveCount(1);
    expect($semErro[0]['label'])->toBe('Não consultada');

    // Não pedida e ausente: nada na fita (não poluir a linha com fonte fora do lote).
    expect($presenter->certidoes(resultadoComDados(['situacao_cadastral' => 'ATIVA']), []))->toBe([]);
});

it('sócio PJ com cpf vazio mantém o CNPJ na linha', function () {
    // A origem emite a chave `cpf` mesmo em sócio PJ, com string vazia: `??` não caía para o CNPJ e
    // o documento do sócio — campo pago — sumia da linha.
    $presenter = new ResultadoDetalhePresenter;
    $metodo = new ReflectionMethod($presenter, 'linhaSocio');
    $metodo->setAccessible(true);

    expect($metodo->invoke($presenter, [
        'nome' => 'HOLDING X', 'cpf' => '', 'cnpj' => '12.345.678/0001-99', 'situacao' => 'SÓCIO',
    ]))->toBe('Nome: HOLDING X · CNPJ: 12.345.678/0001-99 · Cargo: SÓCIO');

    expect($metodo->invoke($presenter, [
        'nome' => 'HOLDING X', 'cnpj' => '12.345.678/0001-99',
    ]))->toBe('Nome: HOLDING X · CNPJ: 12.345.678/0001-99');

    // PF continua rotulada como CPF mesmo com a chave `cnpj` presente e vazia.
    expect($metodo->invoke($presenter, [
        'nome' => 'ALAMY', 'cpf' => '532.796.388-87', 'cnpj' => '',
    ]))->toBe('Nome: ALAMY · CPF: 532.796.388-87');
});

it('analiseLote não conta como consultada a fonte de dado que ficou INDISPONIVEL', function () {
    // Gate de saúde da origem: não rodou, não cobrou — não pode virar "consultada" no resumo.
    $presenter = new ResultadoDetalhePresenter;
    $rows = [
        ['detalhe_blocos' => $presenter->blocos(resultadoComDados([
            'anvisa_empresa' => ['status_consulta' => 'INDISPONIVEL'],
        ]), ['anvisa_empresa'])],
    ];

    $analise = $presenter->analiseLote($rows);
    $anvisa = collect($analise['por_fonte'])->firstWhere('chave', 'anvisa_empresa');

    expect($anvisa['dados'])->toBe(0);
    expect($anvisa['neutro'])->toBe(1);
    expect($analise['cnpjs']['sem_info'])->toBe(1);
});

it('sócio da JUCESP vira linha legível, não dump do registro', function () {
    // O textoRegistro() genérico serializava o registro ("cpf: ...; nome: ...; assina: Sim") justo
    // no dado mais caro do card. E a moeda "$" da participação é REAL, não dólar.
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'jucesp_ficha' => [
            'status_consulta' => 'SUCESSO',
            'participantes' => [[
                'nome' => 'ALAMY CANDIDO DE PAULA',
                'cpf' => '532.796.388-87',
                'situacao' => 'CARGO DE SÓCIO E ADMINISTRADOR',
                'participacao' => ['moeda' => '$', 'valor' => 9999],
                'assina' => true,
                'rg_rne' => '3048006',
            ]],
            'documentos' => ['autenticidade' => '296974469', 'autenticidade_datahora' => '30/07/2026 02:31:42'],
            'dados' => ['endereco' => ['logradouro' => 'RUA X', 'numero' => '690', 'municipio' => 'OSASCO', 'uf' => 'SP']],
        ],
    ]), ['jucesp_ficha']);

    $bloco = bloco($blocos, 'jucesp_ficha');
    $quadro = collect($bloco['listas'])->firstWhere('titulo', 'Quadro societário');

    // `Dinheiro::brl` usa NBSP entre "R$" e o número — montar a esperada com o helper, não à mão.
    expect($quadro['linhas'][0])->toBe(
        'Nome: ALAMY CANDIDO DE PAULA · CPF: 532.796.388-87 · Cargo: CARGO DE SÓCIO E ADMINISTRADOR'
        .' · Participação: '.\App\Support\Dinheiro::brl(9999.0).' · Assina pela empresa: Sim · RG/RNE: 3048006'
    );

    $itens = collect($bloco['itens'])->pluck('valor', 'label');
    // `documentos` é MAPA: virou item rotulado, não 3 valores soltos numa lista.
    expect($itens['Autenticidade'])->toBe('296974469');
    expect($itens['Endereço'])->toBe('RUA X, 690')->and($itens['Cidade'])->toBe('OSASCO/SP');
});

// ── Certidão "sem emissão" (fonte recusou emitir online) ─────────────────────

it('certidão estadual sem emissão vira Indeterminada com nota didática e situação honesta', function () {
    // Caso real (SEFAZ-MS): status "Positiva" derivado de conseguiu_emitir=false, sem nº/data.
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'endereco' => ['uf' => 'MS'],
        'cnd_estadual' => [
            'uf' => null, 'status' => 'Positiva', 'conseguiu_emitir' => false,
            'certidao_codigo' => null, 'emissao_data' => null,
            'mensagem' => 'Não foi possível a emissão da sua Certidão Negativa.',
        ],
    ]));

    $est = bloco($blocos, 'cnd_estadual');
    expect($est['badge']['label'])->toBe('Indeterminada');
    expect($est['nota'])->toContain('SEFAZ-MS');
    expect($est['nota'])->toContain('não comprova irregularidade');
    $situacao = collect($est['itens'])->firstWhere('label', 'Situação informada');
    expect($situacao['valor'])->toBe('Sem emissão online');
});

it('certidão Positiva EMITIDA segue Irregular, sem nota de sem-emissão', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'cnd_estadual' => [
            'status' => 'Positiva', 'conseguiu_emitir' => false,
            'certidao_codigo' => '2026/123', 'emissao_data' => '02/07/2026',
        ],
    ]));

    $est = bloco($blocos, 'cnd_estadual');
    expect($est['badge']['label'])->toBe('Irregular');
    expect($est['nota'])->toBeNull();
    $situacao = collect($est['itens'])->firstWhere('label', 'Situação informada');
    expect($situacao['valor'])->toBe('Positiva');
});

it('renderiza as certidões judiciais TJRJ/TRF3 no detalhe (não some por ORDEM desatualizada)', function () {
    // Regressão: certidao_tjrj/trf3 foram ligadas mas faltavam em ORDEM → o detalhe mostrava só o
    // cadastro grátis, escondendo a certidão paga. Toda certidão liberada tem que aparecer.
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'razao_social' => 'ACME',
        'certidao_tjms' => ['status' => 'Em andamento', 'mensagem' => 'Solicitada ao TJRJ.'],
        'certidao_trf3' => ['status' => 'Negativa', 'nada_consta' => true],
    ]));

    expect(bloco($blocos, 'certidao_tjms'))->not->toBeNull()
        ->and(bloco($blocos, 'certidao_tjms')['badge']['label'])->toBe('Em andamento')
        ->and(bloco($blocos, 'certidao_trf3'))->not->toBeNull();
});

it('INPI não fala o vocabulário de certidão: marca é ativo, não regularidade', function () {
    // 🔴 `inpi_marcas_titular` mora em SIGLAS (não em SIGLAS_DADOS) e por isso caía no loop das
    // certidões: `CertidaoBadge` lê `status: "Negativa"` como REGULAR e `"Positiva"` como
    // IRREGULAR. O titular sem marca nenhuma saía carimbado "Regular" (resultado 1298 em prod) e
    // o titular COM marcas — o achado que o cliente pagou para obter — saía "Irregular" em
    // vermelho. Achar aqui é o produto; a pergunta é *tem ou não tem*.
    $presenter = new ResultadoDetalhePresenter;

    $vazio = resultadoComDados([
        'inpi_marcas_titular' => [
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'mensagem' => 'Nenhuma marca encontrada para este titular.',
        ],
    ]);

    $chipVazio = collect($presenter->certidoes($vazio, ['inpi_marcas_titular']))
        ->firstWhere('chave', 'inpi_marcas_titular');
    $blocoVazio = collect($presenter->blocos($vazio, ['inpi_marcas_titular']))
        ->firstWhere('chave', 'inpi_marcas_titular');

    expect($chipVazio['label'])->toBe('Nenhuma marca');
    expect($chipVazio['estado'])->toBe('neutro');
    expect($blocoVazio['badge'])->toBeNull();

    $comMarcas = resultadoComDados([
        'inpi_marcas_titular' => [
            'status' => 'Positiva',
            'nada_consta' => false,
            'total_registros' => 3,
            'registros' => [['marca' => 'ACME'], ['marca' => 'ACME PRO'], ['marca' => 'ACME MAX']],
            'mensagem' => 'Foram encontrados 3 processo(s) de marca; exibindo a página 1 de 1.',
        ],
    ]);

    $chipAchou = collect($presenter->certidoes($comMarcas, ['inpi_marcas_titular']))
        ->firstWhere('chave', 'inpi_marcas_titular');
    $blocoAchou = collect($presenter->blocos($comMarcas, ['inpi_marcas_titular']))
        ->firstWhere('chave', 'inpi_marcas_titular');

    expect($chipAchou['label'])->toBe('3 marcas');
    // Verde no achado, jamais o vermelho de irregular.
    expect($chipAchou['hex'])->toBe('#047857');
    expect($blocoAchou['badge'])->toBeNull();
});

/**
 * 620 parcial do FGTS (lote 450): a Caixa respondeu com DOIS vereditos que divergem entre si.
 * Antes, o card só dizia "Sem emissão online" — o cliente pagava e via menos do que o PDF anexado
 * ao mesmo resultado já mostrava. Ver CrfFgtsFonte::blocoSituacaoEmpregador.
 */
it('mostra as situações PGFN e FGTS lidas do 620 parcial da Caixa', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'crf_fgts' => [
            'status' => 'INDETERMINADO',
            'situacao_pgfn' => 'Regular',
            'situacao_fgts' => 'Impedimentos na CAIXA',
            'mensagem' => 'A empresa abaixo identificada está REGULAR na Procuradoria-Geral da Fazenda Nacional - PGFN.',
        ],
    ]));

    $itens = collect(bloco($blocos, 'crf_fgts')['itens'])->keyBy('label');

    expect($itens->get('Situação informada')['valor'])->toBe('Sem emissão online');
    expect($itens->get('Situação na PGFN')['valor'])->toBe('Regular');
    expect($itens->get('Situação no FGTS')['valor'])->toBe('Impedimentos na CAIXA');
});

it('não inventa linha de situação no FGTS regular, que não tem os campos', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'crf_fgts' => ['status' => 'Regular', 'data_validade' => '16/07/2026'],
    ]));

    $labels = collect(bloco($blocos, 'crf_fgts')['itens'])->pluck('label');

    expect($labels)->not->toContain('Situação na PGFN');
    expect($labels)->not->toContain('Situação no FGTS');
});

it('🔴 SINTEGRA e CND Estadual mostram a UF CONSULTADA e avisam quando não é a sede da Receita (lote 930)', function () {
    // O card exibia "UF SC" — o endereço da Receita — numa consulta feita em MS. O cliente lia que
    // o SINTEGRA de SC não tinha cadastro, e a CND "Negativa" da SEFAZ-MS passava por certidão da sede.
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'endereco' => ['uf' => 'SC', 'municipio' => 'ITAJAI'],
        '_alvo_contexto' => ['uf' => 'MS', 'municipio' => 'Dourados'],
        'sintegra' => ['situacao' => 'NAO_ENCONTRADA', 'mensagem' => 'Nenhum cadastro encontrado.'],
        'cnd_estadual' => ['status' => 'Negativa', 'uf' => null, 'certidao_codigo' => '225050/2026'],
    ]));

    $sin = bloco($blocos, 'sintegra');
    expect(collect($sin['itens'])->keyBy('label')->get('UF')['valor'])->toBe('MS');
    $avisoSintegra = collect($sin['ressalvas_leitura'] ?? [])->pluck('texto')->implode(' ');
    expect($avisoSintegra)->toContain('MS')->toContain('SC');

    $est = bloco($blocos, 'cnd_estadual');
    expect(collect($est['itens'])->keyBy('label')->get('UF')['valor'])->toBe('MS');
    expect(collect($est['ressalvas_leitura'] ?? [])->pluck('texto')->implode(' '))->toContain('SC');
});

it('sem divergência entre o local consultado e a sede, o card não ganha aviso de local', function () {
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'endereco' => ['uf' => 'SC', 'municipio' => 'ITAJAI'],
        '_alvo_contexto' => ['uf' => 'SC', 'municipio' => 'ITAJAI'],
        'sintegra' => ['situacao' => 'NAO_ENCONTRADA'],
    ]));

    expect(bloco($blocos, 'sintegra')['ressalvas_leitura'] ?? [])->toBe([]);
});

it('apresenta a lista da FIPE e o score da Serasa, sem selo nem fornecedor', function () {
    // O card não pode descartar o que a fonte resumiu: a lista de preços e o score são o produto.
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'veicular_fipe' => ['status' => 'Positiva', 'precos' => [
            ['modelo' => 'Gol 1.0', 'ano_modelo' => '2015', 'valor_fipe' => 'R$ 30.000,00'],
        ]],
        'serasa' => ['status' => 'Positiva', 'nada_consta' => false, 'score' => 512, 'score_faixa' => 'Médio',
            'score_motivo' => 'Dívida com banco há mais de 90 dias', 'total_registros' => 2,
            'mensagem' => 'A Serasa informou restrições de crédito.'],
    ]));

    $fipe = bloco($blocos, 'veicular_fipe');
    expect($fipe['titulo'])->toBe('Veículo pela placa: Tabela FIPE')
        ->and($fipe['badge'])->toBeNull()
        ->and(collect($fipe['itens'])->keyBy('label')->get('Situação da busca')['valor'])->toBe('Com registro')
        ->and($fipe['listas'][0]['titulo'])->toBe('Precos')
        ->and($fipe['listas'][0]['linhas'][0])->toBe('Modelo: Gol 1.0 · Ano modelo: 2015 · Valor FIPE: R$ 30.000,00');

    $serasa = bloco($blocos, 'serasa');
    $itens = collect($serasa['itens'])->keyBy('label');
    expect($serasa['titulo'])->toBe('Serasa')
        ->and($itens->get('Score de crédito (estimativa da origem)')['valor'])->toBe('512')
        ->and($itens->get('Faixa do score')['valor'])->toBe('Médio')
        ->and($itens->get('Motivo do score')['valor'])->toBe('Dívida com banco há mais de 90 dias')
        ->and($itens->get('Negativações')['valor'])->toBe('2')
        ->and($itens->has('Situação informada'))->toBeFalse();
});

it('pedido das telas próprias do RI aparece no lote: protocolo da certidão por tipo, matrícula do monitor', function () {
    // O pedido cria um lote com o bloco sob a própria chave; até 06/12/2026 o lote abria vazio.
    $blocos = (new ResultadoDetalhePresenter)->blocos(resultadoComDados([
        'registradores_certidao_onus' => ['status' => 'Em andamento', 'status_consulta' => 'EM_EMISSAO',
            'mensagem' => 'Pedido enviado ao cartório.', 'identificadores' => ['numero_pedido' => 'P26120127133D']],
        'registradores_monitor_registral' => ['status_consulta' => 'ENVIANDO', 'mensagem' => 'Enviando o pedido de monitoramento ao cartório.',
            'matricula' => '21916', 'cartorio' => '1º RI de Taquaritinga/SP'],
    ]));

    $onus = bloco($blocos, 'registradores_certidao_onus');
    expect($onus)->not->toBeNull()
        ->and(collect($onus['itens'])->keyBy('label')->get('Protocolo do pedido')['valor'])->toBe('P26120127133D')
        ->and($onus['mensagem'])->toBe('Pedido enviado ao cartório.');

    $monitor = collect(bloco($blocos, 'registradores_monitor_registral')['itens'])->keyBy('label');
    expect($monitor->get('Matrícula')['valor'])->toBe('21916')
        ->and($monitor->get('Cartório')['valor'])->toBe('1º RI de Taquaritinga/SP');
});

it('usa o documento para capitalizar o empregador na certidão do MTE', function (?string $documento, string $nome, string $esperado) {
    $resultado = resultadoComDados(['mte_certidao_debitos' => [
        'status' => 'Negativa', 'conseguiu_emitir' => true, 'empregador' => $nome, 'documento' => $documento,
    ]]);
    $apresentado = bloco((new ResultadoDetalhePresenter)->blocos($resultado), 'mte_certidao_debitos');

    expect(collect($apresentado['itens'])->firstWhere('label', 'Empregador')['valor'])->toBe($esperado);
})->with([
    ['52998224725', 'PEDRO DA SILVA', 'Pedro da Silva'],
    ['11222333000181', 'EMPRESA EXEMPLO LTDA', 'EMPRESA EXEMPLO LTDA'],
    [null, 'EMPRESA EXEMPLO LTDA', 'EMPRESA EXEMPLO LTDA'],
]);

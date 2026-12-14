<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ResultadoDetalhePresenter;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Validação de FRONTEND das fontes criadas em 2026-07-29/30, cobrando o que o lote 275 expôs.
 *
 * `TodaFonteRenderizavelTest` garante que a chave está na `ORDEM` — necessário, mas insuficiente:
 * uma fonte pode estar na ORDEM e ainda renderizar um card VAZIO, se o presenter não souber ler o
 * shape que o normalizador produz (nomes de campo diferentes, dado aninhado, lista na raiz em vez de
 * dentro de `dados`). Aqui o payload atravessa o caminho real — `Fonte::normalizar()` → persistência
 * → `ResultadoDetalhePresenter::blocos()` → card — e o card tem de sair com CONTEÚDO.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('consultas.govbr.login_cpf', '08403652178');
    config()->set('consultas.govbr.login_senha', 'segredo');
    // `protestos` é Direct Data desde 2026-08-27: sem o gate do outro provedor a fonte nem sai do
    // registry, e o caso do dataset passaria sem exercitar nada.
    config()->set('consultas.directdata_ativo', true);
    config()->set('consultas.providers.directdata.token', 'test-token');
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'test-token');
    // A CND estadual direta de MG só sai do registry com liberação de produto E certificado
    // configurado — os dois gates de `pronta()`.
    config()->set('advocacia.fontes_publicas_liberadas', array_merge(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        ['cnd_estadual_direta_mg', 'cnd_federal_direta'],
    ));
    config()->set('consultas.certificado_a1.caminho', 'certificados/sistema/teste.pfx');
    // A CND federal direta exige o token do RPA (o outro gate de `pronta()`); a sonda de saúde do
    // nó remoto é neutralizada pelo cache para o teste não sair para a rede.
    config()->set('rpa.token', 'test-token');
    \Illuminate\Support\Facades\Cache::put('cnd_federal_direta:no_vivo', 1, 60);
    // O dataset `CEAF` abaixo é a fixture REVENDA (`data[0]['sancoes'] = ['DEMISSÃO']`), igual
    // CEPIM/Leniência — pinar de volta pra `infosimples` (native é `portal_transparencia` desde
    // 2026-09-05) mede o shape que este dataset entry foi escrito para exercitar. CEIS/CNEP não
    // precisam do pin: os dois já foram reescritos em formato NATIVO no smoke pago de 2026-09-02.
    config()->set('consultas.ceaf_provider', 'infosimples');
});

/**
 * Payloads representativos: dos smokes reais quando houve, do exemplo do painel quando não.
 * O `200` é o caso que importa — é o que o cliente paga para ver.
 *
 * @return array<string, array{0: string, 1: array, 2: string}>
 */
dataset('fontes_novas', [
    // [chave, raw do provedor, texto que PRECISA aparecer no card]
    'CEPIM' => ['cepim', ['data' => [[
        'nome' => 'ENTIDADE EXEMPLO', 'orgao_sancionador' => 'Ministério da Saúde',
        'motivo' => 'Prestação de contas', 'sancoes' => ['1 - IMPEDIMENTO'],
    ]]], 'Ministério da Saúde'],
    'Leniência' => ['leniencia', ['data' => [[
        'nome' => 'NOVONOR S.A', 'orgao_sancionador' => 'Controladoria-Geral da União',
        'motivo' => 'Lei 12.846/2013', 'sancoes' => ['3 - ACORDO DE LENIÊNCIA'],
    ]]], 'Controladoria-Geral da União'],
    'CEAF' => ['ceaf', ['data' => [[
        'nome' => 'SERVIDOR EXEMPLO', 'orgao_sancionador' => 'Ministério da Economia',
        'sancoes' => ['DEMISSÃO'],
    ]]], 'DEMISSÃO'],
    // CEIS/CNEP: a relação é o `data[]` do TOPO, uma sanção por item (smoke pago de 2026-09-02).
    // O card precisa sair com a SANÇÃO na linha — no `default` do presenter ele saía só com o
    // badge "Positiva", e o impedimento pago não aparecia em lugar nenhum.
    // O órgão vem GRITADO da CGU e o presenter o humaniza na leitura (`TextoOficial::nomeProprio`,
    // via `CAMPOS_NOME_PROPRIO`): a expectativa é a forma exibida, não a crua.
    'CEIS' => ['ceis', ['data_count' => 1, 'data' => [[
        'cadastro_receita' => 'AGIL LTDA - 26.427.482/0001-54',
        'nome_informado' => 'AGIL SERVIÇOS EIRELI',
        'orgao_sancionador' => ['nome' => 'UNIVERSIDADE TECNOLOGICA FEDERAL DO PARANA', 'uf' => 'PR'],
        'sancao' => [
            'tipo' => 'Impedimento/proibição de contratar com prazo determinado',
            'inicio_data' => '02/04/2026', 'fim_data' => '01/04/2029',
            'processo' => '23064000385202522', 'transito_julgado_data' => '**',
        ],
    ]]], 'Universidade Tecnologica Federal do Parana'],
    'CNEP' => ['cnep', ['data_count' => 1, 'data' => [[
        'cadastro_receita' => 'ACME LTDA - 11.111.111/0001-11',
        'nome_informado' => 'ACME LTDA',
        'orgao_sancionador' => ['nome' => 'Controladoria-Geral da União', 'uf' => 'DF'],
        'sancao' => [
            'tipo' => 'Multa (Lei 12.846/2013)', 'inicio_data' => '01/02/2026',
            'fim_data' => '01/02/2028', 'valor_multa' => 'R$ 1.000.000,00',
        ],
    ]]], 'Controladoria-Geral da União'],
    'TCE-SP apenados' => ['tce_sp_apenados', ['data' => [[
        'nada_consta' => false, 'titulo' => 'CERTIDÃO DE APENADOS',
        'impedimentos_licitacao_contrato_chamamento_celebracao' => [[
            'nome_beneficiario' => 'ACME LTDA', 'orgao_apenador' => 'Prefeitura de Santos',
            'processo' => '1111111-11.1111', 'data_transito_julgado' => '03/08/2024',
        ]],
    ]]], 'Prefeitura de Santos'],
    'CENPROT-SP' => ['cenprot_sp_protestos', ['data' => [[
        'quantidade_titulos' => 2, 'retornou_todos_os_protestos_do_site' => true,
        'protocolo_consulta' => '0123456789',
        'cartorios' => ['SP' => [[
            'nome' => '1º Tabelião de Protesto', 'comarca' => 'MIRANTE DO PARANAPANEMA',
            'quantidade' => 2, 'valor' => 30304.86,
            'protestos' => [['valor' => 26524.86, 'valor_cancelamento' => 3527.22]],
        ]]],
    ]]], 'MIRANTE DO PARANAPANEMA'],
    'JUCESP ficha' => ['jucesp_ficha', ['data' => [[
        'nome' => 'ACP ACUCAR E ALCOOL LTDA', 'nire' => '35219661994',
        'objeto_social' => 'FABRICAÇÃO DE AÇÚCAR EM BRUTO',
        'capital' => ['moeda' => 'R$', 'normalizado_valor' => 10000.0],
        'empresa' => ['tipo' => 'SOCIEDADE LIMITADA', 'cnpj' => '07.298.800/0001-80'],
        'endereco' => ['uf' => 'SP', 'bairro' => 'VL CAMPESINA'],
        'participantes' => [['campos_extraidos' => [
            'nome' => 'ALAMY CANDIDO DE PAULA', 'cpf' => '532.796.388-87', 'situacao' => 'CARGO DE SÓCIO',
        ]]],
    ]]], 'ALAMY CANDIDO DE PAULA'],
    'JUCESP sócio' => ['jucesp_nire_socio', ['data' => [[
        'resultados' => [[
            'nire' => '35300158814', 'empresa' => 'ACME LTDA', 'municipio' => 'São Paulo',
            'documento' => '123.456.789-01',
        ]],
    ]]], 'ACME LTDA'],
    'ANVISA AFE' => ['anvisa_empresa', ['data' => [[
        'autorizacoes' => [[
            'empresa' => ['razao_social' => 'DROGARIA EXEMPLO LTDA', 'cnpj' => '12.345.678/9012-34'],
            'autorizacao' => [
                'numero_autorizacao' => '111', 'situacao' => 'Ativa', 'tipo_autorizacao' => 'Farmácia',
                'atividades_classes' => [['tipo' => 'Comércio', 'atividades' => ['Cosméticos']]],
            ],
        ]],
    ]]], 'Farmácia'],
    'AVCB bombeiros' => ['pm_sp_licenca_bombeiros', ['data' => [[
        'numero_licensa' => 'Nº 792146', 'tipo_licenca' => 'AVCB', 'situacao' => 'AVCB Vigente',
        'ocupacao' => 'Serviço profissional (D - 1)', 'bairro' => 'ITAIM BIBI',
        'endereco' => 'AVENIDA ENGENHEIRO LUIZ CARLOS BERRINI, 1376',
    ]]], 'AVCB Vigente'],
    // Irmã por endereço digitado do imóvel (07/12/2026): mesmo envelope, chave própria.
    'AVCB do imóvel' => ['avcb_imovel', ['data' => [[
        'numero_licensa' => 'Nº 830671', 'tipo_licenca' => 'AVCB', 'situacao' => 'AVCB Vigente',
        'ocupacao' => 'Residencial (A - 1)', 'bairro' => 'VILA MARIANA',
        'endereco' => 'RUA ALFREDO PUJOL, 930',
    ]]], 'AVCB Vigente'],
    // Situação fiscal do imóvel (07/12/2026): raw do driver Prescon (Itapecerica), sem fé pública.
    'Situação fiscal do imóvel' => ['situacao_fiscal_imovel', [
        'municipio' => 'Itapecerica da Serra', 'uf' => 'SP', 'inscricao' => '22212.22.73.0001.00.000',
        'iptu_em_aberto' => [['exercicio' => '2026', 'tributo' => '406 - IPTU', 'total' => 13627.38]],
        'total_iptu' => 13627.38, 'divida_ativa' => [], 'total_divida' => 0.0, 'tem_debito' => true,
        // A linha inteira, com o rótulo acentuado: a chave da API é `exercicio`, a tela diz "Exercício".
    ], 'Exercício: 2026 · Tributo: 406 - IPTU · Total: R$ 13.627,38'],
    // São Paulo sem login (08/12/2026): há débito, a prefeitura não diz quanto.
    'Situação fiscal do imóvel em SP, sem valores' => ['situacao_fiscal_imovel', [
        'municipio' => 'São Paulo', 'uf' => 'SP', 'inscricao' => '001.071.0393-1', 'tem_debito' => true,
        'valores_informados' => false, 'iptu_em_aberto' => [], 'divida_ativa' => [],
    ], '{"label":"Valores dos débitos","valor":"A prefeitura não informa os valores nesta consulta'],
    // Áreas contaminadas da CETESB (DataGEO). O raw aqui é o do PROVIDER (JSON do WFS já
    // achatado), não o envelope InfoSimples — a origem é pública e gratuita.
    'CETESB áreas contaminadas' => ['cetesb_areas_contaminadas', [
        'nome_pesquisado' => 'MONDELEZ BRASIL',
        'total_areas' => 1,
        'areas_detalhadas' => 1,
        'areas_omitidas' => 0,
        'areas' => [[
            'Razao_Social' => 'MONDELEZ BRASIL LTDA',
            'Atividade' => 'Gomas de mascar, chicletes; Fabricação de',
            'Classificacao_Atual' => 'Área Reabilitada para o Uso Declarado (AR)',
            'Data_Classificacao' => 'Jan  9 2023 12:00AM',
            'Grupo_Contaminante' => 'METAIS',
            'Meios_Impactados' => 'Águas Subterrâneas',
            'Endereco' => 'RUA JOAQUIM MARQUES DE FIGUEIREDO, 08-99',
            'CEP' => '17034-290',
            'Municipio' => 'BAURU',
            'latitude' => -22.30721553,
            'longitude' => -49.01712969,
        ]],
    ], 'Área Reabilitada para o Uso Declarado (AR)'],
    // Protestos nacionais pela Sollos (2026-10-07). Envelope `{success, resultados}`, payload no
    // formato REAL do smoke pago (reduzido a 1 título): o card tem de mostrar o município e o
    // cartório — "onde pedir a certidão". A versão com datas mostra a data; a resumo, não.
    'Protestos com datas (Sollos #217)' => ['protestos', ['status' => 'completed', 'success' => true, 'resultados' => [
        'num_protestos' => 1, 'valor_total' => '26524,86',
        'dados' => [['uf' => 'SP', 'cartorios' => [[
            'municipio' => 'MIRANTE DO PARANAPANEMA', 'num_protestos' => 1, 'descricao' => 'TABELIAO DE PROTESTO',
            'protesto' => [['data_protesto' => '31/08/2021', 'valor_protestado' => '26524,86']],
        ]]]],
    ]], 'MIRANTE DO PARANAPANEMA'],
    'Protestos resumo (Sollos #40)' => ['protestos_resumo', ['status' => 'completed', 'success' => true, 'resultados' => [
        'protestoresumo' => ['totalocorrencias' => 1, 'valortotal' => '26.524,86'],
        'protesto' => [['nome' => 'TABELIAO DE PROTESTO', 'cidade' => 'MIRANTE DO PARANAPANEMA', 'uf' => 'SP', 'protestos' => 1,
            'protesto' => [['valor' => '26.524,86', 'valorProtestado' => '26.524,86', 'data' => 'NAO DIVULGADO']]]],
    ]], 'MIRANTE DO PARANAPANEMA'],
    // CADIN Nacional pela Sollos (#59), fixture REAL da Fase A de 2026-10-07. O card tem de mostrar
    // a inscrição e o estado dela (parcelada no SISPAR) — `estado` é rótulo "UF" no presenter, por
    // isso o campo chama `estado_inscricao`.
    'CADIN Nacional (Sollos #59) — inscrição' => ['cadin_nacional', fn () => json_decode((string) file_get_contents(base_path('tests/Fixtures/Sollos/cadin_59_pj_positivo.json')), true), '4342403846605'],
    'CADIN Nacional (Sollos #59) — estado da inscrição' => ['cadin_nacional', fn () => json_decode((string) file_get_contents(base_path('tests/Fixtures/Sollos/cadin_59_pj_positivo.json')), true), 'SISPAR'],
    // Bureau de crédito pela Sollos, fixtures REAIS da Fase A de 2026-10-07 (sem dado pessoal). O
    // card tem de mostrar o score E a negativação — `informante` sem rótulo seria descartado.
    'Score PJ (Sollos #88) — score' => ['credito_score_pj', fn () => json_decode((string) file_get_contents(base_path('tests/Fixtures/Sollos/credito_88_pj_com_debito.json')), true), '595'],
    'Score PJ (Sollos #88) — informante' => ['credito_score_pj', fn () => json_decode((string) file_get_contents(base_path('tests/Fixtures/Sollos/credito_88_pj_com_debito.json')), true), 'BANCO BRADESCO FINANCIAMENTOS'],
    'Score PF (Sollos #49) — faixa' => ['credito_score_pf', fn () => json_decode((string) file_get_contents(base_path('tests/Fixtures/Sollos/credito_49_pf_sem_debito.json')), true), 'Regular'],
    'Cadastro Quod PF (Sollos #118) — endereço' => ['cadastro_quod', fn () => json_decode((string) file_get_contents(base_path('tests/Fixtures/Sollos/quod_118_pf.json')), true), 'RUA DE TESTE'],
    'Cadastro Quod PJ (Sollos #119) — telefone' => ['cadastro_quod', fn () => json_decode((string) file_get_contents(base_path('tests/Fixtures/Sollos/quod_119_pj.json')), true), '(82) 3000-0000'],
    'Renda presumida (Sollos #83) — renda' => ['renda_presumida', fn () => json_decode((string) file_get_contents(base_path('tests/Fixtures/Sollos/renda_83_pf_com_dado.json')), true), 'R$ 28.161,00'],
    'Antecedentes SP' => ['antecedentes_sp', ['data' => [[
        'atestado_codigo' => 'ABC123', 'conseguiu_emitir_certidao_negativa' => true,
        'normalizado_emissao_datahora' => '2026-07-30 10:00:00', 'mensagem' => 'NADA CONSTA',
    ]]], 'ABC123'],
    // 2026-08-28: primeira fonte de certidão que vem de um portal com login por CERTIFICADO. O
    // shape não é o `data[0]` da InfoSimples nem o do WebCidadão — é o corpo do próprio CDT.
    'CND Estadual direta (MG)' => ['cnd_estadual_direta_mg', [
        'situacao' => 'Negativa',
        'codigo_autenticidade' => 'F954F411DAAF5CEF2BD4C72A4921DF3D',
        'data_emissao' => '28/08/2026',
        'data_validade' => '26/11/2026',
        'identificacao' => '07298800000180',
        'tipo_identificacao' => 'CNPJ',
        'nome' => 'EMPRESA DE MINAS LTDA',
        'inscricao_estadual' => '-',
        'debitos' => [],
    ], 'EMPRESA DE MINAS LTDA'],
    /*
     | 🔴 CND Federal pelo robô próprio — o TERCEIRO caso do mesmo defeito, e o mais caro.
     |
     | Lote 553 (2026-09-04): o robô entregou a certidão em 6 minutos, ela foi persistida com
     | `via: segunda-via` e "Positiva com efeitos de negativa" — e a TELA não mostrou nada, porque
     | `cnd_federal_direta` não existia em nenhum dos registros do presenter (ORDEM, SIGLAS, ORGAO,
     | CERTIDOES_BADGE, CAMINHOS_DIRETOS, título). O cliente esperou, foi cobrado e concluiu que o
     | produto não funciona. Fonte que entrega e não aparece é pior que fonte que falha.
     |
     | O shape aqui é o do NOSSO robô (plano, campos próprios), não o `data[0]` da InfoSimples.
     */
    'CND Federal direta (robô)' => ['cnd_federal_direta', [
        'pdf' => 'JVBERi0xLjQK',
        'tipo' => 'Positiva com efeitos de negativa',
        'nome' => 'BANCO BRADESCO S.A.',
        'certidao_codigo' => '4F0D.A9DB.780F.B317',
        'emissao_data' => '2026-07-20T12:14:27',
        'data_validade' => '2027-01-16',
        'situacao' => 'Válida',
        'via' => 'segunda-via',
    ], '4F0D.A9DB.780F.B317'],
]);

test('a fonte nova produz card com conteúdo no detalhe do resultado', function (
    string $chave,
    array $raw,
    string $textoEsperado,
) {
    // Fonte tem de estar registrada no FonteRegistry.
    $fonte = app(FonteRegistry::class)->get($chave);
    expect($fonte)->not->toBeNull();

    $dados = $fonte->normalizar($raw, 'sucesso');
    // `toHaveKey` do Pest usa o 2º argumento como VALOR esperado, não mensagem.
    expect(array_keys($dados))->toContain($chave);

    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => [$chave],
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => $dados + ['_alvo_contexto' => ['documento' => '07298800000180', 'tipo_pessoa' => 'PJ']],
    ]);

    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, [$chave]);
    $bloco = collect($blocos)->firstWhere('chave', $chave);

    // 1. O card EXISTE. Foi o que faltou no lote 275: chave ausente na `ORDEM` do presenter faz o
    //    bloco ser descartado em silêncio.
    expect($bloco)->not->toBeNull();

    // 2. O card tem CONTEÚDO. Card presente e vazio dá o mesmo prejuízo: cobra e não entrega.
    $itens = array_values(array_filter(
        (array) ($bloco['itens'] ?? []),
        fn ($item) => ($item['valor'] ?? null) !== null && $item['valor'] !== '',
    ));
    expect($itens)->not->toBe([]);

    // 3. O dado ESPECÍFICO da fonte chegou à tela, não só rótulos genéricos. Falha aqui significa
    //    que o presenter não lê o shape do normalizador (campo com outro nome, ou dado aninhado sem
    //    rótulo no mapa de `blocoConsultaPublica`/`blocoFonteDados`).
    //    Nota: as expectativas do Pest não aceitam mensagem customizada — o 2º argumento de
    //    `toContain` é outro valor a conter, não texto de erro.
    expect(json_encode($bloco, JSON_UNESCAPED_UNICODE))->toContain($textoEsperado);
})->with('fontes_novas');

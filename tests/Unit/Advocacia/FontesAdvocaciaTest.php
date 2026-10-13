<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoStjFonte;

// Isolação: cria User/registros no beforeEach; sem trait, o estado vazava para outros testes
// na suíte completa (Pest.php não aplica RefreshDatabase global em Unit/*).
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // As PF nativas ficam atrás do gate de smoke (params ainda não confirmados no painel);
    // os testes as liberam explicitamente para exercitar o pipeline.
    config()->set('advocacia.fontes_publicas_liberadas', ['cadastro_pf', 'quitacao_eleitoral']);
});

test('as 9 fontes advocacia InfoSimples estao registradas e prontas', function () {
    config()->set('consultas.fontes_pausadas', []); // baseline: nada pausado na origem
    $registry = app(FonteRegistry::class);
    // `protestos` saiu daqui em 2026-08-27: migrou para a Direct Data (`ProtestosOnline`) e o
    // provider deixou de ser `infosimples`. Cobertura própria em ProtestosNacionalFonteTest.
    // `certidao_tcu` saiu daqui em 2026-09-05: migrou para `tcu_certidoes` (webservice público do
    // TCU sem autenticação). Cobertura própria em TcuCertidoesFonteNativaTest.
    // 🔴 `improbidade`/`ceis`/`cnep` também migraram (2026-09-04) e este teste NÃO foi atualizado
    // então — ficaram pré-existentes quebrados aqui antes desta sessão, atrás de `certidao_tcu`
    // no array (o `foreach` para no primeiro que falha). Não mexido: fora do escopo desta tarefa.
    $chaves = ['certidao_stj', 'certidao_trf', 'ceat_trt', 'certidao_mpt', 'certidao_mpf',
        'improbidade', 'ceis', 'cnep', 'falencias'];

    foreach ($chaves as $chave) {
        $fonte = $registry->get($chave);
        expect($fonte)->not->toBeNull("fonte {$chave} ausente do registry")
            ->and($fonte->pronta())->toBeTrue()
            ->and($fonte->provider())->toBe('infosimples'); // herda o throttle 1 req/s do job
    }
});

test('catalogo avulso expoe fontes operacionais e futuras agrupadas', function () {
    config()->set('consultas.fontes_pausadas', []); // baseline: nada pausado na origem
    $grupos = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos();

    // 🔴 Imóvel são DOIS grupos desde 2026-08-26 (`imoveis_registro` / `imoveis_rural`): enquanto
    // foi um balde só, a tarja do card carimbava PROPRIEDADE RURAL na certidão de inteiro teor do
    // RI Digital. Ver o comentário em `advocacia.grupos`.
    expect(array_keys($grupos))->toBe([
        'pessoa_fisica', 'judicial', 'integridade', 'ambiental', 'patrimonio',
        'imoveis_registro', 'imoveis_rural', 'processual', 'passivo', 'credito', 'fiscal',
        'societaria_licencas',
    ]);

    $fontes = collect($grupos)->flatMap(fn (array $grupo) => $grupo['fontes'])->keyBy('chave');
    expect($fontes['cadastro_pf']['selecionavel'])->toBeTrue()
        ->and($fontes['quitacao_eleitoral']['selecionavel'])->toBeTrue()
        ->and($fontes['antecedentes_pf']['selecionavel'])->toBeFalse()
        ->and($fontes['pgfn_devedores']['selecionavel'])->toBeFalse()
        ->and($fontes['pgfn_devedores']['em_manutencao'])->toBeTrue()
        ->and($fontes['receita_situacao_fiscal']['requer_autenticacao'])->toBeTrue()
        ->and($fontes['car_imovel']['documentos_aceitos_label'])->toBe('CPF/CNPJ + CAR');

    $overrides = (array) config('advocacia.precos', []);
    expect($overrides['certidao_tjms'] ?? null)->toBe(1.00); // preço único das certidões de tribunal (R$ 1,00 desde 2026-09-20)
});

test('fontes PF sensiveis ficam registradas mas desligadas por padrao', function () {
    $registry = app(FonteRegistry::class);

    expect($registry->get('cadastro_pf'))->not->toBeNull()
        ->and($registry->get('cadastro_pf')->pronta())->toBeTrue()
        ->and($registry->get('quitacao_eleitoral'))->not->toBeNull()
        ->and($registry->get('quitacao_eleitoral')->pronta())->toBeTrue()
        ->and($registry->get('antecedentes_pf'))->not->toBeNull()
        ->and($registry->get('antecedentes_pf')->pronta())->toBeFalse()
        ->and($registry->get('mandado_prisao'))->not->toBeNull()
        ->and($registry->get('mandado_prisao')->pronta())->toBeFalse();

    config()->set('advocacia.fontes_sensiveis.antecedentes_pf', true);
    config()->set('advocacia.fontes_sensiveis.mandado_prisao', true);

    expect($registry->get('antecedentes_pf')->pronta())->toBeTrue()
        ->and($registry->get('mandado_prisao')->pronta())->toBeTrue();
});

test('etapas dinamicas incluem os grupos novos em ordem canonica', function () {
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

    $etapas = $catalogo->etapasDe(['certidao_stj', 'protestos', 'ceis', 'cnd_federal']);

    expect(array_column($etapas, 'chave'))->toBe([
        'inicializacao', 'cadastrais', 'certidoes_federais', 'certidoes_judiciais', 'integridade', 'passivo',
    ])->and(array_column($etapas, 'numero'))->toBe([1, 2, 3, 4, 5, 6]);
});

test('certidao STJ normaliza sucesso negativa e 611 indeterminado', function () {
    $fonte = new CertidaoStjFonte;

    $ok = $fonte->normalizar(['data' => [[
        'tipo' => 'Negativa', 'numero_certidao' => 'STJ-123', 'emissao_data' => '21/07/2026',
        'site_receipt' => 'https://infosimples/receipt.pdf',
    ]]], 'sucesso');
    expect($ok['certidao_stj']['status'])->toBe('Negativa')
        ->and($ok['certidao_stj']['certidao_codigo'])->toBe('STJ-123')
        ->and($ok['certidao_stj']['comprovante'])->toBe('https://infosimples/receipt.pdf')
        ->and($ok['consultas_realizadas'])->toBe(['certidao_stj']);

    $ind = $fonte->normalizar(['code_message' => 'dados incompletos'], 'indeterminado');
    expect($ind['certidao_stj']['status'])->toBe('INDETERMINADO');

    expect($fonte->normalizar(['code' => 605], 'retry'))->toBe([]);
});

test('CEAT resolve o TRT pela UF, exige nome+cpf_solicitante e manda nome+cnpj+cpf_solicitante nos params', function () {
    $fonte = new CeatTrtFonte;

    // Isola o MAPA UF→TRT do gate operacional: `trts_indisponiveis` é estado da origem (muda por
    // env, sem deploy) e não pode fazer este teste de roteamento falhar quando um TRT cai.
    config()->set('consultas.ceat.trts_indisponiveis', []);

    expect($fonte->slugPara(['uf' => 'RJ']))->toBe('tribunal/trt1/ceat')
        ->and($fonte->slugPara(['uf' => 'MS']))->toBe('tribunal/trt24/ceat')
        ->and($fonte->slugPara(['uf' => 'AP']))->toBe('tribunal/trt8/ceat')
        // TRT6 (PE) é a exceção de slug: `certidao`, não `ceat`.
        ->and($fonte->slugPara(['uf' => 'PE']))->toBe('tribunal/trt6/certidao')
        // Aplicável exige UF + razão social + CPF do solicitante (do dono da conta, no alvo).
        ->and($fonte->aplicavelPara(['uf' => 'MG', 'razao_social' => 'ACME LTDA', 'cpf_solicitante' => '11144477735']))->toBeTrue()
        // `nome` obrigatório (606 billable sem ele — smoke lote 260): sem razão social → INDISPONIVEL.
        ->and($fonte->aplicavelPara(['uf' => 'MG', 'cpf_solicitante' => '11144477735']))->toBeFalse()
        ->and($fonte->aplicavelPara(['uf' => '', 'razao_social' => 'ACME', 'cpf_solicitante' => '11144477735']))->toBeFalse()
        ->and($fonte->aplicavelPara([]))->toBeFalse();

    // Params carregam nome + cnpj + o cpf_solicitante do alvo (dono da conta, injetado pelo job).
    expect($fonte->params(['cnpj' => '19.131.243/0001-97', 'razao_social' => 'ACME LTDA', 'cpf_solicitante' => '111.444.777-35']))
        ->toBe(['cnpj' => '19131243000197', 'nome' => 'ACME LTDA', 'cpf_solicitante' => '11144477735']);

    // Sem cpf_solicitante no alvo (usuário sem users.cpf), a fonte fica INDISPONIVEL sem chamar nem
    // cobrar — NÃO há mais fallback de CPF de sistema (evita emitir certidão em nome de terceiro).
    expect($fonte->aplicavelPara(['uf' => 'MS', 'razao_social' => 'ACME LTDA']))->toBeFalse()
        ->and($fonte->params(['cnpj' => '19131243000197', 'razao_social' => 'ACME LTDA']))
        ->toBe(['cnpj' => '19131243000197', 'nome' => 'ACME LTDA', 'cpf_solicitante' => ''])
        ->and($fonte->motivoIndisponivel(['uf' => 'MS', 'razao_social' => 'ACME LTDA']))
        ->toContain('CPF do solicitante');

    // Sem UF/nome o job persiste INDISPONIVEL com o motivo — sem chamada nem cobrança.
    $bloco = $fonte->normalizar(['_motivo' => $fonte->motivoIndisponivel([])], 'nao_aplicavel');
    expect($bloco['ceat_trt']['status'])->toBe('INDISPONIVEL');
});

/**
 * Regressão do `607` do TRT23 (MT), medido DUAS vezes em produção com a mesma frase da origem:
 * 2026-08-18 (CNPJ 01725820000103) e 2026-08-31 (lote 478, cliente pagante, CNPJ 31827187000125).
 *
 *   errors: ["Apenas um dos parâmetros deve ser informado: 'nome', 'cpf' ou 'cnpj'."]
 *
 * Cada tentativa custa R$ 0,24 BILLABLE e nunca devolve certidão — 2/2 chamadas ao TRT23 falharam.
 * O teste trava as DUAS pontas de propósito: sem a segunda, "não mandar nome" viraria regra geral e
 * trocaria este 607 por um 606 (também cobrado) nos TRTs que exigem o nome.
 */
test('CEAT: TRT23 recebe o documento SOZINHO; os demais continuam recebendo nome junto', function () {
    $fonte = new CeatTrtFonte;
    config()->set('consultas.ceat.trts_indisponiveis', []);

    $alvoMt = ['uf' => 'MT', 'cnpj' => '31.827.187/0001-25', 'tipo_pessoa' => 'PJ',
        'razao_social' => 'ASSOCIACAO FILANTROPICA DE SAUDE SANTA MARIA', 'cpf_solicitante' => '321.420.108-57'];

    // MT = TRT23: `nome` NÃO pode ir junto do cnpj.
    expect($fonte->slugPara($alvoMt))->toBe('tribunal/trt23/ceat')
        ->and($fonte->params($alvoMt))->not->toHaveKey('nome')
        ->and($fonte->params($alvoMt))
        ->toBe(['cnpj' => '31827187000125', 'cpf_solicitante' => '32142010857']);

    // A exceção é do TRT23, não da CEAT: TRT2 e TRT24 responderam 200 com nome+cnpj juntos
    // (2026-07-22 e 2026-08-20), então continuam recebendo os dois.
    $alvoMs = ['uf' => 'MS', 'cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ',
        'razao_social' => 'ACME LTDA', 'cpf_solicitante' => '11144477735'];

    expect($fonte->slugPara($alvoMs))->toBe('tribunal/trt24/ceat')
        ->and($fonte->params($alvoMs))
        ->toBe(['cnpj' => '19131243000197', 'nome' => 'ACME LTDA', 'cpf_solicitante' => '11144477735']);

    // Vale para PF também: o exclusivo é o IDENTIFICADOR, não o tipo de documento.
    $pfMt = ['uf' => 'MT', 'cpf' => '111.444.777-35', 'tipo_pessoa' => 'PF',
        'nome' => 'FULANO DE TAL', 'cpf_solicitante' => '32142010857'];

    expect($fonte->params($pfMt))->toBe(['cpf' => '11144477735', 'cpf_solicitante' => '32142010857']);

    // MT segue VENDÁVEL — o fix é sobre o param, não sobre a cobertura do tribunal.
    expect($fonte->aplicavelPara($alvoMt))->toBeTrue();
});

/**
 * Regressão do `607` do TRT12 (SC), medido em produção no lote #622 (2026-09-10 13:34:38, cliente
 * pagante, CPF final 9943, Palhoça/SC), R$ 0,24 BILLABLE queimados sem certidão:
 *
 *   slug: tribunal/trt12/ceat
 *   errors: ["Apenas um dos parâmetros deve ser informado: 'nome', 'cpf' ou 'cnpj'."]
 *   code_message: "Parâmetro(s) inválido(s).: cpf, nome."
 *
 * Mesma frase do TRT23, agora num alvo PF — o que confirma que a exclusividade é do ENDPOINT do
 * tribunal, não do tipo de documento: o TRT23 recusou `cnpj`+`nome` e o TRT12 recusou `cpf`+`nome`,
 * enquanto TRT2 e TRT24 aceitaram os dois juntos. Por isso o remédio segue sendo a lista medida.
 */
test('CEAT: TRT12 (SC) tambem recebe o documento SOZINHO — lote #622', function () {
    $fonte = new CeatTrtFonte;
    config()->set('consultas.ceat.trts_indisponiveis', []);

    // O alvo exato do lote #622: PF de Palhoça/SC.
    $pfSc = ['uf' => 'SC', 'municipio' => 'palhoça', 'cpf' => '007.648.599-43', 'tipo_pessoa' => 'PF',
        'nome' => 'SCHARON VARGAS', 'cpf_solicitante' => '321.420.108-57'];

    expect($fonte->slugPara($pfSc))->toBe('tribunal/trt12/ceat')
        ->and($fonte->params($pfSc))->not->toHaveKey('nome')
        ->and($fonte->params($pfSc))
        ->toBe(['cpf' => '00764859943', 'cpf_solicitante' => '32142010857']);

    // PJ de SC cai no mesmo endpoint e por isso segue a mesma regra.
    $pjSc = ['uf' => 'SC', 'cnpj' => '19.131.243/0001-97', 'tipo_pessoa' => 'PJ',
        'razao_social' => 'ACME LTDA', 'cpf_solicitante' => '321.420.108-57'];

    expect($fonte->params($pjSc))
        ->toBe(['cnpj' => '19131243000197', 'cpf_solicitante' => '32142010857']);

    // SC segue VENDÁVEL — o fix é sobre o param, não sobre a cobertura do tribunal.
    expect($fonte->aplicavelPara($pfSc))->toBeTrue()
        ->and($fonte->aplicavelPara($pjSc))->toBeTrue();
});

test('CEAT: TRT fora do ar deixa a UF INDISPONIVEL sem cobrar, e reabre tirando do config', function () {
    $fonte = new CeatTrtFonte;
    $alvo = ['uf' => 'CE', 'razao_social' => 'ACME LTDA', 'cpf_solicitante' => '11144477735'];

    // Lista HISTÓRICA (2026-07-29), de propósito: o teste é sobre o MECANISMO de pausa, não sobre
    // quem está pausado hoje (`16,20,21` desde a medição de 2026-09-11 — TRT7, TRT8 e TRT11 voltaram
    // com `200`). Fixar a lista viva aqui faria o teste falhar a cada reabertura, que é operação de
    // rotina e sem deploy.
    config()->set('consultas.ceat.trts_indisponiveis', [7, 8, 11, 16, 20]);

    expect($fonte->trtPara($alvo))->toBeNull()
        // aplicavelPara falso = o job NÃO chama o provider: sem 615/606, sem cobrança.
        ->and($fonte->aplicavelPara($alvo))->toBeFalse()
        // A mensagem precisa nomear o tribunal e oferecer a saída (CNDT é nacional).
        ->and($fonte->motivoIndisponivel($alvo))->toContain('TRT7')
        ->and($fonte->motivoIndisponivel($alvo))->toContain('CNDT');

    // UF cujo TRT está no ar não é afetada pelo gate.
    expect($fonte->trtPara(['uf' => 'MG'] + $alvo))->toBe(3);

    // Reabrir é só tirar do config (env, sem deploy) — nada no código muda.
    config()->set('consultas.ceat.trts_indisponiveis', []);
    expect($fonte->trtPara($alvo))->toBe(7)
        ->and($fonte->aplicavelPara($alvo))->toBeTrue();
});

test('CEAT sem município fala CPF para pessoa física e CNPJ para empresa', function () {
    $fonte = new CeatTrtFonte;

    // Lote 748: o alvo era CPF e o texto dizia "da sede" e "deste CNPJ".
    $pf = $fonte->motivoIndisponivel(['uf' => 'SP', 'razao_social' => 'Gabriel', 'tipo_pessoa' => 'PF']);
    expect($pf)->toContain('deste CPF')
        ->and($pf)->toContain('domicílio')
        ->and($pf)->not->toContain('CNPJ')
        ->and($pf)->not->toContain('sede');

    $pj = $fonte->motivoIndisponivel(['uf' => 'SP', 'razao_social' => 'ACME LTDA', 'tipo_pessoa' => 'PJ']);
    expect($pj)->toContain('deste CNPJ')
        ->and($pj)->toContain('sede');
});

test('CEAT em SP separa TRT2 (Grande SP/Baixada) de TRT15 (interior) pelo município', function () {
    $fonte = new CeatTrtFonte;

    $sp = fn (string $municipio) => $fonte->slugPara(['uf' => 'SP', 'municipio' => $municipio]);

    // Jurisdição do TRT2: capital, Grande SP, ABC, Baixada Santista, Ibiúna.
    expect($sp('SAO PAULO'))->toBe('tribunal/trt2/ceat')
        ->and($sp('São Bernardo do Campo'))->toBe('tribunal/trt2/ceat')
        ->and($sp('GUARULHOS'))->toBe('tribunal/trt2/ceat')
        ->and($sp('SANTOS'))->toBe('tribunal/trt2/ceat')
        ->and($sp('CUBATÃO'))->toBe('tribunal/trt2/ceat')
        ->and($sp('IBIÚNA'))->toBe('tribunal/trt2/ceat')
        // Todo o resto do estado é TRT15/Campinas — inclusive a Baixada que ficou de fora do TRT2.
        ->and($sp('RIBEIRAO PRETO'))->toBe('tribunal/trt15/ceat')
        ->and($sp('Ribeirão Preto'))->toBe('tribunal/trt15/ceat')
        ->and($sp('CAMPINAS'))->toBe('tribunal/trt15/ceat')
        ->and($sp('SOROCABA'))->toBe('tribunal/trt15/ceat')
        ->and($sp('SÃO JOSÉ DOS CAMPOS'))->toBe('tribunal/trt15/ceat')
        ->and($sp('PERUÍBE'))->toBe('tribunal/trt15/ceat')
        ->and($sp('ITANHAÉM'))->toBe('tribunal/trt15/ceat')
        ->and($sp('MONGAGUÁ'))->toBe('tribunal/trt15/ceat');

    // Homônimo de outro estado não vaza pro mapa de SP (São Paulo só existe como SP aqui).
    expect($fonte->slugPara(['uf' => 'MG', 'municipio' => 'SANTOS DUMONT']))->toBe('tribunal/trt3/ceat');

    $alvo = ['uf' => 'SP', 'razao_social' => 'ACME LTDA', 'cpf_solicitante' => '11144477735'];

    // Sem município NÃO chuta o TRT: certidão da região errada volta negativa falsa.
    expect($fonte->trtPara($alvo))->toBeNull()
        ->and($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('município')
        ->and($fonte->slugPara($alvo))->toBe('tribunal/trt{n}/ceat')
        ->and($fonte->aplicavelPara($alvo + ['municipio' => 'RIBEIRAO PRETO']))->toBeTrue()
        ->and($fonte->trtPara($alvo + ['municipio' => 'RIBEIRAO PRETO']))->toBe(15);
});

test('CEAT fica indisponível no TRT22 (PI), que não publica CEAT', function () {
    $fonte = new CeatTrtFonte;
    $alvo = ['uf' => 'PI', 'razao_social' => 'ACME LTDA', 'cpf_solicitante' => '11144477735'];

    expect($fonte->trtPara($alvo))->toBeNull()
        ->and($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('TRT22');
});

test('CEAT normaliza o contrato real (nada consta, processos do CNPJ, expedicao)', function () {
    $bloco = (new CeatTrtFonte)->normalizar(['data' => [[
        'conseguiu_emitir_certidao_negativa' => false,
        'nada_consta' => false,
        'numero_certidao' => '7654321',
        'normalizado_expedicao_datahora' => '20/07/2026 14:30:00',
        'total_processos' => 6,
        'processos_encontrados_cpf_cnpj' => ['quantidade' => 2, 'lista_processos' => ['111', '222']],
        'processos_encontrados_nome' => ['quantidade' => 4, 'lista_processos' => ['a', 'b', 'c', 'd']],
    ]]], 'sucesso');

    expect($bloco['ceat_trt']['status'])->toBe('Positiva')
        ->and($bloco['ceat_trt']['certidao_codigo'])->toBe('7654321')
        ->and($bloco['ceat_trt']['emissao_data'])->toBe('20/07/2026')
        ->and($bloco['ceat_trt']['processos_cnpj_quantidade'])->toBe(2)
        ->and($bloco['ceat_trt']['processos_cnpj'])->toBe(['111', '222'])
        ->and($bloco['ceat_trt']['total_processos'])->toBe(6);
});

/**
 * Regressão do FALSO VAZIO sobre `200`: o shape PJe da CEAT (TRT23 e irmãos) não traz NENHUM dos
 * campos que o mapeamento da família TRT2 lê, e o bloco saía todo nulo sobre uma certidão POSITIVA.
 *
 * 🔴 MEDIDO em 2026-09-03 com o CNPJ 31827187000125 no TRT23, assim que o fix do `607` deixou a
 * chamada passar: onze ações trabalhistas em três varas, e o cliente receberia `status: null`,
 * `total_processos: null`, `processos_cnpj: []`. Numa fonte de due diligence, falso vazio sobre
 * alvo positivo é o pior desfecho possível — pior que erro, porque parece resposta.
 *
 * O ramo positivo da CEAT nunca havia rodado: a única bem-sucedida da base (res#1238, TRT2) era
 * `nada_consta: true` com zero processos, e a diferença de contrato passou despercebida.
 */
test('CEAT lê o shape PJe (TRT23): certidão POSITIVA não vira bloco vazio', function () {
    // Recorte fiel do `data[0]` real devolvido pelo TRT23 (nomes e valores preservados).
    $bloco = (new CeatTrtFonte)->normalizar(['data' => [[
        'codigo_verificacao' => '89.296.178.543',
        'horario_emissao' => '03/09/2026 01:41:00',
        'nada_consta' => false,
        'documento' => '31.827.187',
        'tribunal' => 'Tribunal Regional do Trabalho da 23ª Região',
        'grupos_processos' => [
            ['vara' => '1ª Vara do Trabalho de Sinop', 'processos' => ['0000571-85.2026.5.23.0036']],
            ['vara' => 'Vara do Trabalho de Diamantino', 'processos' => [
                '0000192-89.2023.5.23.0056', '0000339-18.2023.5.23.0056', '0000343-55.2023.5.23.0056',
                '0000345-25.2023.5.23.0056', '0000459-61.2023.5.23.0056',
            ]],
            ['vara' => 'Vara do Trabalho de Primavera do Leste', 'processos' => [
                '0000554-26.2026.5.23.0076', '0000700-67.2026.5.23.0076', '0000849-63.2026.5.23.0076',
                '0001013-28.2026.5.23.0076', '0001031-49.2026.5.23.0076',
            ]],
        ],
    ]]], 'sucesso')['ceat_trt'];

    // Veredito derivado de `nada_consta`, o ÚNICO campo comum aos dois contratos.
    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        // Os 11 processos existem e são contados — era isto que sumia.
        ->and($bloco['total_processos'])->toBe(11)
        ->and($bloco['processos_cnpj_quantidade'])->toBe(11)
        ->and($bloco['processos_cnpj'])->toHaveCount(11)
        ->and($bloco['processos_cnpj'][0])->toBe('0000571-85.2026.5.23.0036')
        // Campos com nome diferente no PJe.
        ->and($bloco['certidao_codigo'])->toBe('89.296.178.543')
        ->and($bloco['emissao_data'])->toBe('03/09/2026');

    // A vara é metade da informação: diz ONDE o processo corre, e não se deduz do número.
    expect($bloco['processos_por_vara'])->toHaveCount(3)
        ->and($bloco['processos_por_vara'][1]['vara'])->toBe('Vara do Trabalho de Diamantino')
        ->and($bloco['processos_por_vara'][1]['processos'])->toHaveCount(5);
});

test('CEAT no shape PJe sem ações: nada_consta vira Negativa, sem inventar lista', function () {
    // A outra ponta do mesmo contrato — sem ela, "derivar de nada_consta" poderia carimbar
    // Positiva em todo mundo e o teste de cima passaria igual.
    $bloco = (new CeatTrtFonte)->normalizar(['data' => [[
        'codigo_verificacao' => '11.222.333.444',
        'horario_emissao' => '03/09/2026 02:00:00',
        'nada_consta' => true,
        'grupos_processos' => [],
    ]]], 'sucesso')['ceat_trt'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['processos_cnpj'])->toBe([])
        // `null`, não `0`: o contrato PJe não declara total, e fingir zero medido seria mentira.
        ->and($bloco['total_processos'])->toBeNull();
});

test('MPT exige UF, manda uf nos params e deriva status de nada_consta + procedimentos', function () {
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\CertidaoMptFonte;

    expect($fonte->aplicavelPara(['uf' => 'SP']))->toBeTrue()
        ->and($fonte->aplicavelPara(['uf' => '']))->toBeFalse()
        ->and($fonte->params(['cnpj' => '19131243000197', 'uf' => 'sp']))
        ->toBe(['cnpj' => '19131243000197', 'uf' => 'SP']);

    // PF não tem UF no cadastro do participante: a UF vem da ficha (domicílio) e, em último caso,
    // da UF de nascimento — antes disso a fonte ficava INDISPONIVEL para todo CPF (lote 263).
    $alvoPf = ['tipo_pessoa' => 'PF', 'cpf' => '08403652178', 'documento' => '08403652178'];

    expect($fonte->aplicavelPara($alvoPf))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvoPf))->toContain('domicílio')
        ->and($fonte->aplicavelPara($alvoPf + ['uf_nascimento' => 'MS']))->toBeTrue()
        ->and($fonte->params($alvoPf + ['uf_nascimento' => 'ms']))
        ->toBe(['cpf' => '08403652178', 'uf' => 'MS'])
        // Domicílio informado vence a UF de nascimento.
        ->and($fonte->params($alvoPf + ['uf' => 'sp', 'uf_nascimento' => 'MS']))
        ->toBe(['cpf' => '08403652178', 'uf' => 'SP']);

    $bloco = $fonte->normalizar(['data' => [[
        'nada_consta' => false,
        'titulo' => 'CERTIDÃO DE FEITOS PARA FINS GERAIS',
        'codigo' => '111',
        'procedimentos' => [
            ['ano_autuacao' => '2024', 'classe' => 'PAJ', 'numero' => '123', 'normalizado_numero' => '0123', 'situacao' => 'ATIVO', 'partes_polo_passivo' => ['X']],
        ],
    ]]], 'sucesso');

    expect($bloco['certidao_mpt']['status'])->toBe('Positiva')
        ->and($bloco['certidao_mpt']['total_procedimentos'])->toBe(1)
        ->and($bloco['certidao_mpt']['procedimentos'][0])->toBe(['ano_autuacao' => '2024', 'classe' => 'PAJ', 'numero' => '123', 'situacao' => 'ATIVO']);

    $negativa = $fonte->normalizar(['data' => [['nada_consta' => true, 'procedimentos' => []]]], 'sucesso');
    expect($negativa['certidao_mpt']['status'])->toBe('Negativa');
});

test('TRF unificada manda tipo+email e deriva status da conjuncao dos TRFs', function () {
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonte;

    config()->set('advocacia.email_solicitante', 'consultas@oficialdata.com.br');
    config()->set('advocacia.catchall_pedidos', true);

    // 🔴 O `email` é um sub-endereço POR PEDIDO, não a caixa fixa. A certidão do CJF não traz CPF
    // nem CNPJ, o e-mail vem com assunto genérico e corpo vazio: sem endereço próprio não existe
    // correlação nenhuma para casar o PDF de volta (29 PDFs parados na quarentena em 2026-09-03).
    $params = $fonte->params(['cnpj' => '19.131.243/0001-97']);
    expect($params['cnpj'])->toBe('19131243000197')
        ->and($params['tipo'])->toBe('1')
        ->and($params['email'])->toStartWith('consultas-')
        ->and($params['email'])->toEndWith('@oficialdata.com.br');

    // E é EXATAMENTE o mesmo endereço que vai à correlação: `params()` roda antes da chamada e
    // `correlacaoEmail()` depois, e gerar outro na leitura gravaria um endereço que o CJF nunca viu.
    $correlacao = $fonte->correlacaoEmail(['cnpj' => '19.131.243/0001-97'], []);
    expect($correlacao['email_envio'])->toBe($params['email'])
        ->and($correlacao['tribunal'])->toBe('trf')
        ->and($correlacao['documento'])->toBe('19131243000197');

    // Catch-all desligado degrada para a caixa fixa, sem quebrar o pedido.
    config()->set('advocacia.catchall_pedidos', false);
    expect($fonte->params(['cnpj' => '19.131.243/0001-97'])['email'])
        ->toBe('consultas@oficialdata.com.br');

    // Todos os TRFs conseguiram emitir negativa → Negativa (regular).
    $neg = $fonte->normalizar(['data' => [[
        'conseguiu_emitir' => true, 'emitiu_pdf' => true,
        'detalhes_certidao' => [
            'numero_certidao' => 'TRF-123', 'codigo_validacao' => 'ABC',
            'normalizado_data_hora_emissao' => '25/11/2022 16:09:17',
            'tribunais' => [
                'trf1' => ['conseguiu_emitir_certidao_negativa' => true],
                'trf2' => ['conseguiu_emitir_certidao_negativa' => true],
                'trf3' => ['conseguiu_emitir_certidao_negativa' => true],
            ],
        ],
    ]]], 'sucesso');
    expect($neg['certidao_trf']['status'])->toBe('Negativa')
        ->and($neg['certidao_trf']['certidao_codigo'])->toBe('TRF-123')
        ->and($neg['certidao_trf']['emissao_data'])->toBe('25/11/2022')
        ->and($neg['certidao_trf']['tribunais_com_feitos'])->toBe([]);

    // Um TRF sem negativa (constam feitos) → Positiva, apontando qual.
    $pos = $fonte->normalizar(['data' => [[
        'detalhes_certidao' => ['tribunais' => [
            'trf1' => ['conseguiu_emitir_certidao_negativa' => true],
            'trf3' => ['conseguiu_emitir_certidao_negativa' => false],
        ]],
    ]]], 'sucesso');
    expect($pos['certidao_trf']['status'])->toBe('Positiva')
        ->and($pos['certidao_trf']['tribunais_com_feitos'])->toBe(['TRF3']);

    // Async do CJF (lote 261): pedido aceito, sem `tribunais`, "em andamento por e-mail em 6h".
    // Vira estado EM_ANDAMENTO (não status nulo silencioso) e mensagem honesta (sem "veja seu e-mail").
    $and = $fonte->normalizar(['data' => [[
        'conseguiu_emitir' => false,
        'mensagem' => 'Solicitação ainda em andamento! Aguarde a disponibilização da certidão por email em até 06 horas.',
        'detalhes_certidao' => [],
    ]]], 'sucesso');
    expect($and['certidao_trf']['status'])->toBe('Em andamento')
        ->and($and['certidao_trf']['certidao_codigo'])->toBeNull()
        ->and($and['certidao_trf']['mensagem'])->not->toContain('email')
        ->and($and['certidao_trf']['mensagem'])->toContain('CJF');

    // REGRESSÃO lote 270: async do CJF devolve `conseguiu_emitir=true` (= pedido ACEITO, não
    // certidão) + mensagem "aguarde por email" + SEM dado de certidão. Antes virava "Negativa"
    // falsa (o motor não criava o pedido trilha-e-mail e o PDF caía em sem_match). Agora é
    // "Em andamento" — o que dispara `criarEmail` em ProcessarConsultaJob.
    $aceito = $fonte->normalizar(['data' => [[
        'conseguiu_emitir' => true,
        'mensagem' => 'Solicitação ainda em andamento! Aguarde a disponibilização da certidão por email em até 06 horas.',
        'detalhes_certidao' => [],
    ]]], 'sucesso');
    expect($aceito['certidao_trf']['status'])->toBe('Em andamento')
        ->and($aceito['certidao_trf']['certidao_codigo'])->toBeNull();

    // HARDENING (contraparte do fix acima): certidão negativa COMPLETA cujos números vêm só
    // por-tribunal (sem numero_certidao/codigo_validacao no TOPO). Todos os TRFs responderam e
    // nenhum tem feito → é "nada consta" real. Sem o ramo negativaCompleta, `emitiu()` (que exige
    // CAMPOS de topo) daria false e degradaria pra INDETERMINADO ("refaça") uma certidão regular.
    $negComp = $fonte->normalizar(['data' => [[
        'conseguiu_emitir' => true,
        'detalhes_certidao' => ['tribunais' => [
            'trf1' => ['conseguiu_emitir_certidao_negativa' => true],
            'trf2' => ['conseguiu_emitir_certidao_negativa' => true],
            'trf3' => ['conseguiu_emitir_certidao_negativa' => true],
        ]],
    ]]], 'sucesso');
    expect($negComp['certidao_trf']['status'])->toBe('Negativa');

    // Mas se ALGUM TRF não respondeu (entrada []), continua INDETERMINADO (parcial real, refaça).
    $parcial = $fonte->normalizar(['data' => [[
        'detalhes_certidao' => ['tribunais' => [
            'trf1' => ['conseguiu_emitir_certidao_negativa' => true],
            'trf2' => [],
        ]],
    ]]], 'sucesso');
    expect($parcial['certidao_trf']['status'])->toBe('INDETERMINADO')
        ->and($parcial['certidao_trf']['regioes_indisponiveis'])->toBe(['TRF2']);
});

test('TRF: certidao EMITIDA nunca vira "Em andamento", mesmo com frase parecida', function () {
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonte;

    // Marcar como pendente uma certidão que SAIU é caro: cobra, o CertidaoRegistro pula o registro
    // (EM ANDAMENTO está em STATUS_NAO_EMITIDA), não nasce valida_ate/alerta e o card fica pendente
    // pra sempre — não há polling no TRF. 'disponibiliza' é a redação de SUCESSO do CJF e por isso
    // saiu da lista de gatilhos; qualquer marca de emissão também desqualifica.
    $emitida = $fonte->normalizar(['data' => [[
        'mensagem' => 'Certidão negativa disponibilizada para download.',
        'detalhes_certidao' => [
            'numero_certidao' => 'TRF-999',
            'normalizado_data_hora_emissao' => '20/07/2026 10:00:00',
        ],
    ]]], 'sucesso');
    expect($emitida['certidao_trf']['status'])->not->toBe('Em andamento')
        ->and($emitida['certidao_trf']['certidao_codigo'])->toBe('TRF-999');

    // Sem `tribunais` e sem QUALQUER marca de emissão, a frase de pendência ainda vale.
    $pendente = $fonte->normalizar(['data' => [[
        'conseguiu_emitir' => false,
        'mensagem' => 'Solicitação aguardando processamento.',
        'detalhes_certidao' => [],
    ]]], 'sucesso');
    expect($pendente['certidao_trf']['status'])->toBe('Em andamento');
});

test('fonte pausada na origem fica visivel como manutencao e sai da selecao', function () {
    // `protestos` migrou para a Direct Data em 2026-08-27 — sem o gate do OUTRO provedor ela nem
    // chega à vitrine, e o teste da pausa passaria por vacuidade. Que o kill-switch alcance uma
    // fonte não-InfoSimples é justamente o que ele promete (o gate mora no registry, por chave).
    config()->set('consultas.directdata_ativo', true);
    config()->set('consultas.providers.directdata.token', 'test-token');
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['cadastro_pf', 'quitacao_eleitoral', 'protestos']);

    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

    config()->set('consultas.fontes_pausadas', []);
    expect($catalogo->chavesDisponiveis())->toContain('falencias')->toContain('protestos');

    // Pausa protestos+falencias: continuam publicadas como manutenção, mas saem da seleção.
    config()->set('consultas.fontes_pausadas', ['falencias', 'protestos']);
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class); // memo por instância
    $disp = $catalogo->chavesDisponiveis();
    $passivo = collect($catalogo->grupos()['passivo']['fontes'])->keyBy('chave');
    expect($disp)->not->toContain('falencias')
        ->and($disp)->not->toContain('protestos')
        ->and($disp)->toContain('certidao_stj') // as demais seguem disponíveis
        ->and($passivo['falencias']['selecionavel'])->toBeFalse()
        ->and($passivo['falencias']['pausada'])->toBeTrue()
        ->and($passivo['protestos']['selecionavel'])->toBeFalse();
});

test('pausa na origem vale pra QUALQUER fonte e barra a execucao, nao so a vitrine', function () {
    $registry = app(FonteRegistry::class);

    // O gate mora no registry (não numa base de provedor), então alcança até a fonte DERIVADA
    // `analise_fiscal`, que não herda de FonteInfoSimplesBase — era o buraco: o operador pausava
    // e ela continuava sendo vendida e executada.
    config()->set('consultas.fontes_pausadas', ['analise_fiscal']);
    expect($registry->pausada('analise_fiscal'))->toBeTrue()
        ->and(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis())
        ->not->toContain('analise_fiscal');

    // E a pausa barra a EXECUÇÃO, não só a tela: o job deriva as fontes de fontesDe(), então um
    // lote/plano criado ANTES da pausa não faz a chamada paga mesmo assim.
    config()->set('consultas.fontes_pausadas', ['protestos']);
    $chaves = array_map(fn ($f) => $f->chave(), $registry->fontesDe(['protestos', 'certidao_stj']));
    expect($chaves)->toContain('certidao_stj')->not->toContain('protestos')
        ->and($registry->cobre(['protestos']))->toBeFalse();

    // `get()` continua devolvendo a fonte pausada: o follow-up das 2 etapas precisa resolver
    // pedidos JÁ PAGOS e em voo (CertidaoPedidoService::verificar).
    expect($registry->get('protestos'))->not->toBeNull();
});

test('badge classifica "Em andamento" como pendente ambar (nao indeterminado)', function () {
    $badge = \App\Support\CertidaoBadge::classificar(['status' => \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO], true);
    expect($badge['label'])->toBe('Em andamento')
        ->and($badge['hex'])->toBe(\App\Support\CertidaoBadge::HEX_INDETERMINADO)
        ->and($badge['indeterminado'] ?? false)->toBeFalse(); // não dispara "Sem emissão online"

    // Match por IGUALDADE, não substring: um status externo contendo "andamento" NÃO vira pendente.
    $baixa = \App\Support\CertidaoBadge::classificar(['status' => 'Baixa de ofício em andamento'], true);
    expect($baixa['label'])->not->toBe('Em andamento')
        ->and($baixa['hex'])->not->toBe(\App\Support\CertidaoBadge::HEX_INDETERMINADO);
});

test('CertidaoRegistro NAO grava certidao em andamento (pedido pendente, nao emitida)', function () {
    $reg = app(\App\Services\Consultas\CertidaoRegistro::class);
    $out = $reg->registrar('certidao_trf', ['status' => 'Em andamento'], 1, 'participante', 1, '19131243000197', 1);
    expect($out)->toBeNull();
});

test('fonte de lista: nada consta vira Negativa, registros viram Positiva com resumo', function () {
    // Veículo trocado de `protestos` para `falencias` em 2026-08-27: quem é testado aqui é a BASE
    // `FonteListaInfoSimples`, e `protestos` deixou de herdar dela ao migrar para a Direct Data.
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\FalenciasFonte;

    $nada = $fonte->normalizar(['data' => [['falencias' => []]]], 'sucesso');
    expect($nada['falencias']['status'])->toBe('Negativa')
        ->and($nada['falencias']['nada_consta'])->toBeTrue()
        ->and($nada['falencias']['total_registros'])->toBe(0);

    $com = $fonte->normalizar(['data' => [[
        'falencias' => [
            ['processo' => '0001', 'tipo' => 'Recuperação judicial', 'comarca' => 'Campo Grande', 'uf' => 'MS', 'endereco_ignorado' => 'x'],
        ],
    ]]], 'sucesso');
    // `camposResumo()` é allowlist: chave fora dela é DESCARTADA do registro (aqui, a ignorada).
    expect($com['falencias']['status'])->toBe('Positiva')
        ->and($com['falencias']['total_registros'])->toBe(1)
        ->and($com['falencias']['registros'][0])->toBe(['processo' => '0001', 'tipo' => 'Recuperação judicial', 'comarca' => 'Campo Grande', 'uf' => 'MS']);
});

test('fonte de lista trata 612 nao_encontrado como nada consta (Negativa)', function () {
    // Visto no smoke prod (lote 260): CEIS/CNEP devolvem 612 p/ CNPJ sem sanção — isso é
    // resposta boa ("nada consta"), não neutro.
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\CeisFonte;

    $bloco = $fonte->normalizar(['code' => 612, 'code_message' => 'sem dados'], 'nao_encontrado');
    expect($bloco['ceis']['status'])->toBe('Negativa')
        ->and($bloco['ceis']['nada_consta'])->toBeTrue()
        ->and($bloco['ceis']['total_registros'])->toBe(0)
        ->and($bloco['ceis'])->not->toHaveKey('comprovante');

    // Certidão comum mantém o comportamento neutro original no 612.
    $stj = (new CertidaoStjFonte)->normalizar(['code' => 612], 'nao_encontrado');
    expect($stj['certidao_stj']['status'])->toBe('NAO_ENCONTRADA');
});

test('comprovante do 612 é aproveitado quando a origem devolve o print do nada consta', function () {
    // A chamada 612 é BILLABLE: se veio print, ele é a evidência arquivável do "nada consta" —
    // antes o motor só lia site_receipt no 200 e o usuário pagava sem receber documento algum
    // (CEIS/CNEP/PGFN devedores/INPI no lote 263).
    $lista = (new \App\Services\Consultas\Fontes\Advocacia\CeisFonte)->normalizar([
        'code' => 612,
        'site_receipts' => ['https://example.test/ceis-nada-consta.pdf'],
    ], 'nao_encontrado');

    $certidao = (new CertidaoStjFonte)->normalizar([
        'code' => 612,
        'data' => [['site_receipt' => 'https://example.test/stj.pdf']],
    ], 'nao_encontrado');

    expect($lista['ceis']['comprovante'])->toBe('https://example.test/ceis-nada-consta.pdf')
        ->and($certidao['certidao_stj']['comprovante'])->toBe('https://example.test/stj.pdf');
});

test('presenter classifica bloco de lista Positiva como atencao no strip', function () {
    $user = \App\Models\User::factory()->create();
    $resultado = new \App\Models\ConsultaResultado([
        'resultado_dados' => [
            'protestos' => ['status' => 'Positiva', 'total_registros' => 2, 'mensagem' => 'Constam 2 registro(s).'],
            'certidao_stj' => ['status' => 'Negativa'],
        ],
    ]);

    $strip = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)
        ->certidoes($resultado, ['protestos', 'certidao_stj']);

    $porChave = collect($strip)->keyBy('chave');
    expect($porChave['protestos']['estado'])->toBe('atencao')
        ->and($porChave['certidao_stj']['estado'])->toBe('regular')
        ->and($porChave['certidao_stj']['sigla'])->toBe('STJ');
});

test('PF nativas nao sao vendaveis com o gate de smoke vazio (estado de producao)', function () {
    // Trava do gate: `receita-federal/cpf` e `tribunal/tse/certidao` não estão em
    // docs/provedores/infosimples/README.md — a grafia dos params foi inferida e 606/607 são BILLABLE.
    // Enquanto o contrato real não for colado na doc, elas não podem ser cobradas.
    // Zera os DOIS gates explicitamente: o .env de prod (montado no container de teste) pode ter
    // ADVOCACIA_FONTES_PF_LIBERADAS/PUBLICAS setado — o teste do "gate vazio" precisa ser determinístico.
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('advocacia.fontes_pf_liberadas', []);
    // `participacao_societaria` não responde a este gate: a prontidão dela é o dump da RFB estar
    // carregado localmente (`rfb:socios:disponivel`), não o InfoSimples nem o gate de smoke — é
    // fonte gratuita, sem contrato de provedor a errar. Zerar o dump mantém esta asserção medindo
    // o gate que ela existe para medir, em vez de virar lista de tudo que já foi liberado.
    \Illuminate\Support\Facades\Cache::put('rfb:socios:disponivel', false, 300);
    // `pesquisa_previa_bens` também não responde a este gate: o provedor dela é o RPA do ONR
    // (`rpa.ativo` + `rpa.token`), não a InfoSimples. Entrou no catálogo PF em 2026-08 e passou a
    // aparecer aqui — desligar o RPA mantém a asserção medindo o gate da InfoSimples, que é o que
    // ela existe para medir, em vez de virar lista de tudo que já foi liberado.
    config()->set('rpa.ativo', false);
    $registry = app(FonteRegistry::class);

    expect($registry->get('cadastro_pf')->pronta())->toBeFalse()
        ->and($registry->get('quitacao_eleitoral')->pronta())->toBeFalse()
        ->and(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis('PF'))
        ->toBe([]);
});

/**
 * A lista MEDIDA, TRT a TRT: cada linha é uma chamada paga que provou o contrato da CEAT — ledger
 * em `docs/provedores/infosimples/smokes.md`. TRT novo entra aqui JUNTO da medição, nunca por
 * parentesco: TRT1 e TRT4 foram medidos com os mesmos params em 2026-09-11, minutos de distância,
 * e deram `200` e `607`.
 *
 * `true` = respondeu 200 recebendo documento + nome · `false` = devolveu o `607` billable "Apenas um
 * dos parâmetros deve ser informado: 'nome', 'cpf' ou 'cnpj'." e passou a receber o documento só.
 */
dataset('ceat_trt_medidos', [
    'TRT1 (RJ) aceita documento + nome · smoke 2026-09-11' => ['RJ', null, 1, true],
    'TRT2 (SP capital) aceita documento + nome · produção 2026-07-22' => ['SP', 'São Paulo', 2, true],
    'TRT4 (RS) quer o documento sozinho · smoke 2026-09-11' => ['RS', null, 4, false],
    'TRT6 (PE) quer o documento sozinho · smoke 2026-09-11' => ['PE', null, 6, false],
    'TRT7 (CE) quer o documento sozinho · smoke 2026-09-11' => ['CE', null, 7, false],
    'TRT8 (PA) quer o documento sozinho · smoke 2026-09-11' => ['PA', null, 8, false],
    'TRT9 (PR) quer o documento sozinho · smoke 2026-09-11' => ['PR', null, 9, false],
    'TRT10 (DF) quer o documento sozinho · smoke 2026-09-11' => ['DF', null, 10, false],
    'TRT11 (AM) aceita documento + nome · smoke 2026-09-11' => ['AM', null, 11, true],
    'TRT12 (SC) quer o documento sozinho · lote 622' => ['SC', null, 12, false],
    'TRT13 (PB) quer o documento sozinho · smoke 2026-09-11' => ['PB', null, 13, false],
    'TRT14 (RO) quer o documento sozinho · smoke 2026-09-11' => ['RO', null, 14, false],
    'TRT16 (MA) quer o documento sozinho · smoke 2026-09-11' => ['MA', null, 16, false],
    'TRT17 (ES) quer o documento sozinho · smoke 2026-09-11' => ['ES', null, 17, false],
    'TRT19 (AL) quer o documento sozinho · smoke 2026-09-11' => ['AL', null, 19, false],
    'TRT20 (SE) quer o documento sozinho · smoke 2026-09-11' => ['SE', null, 20, false],
    'TRT23 (MT) quer o documento sozinho · lote 478' => ['MT', null, 23, false],
    'TRT24 (MS) aceita documento + nome · produção 2026-07-22' => ['MS', null, 24, true],
]);

test('CEAT: o nome vai junto do documento só nos TRTs que MEDIRAM aceitar', function (string $uf, ?string $municipio, int $trt, bool $aceitaNome) {
    config()->set('consultas.ceat.trts_indisponiveis', []);
    $fonte = new CeatTrtFonte;

    $alvo = array_filter(['uf' => $uf, 'municipio' => $municipio, 'cnpj' => '19131243000197',
        'tipo_pessoa' => 'PJ', 'razao_social' => 'ACME LTDA', 'cpf_solicitante' => '11144477735']);

    expect($fonte->trtPara($alvo))->toBe($trt)
        ->and(array_key_exists('nome', $fonte->params($alvo)))->toBe($aceitaNome)
        // Documento sozinho é sobre o PARAM, não sobre a cobertura: o TRT segue vendável.
        ->and($fonte->aplicavelPara($alvo))->toBeTrue();
})->with('ceat_trt_medidos');

/**
 * 🔴 O TRT18 (GO) não chama o solicitante de `cpf_solicitante`. Medido no smoke de 2026-09-11,
 * `606` BILLABLE (R$ 0,20): "Os parâmetros 'cpf' ou 'cnpj', 'cpf_requerente' e 'nome_requerente'
 * devem ser informado." São dois nomes diferentes e um campo que nenhum outro TRT pediu — o NOME de
 * quem pede. Renomear só o CPF compraria o mesmo 606.
 *
 * O documento vai SOZINHO, sem o `nome` do alvo: a lista de obrigatórios não o cita, e 9 dos 12 TRTs
 * medidos até aqui recusam nome junto do documento com `607`. É a hipótese a confirmar no remedir.
 */
test('CEAT: TRT18 (GO) recebe o requerente com os nomes dele', function () {
    config()->set('consultas.ceat.trts_indisponiveis', []);
    $fonte = new CeatTrtFonte;
    $alvo = ['uf' => 'GO', 'cnpj' => '19131243000197', 'tipo_pessoa' => 'PJ', 'razao_social' => 'ACME LTDA',
        'cpf_solicitante' => '11144477735', 'nome_solicitante' => 'FULANO DE TAL'];

    expect($fonte->slugPara($alvo))->toBe('tribunal/trt18/ceat')
        ->and($fonte->params($alvo))->toBe([
            'cnpj' => '19131243000197',
            'cpf_requerente' => '11144477735',
            'nome_requerente' => 'FULANO DE TAL',
        ])
        ->and($fonte->aplicavelPara($alvo))->toBeTrue();

    // Sem o nome de quem pede, GO fica INDISPONÍVEL — sem chamada e sem o 606 cobrado.
    unset($alvo['nome_solicitante']);
    expect($fonte->aplicavelPara($alvo))->toBeFalse();
});

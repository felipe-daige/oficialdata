<?php

use App\Services\Consultas\Fontes\Advocacia\HistoricoVeicularFonte;
use App\Services\Consultas\Fontes\Advocacia\VinculosSocietariosFonte;
use App\Services\Consultas\Providers\DirectDataProvider;
use App\Services\Patrimonio\PatrimonioService;
use App\Support\Bem;
use Illuminate\Support\Facades\Http;

/**
 * Direct Data v3 — 2º provedor. Contrato: docs/provedores/directdata/README.md.
 *
 * 🔴 Nada aqui foi validado contra a API real: a conta ainda não tem saldo, e com saldo zero TODA
 * chamada volta `403`. Os payloads abaixo são montados a partir do schema OpenAPI de homologação
 * (721 schemas), não inventados — é a diferença entre "teste sintético fiel" e o defeito do SIGEF,
 * onde campo fictício passou no teste e o campo real quebrava.
 */
beforeEach(function () {
    config()->set('consultas.directdata_ativo', true);
    config()->set('consultas.providers.directdata.token', 'tok-test');
    config()->set('consultas.providers.directdata.base_url', 'https://apiv3.directd.com.br');
    config()->set('advocacia.fontes_publicas_liberadas', ['vinculos_societarios']);
});

// ───────────────────────────────────────────────────────────── provider

test('DirectData mapeia os 10 códigos HTTP para o vocabulário do motor', function () {
    $esperado = [
        200 => 'sucesso',
        201 => 'retry',
        202 => 'retry',
        400 => 'erro_participante',
        401 => 'fatal',
        403 => 'fatal',
        404 => 'nao_encontrado',
        408 => 'retry',
        500 => 'retry',
        503 => 'indeterminado',
    ];

    // `Http::fake()` EMPILHA stubs e o primeiro que casa vence — refazer o fake dentro do loop
    // devolveria a resposta da primeira volta em todas as outras. A sequência respeita a ordem.
    $sequencia = Http::fakeSequence();
    foreach (array_keys($esperado) as $http) {
        $sequencia->push(['metaDados' => ['mensagem' => 'x']], $http);
    }

    foreach ($esperado as $http => $status) {
        expect(app(DirectDataProvider::class)->consultar('Obito', ['CPF' => '52998224725'])->status)
            ->toBe($status, "HTTP {$http} deveria virar {$status}");
    }
});

test('DirectData: 404 é NADA CONSTA, não falha — é o retorno mais comum da busca de bens', function () {
    Http::fake(['*' => Http::response(['metaDados' => ['mensagem' => 'Não encontrado']], 404)]);

    $r = app(DirectDataProvider::class)->consultar('VinculosSocietarios', ['CNPJ' => '19131243000197']);

    // Tratar como erro faria alvo sem patrimônio parecer consulta quebrada.
    expect($r->status)->toBe('nao_encontrado')
        // ⚠️ Suposição declarada: o envelope NÃO tem campo de cobrança. Só o 200 é assumido
        // faturado até o primeiro smoke pago responder se o 404 cobra.
        ->and($r->foiFaturada())->toBeFalse();
});

test('DirectData: 200 é assumido faturado; sem token não sai chamada', function () {
    Http::fake(['*' => Http::response(['metaDados' => [], 'retorno' => []], 200)]);
    expect(app(DirectDataProvider::class)->consultar('Obito', ['CPF' => '1'])->foiFaturada())->toBeTrue();

    config()->set('consultas.providers.directdata.token', '');
    Http::fake();
    $semToken = app(DirectDataProvider::class)->consultar('Obito', ['CPF' => '1']);

    expect($semToken->status)->toBe('fatal')
        ->and($semToken->mensagem)->toContain('sem token');
    Http::assertNothingSent();
});

test('DirectData: o TOKEN vai na query (imposição do provedor) e a allowlist protege o saldo', function () {
    Http::fake(['*' => Http::response(['metaDados' => [], 'retorno' => []], 200)]);
    app(DirectDataProvider::class)->consultar('Obito', ['CPF' => '52998224725']);

    Http::assertSent(fn ($req) => str_contains($req->url(), 'TOKEN=tok-test')
        && str_contains($req->url(), '/api/Obito'));

    // Allowlist configurada bloqueia documento de fora SEM chamar — mesma proteção da InfoSimples.
    config()->set('consultas.directdata_teste_cpfs', ['11111111111']);
    Http::fake();
    $bloqueado = app(DirectDataProvider::class)->consultar('Obito', ['CPF' => '52998224725']);

    expect($bloqueado->status)->toBe('nao_aplicavel');
    Http::assertNothingSent();
});

// ───────────────────────────────────────────────────────────── fonte

test('vinculos_societarios: 503 vira INDISPONIVEL — a origem AVISA que está em manutenção', function () {
    $b = (new VinculosSocietariosFonte)->normalizar(
        ['metaDados' => ['mensagem' => 'Consulta em manutenção']], 'indeterminado'
    )['vinculos_societarios'];

    // Diferente da InfoSimples, aqui não precisa de gate por env: o provedor declara.
    expect($b['status'])->toBe('INDISPONIVEL')
        ->and($b['mensagem'])->toContain('manutenção');
});

test('vinculos_societarios: achata o grafo recursivo, dedupa e limita a profundidade', function () {
    $raw = ['metaDados' => [], 'retorno' => [
        'nomeEntidade' => 'FULANO',
        'detalhesPessoaFisica' => ['obito' => false, 'pep' => true, 'endereco' => [
            'logradouro' => 'AV PAULISTA', 'numero' => '1000', 'cidade' => 'São Paulo', 'uf' => 'SP',
        ]],
        'relacionamentos' => [[
            'documento' => '19131243000197',
            'nomeEntidade' => 'EMPRESA ALFA',
            'nivel' => 1,
            'status' => true,
            'detalhesPessoaJuridica' => ['dataAbertura' => '01/02/2010', 'baixada' => false],
            'historicos' => [['cargo' => 'SÓCIO-ADMINISTRADOR', 'status' => true, 'dataInicio' => '01/02/2010', 'dataFim' => null]],
            'relacionamentos' => [
                // nível 2 entra
                ['documento' => '11222333000181', 'nomeEntidade' => 'COLIGADA BETA', 'nivel' => 2, 'status' => true,
                    'relacionamentos' => [
                        // nível 3 é cortado — grafo sem teto vira jsonb de megabytes
                        ['documento' => '99888777000166', 'nomeEntidade' => 'NETA GAMA', 'nivel' => 3],
                    ]],
                // repetida em outro ramo: dedup por documento
                ['documento' => '19131243000197', 'nomeEntidade' => 'EMPRESA ALFA', 'nivel' => 2],
            ],
        ]],
    ]];

    $b = (new VinculosSocietariosFonte)->normalizar($raw)['vinculos_societarios'];
    $docs = array_column($b['relacionamentos'], 'documento');

    expect($b['status'])->toBe('Positiva')
        ->and($docs)->toBe(['19131243000197', '11222333000181'])
        ->and($b['pep'])->toBeTrue()
        ->and($b['endereco'])->toContain('AV PAULISTA')
        // A linha do tempo: é ela que prova (ou afasta) fraude à execução.
        ->and($b['relacionamentos'][0]['historicos'][0]['cargo'])->toBe('SÓCIO-ADMINISTRADOR')
        ->and($b['relacionamentos'][0]['historicos'][0]['data_inicio'])->toBe('01/02/2010');
});

// ───────────────────────────────────────────────────────────── bem

test('participação societária vira bem EMPRESA como INDICIO — nunca registro oficial', function () {
    $bens = app(PatrimonioService::class)->extrair(['vinculos_societarios' => [
        'status' => 'Positiva', 'nada_consta' => false,
        'relacionamentos' => [[
            'documento' => '19131243000197', 'nome' => 'EMPRESA ALFA', 'nivel' => 1, 'ativo' => true,
            'endereco' => 'AV PAULISTA, 1000',
            'historicos' => [['cargo' => 'SÓCIO-ADMINISTRADOR', 'data_inicio' => '01/02/2010']],
        ]],
    ]]);

    expect($bens)->toHaveCount(1)
        ->and($bens[0]['tipo'])->toBe(Bem::TIPO_EMPRESA)
        ->and($bens[0]['vinculo'])->toBe(Bem::VINCULO_SOCIO)
        // 🔴 Base revendida sem comprovante não é cadastro oficial. Equiparar um agregador à
        // JUCESP e a trava de não-rebaixamento faria a mentira grudar.
        ->and($bens[0]['confianca'])->toBe(Bem::CONFIANCA_INDICIO)
        ->and($bens[0]['descricao'])->toContain('SÓCIO-ADMINISTRADOR')
        // Sem cifra: participação não tem valor sem contrato social e balanço.
        ->and($bens[0]['medida_valor'])->toBeNull();
});

test('vínculo ENCERRADO não vira bem, e CPF no grafo não é patrimônio', function () {
    $bens = app(PatrimonioService::class)->extrair(['vinculos_societarios' => [
        'status' => 'Positiva', 'nada_consta' => false,
        'relacionamentos' => [
            // saiu da sociedade: é prova de fraude à execução, não patrimônio de hoje
            ['documento' => '19131243000197', 'nome' => 'EX-EMPRESA', 'ativo' => false],
            // pessoa relacionada (sócio do sócio): interessa como REDE, não como bem do alvo
            ['documento' => '52998224725', 'nome' => 'BELTRANO', 'ativo' => true],
            // sem `ativo` = não sei; entra, porque omitir bem existente é pior
            ['documento' => '11222333000181', 'nome' => 'EMPRESA GAMA'],
        ],
    ]]);

    expect($bens)->toHaveCount(1)
        ->and($bens[0]['identificador'])->toBe('11222333000181');
});

test('a relação PAGA aparece no card — o presenter lia só `registros`/`processos`', function () {
    $resultado = new \App\Models\ConsultaResultado(['resultado_dados' => [
        'vinculos_societarios' => [
            'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1,
            'relacionamentos' => [[
                'documento' => '19131243000197', 'nome' => 'EMPRESA ALFA', 'nivel' => 1,
            ]],
        ],
    ]]);

    $blocos = collect(app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($resultado))
        ->keyBy('chave');

    // 🔴 A fonte devolve `relacionamentos`; o presenter lia só `registros`/`processos`, então
    // "Registros encontrados" saía VAZIO num bloco que o cliente pagou R$ 3,00 para ver.
    $texto = json_encode($blocos['vinculos_societarios'] ?? [], JSON_UNESCAPED_UNICODE);

    expect($texto)->toContain('EMPRESA ALFA')
        ->and($texto)->toContain('19131243000197');
});

test('cargo de administrador não vira cota — o grafo mistura quem manda e quem tem', function () {
    // O agregador devolve, na MESMA lista, quem tem participação e quem só responde pela empresa.
    // Gravar `socio` para os dois escreve no dossiê uma cota que ninguém tem para penhorar.
    $bens = collect(app(PatrimonioService::class)->extrair(['vinculos_societarios' => [
        'status' => 'Positiva', 'nada_consta' => false,
        'relacionamentos' => [
            ['documento' => '19131243000197', 'nome' => 'ADMINISTRADA LTDA', 'ativo' => true,
                'historicos' => [['cargo' => 'DIRETOR', 'data_inicio' => '01/02/2010']]],
            ['documento' => '11222333000181', 'nome' => 'COM COTA LTDA', 'ativo' => true,
                'historicos' => [['cargo' => 'SÓCIO-ADMINISTRADOR', 'data_inicio' => '01/02/2010']]],
        ],
    ]]))->keyBy('identificador');

    expect($bens['19131243000197']['vinculo'])->toBe(Bem::VINCULO_ADMINISTRADOR)
        ->and($bens['11222333000181']['vinculo'])->toBe(Bem::VINCULO_SOCIO)
        // A confiança não muda: continua indício, seja cota ou cargo.
        ->and($bens['19131243000197']['confianca'])->toBe(Bem::CONFIANCA_INDICIO);
});

// ─────────────────────────────────────────── histórico veicular nacional

/**
 * `GET /api/HistoricoVeiculosNacional` — a única busca reversa documento → veículo vendável a
 * empresa privada. Payloads montados do contrato §6, nada medido com dinheiro ainda.
 */
test('histórico veicular: a relação de placas vira registros e o total vem da ORIGEM', function () {
    $bloco = (new HistoricoVeicularFonte)->normalizar([
        'metaDados' => ['mensagem' => 'Consulta realizada com sucesso', 'urlComprovante' => null],
        'retorno' => [
            // Shape do smoke real (lote 401): `documento` volta MASCARADO e os veículos vieram
            // SEM `municipio`/`uf`, mesmo o spec listando os dois.
            'documento' => '049.214.259-90',
            'proprietario' => 'JOAO PAULO SANTIN LIMA',
            'quantidadeVeiculos' => 2,
            'veiculos' => [
                ['placa' => 'GED-6634', 'chassi' => '95PBCK51DLB008306',
                    'marcaModelo' => 'CAOACHERY TIGGO 5X TXS', 'ano' => '2020'],
                ['placa' => 'GKI-6336', 'chassi' => 'JMYXLGF4WGZA01736',
                    'marcaModelo' => 'OUTLANDER 3.0 GT', 'ano' => '2016'],
            ],
        ],
    ])['historico_veicular'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(2)
        ->and($bloco['proprietario'])->toBe('JOAO PAULO SANTIN LIMA')
        ->and($bloco['registros'])->toHaveCount(2)
        ->and($bloco['registros'][0]['placa'])->toBe('GED-6634')
        ->and($bloco['registros'][0]['marca_modelo'])->toBe('CAOACHERY TIGGO 5X TXS')
        // Campo ausente na origem não vira chave vazia no jsonb.
        ->and($bloco['registros'][0])->not->toHaveKey('municipio')
        // 🔴 `ano` é o ano do VEÍCULO. Medido no lote 401: três carros do MESMO CPF voltaram 2020,
        // 2016 e 2019 — datação de base seria o mesmo número nos três. O rótulo "Ano de
        // Competência" do painel do provedor mentia, e a leitura anterior acreditou nele.
        ->and($bloco['registros'][0]['ano'])->toBe('2020')
        ->and($bloco['registros'][1]['ano'])->toBe('2016')
        // O desfecho POSITIVO precisa dizer o que a base NÃO sabe, senão 2 placas viram RENAJUD.
        ->and($bloco['mensagem'])->toContain('não informa a data de aquisição');
});

test('histórico veicular: relação AUSENTE é INDETERMINADO, relação VAZIA é Negativa', function () {
    $fonte = new HistoricoVeicularFonte;

    // A origem respondeu 200 e não disse nada sobre veículos: silêncio, não ausência de patrimônio.
    $mudo = $fonte->normalizar(['retorno' => ['documento' => '19131243000197']])['historico_veicular'];

    // A origem disse explicitamente que são zero.
    $zero = $fonte->normalizar(['retorno' => [
        'documento' => '19131243000197', 'quantidadeVeiculos' => 0, 'veiculos' => [],
    ]])['historico_veicular'];

    expect($mudo['status'])->toBe('INDETERMINADO')
        ->and($mudo['nada_consta'] ?? null)->toBeNull()
        ->and($zero['status'])->toBe('Negativa')
        ->and($zero['nada_consta'])->toBeTrue()
        ->and($zero['total_registros'])->toBe(0);
});

test('veículo vira bem INDETERMINADO e INDÍCIO — a base não separa dono atual de ex-dono', function () {
    $bens = app(PatrimonioService::class)->extrair(['historico_veicular' => [
        'status' => 'Positiva', 'nada_consta' => false, 'status_consulta' => 'SUCESSO',
        'registros' => [[
            'placa' => 'ABC1D23', 'chassi' => '9BWZZZ377VT004251', 'marca_modelo' => 'VW/GOL',
            'municipio' => 'SAO PAULO', 'uf' => 'SP', 'ano' => '2019',
        ]],
    ]]);

    expect($bens)->toHaveCount(1)
        ->and($bens[0]['tipo'])->toBe(Bem::TIPO_VEICULO)
        ->and($bens[0]['identificador'])->toBe('ABC1D23')
        // 🔴 As duas invariantes do produto nesta fonte. `proprietario` seria afirmar propriedade
        // atual sobre retrato anual; `REGISTRO_OFICIAL` equipararia um agregador ao RENAVAM.
        ->and($bens[0]['vinculo'])->toBe(Bem::VINCULO_INDETERMINADO)
        ->and($bens[0]['confianca'])->toBe(Bem::CONFIANCA_INDICIO)
        ->and($bens[0]['descricao'])->toContain('VW/GOL')
        ->and($bens[0]['descricao'])->toContain('2019')
        ->and($bens[0]['uf'])->toBe('SP');
});

test('sem placa o bem cai no CHASSI — placa Mercosul vem vazia em base anual', function () {
    $bens = app(PatrimonioService::class)->extrair(['historico_veicular' => [
        'status' => 'Positiva', 'nada_consta' => false,
        'registros' => [['chassi' => '9BWZZZ377VT004251', 'marca_modelo' => 'VW/GOL', 'uf' => 'SP']],
    ]]);

    expect($bens[0]['identificador'])->toBe('9BWZZZ377VT004251');
});

test('nada consta não gera bem — alvo sem carro não é consulta quebrada', function () {
    expect(app(PatrimonioService::class)->extrair(['historico_veicular' => [
        'status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => [],
    ]]))->toBe([]);
});

test('escada de preço do veicular: R$ 3,00 no Corporativo, R$ 4,90 sem plano', function () {
    $resolver = app(\App\Support\Consultas\PrecoFontePorPlanoResolver::class);

    // 🔴 O mapa é chaveado pelo `codigo` do plano, que INVERTE em relação ao nome exibido:
    // `enterprise` = "Corporativo". Escrever pelo nome da tela daria o preço do tier errado.
    expect(config('advocacia.precos_por_plano.historico_veicular.enterprise'))->toBe(3.00)
        ->and(config('advocacia.precos_por_plano.historico_veicular.corporativo'))->toBe(3.50)
        ->and(config('advocacia.precos_por_plano.historico_veicular.escritorio'))->toBe(4.00)
        // Plano ausente do mapa paga o cheio — ausência nunca vira desconto.
        ->and(config('advocacia.precos_por_plano.historico_veicular.profissional'))->toBeNull()
        ->and(config('advocacia.precos.historico_veicular'))->toBe(4.90)
        // Todo tier fica acima do custo de tabela: nenhum degrau vende no prejuízo.
        ->and(config('consultas.fontes.historico_veicular'))->toBe(1.80);

    expect($resolver)->toBeInstanceOf(\App\Support\Consultas\PrecoFontePorPlanoResolver::class);
});

test('achar veículo NÃO é badge de alerta, e a relação sai com placa e chassi no card', function () {
    $resultado = new \App\Models\ConsultaResultado(['resultado_dados' => [
        'historico_veicular' => [
            'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1,
            'registros' => [[
                'placa' => 'GED-6634', 'chassi' => '95PBCK51DLB008306',
                'marca_modelo' => 'CAOACHERY TIGGO 5X TXS', 'ano' => '2020',
            ]],
        ],
    ]]);

    $bloco = collect(app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($resultado))
        ->firstWhere('chave', 'historico_veicular');

    // 🔴 O `CertidaoBadge` lê `Positiva` como pendência: achar os carros do alvo saía "Atenção".
    expect($bloco['badge'] ?? null)->toBeNull()
        // 🔴 E os quatro campos eram descartados por falta de rótulo — a linha saía
        // "Registro retornado pela fonte.", sem a placa que o cliente pagou para ver (lote 401).
        ->and($bloco['listas'][0]['titulo'])->toBe('Registros encontrados')
        ->and($bloco['listas'][0]['linhas'][0])->toBe(
            'Placa: GED-6634 · Chassi: 95PBCK51DLB008306 · Marca e modelo: CAOACHERY TIGGO 5X TXS · Ano: 2020'
        )
        ->and($bloco['listas'][0]['linhas'][0])->not->toContain('Registro retornado pela fonte');
});

test('o resultado 1291 (já pago) não perde o ano com o rename de ano_competencia', function () {
    // Compatibilidade de leitura, não de escrita: a fonte grava `ano` daqui pra frente, e o
    // registro gravado ANTES da medição continua legível na relação de bens.
    $bens = app(PatrimonioService::class)->extrair(['historico_veicular' => [
        'status' => 'Positiva', 'nada_consta' => false,
        'registros' => [['placa' => 'GED-6634', 'marca_modelo' => 'TIGGO 5X', 'ano_competencia' => '2020']],
    ]]);

    expect($bens[0]['descricao'])->toBe('TIGGO 5X · 2020');
});

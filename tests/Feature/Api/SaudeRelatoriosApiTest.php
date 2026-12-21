<?php

use App\Models\ConsultaLote;
use App\Models\FonteChamada;
use App\Models\IntegracaoStatus;
use App\Models\RelatorioPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\TemposFontesService;
use App\Services\Api\DocumentosPessoaApi;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido;
use App\Services\Consultas\StatusIntegracoesService;
use App\Support\Onr\CertidoesRiTipo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(fn () => throw new RuntimeException('A rota de saúde tentou chamar uma origem.'));
    Bus::fake();
    Queue::fake();
    config(['api.relatorios.contas' => [], 'api.relatorios.isentas' => [], 'cache.default' => 'array']);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 17:02:00', 'UTC'));
    $this->rota = '/v1/relatorios/saude';
});

function tokenSaudeRelatorios(bool $listada = true, bool $escopoCompleto = true): string
{
    $owner = User::factory()->create(['credits' => 100]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $token = app(TokenApiService::class)->emitir($conta, $owner, 'Saúde', ['consultas:todas'])['texto'];
    if (! $escopoCompleto) {
        $conta->tokens()->latest('id')->first()->forceFill(['abilities' => ['consultas:cndt']])->save();
    }
    if ($listada) {
        config(['api.relatorios.contas' => [...config('api.relatorios.contas'), $conta->id]]);
    }

    return $token;
}

function fonteSaudeRelatorios(string $chave, string $status, array $dados = []): IntegracaoStatus
{
    return IntegracaoStatus::create($dados + [
        'chave' => $chave, 'nome' => $chave, 'status' => $status, 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
    ]);
}

function ligarBasesDePessoa(): void
{
    config(['telegram.ponte.ativa' => true, 'telegram.skynet.comandos.cpf' => true, 'telegram.skynet.comandos.nome' => true,
        'consultas.sollos_ativo' => true, 'consultas.providers.sollos.token' => 'sk_teste']);
}

it('exige token, conta autorizada e escopo de todos os relatórios antes de ler a saúde', function () {
    $this->mock(TemposFontesService::class)->shouldNotReceive('ultimas24h');

    $this->getJson($this->rota)->assertUnauthorized()->assertJsonPath('code', 401);
    $this->withToken(tokenSaudeRelatorios(listada: false))->getJson($this->rota)
        ->assertForbidden()->assertJsonPath('code', 403);
    app('auth')->forgetGuards();
    $this->withToken(tokenSaudeRelatorios(escopoCompleto: false))->getJson($this->rota)
        ->assertForbidden()->assertJsonPath('header.billable', false);
    Http::assertNothingSent();
});

it('publica todas as dependências e agrega as últimas 24 h sem abrir, enfileirar ou cobrar', function () {
    config(['relatorios.imovel.escritura.onus' => false]);
    $token = tokenSaudeRelatorios();
    $data = now()->subHours(3);
    $incidente = fonteSaudeRelatorios('registradores_matricula', IntegracaoStatus::STATUS_FORA, [
        'mensagem' => 'Emissão indisponível — incidente teste.', 'detectado_em' => $data,
        'previsao_disponibilidade_em' => '2026-12-16',
    ]);
    fonteSaudeRelatorios('cndt', IntegracaoStatus::STATUS_FORA);
    fonteSaudeRelatorios('integracao_interna_teste', IntegracaoStatus::STATUS_FORA);
    foreach ([
        ['sucesso', 30000, now()->subHours(2)],
        [null, 70000, now()->subDay()],
        ['retry', 120000, now()],
        ['nao_aplicavel', 5, now()],
        ['sucesso', 100, now()->subDay()->subSecond()],
        ['sucesso', 100, now()->addSecond()],
    ] as [$status, $ms, $em]) {
        FonteChamada::create(['fonte_chave' => 'registradores_matricula', 'provedor' => 'onr_teste', 'slug' => 'matricula',
            'status' => $status, 'duracao_ms' => $ms, 'created_at' => $em]);
    }
    FonteChamada::create(['fonte_chave' => 'cndt', 'provedor' => 'tribunal_teste', 'slug' => 'cndt',
        'status' => FonteChamada::STATUS_EXCECAO, 'duracao_ms' => 170, 'created_at' => now()]);
    Bus::fake();
    Queue::fake();
    $resposta = $this->withToken($token)->getJson($this->rota)->assertOk()
        ->assertJsonPath('code', 200)->assertJsonPath('header.billable', false)->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('data_count', 1)->assertJsonPath('data.gerado_em', '2026-12-14T17:02:00Z')
        ->assertJsonStructure(['data' => ['gerado_em', 'produtos' => ['*' => ['chave', 'status', 'fontes', 'essenciais']],
            'fontes' => ['*' => ['chave', 'nome', 'status', 'mensagem', 'desde', 'previsao', 'ultimas_24h', 'tempo_mediano_s']]]]);
    $fontes = collect($resposta->json('data.fontes'))->keyBy('chave');
    $produtos = collect($resposta->json('data.produtos'))->keyBy('chave');

    expect($fontes['registradores_matricula'])->toMatchArray([
        'status' => IntegracaoStatus::STATUS_FORA, 'mensagem' => 'Emissão indisponível, incidente teste.',
        'desde' => '2026-12-14T14:02:00Z', 'previsao' => '2026-12-16', 'ultimas_24h' => ['total' => 3, 'ok' => 2, 'falhas' => 1],
        'tempo_mediano_s' => 50.0,
    ])->and($fontes['cndt']['ultimas_24h'])->toBe(['total' => 1, 'ok' => 0, 'falhas' => 1])
        ->and($fontes['cndt']['tempo_mediano_s'])->toBeNull()
        ->and($fontes['registradores_certidao']['ultimas_24h'])->toBe(['total' => 0, 'ok' => 0, 'falhas' => 0])
        ->and($fontes->has('integracao_interna_teste'))->toBeFalse()
        ->and($fontes['registradores_matricula']['status'])->toBe(app(StatusIntegracoesService::class)->listar()->firstWhere('chave', 'registradores_matricula')->status)
        ->and($produtos['relatorio-imovel:compra'])->toMatchArray(['status' => 'fora', 'essenciais' => ['registradores_matricula']])
        ->and($produtos['relatorio-imovel:escritura']['status'])->toBe('fora')
        ->and($produtos['relatorio-imovel:escritura']['fontes'])->not->toContain('registradores_certidao_onus')
        ->and($produtos['relatorio-imovel:anunciar']['fontes'])->not->toContain('cndt')
        ->and($produtos['relatorio-inquilino']['status'])->toBe('degradado')
        ->and($produtos['relatorio-inquilino']['essenciais'])->toBe([])
        ->and($produtos['relatorio-bens']['fontes'])->toContain('bcb_valores_receber', 'sigef_parcelas', 'sigef_detalhes_parcela');

    foreach (['compra', 'anunciar', 'escritura', 'vigia'] as $modo) {
        expect($produtos->has('relatorio-imovel:'.$modo))->toBeTrue();
    }
    foreach ([...DocumentosPessoaApi::DOCS, 'cadeia', 'pesquisa-nacional', 'pesquisa-previa', 'pesquisa-qualificada',
        'protocolo-eletronico', 'monitor-registral', 'matricula', 'inteiro-teor', 'certidao-iptu'] as $doc) {
        expect($produtos->has('documento:'.$doc))->toBeTrue($doc);
    }
    foreach (array_filter(CertidaoRiTipoPedido::tipos(), CertidoesRiTipo::aberta(...)) as $chave) {
        expect($produtos['documento:certidao:'.$chave]['essenciais'])->toBe([$chave]);
    }
    expect($produtos->pluck('fontes')->flatten()->unique()->sort()->values()->all())->toBe($fontes->keys()->sort()->values()->all())
        ->and($produtos['relatorio-imovel:compra']['fontes'])->toContain('cnd_imovel_municipal', 'protestos', 'cndt')
        ->and($produtos['documento:certidao-civel-tj']['fontes'])->toContain('certidao_tjsp_civel')
        ->and($incidente->fresh()->status)->toBe(IntegracaoStatus::STATUS_FORA)
        ->and(ConsultaLote::count())->toBe(0)
        ->and(RelatorioPedido::count())->toBe(0)
        ->and(SaldoTransacao::count())->toBe(0);
    Bus::assertNothingDispatched();
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

it('omite um incidente encerrado em fonte automática sem apagar notas ou datas válidas', function () {
    $token = tokenSaudeRelatorios();
    config(['advocacia.grupos' => []]);
    $recuperadas = ['protestos', 'sigef_parcelas', 'sigef_detalhes_parcela'];
    $chaves = [...$recuperadas, 'cndt', 'cnd_federal', 'crf_fgts', 'certidao_trf'];
    $this->mock(App\Services\Api\FontesRelatoriosParceiro::class, function ($mock) use ($chaves) {
        $mock->shouldReceive('produtos')->once()->andReturn(['relatorio-inquilino' => [
            'fontes' => $chaves, 'essenciais' => [], 'essenciais_por_pessoa' => ['PF' => [], 'PJ' => []],
        ]]);
        $mock->shouldReceive('cadeiasDeReserva')->andReturn([]);
    });
    $incidente = [
        'origem' => IntegracaoStatus::ORIGEM_AUTO, 'mensagem' => 'Indisponibilidade temporária.',
        'detectado_em' => now()->subHours(3), 'previsao_disponibilidade_em' => '2026-12-16',
    ];
    foreach ($recuperadas as $chave) {
        fonteSaudeRelatorios($chave, IntegracaoStatus::STATUS_OPERACIONAL, $incidente);
    }
    fonteSaudeRelatorios('cndt', IntegracaoStatus::STATUS_OPERACIONAL, [
        'origem' => IntegracaoStatus::ORIGEM_MANUAL, 'mensagem' => 'Atendimento em horário especial.',
    ] + $incidente);
    fonteSaudeRelatorios('cnd_federal', IntegracaoStatus::STATUS_FORA, $incidente);
    fonteSaudeRelatorios('crf_fgts', IntegracaoStatus::STATUS_DEGRADADO, $incidente);
    fonteSaudeRelatorios('certidao_trf', IntegracaoStatus::STATUS_OPERACIONAL, ['mensagem' => null] + $incidente);

    $dados = $this->withToken($token)->getJson($this->rota)->assertOk()->json('data');
    $fontes = array_column($dados['fontes'], null, 'chave');
    foreach ($recuperadas as $chave) {
        expect($fontes[$chave])->toHaveKeys(['mensagem', 'desde', 'previsao'])->toMatchArray([
            'status' => 'operacional', 'mensagem' => null, 'desde' => null, 'previsao' => null,
        ]);
    }
    $datas = ['desde' => '2026-12-14T14:02:00Z', 'previsao' => '2026-12-16'];
    expect($fontes['cndt'])->toMatchArray(['status' => 'operacional', 'mensagem' => 'Atendimento em horário especial.'] + $datas)
        ->and($fontes['cnd_federal'])->toMatchArray(['status' => 'fora', 'mensagem' => $incidente['mensagem']] + $datas)
        ->and($fontes['crf_fgts'])->toMatchArray(['status' => 'degradado', 'mensagem' => $incidente['mensagem']] + $datas)
        ->and($fontes['certidao_trf'])->toMatchArray(['status' => 'operacional', 'mensagem' => null] + $datas)
        ->and($dados['produtos'][0]['status'])->toBe('degradado');

    // Só a resposta da API muda. O histórico e o painel de operação mantêm os registros.
    expect(IntegracaoStatus::whereIn('chave', $recuperadas)->where('mensagem', $incidente['mensagem'])
        ->whereNotNull('detectado_em')->whereNotNull('previsao_disponibilidade_em')->count())->toBe(3);
    Http::assertNothingSent();
});

it('aplica o mesmo status publicado e mantém a foto por 60 segundos', function () {
    $token = tokenSaudeRelatorios();
    $fonte = fonteSaudeRelatorios('cndt', IntegracaoStatus::STATUS_DEGRADADO);
    fonteSaudeRelatorios('registradores_matricula', IntegracaoStatus::STATUS_OPERACIONAL);
    fonteSaudeRelatorios('pesquisa_previa_bens', IntegracaoStatus::STATUS_OPERACIONAL);
    $leitura = fn () => $this->withToken($token)->getJson($this->rota)->assertOk()->json('data');

    // Sem sobreposição comercial, a linha persistida do /app/status é que vale.
    config(['advocacia.grupos' => []]);
    $primeira = $leitura();
    $produtos = collect($primeira['produtos'])->keyBy('chave');
    expect($produtos['documento:certidao-trabalhista']['status'])->toBe('degradado')
        ->and($produtos['documento:matricula']['status'])->toBe('operacional')
        ->and($produtos['documento:pesquisa-nacional']['status'])->toBe('operacional');
    $fonte->update(['status' => IntegracaoStatus::STATUS_MANUTENCAO]);
    $this->travel(59)->seconds();
    expect($leitura())->toBe($primeira);

    $this->travel(1)->seconds();
    $segunda = $leitura();
    expect($segunda['gerado_em'])->toBe('2026-12-14T17:03:00Z')
        ->and(collect($segunda['fontes'])->firstWhere('chave', 'cndt')['status'])->toBe('manutencao')
        ->and(collect($segunda['produtos'])->firstWhere('chave', 'documento:certidao-trabalhista')['status'])->toBe('fora')
        ->and(collect($segunda['produtos'])->firstWhere('chave', 'relatorio-imovel:compra')['status'])->toBe('degradado');

    // O cache do diagnóstico não abre a porta para outra conta.
    app('auth')->forgetGuards();
    $this->withToken(tokenSaudeRelatorios(listada: false))->getJson($this->rota)->assertForbidden();
});

it('mantém o estado e devolve indicadores nulos se a janela de métricas estourar', function () {
    $this->mock(TemposFontesService::class)->shouldReceive('ultimas24h')->once()->andReturnNull();
    $token = tokenSaudeRelatorios();
    fonteSaudeRelatorios('cndt', IntegracaoStatus::STATUS_FORA);
    $resposta = $this->withToken($token)->getJson($this->rota)->assertOk();

    expect(collect($resposta->json('data.fontes'))->firstWhere('chave', 'cndt'))
        ->toMatchArray(['status' => 'fora', 'ultimas_24h' => null, 'tempo_mediano_s' => null]);
    Http::assertNothingSent();
});

it('fonte essencial de um tipo de pessoa só derruba o produto para esse tipo', function () {
    // Sem sobreposição comercial, a linha persistida do /app/status é que vale.
    config(['relatorios.imovel.escritura.onus' => false, 'advocacia.grupos' => []]);
    $token = tokenSaudeRelatorios();
    foreach (['registradores_certidao', 'registradores_matricula', 'certidao_trf', 'cndt', 'protestos', 'cadastro'] as $chave) {
        fonteSaudeRelatorios($chave, IntegracaoStatus::STATUS_OPERACIONAL);
    }
    fonteSaudeRelatorios('cnd_federal', IntegracaoStatus::STATUS_FORA);

    $produtos = collect($this->withToken($token)->getJson($this->rota)->assertOk()->json('data.produtos'))->keyBy('chave');
    $kit = $produtos['relatorio-imovel:escritura'];

    expect($kit['essenciais_por_pessoa']['PJ'])->toContain('cnd_federal')
        ->and($kit['essenciais_por_pessoa']['PF'])->not->toContain('cnd_federal')
        ->and($kit['essenciais'])->toContain('cnd_federal')
        ->and($kit['status'])->not->toBe('fora')
        ->and($kit['fora_para'])->toBe(['PJ'])
        ->and($produtos['relatorio-bens']['essenciais_por_pessoa'])->toBe(['PF' => [], 'PJ' => ['cadastro']])
        ->and($produtos['documento:matricula']['fora_para'])->toBe([]);

    // A trava comum (certidão do imóvel) cai para os dois: aí o kit sai do ar.
    IntegracaoStatus::where('chave', 'registradores_certidao')->update(['status' => IntegracaoStatus::STATUS_FORA]);
    $this->travel(61)->seconds();
    $kit = collect($this->withToken($token)->getJson($this->rota)->json('data.produtos'))->firstWhere('chave', 'relatorio-imovel:escritura');
    expect($kit['status'])->toBe('fora')->and($kit['fora_para'])->toBe(['PF', 'PJ']);
});

it('reserva caída não degrada o produto enquanto outra fonte da mesma cadeia está operacional', function () {
    // 15/12/2026: o resumo nacional (Sollos desligou) e o CENPROT SP (API pausada) degradavam o
    // Posso comprar? e o Posso alugar? com a consulta de protestos com datas respondendo. A
    // composição pega a primeira candidata disponível; reserva parada não muda a entrega.
    config(['advocacia.grupos' => []]);
    $cadeia = ['protestos', 'cenprot_sp_protestos'];
    expect(app(App\Services\Api\FontesRelatoriosParceiro::class)->cadeiasDeReserva())->toBe([$cadeia]);
    $this->mock(App\Services\Api\FontesRelatoriosParceiro::class, function ($mock) use ($cadeia) {
        $mock->shouldReceive('produtos')->andReturn(['relatorio-inquilino' => [
            'fontes' => ['registradores_matricula', ...$cadeia], 'essenciais' => [],
            'essenciais_por_pessoa' => ['PF' => [], 'PJ' => []],
        ]]);
        $mock->shouldReceive('cadeiasDeReserva')->andReturn([$cadeia]);
    });
    fonteSaudeRelatorios('registradores_matricula', IntegracaoStatus::STATUS_OPERACIONAL);
    $principal = fonteSaudeRelatorios('protestos', IntegracaoStatus::STATUS_OPERACIONAL);
    fonteSaudeRelatorios('protestos_resumo', IntegracaoStatus::STATUS_MANUTENCAO);
    fonteSaudeRelatorios('cenprot_sp_protestos', IntegracaoStatus::STATUS_FORA);
    $status = fn () => collect(app(App\Services\Api\SaudeRelatoriosApi::class)->ler()['produtos'])
        ->firstWhere('chave', 'relatorio-inquilino')['status'];

    expect($status())->toBe('operacional');

    // A cadeia inteira parada: aí o protesto deixa de sair e o produto degrada.
    $principal->update(['status' => IntegracaoStatus::STATUS_FORA]);
    $this->travel(61)->seconds();
    expect($status())->toBe('degradado');
});

it('informa em qual produto a reserva cobre a falha e preserva as falhas das origens', function () {
    config(['advocacia.grupos' => []]);
    $direta = 'trf1_pje_segundo_grau';
    $reserva = 'pdpj_processos_trf1_g2';
    $degradada = 'tjpb_pje_primeiro_grau';
    $fontes = [$direta, $reserva, $degradada];
    $this->mock(App\Services\Api\FontesRelatoriosParceiro::class, function ($mock) use ($direta, $fontes) {
        $comum = ['essenciais' => [], 'essenciais_por_pessoa' => ['PF' => [], 'PJ' => []]];
        $mock->shouldReceive('produtos')->andReturn([
            'documento:processos' => ['fontes' => $fontes] + $comum,
            'relatorio-inquilino' => ['fontes' => [$direta]] + $comum,
        ]);
        $mock->shouldReceive('cadeiasDeReserva')->andReturn([]);
        $mock->shouldReceive('cobertasNaBuscaNacional')->once()->with($fontes, Mockery::type('array'))->andReturn([$direta => true]);
    });
    fonteSaudeRelatorios($direta, IntegracaoStatus::STATUS_FORA);
    fonteSaudeRelatorios($reserva, IntegracaoStatus::STATUS_OPERACIONAL);
    fonteSaudeRelatorios($degradada, IntegracaoStatus::STATUS_DEGRADADO);

    $data = $this->withToken(tokenSaudeRelatorios())->getJson($this->rota)->assertOk()->json('data');
    $produtos = collect($data['produtos'])->keyBy('chave');
    expect($produtos['documento:processos'])->toMatchArray([
        'fontes' => $fontes, 'fontes_cobertas' => [$direta], 'status' => 'degradado',
    ])->and($produtos['relatorio-inquilino'])->toMatchArray(['fontes_cobertas' => [], 'status' => 'degradado'])
        ->and(collect($data['fontes'])->firstWhere('chave', $direta)['status'])->toBe('fora');
});

it('não atribui ao documento avulso a reserva de protestos de outro produto', function () {
    config(['advocacia.grupos' => []]);
    $cadeia = ['protestos', 'cenprot_sp_protestos'];
    $this->mock(App\Services\Api\FontesRelatoriosParceiro::class, function ($mock) use ($cadeia) {
        $mock->shouldReceive('produtos')->andReturn([
            'relatorio-inquilino' => [
                'fontes' => $cadeia, 'essenciais' => [], 'essenciais_por_pessoa' => ['PF' => [], 'PJ' => []],
            ],
            'documento:protestos' => [
                'fontes' => ['protestos'], 'essenciais' => ['protestos'],
                'essenciais_por_pessoa' => ['PF' => ['protestos'], 'PJ' => ['protestos']],
            ],
        ]);
        $mock->shouldReceive('cadeiasDeReserva')->andReturn([$cadeia]);
    });
    fonteSaudeRelatorios('protestos', IntegracaoStatus::STATUS_FORA);
    fonteSaudeRelatorios('cenprot_sp_protestos', IntegracaoStatus::STATUS_OPERACIONAL);

    $produtos = collect(app(App\Services\Api\SaudeRelatoriosApi::class)->ler()['produtos'])->keyBy('chave');
    expect($produtos['documento:protestos'])->toMatchArray(['fontes_cobertas' => [], 'status' => 'fora'])
        ->and($produtos['relatorio-inquilino']['fontes_cobertas'])->toBe(['protestos']);
});

it('na busca nacional a reserva do PDPJ cobre a fonte própria fora, e só onde ela de fato assume', function (array $estados, array $cobertas) {
    // 16/12/2026: o TRF1 2º grau (Cloudflare) degradava a consulta de Processos com o PDPJ respondendo no
    // lugar. A composição só chama a reserva quando nenhuma outra fonte própria cobre o tribunal e o grau.
    $obtidas = app(App\Services\Api\FontesRelatoriosParceiro::class)->cobertasNaBuscaNacional(array_keys($estados), $estados);

    expect(array_keys($obtidas))->toBe($cobertas);
})->with([
    'reserva responde' => [['trf1_pje_primeiro_grau' => 'operacional', 'trf1_pje_segundo_grau' => 'fora', 'pdpj_processos_trf1_g2' => 'operacional'], ['trf1_pje_segundo_grau']],
    'reserva também fora' => [['trf1_pje_primeiro_grau' => 'operacional', 'trf1_pje_segundo_grau' => 'fora', 'pdpj_processos_trf1_g2' => 'fora'], []],
    'os dois graus fora pedem a reserva inteira' => [['trf1_pje_primeiro_grau' => 'fora', 'trf1_pje_segundo_grau' => 'fora', 'pdpj_processos_trf1' => 'operacional'], ['trf1_pje_primeiro_grau', 'trf1_pje_segundo_grau']],
    'reserva de outro grau' => [['trf1_pje_primeiro_grau' => 'operacional', 'trf1_pje_segundo_grau' => 'fora', 'pdpj_processos_trf1_g1' => 'operacional'], []],
    'degradada segue no plano' => [['trf1_pje_segundo_grau' => 'degradado', 'pdpj_processos_trf1_g2' => 'operacional'], []],
    'outra própria cobre o grau e a reserva não entra' => [['tjba_pje_segundo_grau' => 'fora', 'tjba_saj_segundo_grau' => 'operacional', 'pdpj_processos_tjba_g2' => 'operacional'], []],
]);

it('fonte que só conta liberada usa aparece com o estado real, não como manutenção', function (bool $operacional) {
    ligarBasesDePessoa();
    $token = tokenSaudeRelatorios();
    $status = $operacional ? IntegracaoStatus::STATUS_OPERACIONAL : IntegracaoStatus::STATUS_FORA;
    foreach (['investigativa_cpf', 'busca_cpf_por_nome', 'cadastro_quod'] as $chave) {
        fonteSaudeRelatorios($chave, $status);
    }
    // Em produção a API não é console: sem isto a trava por conta se abre sozinha e o teste não prova nada.
    (new ReflectionProperty(Illuminate\Foundation\Application::class, 'isRunningInConsole'))->setValue(app(), false);

    $dados = $this->withToken($token)->getJson($this->rota)->assertOk()->json('data');
    $fontes = collect($dados['fontes'])->keyBy('chave');
    $produtos = collect($dados['produtos'])->keyBy('chave');
    foreach (['investigativa_cpf', 'busca_cpf_por_nome'] as $chave) {
        expect($fontes[$chave]['status'])->toBe($status)->and($fontes[$chave]['mensagem'])->toBeNull();
    }
    foreach (['contatos-enderecos', 'cpf-pelo-nome', 'endereco-recente', 'endereco-completo'] as $doc) {
        expect($produtos['documento:'.$doc]['status'])->toBe($operacional ? 'operacional' : 'fora', $doc);
    }
})->with(['operacional' => true, 'fora do ar' => false]);

it('as duas bases juntas ficam fora quando só uma delas cai, e a outra consulta segue', function () {
    ligarBasesDePessoa();
    $token = tokenSaudeRelatorios();
    fonteSaudeRelatorios('investigativa_cpf', IntegracaoStatus::STATUS_FORA);
    fonteSaudeRelatorios('cadastro_quod', IntegracaoStatus::STATUS_OPERACIONAL);
    $produtos = collect($this->withToken($token)->getJson($this->rota)->assertOk()->json('data.produtos'))->keyBy('chave');

    expect($produtos['documento:endereco-completo']['status'])->toBe('fora')
        ->and($produtos['documento:contatos-enderecos']['status'])->toBe('fora')
        ->and($produtos['documento:endereco-recente']['status'])->toBe('operacional');
});

it('lê só as dependências da Ficha com os mesmos estados e motivos do catálogo completo', function () {
    ligarBasesDePessoa();
    fonteSaudeRelatorios('cndt', 'degradado', ['mensagem' => 'Intermitência']);
    fonteSaudeRelatorios('cnd_federal', 'fora');
    fonteSaudeRelatorios('nao_pertence_ao_produto', 'operacional');
    config(['consultas.fontes_pausadas' => ['crf_fgts']]);
    $composicao = app(\App\Services\Api\FontesRelatoriosParceiro::class)->produtos();
    $chaves = array_values(array_unique(array_merge(...array_column($composicao, 'fontes'))));
    $resumir = fn ($linhas) => $linhas->keyBy('chave')->sortKeys()
        ->map(fn ($linha) => $linha->only(['nome', 'status', 'mensagem', 'motivo_auto', 'detectado_em', 'previsao_disponibilidade_em']))->all();
    $status = app(StatusIntegracoesService::class);
    $completa = $resumir($status->listar($chaves)->whereIn('chave', $chaves));
    $apenas = $status->listarDependencias($chaves);

    expect($resumir($apenas))->toEqual($completa)
        ->and($apenas->pluck('chave')->all())->not->toContain('nao_pertence_ao_produto')
        ->and($apenas->firstWhere('chave', 'cndt')->relationLoaded('atualizadoPor'))->toBeFalse()
        ->and($status->listarDependencias([]))->toBeEmpty();
});

it('produz os sinais do catálogo da Ficha sem montar preço, cota ou logotipo', function () {
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $chaves = ['cndt', 'crf_fgts', 'cadastro_pf', 'cnd_federal', 'tjpb_pje_primeiro_grau'];
    $campos = ['chave', 'nome', 'estado', 'so_falta_liberar_conta', 'motivo_manutencao'];
    $itens = fn ($grupos) => collect($grupos)->pluck('fontes')->flatten(1)->keyBy('chave')->sortKeys();
    $completo = $itens($catalogo->grupos())->only($chaves)->map(fn ($item) => array_intersect_key($item, array_flip($campos)));
    $apenas = $itens($catalogo->gruposParaStatus($chaves));

    expect($apenas->has('cndt'))->toBeTrue()
        ->and($apenas->all())->toEqual($completo->all())
        ->and($catalogo->gruposParaStatus([]))->toBe([]);
});

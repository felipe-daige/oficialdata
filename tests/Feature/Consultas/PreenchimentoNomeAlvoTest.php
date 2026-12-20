<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\PrivCpfCadastro;
use App\Models\User;
use App\Services\Consultas\PreconsultaCpfStore;
use App\Services\Consultas\Providers\SkynetProvider;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Telegram\SkynetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.cpf', true);
    config()->set('telegram.skynet.precos.cpf', 1.00);
    config()->set('advocacia.fontes_publicas_liberadas', ['investigativa_cpf']);
    // A liberação por conta de fonte sensível tem teste próprio; aqui a conta já está habilitada.
    config()->set('advocacia.fontes_liberacao_por_conta', []);
    // O Gratuito paga pelo maior entre o preço próprio e o da categoria (investigação R$ 9,90 desde
    // out/2026). O teste é do fluxo oferta → clique → cobrança, então a categoria fica no R$ 1.
    config()->set('advocacia.preco_gratuito_por_categoria.investigacao', 1.00);
});

const CPF_PREFILL_ALVO = '52998224725';
const CNPJ_PREFILL_ALVO = '11444777000161';
const FINALIDADE_PREFILL_ALVO = 'Diligência patrimonial para exercício regular de direitos';

function fichaCpfPreenchimento(): string
{
    return <<<'TXT'
• CPF: 52998224725
• NOME: LUCIA ELIZABETE DEVECCHI
• SEXO: F
• NASCIMENTO: 10/04/1959
• MÃE: MARIA DEVECCHI
• PAI: JOSE DEVECCHI
• STATUS RECEITA FEDERAL: REGULAR
TXT;
}

function skynetPreenchendoCpf(): void
{
    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'cpf',
            'argumento' => CPF_PREFILL_ALVO,
            'respondeu' => true,
            'texto' => fichaCpfPreenchimento(),
            'respostas' => [],
        ]);
    }));
}

it('preenche CNPJ novo pela ficha pública sem cobrar nem criar alvo', function () {
    $user = User::factory()->create(['credits' => 30.00]);
    app()->instance(FichaCadastralPublica::class, new class extends FichaCadastralPublica
    {
        public function __construct() {}

        public function consultar(string $cnpj): array
        {
            return [
                'status' => 'sucesso',
                'cnpj' => $cnpj,
                'dados' => ['razao_social' => 'EMPRESA TESTE LTDA'],
                'consultado_em' => now()->toIso8601String(),
                'do_cache' => false,
            ];
        }
    });

    $this->actingAs($user)->postJson('/app/consulta/nova/alvo/prefill', [
        'documento' => CNPJ_PREFILL_ALVO,
        'tab_id' => 'fontes-prefill-cnpj',
    ])->assertOk()
        ->assertJsonPath('status', 'preenchido')
        ->assertJsonPath('nome', 'EMPRESA TESTE LTDA')
        ->assertJsonPath('gratuito', true)
        ->assertJsonPath('origem', 'Receita Federal via Minha Receita');

    expect((float) $user->fresh()->credits)->toBe(30.0)
        ->and(Participante::query()->count())->toBe(0);
});

it('reaproveita gratuitamente a identidade PF já conhecida', function () {
    $user = User::factory()->create(['credits' => 30.00]);
    PrivCpfCadastro::create([
        'user_id' => $user->id,
        'cpf' => CPF_PREFILL_ALVO,
        'nome' => 'PESSOA CONHECIDA',
        'birthdate' => '1980-05-03',
        'nome_mae' => 'MAE CONHECIDA',
    ]);

    $this->actingAs($user)->postJson('/app/consulta/nova/alvo/prefill', [
        'documento' => CPF_PREFILL_ALVO,
        'tab_id' => 'fontes-prefill-cpf',
    ])->assertOk()
        ->assertJsonPath('status', 'preenchido')
        ->assertJsonPath('nome', 'PESSOA CONHECIDA')
        ->assertJsonPath('dados_pf.birthdate', '1980-05-03')
        ->assertJsonPath('origem', 'Já conhecido nesta conta');

    expect((float) $user->fresh()->credits)->toBe(30.0);
});

it('mostra o consumo de especiais antes e depois de buscar a identidade, sem cobrar o reenvio', function () {
    $user = usuarioNoPlano('corporativo');
    \App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Teste']);
    $this->actingAs($user->fresh());
    $dados = ['documento' => CPF_PREFILL_ALVO, 'tab_id' => 'fontes-identidade'];
    $this->postJson('/app/consulta/nova/alvo/prefill', $dados)->assertOk()
        ->assertJsonPath('consulta_cpf.preco_reais', 0)
        ->assertJsonPath('consulta_cpf.cota.usado', 0)->assertJsonPath('consulta_cpf.cota.limite', 150);
    skynetPreenchendoCpf();
    foreach ([1, 2] as $tentativa) {
        $this->postJson('/app/consulta/nova/alvo/descobrir-cpf', $dados + [
            'idempotency_key' => 'consulta-cpf-coberta-001', 'finalidade' => FINALIDADE_PREFILL_ALVO, 'preco_confirmado' => 0,
        ])->assertOk()->assertJsonPath('preco_reais', 0)
            ->assertJsonPath('cota.usado', 1)->assertJsonPath('cota.restante', 149);
    }
    expect(\App\Models\FranquiaConsumoRegistro::sole()->fonte_chave)->toBe('investigativa_cpf');
});

it('recusa o débito da identificação por CPF se a consulta foi confirmada pela cota', function () {
    $user = User::factory()->create(['credits' => 30.00]);
    $this->mock(SkynetService::class)->shouldNotReceive('consultar');
    $this->actingAs($user)->postJson('/app/consulta/nova/alvo/descobrir-cpf', [
        'documento' => CPF_PREFILL_ALVO, 'tab_id' => 'fontes-valor-mudou',
        'idempotency_key' => 'consulta-cpf-coberta-002', 'finalidade' => FINALIDADE_PREFILL_ALVO, 'preco_confirmado' => 0,
    ])->assertUnprocessable()->assertJsonValidationErrors('preco_confirmado');
    expect((float) $user->fresh()->credits)->toBe(30.0);
});

it('oferece o preço sem consultar e só cobra após o clique explícito', function () {
    $user = User::factory()->create(['credits' => 30.00]);

    $this->actingAs($user)->postJson('/app/consulta/nova/alvo/prefill', [
        'documento' => CPF_PREFILL_ALVO,
        'tab_id' => 'fontes-paga-cpf',
    ])->assertOk()
        ->assertJsonPath('status', 'oferecer_consulta')
        ->assertJsonPath('consulta_cpf.disponivel', true)
        ->assertJsonPath('consulta_cpf.preco_reais', 19.9);

    expect((float) $user->fresh()->credits)->toBe(30.0);

    skynetPreenchendoCpf();
    $resposta = $this->actingAs($user)->postJson('/app/consulta/nova/alvo/descobrir-cpf', [
        'documento' => CPF_PREFILL_ALVO,
        'finalidade' => FINALIDADE_PREFILL_ALVO,
        'idempotency_key' => 'cpf-prefill-idempotente-001',
        'tab_id' => 'fontes-paga-cpf',
    ])->assertOk()
        ->assertJsonPath('nome', 'LUCIA ELIZABETE DEVECCHI')
        ->assertJsonPath('nascimento', '1959-04-10')
        ->assertJsonPath('pai', 'JOSE DEVECCHI');

    $token = (string) $resposta->json('preconsulta_token');
    expect(strlen($token))->toBe(64)
        ->and((float) $user->fresh()->credits)->toBe(10.1)
        ->and(app(PreconsultaCpfStore::class)->obter(
            $user,
            $token,
            CPF_PREFILL_ALVO,
            'fontes-paga-cpf',
        ))->not->toBeNull();

    // Retry HTTP: mesma resposta/token, sem segunda mensagem e sem segundo débito.
    $this->actingAs($user)->postJson('/app/consulta/nova/alvo/descobrir-cpf', [
        'documento' => CPF_PREFILL_ALVO,
        'finalidade' => FINALIDADE_PREFILL_ALVO,
        'idempotency_key' => 'cpf-prefill-idempotente-001',
        'tab_id' => 'fontes-paga-cpf',
    ])->assertOk()->assertJsonPath('preconsulta_token', $token);

    expect((float) $user->fresh()->credits)->toBe(10.1);

    // Outra ação/aba usa outra idempotência. O perfil durável fecha a segunda compra mesmo assim.
    $this->actingAs($user)->postJson('/app/consulta/nova/alvo/descobrir-cpf', [
        'documento' => CPF_PREFILL_ALVO,
        'finalidade' => FINALIDADE_PREFILL_ALVO,
        'idempotency_key' => 'cpf-prefill-outra-aba-0001',
        'tab_id' => 'fontes-paga-cpf-outra-aba',
    ])->assertOk()
        ->assertJsonPath('preco_reais', 0)
        ->assertJsonPath('do_cache', true)
        ->assertJsonPath('preconsulta_token', null);

    expect((float) $user->fresh()->credits)->toBe(10.1);
});

it('reaproveita a ficha paga no lote sem cobrar a fonte novamente', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 30.00]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => CPF_PREFILL_ALVO,
        'tipo_documento' => 'PF',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);
    skynetPreenchendoCpf();

    $token = (string) $this->actingAs($user)->postJson('/app/consulta/nova/alvo/descobrir-cpf', [
        'documento' => CPF_PREFILL_ALVO,
        'finalidade' => FINALIDADE_PREFILL_ALVO,
        'idempotency_key' => 'cpf-prefill-lote-00000001',
        'tab_id' => 'fontes-lote-cpf',
    ])->assertOk()->json('preconsulta_token');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['investigativa_cpf'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PF'],
        'tab_id' => 'fontes-lote-cpf',
        'finalidade_sensivel' => FINALIDADE_PREFILL_ALVO,
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $participante->id,
            'tipo_pessoa' => 'PF',
            'documento' => CPF_PREFILL_ALVO,
            'preconsulta_token' => $token,
        ]],
    ])->assertOk()
        ->assertJsonPath('custo_total_reais', 0)
        ->assertJsonPath('abatimento_preconsultas_reais', 19.9)
        ->assertJsonPath('desconto_total_reais', 19.9)
        ->assertJsonPath('cap_gratuito', null);

    $execucao = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$participante->id],
        'fontes' => ['investigativa_cpf'],
        'tab_id' => 'fontes-lote-cpf',
        'finalidade_sensivel' => FINALIDADE_PREFILL_ALVO,
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $participante->id,
            'tipo_pessoa' => 'PF',
            'documento' => CPF_PREFILL_ALVO,
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
            'preconsulta_token' => $token,
        ]],
    ])->assertOk()
        ->assertJsonPath('valor_cobrado_reais', 0);

    $lote = ConsultaLote::findOrFail($execucao->json('consulta_lote_id'));
    expect((float) $user->fresh()->credits)->toBe(10.1)
        ->and((float) $lote->creditos_cobrados)->toBe(0.0);

    Bus::assertBatched(function ($batch) use ($token) {
        $job = collect($batch->jobs)->first();

        return $job instanceof ProcessarConsultaJob
            && $job->preconsultas === ['investigativa_cpf' => $token]
            && $job->precosVenda['investigativa_cpf'] === 0.0;
    });

    expect(app(PreconsultaCpfStore::class)->respostaParaLote(
        $user->id,
        $token,
        CPF_PREFILL_ALVO,
        'fontes-lote-cpf',
        $lote->id,
    )?->raw['estruturado']['nome'] ?? null)->toBe('LUCIA ELIZABETE DEVECCHI');
});

it('persiste a ficha preconsultada no lote sem chamar novamente o provedor', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $user = User::factory()->create(['credits' => 30.00]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => CPF_PREFILL_ALVO,
        'tipo_documento' => 'PF',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);
    skynetPreenchendoCpf();

    $token = (string) $this->actingAs($user)->postJson('/app/consulta/nova/alvo/descobrir-cpf', [
        'documento' => CPF_PREFILL_ALVO,
        'finalidade' => FINALIDADE_PREFILL_ALVO,
        'idempotency_key' => 'cpf-prefill-pipeline-00001',
        'tab_id' => 'fontes-pipeline-cpf',
    ])->assertOk()->json('preconsulta_token');

    app()->instance(SkynetProvider::class, Mockery::mock(SkynetProvider::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('consultar');
    }));

    $execucao = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$participante->id],
        'fontes' => ['investigativa_cpf'],
        'tab_id' => 'fontes-pipeline-cpf',
        'finalidade_sensivel' => FINALIDADE_PREFILL_ALVO,
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $participante->id,
            'tipo_pessoa' => 'PF',
            'documento' => CPF_PREFILL_ALVO,
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
            'preconsulta_token' => $token,
        ]],
    ])->assertOk()->assertJsonPath('valor_cobrado_reais', 0);

    $lote = ConsultaLote::findOrFail($execucao->json('consulta_lote_id'));
    $resultado = ConsultaResultado::where('consulta_lote_id', $lote->id)->firstOrFail();

    expect($lote->status)->toBe(ConsultaLote::STATUS_CONCLUIDO)
        ->and($resultado->resultado_dados['investigativa_cpf']['nome'] ?? null)
        ->toBe('LUCIA ELIZABETE DEVECCHI')
        ->and($resultado->resultado_dados['investigativa_cpf']['pai'] ?? null)->toBe('JOSE DEVECCHI')
        ->and((float) $user->fresh()->credits)->toBe(10.1);
});

it('recusa token de outra aba antes de debitar o lote', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 30.00]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => CPF_PREFILL_ALVO,
        'tipo_documento' => 'PF',
        'razao_social' => 'LUCIA ELIZABETE DEVECCHI',
    ]);
    skynetPreenchendoCpf();

    $token = (string) $this->actingAs($user)->postJson('/app/consulta/nova/alvo/descobrir-cpf', [
        'documento' => CPF_PREFILL_ALVO,
        'finalidade' => FINALIDADE_PREFILL_ALVO,
        'idempotency_key' => 'cpf-prefill-aba-000000001',
        'tab_id' => 'aba-original-cpf',
    ])->assertOk()->json('preconsulta_token');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$participante->id],
        'fontes' => ['investigativa_cpf'],
        'tab_id' => 'outra-aba-cpf',
        'finalidade_sensivel' => FINALIDADE_PREFILL_ALVO,
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $participante->id,
            'tipo_pessoa' => 'PF',
            'documento' => CPF_PREFILL_ALVO,
            'nome' => 'LUCIA ELIZABETE DEVECCHI',
            'preconsulta_token' => $token,
        ]],
    ])->assertStatus(422)->assertJsonPath('preconsulta_invalida', true);

    expect((float) $user->fresh()->credits)->toBe(10.1)
        ->and(ConsultaLote::query()->count())->toBe(0);
});

it('renderiza os atalhos no modal e envia o token somente pelo payload do alvo', function () {
    $user = User::factory()->create();
    $html = $this->actingAs($user)->get('/app/consultas')->assertOk()->getContent();
    $js = file_get_contents(public_path('js/consulta-fontes.js'));

    expect($html)
        ->toContain('alvo-assoc-prefill-status')
        ->toContain('alvo-assoc-prefill-spinner')
        ->toContain('aria-live="polite"')
        ->toContain('alvo-assoc-descobrir-cpf-btn')
        ->and($js)
        ->toContain('/app/consulta/nova/alvo/prefill')
        ->toContain('window.seloCotaHtml(oferta.cota, { precoNoBotao: preco })')
        ->toContain('/app/consulta/nova/alvo/descobrir-cpf')
        ->toContain('payload.preconsulta_token')
        ->toContain('assocCpfEmVoo')
        ->toContain('preconsultasCpfDaAba')
        ->toContain('mantivemos o nome que você digitou')
        ->toContain('preconsulta_invalida')
        ->toContain('O total foi recalculado');
});

it('limita separadamente o prefill gratuito e a descoberta paga', function () {
    $prefill = Route::getRoutes()->getByName('app.consulta.nova.alvo.prefill');
    $descoberta = Route::getRoutes()->getByName('app.consulta.nova.alvo.descobrir-cpf');

    expect($prefill)->not->toBeNull()
        ->and($prefill->gatherMiddleware())->toContain('throttle:30,1,alvo-prefill')
        ->and($descoberta)->not->toBeNull()
        ->and($descoberta->gatherMiddleware())->toContain('throttle:5,1,alvo-descobrir-cpf');

    $servico = file_get_contents(app_path('Services/Investigacao/DescobrirIdentidadePorCpf.php'));
    expect($servico)
        ->toContain('investigacao:identidade-cpf:lock:')
        ->toContain('"{$ownerId}|{$cpf}"')
        ->toContain('resultadoConhecido($cpf)');
});

it('devolve a sede da Receita (UF e município do IBGE) para a tela sugerir onde consultar', function () {
    // A CND Estadual, a Municipal e o SINTEGRA dependem do LUGAR. Sem a sede conhecida antes de
    // executar, o usuário chuta o município (obrigatório na CND Municipal) e a escolha dele vence
    // a Receita dentro do job — foi o lote 930: empresa de Itajaí/SC consultada em Dourados/MS.
    $user = User::factory()->create(['credits' => 30.00]);
    app()->instance(FichaCadastralPublica::class, new class extends FichaCadastralPublica
    {
        public function __construct() {}

        public function consultar(string $cnpj): array
        {
            return [
                'status' => 'sucesso',
                'cnpj' => $cnpj,
                'dados' => ['razao_social' => 'AGIL LTDA', 'endereco' => ['uf' => 'sc', 'municipio' => 'ITAJAI']],
                'consultado_em' => now()->toIso8601String(),
                'do_cache' => true,
            ];
        }
    });

    $this->actingAs($user)->postJson('/app/consulta/nova/alvo/prefill', [
        'documento' => CNPJ_PREFILL_ALVO,
    ])->assertOk()
        ->assertJsonPath('sede.uf', 'SC')
        // Grafia da lista do IBGE: é a que o campo da tela aceita e o POST valida.
        ->assertJsonPath('sede.municipio', 'Itajaí');

    expect((float) $user->fresh()->credits)->toBe(30.0);
});

it('sem saldo para o preço, recusa com o valor que falta e não chama a origem', function () {
    $user = User::factory()->create(['credits' => 8.00]);
    $skynet = Mockery::mock(App\Services\Telegram\SkynetService::class);
    $skynet->shouldNotReceive('consultar');
    app()->instance(App\Services\Telegram\SkynetService::class, $skynet);

    $this->actingAs($user)->postJson('/app/consulta/nova/alvo/descobrir-cpf', [
        'documento' => CPF_PREFILL_ALVO, 'finalidade' => FINALIDADE_PREFILL_ALVO,
        'idempotency_key' => 'cpf-prefill-sem-saldo-001', 'tab_id' => 'fontes-sem-saldo',
    ])->assertStatus(402)->assertJsonPath('valor_necessario_reais', 19.9)->assertJsonPath('saldo_disponivel_reais', 8);
    expect((float) $user->fresh()->credits)->toBe(8.0);
});

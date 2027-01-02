<?php

use App\Models\AccountSubscription;
use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\PrivCpfCadastro;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Telegram\SkynetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.cpf', true);
    config()->set('telegram.skynet.precos.cpf', 1.00);
    // Preço fixo nesta suíte de débito, estorno e idempotência. O catálogo usa o maior dos dois.
    config()->set('advocacia.precos.investigativa_cpf', 1.00);
    config()->set('advocacia.preco_gratuito_por_categoria.investigacao', 1.00);
});

/** Ficha do `/cpf3` como o bot devolve: rótulos em caixa alta, data em `d/m/Y`. */
function fichaCpf3(): string
{
    return <<<'TXT'
• CPF: 52998224725
• NOME: LUCIA ELIZABETE DEVECCHI
• SEXO: F
• NASCIMENTO: 10/04/1959
• MÃE: MARIA DEVECCHI
• STATUS RECEITA FEDERAL: REGULAR
TXT;
}

function skynetRespondendo(string $texto, int $vezes = 1): void
{
    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto, $vezes) {
        $mock->shouldReceive('consultar')->times($vezes)->andReturn([
            'comando' => 'cpf', 'argumento' => '52998224725', 'respondeu' => true,
            'texto' => $texto, 'respostas' => [],
        ]);
    }));
}

function usuarioDescoberta(float $saldo = 10.00): User
{
    return User::factory()->create(['is_admin' => true, 'credits' => $saldo]);
}

const FINALIDADE_TESTE = 'Localização patrimonial para cumprimento de sentença';

it('descobre nome e nascimento do CPF, cobra uma vez e é idempotente', function () {
    $user = usuarioDescoberta();
    skynetRespondendo(fichaCpf3());

    $payload = [
        'documento' => '529.982.247-25',
        'finalidade' => FINALIDADE_TESTE,
        'idempotency_key' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
    ];

    $primeira = $this->actingAs($user)
        ->postJson('/app/investigacao/identidade', $payload)
        ->assertOk()
        ->assertJsonPath('preco', 1)
        ->assertJsonPath('cpf', '52998224725')
        ->assertJsonPath('nome', 'LUCIA ELIZABETE DEVECCHI')
        // 🔴 `10/04/1959` tem dia ≠ mês DE PROPÓSITO: `Carbon::parse` leria 4 de outubro e o teste
        // cairia. É o que garante que a conversão continue passando por `DataBr`.
        ->assertJsonPath('nascimento', '1959-04-10')
        ->assertJsonPath('do_cache', false);

    // Retry HTTP: mesma resposta, sem nova chamada ao bot e sem novo débito.
    $this->actingAs($user)
        ->postJson('/app/investigacao/identidade', $payload)
        ->assertOk()
        ->assertExactJson($primeira->json());

    expect((float) $user->fresh()->credits)->toBe(9.0)
        ->and(SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(1)
        // Efeito durável único: o perfil PF, para a segunda tentativa não recomprar o mesmo dado.
        ->and(PrivCpfCadastro::where('cpf', '52998224725')->value('birthdate')?->format('Y-m-d'))
        ->toBe('1959-04-10')
        // 🔴 Não cadastra ninguém: quem grava é o POST de abertura, com o usuário tendo visto.
        ->and(Cliente::count())->toBe(0)
        ->and(Investigacao::count())->toBe(0);
});

it('reconfere o preço da descoberta se outra aba usar a última especial do Comercial', function () {
    $user = usuarioNoPlano('corporativo');
    $user->forceFill(['is_admin' => true, 'credits' => 30.0])->save();
    $conta = \App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Comercial']);
    \App\Models\FranquiaConsumoRegistro::create(['account_id' => $conta->id, 'eixo' => 'especiais',
        'unidades' => 149, 'fonte_chave' => 'investigativa_cpf', 'alvo_chave' => 'outros', 'created_at' => now()]);
    skynetRespondendo(fichaCpf3());
    $this->actingAs($user->fresh());
    $dados = ['finalidade' => FINALIDADE_TESTE, 'preco_confirmado' => 0];
    $this->postJson('/app/investigacao/identidade', $dados + [
        'documento' => '52998224725', 'idempotency_key' => 'aba-um-ultima-unidade',
    ])->assertOk()->assertJsonPath('preco', 0)
        ->assertJsonPath('oferta.cota.usado', 150)->assertJsonPath('oferta.cota.cheia', true);
    $this->postJson('/app/investigacao/identidade', $dados + [
        'documento' => '11144477735', 'idempotency_key' => 'aba-dois-sem-unidade',
    ])->assertUnprocessable()->assertJsonValidationErrors('preco_confirmado');
    expect((float) $user->fresh()->credits)->toBe(30.0)
        ->and(SaldoTransacao::count())->toBe(0)
        ->and((int) \App\Models\FranquiaConsumoRegistro::sum('unidades'))->toBe(150);
});

it('não debita a descoberta por CPF no plano Corporativo', function () {
    $this->seed(Database\Seeders\SubscriptionPlanSeeder::class);
    $user = usuarioDescoberta(0.00);
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);
    skynetRespondendo(fichaCpf3());

    $this->actingAs($user)
        ->postJson('/app/investigacao/identidade', [
            'documento' => '52998224725',
            'finalidade' => FINALIDADE_TESTE,
            'idempotency_key' => 'bbbbbbbb-cccc-4ddd-8eee-ffffffffffff',
        ])
        ->assertOk()
        ->assertJsonPath('preco', 0);

    expect((float) $user->fresh()->credits)->toBe(0.0)
        ->and(SaldoTransacao::count())->toBe(0);
});

it('não cobra de novo por identidade que o perfil PF já conhece', function () {
    $user = usuarioDescoberta();
    skynetRespondendo(fichaCpf3());

    $comum = ['documento' => '52998224725', 'finalidade' => FINALIDADE_TESTE];

    $this->actingAs($user)
        ->postJson('/app/investigacao/identidade', $comum + ['idempotency_key' => str_repeat('a', 20)])
        ->assertOk();

    // Chave de idempotência DIFERENTE: sem o atalho do perfil PF, isto seria uma segunda cobrança.
    $this->actingAs($user)
        ->postJson('/app/investigacao/identidade', $comum + ['idempotency_key' => str_repeat('b', 20)])
        ->assertOk()
        ->assertJsonPath('preco', 0)
        ->assertJsonPath('do_cache', true)
        ->assertJsonPath('nome', 'LUCIA ELIZABETE DEVECCHI')
        ->assertJsonPath('nascimento', '1959-04-10');

    expect((float) $user->fresh()->credits)->toBe(9.0);
});

it('estorna quando a ponte não responde', function () {
    $user = usuarioDescoberta();

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'cpf', 'argumento' => '52998224725', 'respondeu' => false,
            'texto' => '', 'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson('/app/investigacao/identidade', [
            'documento' => '52998224725',
            'finalidade' => FINALIDADE_TESTE,
            'idempotency_key' => str_repeat('c', 20),
        ])
        ->assertStatus(503);

    // O cliente não assume o risco da ponte: silêncio devolve o dinheiro.
    expect((float) $user->fresh()->credits)->toBe(10.0)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->count())->toBe(1);
});

it('exige finalidade declarada antes de buscar dado pessoal', function () {
    $user = usuarioDescoberta();

    $this->actingAs($user)
        ->postJson('/app/investigacao/identidade', [
            'documento' => '52998224725',
            'finalidade' => 'nada',
            'idempotency_key' => str_repeat('d', 20),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('finalidade');

    expect((float) $user->fresh()->credits)->toBe(10.0);
});

it('recusa documento que não é CPF inteiro, antes de qualquer cobrança', function () {
    $user = usuarioDescoberta();

    $this->actingAs($user)
        ->postJson('/app/investigacao/identidade', [
            'documento' => '19131243000197',
            'finalidade' => FINALIDADE_TESTE,
            'idempotency_key' => str_repeat('e', 20),
        ])
        ->assertStatus(422);

    expect((float) $user->fresh()->credits)->toBe(10.0);
});

it('fecha a porta quando o comando do bot está desligado', function () {
    config()->set('telegram.skynet.comandos.cpf', false);
    $user = usuarioDescoberta();

    $this->actingAs($user)
        ->postJson('/app/investigacao/identidade', [
            'documento' => '52998224725',
            'finalidade' => FINALIDADE_TESTE,
            'idempotency_key' => str_repeat('f', 20),
        ])
        ->assertStatus(503);

    expect((float) $user->fresh()->credits)->toBe(10.0);
});

it('respeita o gate fechado para quem não é admin', function () {
    // A janela está pública no ambiente atual. Este teste cobre especificamente o estado fechado,
    // sem depender do valor de BUSCA_BENS_PUBLICA de quem executa a suíte.
    config()->set('busca_bens.publica', false);
    config()->set('consulta_alvo.publico', false);
    $user = User::factory()->create(['is_admin' => false, 'credits' => 10.00]);

    $this->actingAs($user)
        ->postJson('/app/investigacao/identidade', [
            'documento' => '52998224725',
            'finalidade' => FINALIDADE_TESTE,
            'idempotency_key' => str_repeat('g', 20),
        ])
        ->assertStatus(403);
});

// ─────────────────────────────────────────────────────────────────────────────
// Dentro do quadro: `POST /app/investigacao/{id}/descobrir-nome`
//
// O irmão do endpoint de abertura, e a diferença que importa é de onde vem o CPF: aqui ele é
// rederivado do grafo a partir do `no_id`, nunca aceito do payload — sem isso a rota seria uma
// busca paga por documento arbitrário.
// ─────────────────────────────────────────────────────────────────────────────

function investigacaoPorCpf(User $user, ?string $finalidade = FINALIDADE_TESTE): Investigacao
{
    return Investigacao::create([
        'user_id' => $user->id,
        // Como a abertura sem nome cria: o título é o próprio documento.
        'nome' => '529.982.247-25',
        'alvo_tipo' => Investigacao::ALVO_DOCUMENTO,
        'alvo_documento' => '52998224725',
        'finalidade_lgpd' => $finalidade,
    ]);
}

it('descobre o nome do alvo dentro do quadro e troca o título que era o CPF', function () {
    $user = usuarioDescoberta();
    $investigacao = investigacaoPorCpf($user);
    skynetRespondendo(fichaCpf3());

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/descobrir-nome", [
            'no_id' => 'pf_52998224725',
            'idempotency_key' => str_repeat('d', 20),
        ])
        ->assertOk()
        ->assertJsonPath('nome', 'LUCIA ELIZABETE DEVECCHI')
        ->assertJsonPath('nascimento', '1959-04-10')
        ->assertJsonPath('nome_investigacao', 'LUCIA ELIZABETE DEVECCHI');

    expect((float) $user->fresh()->credits)->toBe(9.0)
        ->and($investigacao->fresh()->nome)->toBe('LUCIA ELIZABETE DEVECCHI')
        // Descobrir não cadastra: guardar como Cliente continua sendo o clique explícito.
        ->and(Cliente::count())->toBe(0);
});

it('recusa sem finalidade declarada na investigação, e não cobra', function () {
    $user = usuarioDescoberta();
    $investigacao = investigacaoPorCpf($user, null);

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('consultar');
    }));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/descobrir-nome", [
            'no_id' => 'pf_52998224725',
            'idempotency_key' => str_repeat('e', 20),
        ])
        ->assertStatus(422);

    expect((float) $user->fresh()->credits)->toBe(10.0);
});

it('recusa nó que não existe no quadro — o CPF vem da derivação, não do navegador', function () {
    $user = usuarioDescoberta();
    $investigacao = investigacaoPorCpf($user);

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('consultar');
    }));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/descobrir-nome", [
            'no_id' => 'pf_11144477735',
            'idempotency_key' => str_repeat('f', 20),
        ])
        ->assertStatus(422);

    expect((float) $user->fresh()->credits)->toBe(10.0);
});

it('recusa quando o nó já tem nome: não há o que comprar', function () {
    $user = usuarioDescoberta();
    $investigacao = investigacaoPorCpf($user);

    Cliente::create([
        'user_id' => $user->id,
        'nome' => 'LUCIA ELIZABETE DEVECCHI',
        'documento' => '52998224725',
    ]);

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        $mock->shouldNotReceive('consultar');
    }));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/descobrir-nome", [
            'no_id' => 'pf_52998224725',
            'idempotency_key' => str_repeat('g', 20),
        ])
        ->assertStatus(422);

    expect((float) $user->fresh()->credits)->toBe(10.0);
});

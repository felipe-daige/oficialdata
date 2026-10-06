<?php

use App\Actions\Consultas\GuardarCnpjsNaCarteira;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Investigacao\FichaCadastralPublica;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CNPJ fora da carteira vira cliente sozinho na etapa Alvos: a ficha pública (grátis, cacheada)
 * preenche o cadastro. CPF fica de fora — criar PF exige finalidade declarada (LGPD).
 */
beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
});

/** @param  array<string, array{status: string, dados?: array}>  $porCnpj */
function fichasFalsas(array $porCnpj, ?array &$pedidos = null): void
{
    $pedidos = [];
    // Dublê por herança, como as outras suítes da ficha pública: o serviço de baixo é `final`.
    $fake = new class($porCnpj, $pedidos) extends FichaCadastralPublica
    {
        public function __construct(private array $porCnpj, private array &$pedidos) {}

        public function respostasDeMuitas(array $cnpjs, int &$limite): array
        {
            $this->pedidos[] = $cnpjs;
            $saida = [];
            foreach ($cnpjs as $cnpj) {
                $r = $this->porCnpj[$cnpj] ?? ['status' => 'indisponivel'];
                $saida[$cnpj] = ['status' => $r['status'], 'cnpj' => $cnpj, 'dados' => $r['dados'] ?? [], 'consultado_em' => null, 'do_cache' => false];
            }

            return $saida;
        }
    };
    app()->instance(FichaCadastralPublica::class, $fake);
}

function fichaPetrobras(): array
{
    return ['status' => 'sucesso', 'dados' => [
        'razao_social' => 'PETROLEO BRASILEIRO S A PETROBRAS',
        'situacao_cadastral' => 'ATIVA',
        // Formato normalizado da fonte `cadastro`: o endereço vem aninhado.
        'endereco' => ['uf' => 'RJ', 'municipio' => 'RIO DE JANEIRO'],
    ]];
}

it('CNPJ fora da carteira vira cliente com a razão social e o endereço da Receita', function () {
    $user = User::factory()->create();
    fichasFalsas(['33000167000101' => fichaPetrobras()]);

    $r = app(GuardarCnpjsNaCarteira::class)->execute($user, ['33.000.167/0001-01']);

    $cliente = Cliente::where('user_id', $user->id)->where('documento', '33000167000101')->first();
    expect($cliente)->not->toBeNull()
        ->and($cliente->razao_social)->toBe('PETROLEO BRASILEIRO S A PETROBRAS')
        ->and($cliente->uf)->toBe('RJ')
        ->and($cliente->municipio)->toBe('RIO DE JANEIRO')
        ->and($cliente->tipo_pessoa)->toBe('PJ')
        ->and((bool) $cliente->ativo)->toBeTrue()
        ->and($r[0])->toMatchArray(['documento' => '33000167000101', 'status' => 'criado'])
        ->and($r[0]['item'])->toMatchArray([
            'tipo' => 'cliente', 'id' => $cliente->id, 'documento' => '33000167000101',
            'tipo_pessoa' => 'PJ', 'nome' => 'PETROLEO BRASILEIRO S A PETROBRAS', 'uf' => 'RJ',
        ]);
});

it('quem já está na carteira volta como está, sem consultar a Receita nem duplicar', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '33000167000101', 'razao_social' => 'PETROBRAS', 'nome' => 'PETROBRAS', 'ativo' => true]);
    $participante = Participante::create(['user_id' => $user->id, 'documento' => '00000000000191', 'razao_social' => 'BANCO DO BRASIL', 'cliente_id' => $cliente->id]);
    fichasFalsas([], $pedidos);

    $r = app(GuardarCnpjsNaCarteira::class)->execute($user, ['33000167000101', '00000000000191']);

    expect($r[0])->toMatchArray(['status' => 'existente'])
        ->and($r[0]['item'])->toMatchArray(['tipo' => 'cliente', 'id' => $cliente->id])
        ->and($r[1])->toMatchArray(['status' => 'existente'])
        ->and($r[1]['item'])->toMatchArray(['tipo' => 'participante', 'id' => $participante->id])
        ->and(Cliente::where('user_id', $user->id)->count())->toBe(1)
        ->and($pedidos)->toBe([]);
});

it('CPF, CNPJ inválido e CNPJ mascarado não viram cliente', function () {
    $user = User::factory()->create();
    fichasFalsas([], $pedidos);

    $r = collect(app(GuardarCnpjsNaCarteira::class)->execute($user, ['52998224725', '11222333000100', '00000958000105']))->keyBy('documento');

    expect($r['52998224725']['status'])->toBe('pf')
        ->and($r['11222333000100']['status'])->toBe('invalido')
        ->and($r['00000958000105']['status'])->toBe('invalido')
        ->and(Cliente::where('user_id', $user->id)->count())->toBe(0)
        ->and($pedidos)->toBe([]);
});

it('CNPJ que a Receita não conhece não vira cliente', function () {
    $user = User::factory()->create();
    fichasFalsas(['11222333000181' => ['status' => 'nao_encontrado']]);

    $r = app(GuardarCnpjsNaCarteira::class)->execute($user, ['11222333000181']);

    expect($r[0]['status'])->toBe('inexistente')
        ->and(Cliente::where('user_id', $user->id)->count())->toBe(0);
});

it('origem fora do ar não cria cliente anônimo: fica para tentar de novo', function () {
    $user = User::factory()->create();
    fichasFalsas(['33000167000101' => ['status' => 'indisponivel']]);

    $r = app(GuardarCnpjsNaCarteira::class)->execute($user, ['33000167000101']);

    expect($r[0]['status'])->toBe('indisponivel')
        ->and(Cliente::where('user_id', $user->id)->count())->toBe(0);
});

it('no teto de clientes do plano o CNPJ volta como limite, sem estourar', function () {
    $user = User::factory()->create();
    fichasFalsas(['33000167000101' => fichaPetrobras()]);
    $teto = Mockery::mock(EntitlementService::class)->makePartial();
    $teto->shouldReceive('podeAdicionarCliente')->andReturn(false);
    app()->instance(EntitlementService::class, $teto);

    $r = app(GuardarCnpjsNaCarteira::class)->execute($user, ['33000167000101']);

    expect($r[0]['status'])->toBe('limite')
        ->and(Cliente::where('user_id', $user->id)->count())->toBe(0);
});

it('repetido conta uma vez e a Receita é consultada uma vez só, no lote inteiro', function () {
    $user = User::factory()->create();
    fichasFalsas(['33000167000101' => fichaPetrobras()], $pedidos);

    $r = app(GuardarCnpjsNaCarteira::class)->execute($user, ['33000167000101', '33.000.167/0001-01']);

    expect($r)->toHaveCount(1)
        ->and($pedidos)->toHaveCount(1)
        ->and($pedidos[0])->toBe(['33000167000101']);
});

it('🔴 nunca passa do lote máximo por chamada: o excedente é recusado sem consultar', function () {
    $user = User::factory()->create();
    fichasFalsas([], $pedidos);
    $muitos = array_map(fn ($i) => str_pad((string) $i, 14, '0', STR_PAD_LEFT), range(1, GuardarCnpjsNaCarteira::MAX_POR_CHAMADA + 5));

    expect(fn () => app(GuardarCnpjsNaCarteira::class)->execute($user, $muitos))
        ->toThrow(InvalidArgumentException::class)
        ->and($pedidos)->toBe([]);
});

it('rota: salva os CNPJs da lista e devolve o item no shape da relação', function () {
    config(['consulta_alvo.publico' => true]);
    $user = User::factory()->create();
    fichasFalsas(['33000167000101' => fichaPetrobras()]);

    $this->actingAs($user)
        ->postJson('/app/consultas/alvos/carteira', ['documentos' => ['33000167000101', '52998224725']])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('resultados.0.status', 'criado')
        ->assertJsonPath('resultados.0.item.tipo', 'cliente')
        ->assertJsonPath('resultados.1.status', 'pf');
});

it('rota: recusa mais que o lote máximo', function () {
    config(['consulta_alvo.publico' => true]);
    $user = User::factory()->create();
    fichasFalsas([]);
    $muitos = array_fill(0, GuardarCnpjsNaCarteira::MAX_POR_CHAMADA + 1, '33000167000101');

    $this->actingAs($user)->postJson('/app/consultas/alvos/carteira', ['documentos' => $muitos])->assertStatus(422);
});

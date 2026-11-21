<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => \Illuminate\Support\Facades\Queue::fake());

function payloadTrialCelular(): array
{
    $d = \Carbon\CarbonImmutable::now('America/Sao_Paulo')->addDay();
    while ($d->isWeekend()) {
        $d = $d->addDay();
    }

    return [
        'area_atuacao' => ['advocacia'], 'especialidades' => ['civel', 'credito'],
        'tamanho_operacao' => '11_50', 'usuarios' => '2_5',
        'consultas_prioritarias' => ['certidoes', 'bens'], 'volume_mensal' => '21_100',
        'ferramenta_atual' => ['jusbrasil', 'sites_oficiais'], 'gasto_mensal' => '100_500',
        'maior_dor' => ['tempo'],
        'decisor' => 'eu', 'prazo_decisao' => 'este_mes', 'canal_preferido' => 'video',
        'como_conheceu' => ['google', 'indicacao'],
        'site_ou_instagram' => '', 'resolver_agora' => 'Certidões de 30 clientes.',
        'reuniao_data' => $d->format('Y-m-d'), 'reuniao_hora' => '14:00',
    ];
}

test('pedido de trial sem celular confirmado e recusado', function () {
    $dono = User::factory()->celularNaoConfirmado()->create(['credits' => 0]);
    app(AccountService::class)->ensureForOwner($dono);

    $this->actingAs($dono)->postJson('/app/ganhe-saldo', payloadTrialCelular())
        ->assertStatus(422)
        ->assertJsonPath('message', 'Confirme seu celular para solicitar o trial.');

    expect(\Illuminate\Support\Facades\DB::table('trial_qualificacoes')->count())->toBe(0);
});

test('pagina do trial mostra o caminho para confirmar o celular', function () {
    $dono = User::factory()->celularNaoConfirmado()->create(['credits' => 0]);
    app(AccountService::class)->ensureForOwner($dono);

    $this->actingAs($dono)->get('/app/ganhe-saldo')
        ->assertOk()
        ->assertSee('/app/verificar-contato?opcional=1', false)
        ->assertDontSee('data-bonus-formulario', false);
});

test('perfil mostra botao confirmar celular quando nao confirmado', function () {
    $user = User::factory()->celularNaoConfirmado()->create();

    $this->actingAs($user)->get('/app/perfil')->assertOk()->assertSee('Confirmar WhatsApp');
});

test('perfil nao mostra o botao quando confirmado', function () {
    $this->actingAs(User::factory()->create())->get('/app/perfil')->assertOk()->assertDontSee('Confirmar WhatsApp');
});

test('tela opcional abre para quem nao e obrigado', function () {
    $user = User::factory()->celularNaoConfirmado()->create();

    $this->actingAs($user)->get('/app/verificar-contato?opcional=1&voltar=/app/ganhe-saldo')->assertOk()->assertSee('Confirme seu celular');
});

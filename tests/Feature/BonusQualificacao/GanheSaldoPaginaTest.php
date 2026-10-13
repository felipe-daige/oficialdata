<?php

use App\Models\AccountMember;
use App\Models\TrialQualificacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => \Illuminate\Support\Facades\Queue::fake());

function payloadBonusHttp(array $sobrescreve = []): array
{
    return array_merge([
        'area_atuacao' => ['advocacia'], 'especialidades' => ['civel', 'credito'],
        'tamanho_operacao' => '11_50', 'usuarios' => '2_5',
        'consultas_prioritarias' => ['certidoes', 'bens'], 'volume_mensal' => '21_100',
        'ferramenta_atual' => ['jusbrasil', 'sites_oficiais'], 'gasto_mensal' => '100_500',
        'maior_dor' => ['tempo'],
        'decisor' => 'eu', 'prazo_decisao' => 'este_mes', 'canal_preferido' => 'video',
        'como_conheceu' => ['google', 'indicacao'],
        'site_ou_instagram' => '', 'resolver_agora' => 'Certidões de 30 clientes.',
        'reuniao_data' => proximoDiaUtilBonus(), 'reuniao_hora' => '14:00',
    ], $sobrescreve);
}

function proximoDiaUtilBonus(int $depois = 1): string
{
    $d = \Carbon\CarbonImmutable::now('America/Sao_Paulo')->addDays($depois);
    while ($d->isWeekend()) {
        $d = $d->addDay();
    }

    return $d->format('Y-m-d');
}

beforeEach(function () {
    $this->dono = User::factory()->create(['credits' => 0, 'email_verified_at' => now()]);
    app(AccountService::class)->ensureForOwner($this->dono);
});

it('mostra o formulário para o dono elegível', function () {
    $this->actingAs($this->dono)->get('/app/ganhe-saldo')
        ->assertOk()
        ->assertSee('data-bonus-formulario', false)
        ->assertSee('Eu decido')
        ->assertSee('Serviços cobrados à parte');
});

it('envio válido não credita e a página vira acompanhamento', function () {
    $this->actingAs($this->dono)->postJson('/app/ganhe-saldo', payloadBonusHttp())
        ->assertOk()->assertJsonPath('success', true);

    expect($this->dono->fresh()->credits)->toBe(0.0);

    $this->get('/app/ganhe-saldo')->assertOk()
        ->assertDontSee('data-bonus-formulario', false)
        ->assertSee('Em análise')
        ->assertSee('só são liberadas depois do primeiro depósito');
});

it('reenvio devolve 409 sem somar', function () {
    $this->actingAs($this->dono)->postJson('/app/ganhe-saldo', payloadBonusHttp())->assertOk();
    $this->postJson('/app/ganhe-saldo', payloadBonusHttp())->assertStatus(409);

    expect($this->dono->fresh()->credits)->toBe(0.0);
});

it('recusa valor fora da whitelist e campo obrigatório ausente', function () {
    $this->actingAs($this->dono)->postJson('/app/ganhe-saldo', payloadBonusHttp(['decisor' => 'hacker']))
        ->assertStatus(422)->assertJsonValidationErrors('decisor');
    $this->postJson('/app/ganhe-saldo', payloadBonusHttp(['ferramenta_atual' => ['jusbrasil', 'hacker']]))
        ->assertStatus(422)->assertJsonValidationErrors('ferramenta_atual.1');
    $this->postJson('/app/ganhe-saldo', payloadBonusHttp(['reuniao_hora' => '03:00']))
        ->assertStatus(422)->assertJsonValidationErrors('reuniao_hora');
    $this->postJson('/app/ganhe-saldo', payloadBonusHttp(['resolver_agora' => '']))
        ->assertStatus(422)->assertJsonValidationErrors('resolver_agora');

    expect(TrialQualificacao::count())->toBe(0);
});

it('colaborador não acessa nem envia', function () {
    $colab = User::factory()->create(['email_verified_at' => now()]);
    AccountMember::create([
        'account_id' => $this->dono->fresh()->ownedAccount->id,
        'user_id' => $colab->id,
        'papel' => AccountMember::PAPEL_ADMIN,
        'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_ADMIN),
        'entrou_em' => now(),
    ]);

    $this->actingAs($colab)->get('/app/ganhe-saldo')->assertForbidden();
    $this->actingAs($colab)->postJson('/app/ganhe-saldo', payloadBonusHttp())->assertForbidden();
    expect(TrialQualificacao::count())->toBe(0);
});

it('quem já teve trial vê que não é elegível', function () {
    $this->dono->forceFill(['trial_used' => true])->save();

    $this->actingAs($this->dono)->get('/app/ganhe-saldo')->assertOk()
        ->assertDontSee('data-bonus-formulario', false)
        ->assertSee('já utilizou o trial');
});

it('a aba aparece para o dono elegível na família de saldo', function () {
    $this->actingAs($this->dono)->get('/app/saldo')->assertOk()
        ->assertSee('href="/app/ganhe-saldo" data-link data-no-active', false);
});

it('a aba some para quem já teve trial', function () {
    $this->dono->forceFill(['trial_used' => true])->save();

    // Asserção na ABA (markup do x-abas-pagina), não no rótulo: o item do Ctrl+K também está no HTML.
    $this->actingAs($this->dono)->get('/app/saldo')->assertOk()
        ->assertDontSee('href="/app/ganhe-saldo" data-link data-no-active', false);
});

it('grava respostas múltiplas como lista e o horário sugerido num campo só', function () {
    $this->actingAs($this->dono)->postJson('/app/ganhe-saldo', payloadBonusHttp())->assertOk();

    $r = TrialQualificacao::firstOrFail()->respostas;
    expect($r['ferramenta_atual'])->toBe(['jusbrasil', 'sites_oficiais'])
        ->and($r['como_conheceu'])->toBe(['google', 'indicacao'])
        ->and($r['reuniao_sugerida'])->toBe(proximoDiaUtilBonus().' 14:00')
        ->and($r)->not->toHaveKey('reuniao_data');
});

it('pergunta da área só é exigida quando a área foi marcada', function () {
    $this->actingAs($this->dono)
        ->postJson('/app/ganhe-saldo', payloadBonusHttp(['especialidades' => []]))
        ->assertStatus(422)->assertJsonValidationErrors('especialidades');

    $this->postJson('/app/ganhe-saldo', payloadBonusHttp([
        'area_atuacao' => ['contabilidade'], 'especialidades' => ['civel'], 'regimes_clientes' => ['simples'],
    ]))->assertOk();

    expect(TrialQualificacao::firstOrFail()->respostas)->not->toHaveKey('especialidades')
        ->toHaveKey('regimes_clientes');
});

it('recusa reunião no fim de semana, hoje ou longe demais', function () {
    $sabado = \Carbon\CarbonImmutable::now('America/Sao_Paulo')->addDays(2)->next(\Carbon\CarbonInterface::SATURDAY)->format('Y-m-d');

    $this->actingAs($this->dono);
    foreach ([$sabado, \Carbon\CarbonImmutable::now('America/Sao_Paulo')->format('Y-m-d'), proximoDiaUtilBonus(40)] as $dia) {
        $this->postJson('/app/ganhe-saldo', payloadBonusHttp(['reuniao_data' => $dia]))
            ->assertStatus(422)->assertJsonValidationErrors('reuniao_data');
    }
    expect($this->dono->fresh()->credits)->toBe(0.0);
});

it('mostra o horário confirmado pelo admin', function () {
    $this->actingAs($this->dono)->postJson('/app/ganhe-saldo', payloadBonusHttp())->assertOk();
    TrialQualificacao::firstOrFail()->forceFill([
        'status' => TrialQualificacao::REUNIAO,
        'reuniao_em' => \Carbon\CarbonImmutable::create(2026, 10, 7, 17, 30, 0, 'UTC'),
    ])->save();

    $this->get('/app/ganhe-saldo')->assertOk()
        ->assertSee('Conversa marcada')
        ->assertSee('Quarta, 07/10 às 14:30');
});

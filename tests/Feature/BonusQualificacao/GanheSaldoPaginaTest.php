<?php

use App\Models\AccountMember;
use App\Models\TrialQualificacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function payloadBonusHttp(array $sobrescreve = []): array
{
    return array_merge([
        'ferramenta_atual' => 'jusbrasil', 'gasto_mensal' => '100_500',
        'tamanho_operacao' => '11_50', 'usuarios' => '2_5',
        'consultas_prioritarias' => ['certidoes'],
        'decisor' => 'eu', 'prazo_decisao' => 'este_mes', 'como_conheceu' => 'google',
        'site_ou_instagram' => '', 'resolver_agora' => 'Certidões de 30 clientes.',
        'disponibilidade' => ['seg_manha'],
    ], $sobrescreve);
}

beforeEach(function () {
    $this->dono = User::factory()->create(['credits' => 0, 'email_verified_at' => now()]);
    app(AccountService::class)->ensureForOwner($this->dono);
});

it('mostra o formulário para o dono elegível', function () {
    $this->actingAs($this->dono)->get('/app/ganhe-saldo')
        ->assertOk()
        ->assertSee('data-bonus-formulario', false)
        ->assertSee('Eu decido');
});

it('envio válido credita e a página vira acompanhamento', function () {
    $this->actingAs($this->dono)->postJson('/app/ganhe-saldo', payloadBonusHttp())
        ->assertOk()->assertJsonPath('success', true);

    expect($this->dono->fresh()->credits)->toBe(10.0);

    $this->get('/app/ganhe-saldo')->assertOk()
        ->assertDontSee('data-bonus-formulario', false)
        ->assertSee('Em análise');
});

it('reenvio devolve 409 sem somar', function () {
    $this->actingAs($this->dono)->postJson('/app/ganhe-saldo', payloadBonusHttp())->assertOk();
    $this->postJson('/app/ganhe-saldo', payloadBonusHttp())->assertStatus(409);

    expect($this->dono->fresh()->credits)->toBe(10.0);
});

it('recusa valor fora da whitelist e campo obrigatório ausente', function () {
    $this->actingAs($this->dono)->postJson('/app/ganhe-saldo', payloadBonusHttp(['decisor' => 'hacker']))
        ->assertStatus(422)->assertJsonValidationErrors('decisor');
    $this->postJson('/app/ganhe-saldo', payloadBonusHttp(['disponibilidade' => ['dom_manha']]))
        ->assertStatus(422)->assertJsonValidationErrors('disponibilidade.0');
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
        ->assertSee('já recebeu');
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

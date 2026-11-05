<?php

use App\Models\User;
use App\Services\Cadastro\CadastroOpcoesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    // Receita fora do ar: o cadastro não depende dela (mesmo arranjo do CadastroEnxutoTest).
    Http::fake(fn () => Http::response([], 503));
});

// Nome próprio: helper Pest é GLOBAL e `payloadEnxuto` já existe no CadastroEnxutoTest.
function payloadIntencao(array $overrides = []): array
{
    return array_merge([
        'form_versao' => '2',
        'nome' => 'Marina Alencar Dias',
        'email' => 'marina.intencao@escritorio.com.br',
        'telefone' => '67991234567',
        'senha' => 'Xk9382mZqp01',
        'senha_confirmation' => 'Xk9382mZqp01',
        'cpf' => '11144477735',
        'documento' => '11222333000181',
        'perfil_conta' => 'advogado',
        'origem_cadastro' => 'instagram',
        'terms_aceitos' => '1',
    ], $overrides);
}

function postIntencao(array $payload)
{
    return test()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro', $payload);
}

function usuarioIntencao(): User
{
    return User::where('email', 'marina.intencao@escritorio.com.br')->firstOrFail();
}

it('grava o subtipo escolhido e manda para o destino dele', function () {
    postIntencao(payloadIntencao([
        'intencao' => 'investigar',
        'objetivo_inicial' => 'socios-vinculos',
    ]))->assertOk()->assertJsonPath('redirect', '/app/investigacao');

    expect(usuarioIntencao()->objetivo_inicial)->toBe('socios-vinculos');
});

it('sem subtipo cai no primeiro objetivo da intencao escolhida', function () {
    postIntencao(payloadIntencao(['intencao' => 'acompanhar']))
        ->assertOk()
        ->assertJsonPath('redirect', '/app/processos');

    expect(usuarioIntencao()->objetivo_inicial)->toBe('monitorar-processo');
});

it('leva a rotina do escritorio para os prazos', function () {
    postIntencao(payloadIntencao([
        'intencao' => 'rotina',
        'objetivo_inicial' => 'prazos-audiencias',
    ]))->assertOk()->assertJsonPath('redirect', '/app/prazos');
});

it('recusa intencao fora do vocabulario', function () {
    postIntencao(payloadIntencao(['intencao' => 'pagar-menos']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['intencao']);
});

it('recusa subtipo forjado em vez de redirecionar para ele', function () {
    postIntencao(payloadIntencao([
        'intencao' => 'consultar',
        'objetivo_inicial' => '/app/admin/usuarios',
    ]))->assertStatus(422)->assertJsonValidationErrors(['objetivo_inicial']);
});

it('o subtipo vence a intencao quando as duas discordam', function () {
    postIntencao(payloadIntencao([
        'intencao' => 'rotina',
        'objetivo_inicial' => 'monitorar-processo',
    ]))->assertOk()->assertJsonPath('redirect', '/app/processos');
});

it('cadastro sem intencao nenhuma continua caindo no primeiro objetivo da persona', function () {
    $esperado = collect(config('cadastro.objetivos.advogado'))->first()['destino'];

    postIntencao(payloadIntencao())->assertOk()->assertJsonPath('redirect', $esperado);
});

it('oferece as quatro intencoes na ordem da tela', function () {
    expect(array_keys(app(CadastroOpcoesService::class)->intencoes()))
        ->toBe(['consultar', 'investigar', 'acompanhar', 'rotina']);
});

it('cada objetivo da intencao aponta para um destino dentro de /app', function () {
    $opcoes = app(CadastroOpcoesService::class);

    foreach (array_keys($opcoes->intencoes()) as $intencao) {
        $objetivos = $opcoes->objetivosDaIntencao('advogado', $intencao);

        expect($objetivos)->not->toBeEmpty();
        foreach ($objetivos as $slug => $objetivo) {
            expect($objetivo['destino'])->toStartWith('/app/');
        }
    }
});

it('persona sem objetivo na intencao recebe a uniao das outras', function () {
    $opcoes = app(CadastroOpcoesService::class);

    // Contador não tem objetivo de investigação próprio: a tela mostra os das outras personas
    // em vez de abrir um cartão vazio.
    expect(config('cadastro.objetivos.contador'))
        ->each->toHaveKey('intencao')
        ->and(collect(config('cadastro.objetivos.contador'))->pluck('intencao'))
        ->not->toContain('investigar');

    expect(array_keys($opcoes->objetivosDaIntencao('contador', 'investigar')))
        ->toContain('socios-vinculos');
});

it('a saida "ainda explorando" fica fora dos cartoes de intencao', function () {
    $opcoes = app(CadastroOpcoesService::class);

    expect(array_keys($opcoes->objetivosSemIntencao('outro')))->toBe(['ainda-explorando']);

    foreach (array_keys($opcoes->intencoes()) as $intencao) {
        expect(array_keys($opcoes->objetivosDaIntencao('outro', $intencao)))
            ->not->toContain('ainda-explorando');
    }
});

it('toda persona tem a saida de escape, mesmo sem objetivo proprio sem intencao', function () {
    $opcoes = app(CadastroOpcoesService::class);

    // Só 'outro' declara "ainda estou explorando" no config; as demais herdam pela mesma união
    // que vale para os cartões — a pessoa nunca fica obrigada a escolher um caminho.
    $semEscape = array_values(array_filter(
        $opcoes->slugsDePersona(),
        fn (string $persona) => ! array_key_exists('ainda-explorando', $opcoes->objetivosSemIntencao($persona)),
    ));

    expect($semEscape)->toBe([]);
});

it('objetivo cadastrado pelo admin aparece no cartao da intencao dele', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    test()->actingAs($admin)->post('/app/admin/cadastro/opcoes', [
        'tipo' => 'objetivo',
        'persona' => 'advogado',
        'slug' => 'audiencia-virtual',
        'label' => 'Audiência virtual',
        'destino' => '/app/prazos',
        'intencao' => 'rotina',
        'ativo' => '1',
    ])->assertRedirect();

    $opcoes = app(CadastroOpcoesService::class);
    $opcoes->esquecer();

    expect(array_keys($opcoes->objetivosDaIntencao('advogado', 'rotina')))->toBe(['audiencia-virtual']);
});

it('admin nao salva objetivo com intencao fora do vocabulario', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    test()->actingAs($admin)->post('/app/admin/cadastro/opcoes', [
        'tipo' => 'objetivo',
        'persona' => 'advogado',
        'slug' => 'intencao-invalida',
        'label' => 'Qualquer coisa',
        'destino' => '/app/prazos',
        'intencao' => 'nao-existe',
        'ativo' => '1',
    ])->assertSessionHasErrors('intencao');
});

it('a tela do cadastro mostra os cartoes de intencao', function () {
    $resposta = test()->get('/cadastro')->assertOk();

    foreach (app(CadastroOpcoesService::class)->intencoes() as $slug => $intencao) {
        $resposta->assertSee($intencao['label'], false);
        $resposta->assertSee('data-intencao="'.$slug.'"', false);
    }
});

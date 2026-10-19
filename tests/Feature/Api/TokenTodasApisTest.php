<?php

use App\Models\ApiToken;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\TokenApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/**
 * Token sem escolha de API (Felipe, 2026-10-16): todo token chama todas as APIs abertas, inclusive
 * as que abrirem depois. Fonte sensível continua presa à liberação por CONTA e à `finalidade`, na
 * execução — o token não a abre por tabela.
 */
function contaTokenTodas(bool $admin = false): array
{
    $owner = User::factory()->create(['empresa' => 'Integrador', 'is_admin' => $admin]);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    return [$conta, $owner];
}

beforeEach(function () {
    foreach (['pesquisa-previa-bens', 'visualizacao-matricula', 'certidao-inteiro-teor', 'processos-tjgo'] as $slug) {
        Route::middleware(['api', 'api.token', "api.escopo:{$slug}"])
            ->get("/v1/_teste/todas/{$slug}", fn () => response()->json(['ok' => true]));
    }
});

it('o token emitido vale para todas as APIs abertas, sem escolher', function () {
    [$conta, $owner] = contaTokenTodas();
    $emitido = app(TokenApiService::class)->emitir($conta, $owner, 'ERP');

    expect($emitido['token']->abilities)->toBe(['consultas:todas']);
    // Nunca o curinga do Sanctum: `*` faria `can()` passar até para escopo que não é de consulta.
    expect($emitido['token']->abilities)->not->toContain('*');
    foreach (['pesquisa-previa-bens', 'visualizacao-matricula', 'certidao-inteiro-teor', 'processos-tjgo'] as $slug) {
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$emitido['texto'])->getJson("/v1/_teste/todas/{$slug}")->assertOk();
    }
});

it('token antigo, com escopo de uma API só, continua valendo para ela', function () {
    [$conta] = contaTokenTodas();
    $texto = $conta->createToken('antigo', ['consultas:pesquisa-previa-bens'])->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/_teste/todas/pesquisa-previa-bens')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/_teste/todas/processos-tjgo')->assertStatus(403);
});

it('a tela emite sem pedir APIs e diz que o token chama todas', function () {
    [, $owner] = contaTokenTodas();

    $html = $this->actingAs($owner)->get('/app/apis/tokens')->assertOk()->getContent();
    expect($html)->not->toContain('name="escopos[]"')
        ->and($html)->not->toContain('Editar APIs');

    $this->actingAs($owner)->post('/app/apis/tokens', ['nome' => 'ERP'])
        ->assertRedirect(route('app.apis.tokens'))
        ->assertSessionHasNoErrors();
    expect(ApiToken::firstOrFail()->abilities)->toBe(['consultas:todas']);

    $this->actingAs($owner)->get('/app/apis/tokens');
    expect($this->actingAs($owner)->get('/app/apis/tokens')->getContent())->toContain('Todas as APIs abertas');
});

/*
 * CNDT segue restrita ao admin. Inteiro teor abriu após a entrega real em 19/10/2026.
 */
it('CNDT continua restrita ao admin e inteiro teor abre para a conta comum', function () {
    $catalogo = app(CatalogoApisProprias::class);

    foreach (['cndt'] as $slug) {
        $spec = $catalogo->porSlug($slug);
        expect($spec->integravel())->toBeFalse($slug)
            ->and($spec->somenteAdmin())->toBeTrue($slug);
    }
    [$conta] = contaTokenTodas();
    expect($catalogo->porSlug('certidao-inteiro-teor')->integravel())->toBeTrue()
        ->and($catalogo->porSlug('certidao-inteiro-teor')->somenteAdmin())->toBeFalse()
        ->and($catalogo->abertaPara($catalogo->porSlug('certidao-inteiro-teor'), $conta))->toBeTrue();
    expect(app('router')->getRoutes()->getByName('api.v1.consultas.cndt'))->not->toBeNull()
        ->and(app('router')->getRoutes()->getByName('api.v1.consultas.certidao-inteiro-teor'))->not->toBeNull();
});

it('conta que não é admin toma recusa na CNDT, sem cobrar e sem lote', function () {
    [$conta, $owner] = contaTokenTodas();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP')['texto'];

    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/v1/consultas/cndt', ['cpf_cnpj' => '19131243000197'])
        ->assertStatus(404);

    expect(App\Models\ConsultaLote::where('user_id', $owner->id)->count())->toBe(0);
});

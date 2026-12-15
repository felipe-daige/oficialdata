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
 * as que abrirem depois. Fonte sensível continua presa à liberação por CONTA, na execução — o token
 * não a abre por tabela. A segunda trava que havia ali, `finalidade` obrigatória por chamada, saiu
 * da API em 2026-11-09.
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
    config(['rpa.sefaz_pi.base_url' => 'http://rpa-pi.test:3032']);
    foreach (['pesquisa-previa-bens', 'visualizacao-matricula', 'certidao-inteiro-teor', 'processos-tjgo-primeiro-grau'] as $slug) {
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
    foreach (['pesquisa-previa-bens', 'visualizacao-matricula', 'certidao-inteiro-teor', 'processos-tjgo-primeiro-grau'] as $slug) {
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$emitido['texto'])->getJson("/v1/_teste/todas/{$slug}")->assertOk();
    }
});

it('token antigo, com escopo de uma API só, continua valendo para ela', function () {
    [$conta] = contaTokenTodas();
    $texto = $conta->createToken('antigo', ['consultas:pesquisa-previa-bens'])->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/_teste/todas/pesquisa-previa-bens')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/_teste/todas/processos-tjgo-primeiro-grau')->assertStatus(403);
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
 * 🔴 **O exemplo de "restrita ao admin" era a CNDT, e ela ABRIU em 10/11/2026** — a decisão de
 * abrir era de 16/10 e nunca chegou ao código. O que este teste guarda não é a CNDT: é que um token
 * `consultas:todas` **não** alcança API de rota admin, e que a rota existe para o admin provar.
 * O exemplo passou a ser `cnd-estadual-ma` (SP abriu em 08/12/2026; desde 09/12 o teste fecha o gate do MA na própria configuração) por decisão
 * (a virada é conjunta, Felipe 30/10/2026).
 *
 * Inteiro teor abriu após a entrega real em 19/10/2026; a CNDT está aqui agora pelo lado aberto.
 */
it('API de rota admin não abre para a conta comum; CNDT e inteiro teor abrem', function () {
    // Exemplo de porta fechada: fecha o gate do MA só aqui (MA abriu em 09/12/2026), sem depender do config.
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_diff((array) config('advocacia.fontes_publicas_liberadas'), ['cnd_estadual_direta_ma'])));
    app()->forgetInstance(\App\Services\Api\CatalogoApisProprias::class);
    $catalogo = app(CatalogoApisProprias::class);
    [$conta] = contaTokenTodas();

    foreach (['cnd-estadual-ma'] as $slug) {
        $spec = $catalogo->porSlug($slug);
        expect($spec->integravel())->toBeFalse($slug)
            ->and($spec->somenteAdmin())->toBeTrue($slug)
            ->and($catalogo->abertaPara($spec, $conta))->toBeFalse($slug);
    }

    foreach (['certidao-inteiro-teor', 'cndt', 'cnd-estadual-pi'] as $slug) {
        expect($catalogo->porSlug($slug)->integravel())->toBeTrue($slug)
            ->and($catalogo->porSlug($slug)->somenteAdmin())->toBeFalse($slug)
            ->and($catalogo->abertaPara($catalogo->porSlug($slug), $conta))->toBeTrue($slug);
    }

    // A rota EXISTE nos dois casos — quem barra o cliente é `abertaPara()`, no controller.
    expect(app('router')->getRoutes()->getByName('api.v1.consultas.cnd-estadual-ma'))->not->toBeNull()
        ->and(app('router')->getRoutes()->getByName('api.v1.consultas.cndt'))->not->toBeNull()
        ->and(app('router')->getRoutes()->getByName('api.v1.consultas.cnd-estadual-pi'))->not->toBeNull()
        ->and(app('router')->getRoutes()->getByName('api.v1.consultas.certidao-inteiro-teor'))->not->toBeNull();
});

it('conta que não é admin toma recusa na API de rota admin, sem cobrar e sem lote', function () {
    // Exemplo de porta fechada: fecha o gate do MA só aqui (MA abriu em 09/12/2026), sem depender do config.
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_diff((array) config('advocacia.fontes_publicas_liberadas'), ['cnd_estadual_direta_ma'])));
    app()->forgetInstance(\App\Services\Api\CatalogoApisProprias::class);
    [$conta, $owner] = contaTokenTodas();
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP')['texto'];

    // `cnd-estadual-ma` (exemplo de gate fechado desde que SP abriu em 08/12/2026) não publica `uf`
    // (a rota fixa a UF), então o payload é só o documento.
    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/v1/consultas/cnd-estadual-ma', ['cpf_cnpj' => '19131243000197'])
        ->assertStatus(404);

    expect(App\Models\ConsultaLote::where('user_id', $owner->id)->count())->toBe(0);
});

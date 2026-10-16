<?php

use App\Models\AccountActivityLog;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Support\Api\EscoposApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/**
 * Fase 1 (a porta) de docs/plataforma/api/padrao-de-implementacao.md.
 *
 * Os dois primeiros testes da Fase 8 — "token ausente" e "escopo errado" — são CONTRATO, não
 * detalhe: 401 e 403 significam coisas diferentes para quem integra, e trocá-los manda o
 * cliente consertar o problema errado.
 */
function contaComToken(array $escopos = ['consultas:pesquisa-previa-bens'], ?Carbon\CarbonInterface $expiraEm = null): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    $emitido = app(TokenApiService::class)->emitir($conta, $owner, 'Integração ERP', $escopos, $expiraEm);

    return [$conta, $owner, $emitido['texto'], $emitido['token']];
}

/** Rota de teste protegida pelos dois middlewares, para exercitar a porta sem endpoint pago. */
beforeEach(function () {
    Route::middleware(['api', 'api.token', 'api.escopo:pesquisa-previa-bens'])
        ->get('/v1/_teste/protegida', fn () => response()->json(['ok' => true]));
});

// ---------------------------------------------------------------------------------------------
// Autenticação — 401
// ---------------------------------------------------------------------------------------------

it('recusa com 401 quando não há cabeçalho Authorization', function () {
    $r = $this->getJson('/v1/token');

    $r->assertStatus(401)
        ->assertJsonPath('code', 401)
        ->assertJsonPath('header.billable', false)
        ->assertJsonPath('header.api_version', 'v1');

    // RFC 6750 §3: o 401 declara o esquema esperado.
    expect($r->headers->get('WWW-Authenticate'))->toContain('Bearer');
    expect($r->json('header.request_id'))->not->toBeEmpty();
});

it('recusa com 401 token inexistente, revogado ou expirado', function () {
    $this->withHeader('Authorization', 'Bearer 999|naoexiste')
        ->getJson('/v1/token')
        ->assertStatus(401);

    [, , $texto, $token] = contaComToken();
    $token->delete();

    $this->withHeader('Authorization', 'Bearer '.$texto)
        ->getJson('/v1/token')
        ->assertStatus(401);
});

it('recusa token expirado', function () {
    [, , $texto] = contaComToken(expiraEm: now()->addDay());
    $this->travel(2)->days();

    $this->withHeader('Authorization', 'Bearer '.$texto)
        ->getJson('/v1/token')
        ->assertStatus(401);
});

it('recusa esquema que não seja Bearer', function () {
    [, , $texto] = contaComToken();

    $this->withHeader('Authorization', 'Basic '.base64_encode('x:'.$texto))
        ->getJson('/v1/token')
        ->assertStatus(401)
        ->assertJsonFragment(['Use o esquema `Bearer`: `Authorization: Bearer <token>`.']);
});

it('recusa token vindo na query string, mesmo que ele seja válido', function () {
    [, , $texto] = contaComToken();

    // 🔴 O ponto do teste: um token CORRETO na URL continua sendo recusado. Aceitar "só desta
    // vez" põe o segredo em log de proxy e no Referer, onde nem nós nem o cliente apagamos.
    $this->withHeader('Authorization', 'Bearer '.$texto)
        ->getJson('/v1/token?access_token='.$texto)
        ->assertStatus(401)
        ->assertJsonFragment(['code_message' => 'Token não pode viajar na URL.']);
});

it('não aceita sessão de browser no lugar do token', function () {
    // Com `sanctum.guard = ['web']` (o default do pacote), esta chamada passaria autenticada
    // pelo cookie e o `tokenCan()` responderia `true` para TODO escopo.
    $owner = User::factory()->create();
    app(AccountService::class)->ensureForOwner($owner);
    liberarApiTeste($owner);

    $this->actingAs($owner)->getJson('/v1/token')->assertStatus(401);
});

it('recusa token com escopo curinga criado fora do serviço', function () {
    $owner = User::factory()->create();
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    // Caminho que o serviço proíbe, mas que um seeder ou tinker alcança.
    $texto = $conta->createToken('curinga', ['*'])->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$texto)
        ->getJson('/v1/token')
        ->assertStatus(401)
        ->assertJsonFragment(['Token com escopo irrestrito não é aceito. Emita um token com escopo por fonte.']);
});

it('recusa com 403 quando a conta do dono está suspensa', function () {
    [, $owner, $texto] = contaComToken();
    $owner->forceFill(['bloqueado_em' => now()])->save();

    $this->withHeader('Authorization', 'Bearer '.$texto)
        ->getJson('/v1/token')
        ->assertStatus(403);
});

it('cancelar a assinatura não derruba o token; retirar a liberação derruba, com 403', function () {
    [$conta, $owner, $texto] = contaComToken();

    // Desde 2026-10-16 a porta é só a liberação manual: o plano pesa no preço (cota), não no acesso.
    $owner->subscription()->update(['status' => App\Models\AccountSubscription::STATUS_CANCELADA]);
    $owner->unsetRelation('subscription');
    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/token')->assertOk();

    $conta->forceFill(['api_liberada_em' => null])->save();
    $this->app['auth']->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$texto)
        ->getJson('/v1/token')
        ->assertStatus(403)
        ->assertJsonPath('code', 403)
        ->assertJsonPath('header.billable', false)
        ->assertJsonFragment([App\Support\AcessoApi::mensagem(App\Support\AcessoApi::BLOQUEIO_LIBERACAO)]);
});

// ---------------------------------------------------------------------------------------------
// Escopo — 403
// ---------------------------------------------------------------------------------------------

it('deixa passar quando o token tem o escopo da fonte', function () {
    [, , $texto] = contaComToken(['consultas:pesquisa-previa-bens']);

    $this->withHeader('Authorization', 'Bearer '.$texto)
        ->getJson('/v1/_teste/protegida')
        ->assertOk();
});

it('recusa com 403 — e não 401 — quando o token não tem o escopo daquela fonte', function () {
    $owner = User::factory()->create();
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    // Token legítimo, autenticado, com escopo de OUTRA coisa.
    $texto = $conta->createToken('outro', ['consultas:alguma-outra-fonte'])->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$texto)
        ->getJson('/v1/_teste/protegida')
        ->assertStatus(403)
        ->assertJsonPath('code', 403)
        ->assertJsonPath('header.billable', false)
        ->assertJsonFragment(['Este token não tem o escopo `consultas:pesquisa-previa-bens`.']);
});

// ---------------------------------------------------------------------------------------------
// Emissão
// ---------------------------------------------------------------------------------------------

it('recusa emissão para conta ainda não liberada à mão, com ou sem plano', function () {
    $owner = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;

    expect(fn () => app(TokenApiService::class)->emitir(
        $conta,
        $owner,
        'ERP',
        ['consultas:pesquisa-previa-bens'],
    ))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);

    expect($conta->tokens()->count())->toBe(0);
});

it('emite token da CONTA, não do usuário', function () {
    [$conta, $owner, , $token] = contaComToken();

    expect($token->tokenable_type)->toBe($conta->getMorphClass())
        ->and((int) $token->tokenable_id)->toBe((int) $conta->id)
        // A autoria fica registrada, mas ela não é a posse: quem sai da empresa não leva a
        // integração junto.
        ->and((int) $token->criado_por_user_id)->toBe((int) $owner->id);
});

it('guarda só prefixo e últimos 4, nunca o token em claro', function () {
    [, , $texto, $token] = contaComToken();

    // O que entregamos ao cliente JÁ é o corpo: o `{id}|` do Sanctum é descartado na emissão.
    $corpo = $texto;

    expect($token->prefixo)->toBe(mb_substr($corpo, 0, 12))
        ->and($token->ultimos4)->toBe(mb_substr($corpo, -4))
        ->and($token->mascarado())->toContain('…')
        // O que está no banco é o hash, não o segredo.
        ->and($token->token)->toBe(hash('sha256', $corpo))
        ->and($token->token)->not->toBe($corpo);

    expect(ApiToken::where('token', $corpo)->exists())->toBeFalse();
});

it('põe o prefixo de scanner de segredo no token, e nada antes dele', function () {
    [, , $texto] = contaComToken();

    // O prefixo tem de ser o COMEÇO da string, não um pedaço no meio: scanner de segredo casa
    // âncora. Enquanto o Sanctum prependia `{id}|`, o token começava por um número.
    expect($texto)->toStartWith(config('sanctum.token_prefix'))
        ->and($texto)->not->toContain('|');
});

it('autentica o token sem a barra, e o antigo COM a barra continua valendo', function () {
    [$conta, , $texto] = contaComToken();

    // O formato novo, que é o que o cliente recebe hoje.
    $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/token')->assertOk();

    // E o formato do Sanctum cru — o que os tokens emitidos antes desta mudança têm no arquivo de
    // configuração do cliente. `findToken()` resolve os dois ramos; se um dia isso deixar de valer,
    // a integração de quem não reemitiu cai sem nenhum aviso.
    $legado = $conta->tokens()->orderByDesc('id')->firstOrFail();
    $this->withHeader('Authorization', 'Bearer '.$legado->id.'|'.$texto)
        ->getJson('/v1/token')
        ->assertOk();
});

it('recusa emissão sem escopo, e nunca cai no curinga', function () {
    $owner = User::factory()->create();
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    expect(fn () => app(TokenApiService::class)->emitir($conta, $owner, 'vazio', []))
        ->toThrow(ValidationException::class);

    expect($conta->tokens()->count())->toBe(0);
});

it('recusa escopo que não existe no catálogo, dizendo qual', function () {
    $owner = User::factory()->create();
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    try {
        app(TokenApiService::class)->emitir($conta, $owner, 'x', ['consultas:inventada']);
        $this->fail('deveria ter recusado');
    } catch (ValidationException $e) {
        expect($e->errors()['escopos'][0])->toContain('consultas:inventada');
    }
});

// 🔴 Este teste afirmava o CONTRÁRIO até 2026-08-28: fonte sensível não era escopo emissível, e a
// ausência era o gate de LGPD. A decisão de produto de vender as investigativas por API moveu o
// controle — o escopo existe, vem MARCADO, e quem cobra a finalidade é o endpoint que executa
// (ver `recusa fonte sensível sem finalidade declarada`, em ConsultaApiTest). O gate não sumiu;
// mudou de lugar para um onde é verificável a cada chamada, e não só na emissão do token.
it('oferece fonte sensível como escopo emissível, marcada como sensível', function () {
    $sensiveis = app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesSensiveis();
    $emissiveis = app(EscoposApi::class)->emissiveis();

    expect($sensiveis)->not->toBeEmpty();

    $marcadas = array_filter($emissiveis, fn ($meta) => $meta['sensivel']);

    // Não basta "alguma": toda spec de fonte sensível tem de estar marcada, senão a tela de
    // emissão avisaria de umas e não de outras.
    expect($marcadas)->not->toBeEmpty();

    foreach ($emissiveis as $meta) {
        $ehSensivel = $meta['chave_fonte'] !== null && in_array($meta['chave_fonte'], $sensiveis, true);
        expect($meta['sensivel'])->toBe($ehSensivel);
    }
});

// ---------------------------------------------------------------------------------------------
// Revogação
// ---------------------------------------------------------------------------------------------

it('revoga na hora e deixa a revogação na trilha da conta', function () {
    [$conta, $owner, $texto, $token] = contaComToken();

    $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/token')->assertOk();

    app(TokenApiService::class)->revogar($conta, $owner, $token);

    // Em produção cada requisição é um processo novo (PHP-FPM). No teste, as duas chamadas
    // dividem a mesma app, e o `RequestGuard` do Sanctum guarda o usuário que já resolveu —
    // sem isto a segunda chamada responderia com o token revogado por memória, não por direito.
    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/token')->assertStatus(401);

    expect(ApiToken::find($token->id))->toBeNull()
        ->and(AccountActivityLog::where('account_id', $conta->id)->where('acao', 'api_token_revogado')->exists())->toBeTrue();
});

it('não deixa uma conta revogar token de outra', function () {
    [, , , $tokenA] = contaComToken();

    $outroOwner = User::factory()->create(['empresa' => 'Outra']);
    $outraConta = app(AccountService::class)->ensureForOwner($outroOwner)->account;
    liberarApiTeste($outroOwner);
    $outraConta->refresh();

    expect(fn () => app(TokenApiService::class)->revogar($outraConta, $outroOwner, $tokenA))
        ->toThrow(ValidationException::class);

    expect(ApiToken::find($tokenA->id))->not->toBeNull();
});

// ---------------------------------------------------------------------------------------------
// Introspecção
// ---------------------------------------------------------------------------------------------

it('descreve o próprio token sem cobrar e sem mostrar o segredo', function () {
    [$conta, , $texto, $token] = contaComToken();

    $r = $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/token')->assertOk();

    $r->assertJsonPath('code', 200)
        ->assertJsonPath('header.billable', false)
        // `0.0`, não `0`: o envelope preserva a fração para que `header.price` chegue sempre
        // como decimal — cliente de linguagem tipada quebra quando o campo do dinheiro
        // alterna entre inteiro e decimal.
        ->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('header.api_version', 'v1')
        ->assertJsonPath('data_count', 1)
        ->assertJsonPath('data.0.conta.id', (int) $conta->id)
        ->assertJsonPath('data.0.escopos.0', 'consultas:pesquisa-previa-bens')
        ->assertJsonPath('data.0.token.mascarado', $token->mascarado());

    // `data` é SEMPRE lista, mesmo com um item — cliente que fez parser de objeto quebra no
    // dia do segundo item.
    expect($r->json('data'))->toBeArray()->toHaveCount(1);

    expect(json_encode($r->json()))->not->toContain($texto);
});

it('anota o uso do token', function () {
    [, , $texto, $token] = contaComToken();

    expect($token->last_used_at)->toBeNull();

    $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/token')->assertOk();

    expect($token->refresh()->last_used_at)->not->toBeNull();
});

// ---------------------------------------------------------------------------------------------
// Rate limit — o balde é por TOKEN, não por IP
// ---------------------------------------------------------------------------------------------

it('devolve 429 com Retry-After quando o token estoura o limite', function () {
    config()->set('api.rate_limit.por_minuto', 3);

    [, , $texto] = contaComToken();

    foreach (range(1, 3) as $_) {
        $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/token')->assertOk();
    }

    $r = $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/token');

    $r->assertStatus(429)
        ->assertJsonPath('code', 429)
        // Invariante 4: até a recusa por limite declara que não faturou.
        ->assertJsonPath('header.billable', false);

    expect($r->headers->get('Retry-After'))->not->toBeNull();
});

it('não deixa um token consumir o balde do outro', function () {
    config()->set('api.rate_limit.por_minuto', 2);

    [, , $textoA] = contaComToken();
    [, , $textoB] = contaComToken();

    // A estoura o próprio balde...
    foreach (range(1, 2) as $_) {
        $this->withHeader('Authorization', 'Bearer '.$textoA)->getJson('/v1/token')->assertOk();
    }
    $this->withHeader('Authorization', 'Bearer '.$textoA)->getJson('/v1/token')->assertStatus(429);

    // Em produção cada requisição é um processo novo; aqui as duas dividem a mesma app e o
    // `RequestGuard` devolveria o token JÁ resolvido (o de A) na chamada de B.
    $this->app['auth']->forgetGuards();

    // ...e B, no MESMO IP, continua passando. Fosse a chave o IP, dez clientes atrás do mesmo NAT
    // dividiriam um balde só e um derrubaria os outros nove.
    $this->withHeader('Authorization', 'Bearer '.$textoB)->getJson('/v1/token')->assertOk();
});

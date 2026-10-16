<?php

use App\Models\AccountActivityLog;
use App\Models\AccountMember;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Ver o token de novo (2026-10-15) — docs/plataforma/api/tela-tokens.md
|--------------------------------------------------------------------------
|
| O banco guarda uma cópia cifrada; o dono vê ou copia depois de confirmar a senha. A senha da
| factory é `password`.
*/

function donoComApi(): array
{
    $owner = User::factory()->create(['empresa' => 'Escritório']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    return [$owner, $conta];
}

/** @return array{0: ApiToken, 1: string} */
function emitirTokenTeste(User $owner, string $nome = 'ERP'): array
{
    test()->actingAs($owner)->post(route('app.apis.tokens.store'), [
        'nome' => $nome,
        'escopos' => ['consultas:pesquisa-previa-bens'],
    ])->assertRedirect(route('app.apis.tokens'));

    return [ApiToken::where('name', $nome)->firstOrFail(), session('api_token_novo')['texto']];
}

it('emitir guarda a cópia cifrada, que decifra no mesmo texto que autentica', function () {
    [$owner] = donoComApi();
    [$token, $texto] = emitirTokenTeste($owner);

    $bruto = $token->getRawOriginal('token_cifrado');

    expect($bruto)->not->toBeNull()
        ->and($bruto)->not->toContain($texto)
        ->and($token->revelavel())->toBeTrue()
        ->and($token->textoEmClaro())->toBe($texto)
        ->and($token->toArray())->not->toHaveKey('token_cifrado');

    // A cópia é a credencial de verdade, não um texto parecido: autentica na porta.
    $this->withHeader('Authorization', 'Bearer '.$token->textoEmClaro())
        ->getJson('/v1/token')
        ->assertOk();
});

it('pede a senha antes de mostrar (428) e não entrega nada sem ela', function () {
    [$owner] = donoComApi();
    [$token, $texto] = emitirTokenTeste($owner);

    $r = $this->actingAs($owner)->postJson(route('app.apis.tokens.revelar', $token->id), ['modo' => 'mostrar']);

    $r->assertStatus(428)->assertJson(['precisa_senha' => true]);
    expect($r->getContent())->not->toContain($texto);
});

it('recusa senha errada sem registrar visualização', function () {
    [$owner] = donoComApi();
    [$token] = emitirTokenTeste($owner);

    $this->actingAs($owner)
        ->postJson(route('app.apis.tokens.revelar', $token->id), ['modo' => 'mostrar', 'senha' => 'errada'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('senha');

    expect(AccountActivityLog::where('acao', 'api_token_visualizado')->count())->toBe(0);
});

it('entrega com a senha certa e registra na trilha, sem o texto', function () {
    [$owner, $conta] = donoComApi();
    [$token, $texto] = emitirTokenTeste($owner);

    $this->actingAs($owner)
        ->postJson(route('app.apis.tokens.revelar', $token->id), ['modo' => 'copiar', 'senha' => 'password'])
        ->assertOk()
        ->assertExactJson(['texto' => $texto, 'ocultar_em_segundos' => 30]);

    $log = AccountActivityLog::where('acao', 'api_token_visualizado')->sole();

    expect($log->account_id)->toBe($conta->id)
        ->and($log->actor_user_id)->toBe($owner->id)
        ->and($log->detalhes['modo'])->toBe('copiar')
        ->and(json_encode($log->detalhes))->not->toContain($texto);
});

it('a confirmação vale 15 minutos e depois volta a pedir a senha', function () {
    [$owner] = donoComApi();
    [$token] = emitirTokenTeste($owner);
    $url = route('app.apis.tokens.revelar', $token->id);

    $this->actingAs($owner)->postJson($url, ['modo' => 'mostrar', 'senha' => 'password'])->assertOk();
    $this->actingAs($owner)->postJson($url, ['modo' => 'mostrar'])->assertOk();

    $this->travel(16)->minutes();

    $this->actingAs($owner)->postJson($url, ['modo' => 'mostrar'])->assertStatus(428);
});

it('não acha token de outra conta (404)', function () {
    [$dono] = donoComApi();
    [$outro] = donoComApi();
    [$alheio] = emitirTokenTeste($outro, 'Alheio');

    $this->actingAs($dono)
        ->postJson(route('app.apis.tokens.revelar', $alheio->id), ['modo' => 'mostrar', 'senha' => 'password'])
        ->assertNotFound();
});

it('recusa membro que não é dono', function () {
    [$owner, $conta] = donoComApi();
    [$token] = emitirTokenTeste($owner);

    $membro = User::factory()->create();
    AccountMember::create([
        'account_id' => $conta->id,
        'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_ADMIN,
        'entrou_em' => now(),
    ]);

    $this->actingAs($membro)
        ->postJson(route('app.apis.tokens.revelar', $token->id), ['modo' => 'mostrar', 'senha' => 'password'])
        ->assertForbidden();
});

it('token sem cópia ou com cifra inválida não pode ser mostrado (409)', function (?string $valor) {
    [$owner] = donoComApi();
    [$token] = emitirTokenTeste($owner);
    DB::table('personal_access_tokens')->where('id', $token->id)->update(['token_cifrado' => $valor]);

    $this->actingAs($owner)
        ->postJson(route('app.apis.tokens.revelar', $token->id), ['modo' => 'mostrar', 'senha' => 'password'])
        ->assertStatus(409)
        ->assertJson(['revelavel' => false]);
})->with([
    'emitido antes da coluna' => [null],
    'cifra inválida' => ['nao-decifra'],
]);

it('não deixa a impersonação ver o token', function () {
    [$owner] = donoComApi();
    [$token] = emitirTokenTeste($owner);

    $this->actingAs($owner)->withSession(['impersonator_id' => 1])
        ->postJson(route('app.apis.tokens.revelar', $token->id), ['modo' => 'mostrar', 'senha' => 'password'])
        ->assertForbidden();
});

it('limita as tentativas para segurar força bruta da senha', function () {
    [$owner] = donoComApi();
    [$token] = emitirTokenTeste($owner);
    $url = route('app.apis.tokens.revelar', $token->id);

    foreach (range(1, 6) as $_) {
        $this->actingAs($owner)->postJson($url, ['modo' => 'mostrar', 'senha' => 'errada'])->assertStatus(422);
    }

    $this->actingAs($owner)->postJson($url, ['modo' => 'mostrar', 'senha' => 'password'])->assertStatus(429);
});

it('mostra o segredo do webhook com a mesma confirmação', function () {
    [$owner, $conta] = donoComApi();
    $this->actingAs($owner)->post(route('app.apis.webhook'), ['webhook_url' => 'https://erp.exemplo.com/webhook']);
    $segredo = $conta->fresh()->webhook_segredo;
    $url = route('app.apis.webhook.segredo.revelar');

    $this->actingAs($owner)->postJson($url, ['modo' => 'mostrar'])->assertStatus(428);
    $this->actingAs($owner)->postJson($url, ['modo' => 'mostrar', 'senha' => 'password'])
        ->assertOk()
        ->assertJson(['texto' => $segredo]);

    $log = AccountActivityLog::where('acao', 'api_webhook_segredo_visualizado')->sole();
    expect(json_encode($log->detalhes))->not->toContain($segredo);
});

it('sem webhook configurado não há segredo a mostrar (404)', function () {
    [$owner] = donoComApi();
    $this->actingAs($owner)->post(route('app.apis.webhook'), ['webhook_url' => 'https://erp.exemplo.com/webhook']);
    $this->actingAs($owner)->post(route('app.apis.webhook'), ['webhook_url' => '']);

    $this->actingAs($owner)
        ->postJson(route('app.apis.webhook.segredo.revelar'), ['modo' => 'mostrar', 'senha' => 'password'])
        ->assertNotFound();
});

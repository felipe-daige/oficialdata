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

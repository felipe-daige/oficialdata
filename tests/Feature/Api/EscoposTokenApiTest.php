<?php

use App\Models\AccountActivityLog;
use App\Models\AccountMember;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Editar as APIs de um token que já existe (2026-10-16) — `PATCH /app/apis/tokens/{id}/escopos`.
 *
 * Nasceu do pedido do primeiro integrador ("Vamos integrar no mesmo Token?"): quando uma API abre,
 * o dono marca a nova no token que o ERP já usa, sem trocar segredo nenhum. As travas são as da
 * emissão — só o dono, só API com endpoint, nunca vazio, nunca curinga — e o ato vai para a trilha.
 */
function donoComTokenEscopos(array $escopos = ['consultas:visualizacao-matricula']): array
{
    $owner = User::factory()->create(['empresa' => 'Imobiliária']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $emitido = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', $escopos);

    return [$owner, $conta, $emitido['token'], $emitido['texto']];
}

it('o dono acrescenta a CNDT ao token que já existe, sem trocar o segredo', function () {
    [$owner, $conta, $token, $texto] = donoComTokenEscopos();

    $this->actingAs($owner)
        ->patch("/app/apis/tokens/{$token->id}/escopos", [
            'escopos' => ['consultas:visualizacao-matricula', 'consultas:cndt'],
        ])
        ->assertRedirect(route('app.apis.tokens'))
        ->assertSessionHasNoErrors();

    $token->refresh();
    expect($token->abilities)->toEqualCanonicalizing(['consultas:visualizacao-matricula', 'consultas:cndt'])
        ->and($token->textoEmClaro())->toBe($texto)
        ->and(ApiToken::count())->toBe(1);

    $trilha = AccountActivityLog::where('account_id', $conta->id)->where('acao', 'api_token_escopos_alterados')->firstOrFail();
    expect($trilha->detalhes['antes'])->toBe(['consultas:visualizacao-matricula'])
        ->and($trilha->detalhes['depois'])->toEqualCanonicalizing(['consultas:visualizacao-matricula', 'consultas:cndt']);
});

it('também tira API do token', function () {
    [$owner, , $token] = donoComTokenEscopos(['consultas:visualizacao-matricula', 'consultas:cndt']);

    $this->actingAs($owner)
        ->patch("/app/apis/tokens/{$token->id}/escopos", ['escopos' => ['consultas:cndt']])
        ->assertSessionHasNoErrors();

    expect($token->fresh()->abilities)->toBe(['consultas:cndt']);
});

it('recusa API sem endpoint, escopo inventado e curinga, sem tocar no token', function (string $escopo) {
    [$owner, , $token] = donoComTokenEscopos();

    $this->actingAs($owner)
        ->patch("/app/apis/tokens/{$token->id}/escopos", [
            'escopos' => ['consultas:visualizacao-matricula', $escopo],
        ])
        ->assertSessionHasErrors('escopos', null, 'escoposToken');

    expect($token->fresh()->abilities)->toBe(['consultas:visualizacao-matricula']);
})->with(['consultas:cetesb-licenciamento', 'consultas:inventada', '*']);

it('não deixa o token sem nenhuma API', function () {
    [$owner, , $token] = donoComTokenEscopos();

    $this->actingAs($owner)
        ->patch("/app/apis/tokens/{$token->id}/escopos", ['escopos' => []])
        ->assertSessionHasErrors('escopos', null, 'escoposToken');

    expect($token->fresh()->abilities)->toBe(['consultas:visualizacao-matricula']);
});

it('API que fechou depois continua no token enquanto o dono não a desmarcar', function () {
    [$owner, , $token] = donoComTokenEscopos();
    $token->forceFill(['abilities' => ['consultas:visualizacao-matricula', 'consultas:cetesb-licenciamento']])->save();

    $this->actingAs($owner)
        ->patch("/app/apis/tokens/{$token->id}/escopos", [
            'escopos' => ['consultas:visualizacao-matricula', 'consultas:cetesb-licenciamento', 'consultas:cndt'],
        ])
        ->assertSessionHasNoErrors();

    expect($token->fresh()->abilities)->toEqualCanonicalizing([
        'consultas:visualizacao-matricula', 'consultas:cetesb-licenciamento', 'consultas:cndt',
    ]);
});

it('token de outra conta não é alterado', function () {
    [, , $alheio] = donoComTokenEscopos();
    [$owner] = donoComTokenEscopos();

    $this->actingAs($owner)
        ->patch("/app/apis/tokens/{$alheio->id}/escopos", ['escopos' => ['consultas:cndt']])
        ->assertSessionHasErrors('token', null, 'escoposToken');

    expect($alheio->fresh()->abilities)->toBe(['consultas:visualizacao-matricula']);
});

it('colaborador que não é dono toma 403', function () {
    [, $conta, $token] = donoComTokenEscopos();
    $membro = User::factory()->create();
    AccountMember::create([
        'account_id' => $conta->id,
        'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_ADMIN,
        'entrou_em' => now(),
    ]);

    $this->actingAs($membro)
        ->patch("/app/apis/tokens/{$token->id}/escopos", ['escopos' => ['consultas:cndt']])
        ->assertForbidden();

    expect($token->fresh()->abilities)->toBe(['consultas:visualizacao-matricula']);
});

it('a tela oferece Editar APIs com as do token já marcadas', function () {
    [$owner, , $token] = donoComTokenEscopos();

    $html = $this->actingAs($owner)->get('/app/apis/tokens')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($dom);

    $form = $xpath->query('//form[@id="form-escopos-'.$token->id.'"]')->item(0);
    expect($form)->not->toBeNull()
        ->and($form->getAttribute('action'))->toBe(route('app.apis.tokens.escopos', $token->id));

    $marcada = $xpath->query('.//input[@name="escopos[]" and @value="consultas:visualizacao-matricula"]', $form)->item(0);
    $cndt = $xpath->query('.//input[@name="escopos[]" and @value="consultas:cndt"]', $form)->item(0);
    expect($marcada?->hasAttribute('checked'))->toBeTrue()
        ->and($cndt)->not->toBeNull()
        ->and($cndt->hasAttribute('checked'))->toBeFalse();
    expect($html)->toContain('Editar APIs');
});

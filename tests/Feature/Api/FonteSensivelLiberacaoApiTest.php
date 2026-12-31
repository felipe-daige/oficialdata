<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Admin\ComercialParametroService;
use App\Support\FonteSensivel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * A SEGUNDA porta da liberação por conta: `/v1/consultas/{slug}`.
 *
 * 🔴 O escopo sensível É emissível (`EscoposApi::emissiveis()` inclui, de propósito — o card está
 * publicado no marketplace). Então um token válido chegaria ao motor sem passar pelo catálogo, que
 * é onde a trava da tela mora. Hoje nenhuma fonte sensível tem `integravel() = true`, então o
 * buraco é LATENTE; a trava entra agora para que ligar o endpoint um dia não abra a fonte junto.
 *
 * O teste torna sensível uma fonte que JÁ tem rota (`pesquisa_previa_bens`) em vez de ligar a rota
 * de uma sensível: exercita o caminho real de ponta a ponta sem publicar endpoint nenhum.
 */
beforeEach(function () {
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
    Bus::fake();
});

/**
 * Conta de API completa. Nome próprio de propósito: `contaApi()` já existe em `ConsultaApiTest` e
 * helper de teste com nome repetido derruba a suite inteira quando os dois arquivos carregam.
 *
 * @return array{0: \App\Models\Account, 1: \App\Models\User, 2: string}
 */
function contaApiSensivel(): array
{
    $owner = \App\Models\User::factory()->create(['empresa' => 'Conta sensível']);
    assinarPlanoTeste($owner);
    $conta = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    \App\Models\Cliente::create([
        'user_id' => $owner->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181',
        'nome' => 'Conta sensível',
        'razao_social' => 'Conta sensível',
        'is_empresa_propria' => true,
        'ativo' => true,
    ]);

    $texto = app(\App\Services\Api\TokenApiService::class)
        ->emitir($conta, $owner, 'ERP', ['consultas:pesquisa-previa-bens'])['texto'];

    app(\App\Services\SaldoService::class)->add($owner, 200.0, type: 'purchase', description: 'Teste');

    return [$conta->refresh(), $owner, $texto];
}

/** @return array<string, string> */
function cabecalhosSensivel(string $texto): array
{
    return [
        'Authorization' => "Bearer {$texto}",
        'Idempotency-Key' => (string) \Illuminate\Support\Str::uuid(),
    ];
}

it('recusa pela API uma fonte tornada restrita pelo admin até a conta ser liberada', function () {
    config()->set('advocacia.fontes_liberacao_por_conta', []);
    [$conta, $owner, $texto] = contaApiSensivel();
    $admin = User::factory()->create(['is_admin' => true]);
    app(ComercialParametroService::class)->definirFonteRestrita('pesquisa_previa_bens', true, $admin->id);

    $r = $this->withHeaders(cabecalhosSensivel($texto))->postJson('/v1/consultas/pesquisa-previa-bens', [
        'cpf_cnpj' => '11222333000181',
        'uf' => 'SP',
    ]);

    expect($r->status())->toBe(403)
        ->and(ConsultaLote::count())->toBe(0);

    $conta->forceFill(['fontes_sensiveis_liberadas' => [
        'pesquisa_previa_bens' => ['em' => now()->toIso8601String(), 'por' => $admin->id],
    ]])->save();

    $this->withHeaders(cabecalhosSensivel($texto))->postJson('/v1/consultas/pesquisa-previa-bens', [
        'cpf_cnpj' => '11222333000181',
        'uf' => 'SP',
    ])->assertStatus(202);
});

it('deixa passar depois da liberação da conta', function () {
    config()->set('advocacia.fontes_liberacao_por_conta', ['pesquisa_previa_bens']);
    [$conta, $owner, $texto] = contaApiSensivel();
    $conta->forceFill(['fontes_sensiveis_liberadas' => [
        'pesquisa_previa_bens' => ['em' => now()->toIso8601String(), 'por' => $owner->id],
    ]])->save();

    $r = $this->withHeaders(cabecalhosSensivel($texto))->postJson('/v1/consultas/pesquisa-previa-bens', [
        'cpf_cnpj' => '11222333000181',
        'uf' => 'SP',
    ]);

    expect($r->status())->not->toBe(403);
});

it('não muda nada para a fonte que não é sensível', function () {
    config()->set('advocacia.fontes_liberacao_por_conta', []);
    [$conta, $owner, $texto] = contaApiSensivel();

    $r = $this->withHeaders(cabecalhosSensivel($texto))->postJson('/v1/consultas/pesquisa-previa-bens', [
        'cpf_cnpj' => '11222333000181',
        'uf' => 'SP',
    ]);

    expect($r->status())->not->toBe(403);
});

it('lê a liberação da CONTA do token, não do admin que por acaso opera', function () {
    config()->set('advocacia.fontes_liberacao_por_conta', ['pesquisa_previa_bens']);
    [$conta, $owner, $texto] = contaApiSensivel();
    $owner->forceFill(['is_admin' => true])->save();

    // O token pertence à conta; `is_admin` do dono não pode virar liberação implícita na API, onde
    // não há ator humano na requisição — quem responde é a credencial, não a pessoa.
    expect(FonteSensivel::mapaDe($owner->fresh()))->toBe([]);
});

<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

/*
 * A porta de uma API cadastrada por LINHA (`config/api_tribunais.php`) passa pelo mesmo caminho das
 * classes: aceita, cobra uma vez e cria o lote com a fonte da linha. Usa uma linha já ABERTA do
 * config real, porque as rotas `/v1/consultas/{slug}` nascem no boot a partir das linhas abertas.
 */
uses(RefreshDatabase::class);

const SLUG_TABELA = 'processos-tjms-primeiro-grau';
const CHAVE_TABELA = 'tjms_esaj_primeiro_grau';

function contaApiTabela(float $saldo = 200.0): array
{
    $owner = User::factory()->create(['empresa' => 'Conta API Tabela']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    App\Models\Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'nome' => 'Conta API Tabela', 'razao_social' => 'Conta API Tabela', 'is_empresa_propria' => true, 'ativo' => true,
    ]);
    $texto = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:'.SLUG_TABELA])['texto'];
    if ($saldo > 0) {
        app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');
    }

    return [$conta, $owner, $texto];
}

beforeEach(function () {
    Bus::fake();
});

it('api da tabela aceita com 202, cobra uma vez e cria o lote com a fonte da linha', function () {
    [, $owner, $texto] = contaApiTabela();
    $antes = app(SaldoService::class)->getBalance($owner);

    $r = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/v1/consultas/'.SLUG_TABELA, ['cpf_cnpj' => '19131243000197']);

    $r->assertStatus(202)->assertJsonPath('header.billable', true);
    $lote = ConsultaLote::where('user_id', $owner->id)->sole();
    expect($lote->origem)->toBe('api')
        ->and($lote->fontes_selecionadas)->toBe([CHAVE_TABELA])
        ->and(round($antes - app(SaldoService::class)->getBalance($owner), 2))->toBe((float) $r->json('header.price'));
});

it('api da tabela com a fonte pausada responde sem cobrar e sem lote', function () {
    config(['consultas.fontes_pausadas' => [CHAVE_TABELA]]);
    [, $owner, $texto] = contaApiTabela();
    $antes = app(SaldoService::class)->getBalance($owner);

    $r = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/v1/consultas/'.SLUG_TABELA, ['cpf_cnpj' => '19131243000197']);

    $r->assertOk()->assertJsonPath('header.billable', false);
    expect(ConsultaLote::where('user_id', $owner->id)->count())->toBe(0)
        ->and(app(SaldoService::class)->getBalance($owner))->toBe($antes);
});

<?php

use App\Models\AccountMember;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config(['api.piloto_contas' => [], 'api.liberacao_manual' => true]);
});

function contaMarketplaceAtual(): array
{
    $owner = User::factory()->create(['empresa' => 'Integração teste']);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;

    return [$owner, $conta];
}

it('conta sem liberação pede acesso, sem exigir plano nem depósito', function () {
    [$owner] = contaMarketplaceAtual();

    $html = $this->actingAs($owner)->get('/app/apis')->assertOk()->getContent();
    expect($html)->toContain('Pedir acesso à API')
        ->and($html)->toContain('R$ 0,30')
        ->and($html)->not->toContain('R$ 500,00')
        ->and($html)->not->toContain('Profissional ou superior')
        ->and($html)->not->toContain('data-api-token-cta');
    $this->get('/app/apis/tokens')->assertForbidden();
});

it('depósito não abre a API: segue pedindo a liberação da conta', function () {
    [$owner] = contaMarketplaceAtual();
    app(SaldoService::class)->add($owner, 500, type: 'purchase', description: 'Depósito confirmado');

    $html = $this->actingAs($owner)->get('/app/apis')->assertOk()->getContent();
    expect($html)->toContain('Pedir acesso à API')
        ->and($html)->toContain('Peça a liberação da sua conta')
        ->and($html)->not->toContain('data-api-token-cta');
    $this->get('/app/apis/tokens')->assertForbidden();
});

it('mostra criar token para piloto liberado e gerenciar após emissão', function () {
    [$owner, $conta] = contaMarketplaceAtual();
    $conta->forceFill(['api_liberada_em' => now()])->save();
    $ate = now('America/Sao_Paulo')->addDays(14);
    config(['api.piloto_contas' => [$conta->id => $ate->toDateString()]]);

    $html = $this->actingAs($owner)->get('/app/apis')->assertOk()->getContent();
    expect($html)->toContain('data-api-token-cta', 'Criar token', 'Piloto ativo até '.$ate->format('d/m/Y'));
    $this->get('/app/apis/tokens')->assertOk();

    app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:visualizacao-matricula']);
    $html = $this->get('/app/apis')->assertOk()->getContent();
    expect($html)->toContain('Gerenciar tokens')->not->toContain('Comece criando seu token');
});

it('preserva a condição de piloto nos preços API e rotula documentos como preço desde', function () {
    [$owner, $conta] = contaMarketplaceAtual();
    $conta->forceFill(['api_liberada_em' => now()])->save();
    config([
        'api.piloto_contas' => [$conta->id => now('America/Sao_Paulo')->addDays(14)->toDateString()],
        'api.onr_taxas.registradores_matricula' => 15,
        'planos.integradores.integrador.taxas.registradores_matricula' => 10,
        'api.rate_limit.por_conta_minuto' => 137,
    ]);

    $html = $this->actingAs($owner)->get('/app/apis', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
    // 19,45 = emolumento + taxa de 10, SEM os R$ 0,48 de execução: desde 10/11/2026 o piloto paga a
    // taxa do Integrador, e taxa de plano absorve a execução. Antes somava, e o card dizia 19,93.
    expect($html)->toContain('19,45', 'a partir de ·', '137', 'requisições/min por conta')
        ->not->toContain('24,93');
});

it('membro vê os preços da conta e orientação para o responsável sem acesso ao token', function () {
    [$owner, $conta] = contaMarketplaceAtual();
    $conta->forceFill(['api_liberada_em' => now()])->save();
    config([
        'api.piloto_contas' => [$conta->id => now('America/Sao_Paulo')->addDays(14)->toDateString()],
        'planos.integradores.integrador.taxas.registradores_matricula' => 10,
    ]);
    $membro = User::factory()->create();
    AccountMember::create([
        'account_id' => $conta->id, 'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_LEITURA, 'permissoes' => AccountMember::MODULOS,
        'entrou_em' => now(),
    ]);

    $html = $this->actingAs($membro)->get('/app/apis')->assertOk()->getContent();
    expect($html)->toContain('Peça o token ao responsável', '19,45')
        ->not->toContain('data-api-token-cta', 'Adicionar saldo', 'Pedir acesso à API');
    $this->actingAs($membro)->get('/app/apis/tokens')->assertForbidden();
});

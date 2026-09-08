<?php

use App\Models\AdminPendencia;
use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Rpa\CndtDisponibilidade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O disjuntor por FORMA, genérico — vale para todo alvo do canário, inclusive os que ainda não
 * existem.
 *
 * 🔴 Por que não um disjuntor novo: `FonteRegistry::indisponivel()` já é o ponto único por onde toda
 * fonte passa, e o docblock dele diz por que mora ali e não numa classe base ("faria toda fonte fora
 * daquela hierarquia escapar do kill-switch em silêncio"). O canário passa a VOTAR nele em vez de
 * ter o seu. A CNDT tinha isso desde 2026-09-03; o ONR vendia com o portal quebrado.
 */
beforeEach(function () {
    Cache::flush();
    Notification::fake();
    Http::preventStrayRequests();
    User::factory()->create(['is_admin' => true]);

    config([
        'rpa.canario.ativo' => true,
        'rpa.base_url' => 'http://rpa:3000',
        'rpa.token' => 'tok',
        'rpa.cndt.tentativas_transporte' => 1,
        'rpa.cndt.via_proxy_residencial' => false,
        'consultas.saude.ativo' => true,
    ]);

    foreach (['cndt' => 'CNDT', 'pesquisa_previa_bens' => 'Pesquisa prévia de bens'] as $chave => $nome) {
        IntegracaoStatus::updateOrCreate(['chave' => $chave], [
            'nome' => $nome,
            'grupo' => 'certidoes',
            'status' => IntegracaoStatus::STATUS_OPERACIONAL,
            'origem' => IntegracaoStatus::ORIGEM_AUTO,
        ]);
    }
});

/** A forma do ONR quebrada: a landing responde 200, mas sem o seletor de que o login depende. */
function onrComFormaQuebrada(): void
{
    Http::fake(['rpa:3000/*' => Http::response([
        'estado' => 'FALHA',
        'codigo' => 'FORMA_INESPERADA',
        'versaoSeletores' => '2026-09-01.1',
        'quebradas' => ['seletor.login.senha'],
        'checagens' => [['nome' => 'seletor.login.senha', 'ok' => false]],
    ], 200)]);
}

it('forma quebrada tira a fonte do catálogo na PRIMEIRA, em qualquer alvo', function () {
    onrComFormaQuebrada();

    expect(app(FonteRegistry::class)->indisponivel('pesquisa_previa_bens'))->toBeFalse();

    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(1);

    // 🔴 O gate genérico, não o disjuntor de um alvo: é ele que toda fonte atravessa.
    expect(app(FonteRegistry::class)->indisponivel('pesquisa_previa_bens'))->toBeTrue()
        ->and(app(FonteSaudeService::class)->estado('pesquisa_previa_bens'))->toBe(IntegracaoStatus::STATUS_FORA);
});

it('acesso caído NÃO tira do catálogo — só a forma prova defeito nosso', function () {
    Http::fake(['rpa:3000/*' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'TIMEOUT', 'quebradas' => [], 'checagens' => [],
    ], 200)]);

    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(1);

    expect(app(FonteSaudeService::class)->estado('pesquisa_previa_bens'))
        ->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('a corrida verde reabre o que o canário derrubou', function () {
    // Um `Http::fake` só, com estado: chamar `fake()` de novo NÃO substitui o stub — os dois casam
    // a mesma URL e o primeiro registrado vence.
    $verde = false;
    Http::fake(function () use (&$verde) {
        return Http::response($verde
            ? ['estado' => 'SUCESSO', 'quebradas' => [], 'checagens' => []]
            : ['estado' => 'FALHA', 'codigo' => 'FORMA_INESPERADA', 'quebradas' => ['seletor.login.senha'], 'checagens' => []], 200);
    });

    $this->artisan('rpa:canario --alvo=onr');
    expect(app(FonteSaudeService::class)->estado('pesquisa_previa_bens'))->toBe(IntegracaoStatus::STATUS_FORA);

    $verde = true;
    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(0);

    expect(app(FonteSaudeService::class)->estado('pesquisa_previa_bens'))
        ->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('🔴 a corrida verde NÃO reabre fonte derrubada por falha paga real', function () {
    // Fora por votos do breaker de consulta — nada a ver com a forma da tela pública.
    IntegracaoStatus::where('chave', 'pesquisa_previa_bens')->update([
        'status' => IntegracaoStatus::STATUS_FORA,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
        'motivo_auto' => '3 alvos distintos falharam (615)',
    ]);
    FonteSaudeService::esquecerMemo();

    Http::fake(['rpa:3000/*' => Http::response(['estado' => 'SUCESSO', 'quebradas' => [], 'checagens' => []], 200)]);
    $this->artisan('rpa:canario --alvo=onr')->assertExitCode(0);

    // O canário mede FORMA, não entrega. Reabrir aqui devolveria à venda uma origem que está
    // recusando chamada paga — o cliente pagaria para descobrir.
    expect(app(FonteSaudeService::class)->estado('pesquisa_previa_bens'))
        ->toBe(IntegracaoStatus::STATUS_FORA);
});

it('vale para a CNDT pelo mesmo caminho, sem fiação própria', function () {
    Http::fake(['cndt-certidao.tst.jus.br/*' => Http::response('<a href="/gerarCertidao">x</a>')]);

    $this->artisan('rpa:canario --alvo=cndt')->assertExitCode(1);

    expect(app(FonteSaudeService::class)->estado('cndt'))->toBe(IntegracaoStatus::STATUS_FORA)
        ->and((new CndtDisponibilidade)->degradada())->toBeTrue();
});

it('a pendência do kanban continua saindo — a fonte parou de vender', function () {
    onrComFormaQuebrada();

    $this->artisan('rpa:canario --alvo=onr');

    expect(AdminPendencia::count())->toBe(1)
        ->and(AdminPendencia::sole()->titulo)->toContain('ONR / RI Digital');
});

/**
 * 🔴 A garantia para os alvos FUTUROS. Alvo novo sem fontes declaradas (ou com chave que não
 * existe) recebe vermelho, não silêncio — que é o que aconteceu com o ONR, vendendo com o portal
 * quebrado porque ninguém ligou o fio.
 */
it('todo alvo do canário declara as fontes que vigia, e elas existem', function () {
    $alvos = (new ReflectionClassConstant(App\Console\Commands\RpaCanarioCommand::class, 'ALVOS'))->getValue();
    $registry = app(FonteRegistry::class);

    expect($alvos)->not->toBeEmpty();

    foreach ($alvos as $alvo => $config) {
        expect($config['fontes'] ?? [])->not->toBeEmpty("O alvo `{$alvo}` não declara as fontes que vigia.");

        foreach ($config['fontes'] as $chave) {
            expect($registry->get($chave))->not->toBeNull("O alvo `{$alvo}` declara a fonte `{$chave}`, que não existe.");
        }
    }
});

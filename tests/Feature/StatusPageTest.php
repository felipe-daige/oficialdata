<?php

use App\Models\IntegracaoStatus;
use App\Models\User;
use Database\Seeders\IntegracaoStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('redireciona visitante para login', function () {
    $this->get('/app/status')->assertRedirect(route('login'));
});

it('usuário autenticado não-admin vê a página de status', function () {
    (new IntegracaoStatusSeeder)->run();
    IntegracaoStatus::where('chave', 'cnd_federal')->update(['status' => 'fora', 'mensagem' => 'Receita instável']);

    $html = actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/status')->assertOk()->getContent();

    expect($html)->toContain('CND Federal (Receita/PGFN)');
    expect($html)->toContain('Indisponível no momento');
    expect($html)->toContain('Receita instável');
});

it('banner geral verde quando tudo operacional', function () {
    (new IntegracaoStatusSeeder)->run();
    config()->set('advocacia.grupos', []);
    // Camadas do mapa ONR nascem em manutenção pelo interruptor `onr_mapa.ativo` (desligado no
    // phpunit): fora do que estes banners medem.
    IntegracaoStatus::where('chave', 'like', 'onr_mapa_%')->delete();

    $html = actingAs(User::factory()->create())
        ->get('/app/status')->assertOk()->getContent();

    expect($html)->toContain('serviços disponíveis');
    expect($html)->toContain('#047857');
    expect($html)->not->toContain('precisam de atenção');
});

it('banner geral reporta problemas com a cor do pior status', function () {
    (new IntegracaoStatusSeeder)->run();
    config()->set('advocacia.grupos', []);
    // Camadas do mapa ONR nascem em manutenção pelo interruptor `onr_mapa.ativo` (desligado no
    // phpunit): fora do que estes banners medem.
    IntegracaoStatus::where('chave', 'like', 'onr_mapa_%')->delete();
    IntegracaoStatus::where('chave', 'cnd_federal')->update(['status' => 'fora']);
    IntegracaoStatus::where('chave', 'sintegra')->update(['status' => 'degradado']);

    $html = actingAs(User::factory()->create())
        ->get('/app/status')->assertOk()->getContent();

    expect($html)->toContain('2 integrações precisam de atenção');
    expect($html)->not->toContain('Todas as');
    // pior status = fora → banner vermelho
    expect($html)->toContain('background-color: #dc2626');
});

it('banner geral singulariza 1 serviço com problema', function () {
    (new IntegracaoStatusSeeder)->run();
    config()->set('advocacia.grupos', []);
    // Camadas do mapa ONR nascem em manutenção pelo interruptor `onr_mapa.ativo` (desligado no
    // phpunit): fora do que estes banners medem.
    IntegracaoStatus::where('chave', 'like', 'onr_mapa_%')->delete();
    IntegracaoStatus::where('chave', 'sintegra')->update(['status' => 'manutencao']);

    $html = actingAs(User::factory()->create())
        ->get('/app/status')->assertOk()->getContent();

    expect($html)->toContain('1 integração precisa de atenção');
});

<?php

// tests/Feature/Marketing/ChapeuNavegacaoTest.php
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->cliente = User::factory()->create(['is_admin' => false]);
    $this->marketing = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_MARKETING]);
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('o chapéu sai da rota, não de preferência', function () {
    expect($this->admin->chapeuParaCaminho('app/admin/usuarios'))->toBe('admin')
        ->and($this->admin->chapeuParaCaminho('app/marketing'))->toBe('marketing')
        ->and($this->admin->chapeuParaCaminho('app/dashboard'))->toBe('cliente');
});

it('quem não é operador não monta o menu do operador nem forçando a rota', function () {
    // Defesa do MENU, não da rota (essa é do EnsureAdmin): sem isto, um caminho começado em
    // /app/admin faria a sidebar montar o console para qualquer um que chegasse lá.
    expect($this->cliente->chapeuParaCaminho('app/admin/usuarios'))->toBe('cliente')
        ->and($this->cliente->chapeuParaCaminho('app/marketing'))->toBe('cliente')
        ->and($this->marketing->chapeuParaCaminho('app/admin'))->toBe('cliente')
        ->and($this->marketing->chapeuParaCaminho('app/marketing'))->toBe('marketing');
});

it('não existe seletor de chapéu em lugar nenhum', function () {
    $html = actingAs($this->admin)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->not->toContain('Chapéu de trabalho')
        ->and($html)->not->toContain('name="chapeu"');
});

it('a rota que gravava o chapéu não existe mais', function () {
    expect(\Illuminate\Support\Facades\Route::has('app.chapeu.salvar'))->toBeFalse();
});

it('no console a sidebar vira o console e some com o menu de cliente', function () {
    $html = actingAs($this->admin)->get('/app/admin')->assertOk()->getContent();

    foreach (['Visão Geral', 'Fontes', 'Comercial', 'Operação', 'Sistema'] as $grupo) {
        expect($html)->toContain($grupo);
    }

    expect($html)->not->toContain('>Meus Arquivos<')
        ->and($html)->not->toContain('Status dos serviços');
});

it('o mesmo admin volta ao menu do produto ao sair do console', function () {
    $html = actingAs($this->admin)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->toContain('Meus Arquivos')
        ->and($html)->not->toContain('aria-label="Seções do console administrativo"');
});

it('no painel de marketing a sidebar é só o painel de marketing', function () {
    $html = actingAs($this->marketing)->get('/app/marketing')->assertOk()->getContent();

    expect($html)->toContain('Clientes novos')
        ->and($html)->not->toContain('>Meus Arquivos<');
});

it('a faixa de visão só existe fora do console e do marketing', function () {
    expect(actingAs($this->admin)->get('/app/dashboard')->getContent())
        ->toContain('aria-label="Visão da navegação"');

    expect(actingAs($this->admin)->get('/app/admin')->getContent())
        ->not->toContain('aria-label="Visão da navegação"');

    expect(actingAs($this->marketing)->get('/app/marketing')->getContent())
        ->not->toContain('aria-label="Visão da navegação"');
});

it('o console não repete os 6 grupos dentro da página', function () {
    $html = actingAs($this->admin)->get('/app/admin/fontes')->assertOk()->getContent();

    // A faixa de 1º nível saiu: quem lista os grupos é a sidebar. O 2º nível (telas do grupo) fica.
    expect($html)->not->toContain('aria-label="Seções do console administrativo"')
        ->and($html)->toContain('aria-label="Telas de Fontes"');
});

it('os grupos do console vêm da mesma fonte das abas da página', function () {
    expect(array_keys(\App\Support\AdminNav::grupos()))
        ->toBe(['visao', 'usuarios', 'fontes', 'comercial', 'operacao', 'sistema'])
        ->and(\App\Support\AdminNav::grupoAtivo('kits'))->toBe('comercial')
        ->and(\App\Support\AdminNav::grupoAtivo('integracoes'))->toBe('fontes')
        ->and(\App\Support\AdminNav::grupoDoCaminho('app/admin/usuarios/571'))->toBe('usuarios')
        ->and(\App\Support\AdminNav::grupoDoCaminho('app/admin/consultas'))->toBe('usuarios')
        ->and(\App\Support\AdminNav::grupoDoCaminho('app/admin'))->toBe('visao')
        ->and(\App\Support\AdminNav::grupoDoCaminho('app/dashboard'))->toBeNull();
});

it('o console e o marketing oferecem saída para o produto', function () {
    $noConsole = actingAs($this->admin)->get('/app/admin')->assertOk()->getContent();
    expect($noConsole)->toContain('Voltar ao painel');

    $noMarketing = actingAs($this->marketing)->get('/app/marketing')->assertOk()->getContent();
    expect($noMarketing)->toContain('Voltar ao painel');
});

it('a saída do marketing leva ao produto, não de volta ao marketing', function () {
    // Para quem tem perfil de marketing a rota inicial É /app/marketing: usar rotaInicial() no
    // botão devolveria a pessoa exatamente para onde ela está.
    actingAs($this->marketing)->get('/app/marketing')->assertOk();

    $contexto = app(\App\Support\AccountContext::class);

    expect($contexto->rotaInicial())->toBe('/app/marketing')
        ->and($contexto->rotaInicialDoProduto())->not->toBe('/app/marketing')
        ->and($contexto->rotaInicialDoProduto())->toStartWith('/app/');
});

it('o menu do produto não ganha botão de voltar', function () {
    expect(actingAs($this->admin)->get('/app/dashboard')->getContent())
        ->not->toContain('Voltar ao painel');
});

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
    $html = actingAs($this->admin)->get('/app/admin/analytics')->assertOk()->getContent();

    foreach (['Central', 'Fontes e provedores', 'Comercial', 'Operação', 'Sistema'] as $grupo) {
        expect($html)->toContain($grupo);
    }

    expect($html)->toContain('popovertarget="sidebar-grupo-comercial"')
        ->toContain('href="/app/admin/acordos"')
        ->not->toContain('>Meus Arquivos<')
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

it('produto, console e marketing dispensam a troca de visão', function () {
    expect(actingAs($this->admin)->get('/app/dashboard')->getContent())
        ->not->toContain('aria-label="Visão da navegação"');

    expect(actingAs($this->admin)->get('/app/admin/analytics')->getContent())
        ->not->toContain('aria-label="Visão da navegação"');

    expect(actingAs($this->marketing)->get('/app/marketing')->getContent())
        ->not->toContain('aria-label="Visão da navegação"');
});

it('o console não repete os 6 grupos dentro da página', function () {
    $html = actingAs($this->admin)->get('/app/admin/fontes/catalogo')->assertOk()->getContent();

    // A faixa de 1º nível saiu: quem lista os grupos é a sidebar. O 2º nível (telas do grupo) fica.
    expect($html)->not->toContain('aria-label="Seções do console administrativo"')
        ->and($html)->toContain('aria-label="Telas de Fontes e provedores"');
});

it('os grupos do console vêm da mesma fonte das abas da página', function () {
    expect(array_keys(\App\Support\AdminNav::grupos()))
        ->toBe(['visao', 'analytics', 'usuarios', 'trilha-consultas', 'operacao', 'comercial', 'fontes', 'sessoes', 'mensageria', 'assistente', 'sistema'])
        ->and(\App\Support\AdminNav::grupoDoCaminho('/app/admin/analytics?periodo=7'))->toBe('analytics')
        ->and(\App\Support\AdminNav::grupoAtivo('kits'))->toBe('comercial')
        ->and(\App\Support\AdminNav::grupoAtivo('integracoes'))->toBe('fontes')
        ->and(\App\Support\AdminNav::grupoDoCaminho('app/admin/usuarios/571'))->toBe('usuarios')
        ->and(\App\Support\AdminNav::grupoDoCaminho('app/admin/consultas'))->toBe('trilha-consultas')
        // A Central antiga mora em /app/admin/central (/app/admin é o Hoje do admin novo).
        ->and(\App\Support\AdminNav::grupoDoCaminho('app/admin/central'))->toBe('visao')
        ->and(\App\Support\AdminNav::grupoDoCaminho('app/dashboard'))->toBeNull();
});

it('o console e o marketing oferecem saída para o produto', function () {
    $noConsole = actingAs($this->admin)->get('/app/admin/analytics')->assertOk()->getContent();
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

it('admin mantém os mesmos destinos na sidebar de admin e marketing', function () {
    foreach (['/app/admin/analytics', '/app/marketing', '/app/marketing/funil'] as $rota) {
        $html = actingAs($this->admin)->get($rota)->assertOk()->getContent();
        preg_match('/<aside\b.*?<\/aside>/s', $html, $matches);
        expect($matches[0])->not->toContain('data-admin-local-nav')
            ->and($matches[0])->toMatch('/<a href="\/app\/admin\/analytics" data-link data-sidebar-link/');
        foreach (\App\Support\AdminNav::gruposPara($this->admin) as $grupo) {
            expect($matches[0])->toContain('href="'.$grupo['href'].'"');
        }
    }
});

it('marketing não recebe destinos administrativos e não acessa URLs administrativas', function () {
    expect(array_keys(\App\Support\AdminNav::gruposPara($this->marketing)))
        ->toBe(['mensageria']);
    $html = actingAs($this->marketing)->get('/app/marketing')->assertOk()->getContent();
    preg_match('/<aside\b.*?<\/aside>/s', $html, $matches);
    expect($matches[0])->not->toContain('href="/app/admin');
    actingAs($this->marketing)->get('/app/admin/usuarios')->assertForbidden();
    actingAs($this->marketing)->post('/app/admin/usuarios', [])->assertForbidden();
});

it('revogar WhatsApp oculta o destino e bloqueia leitura e envio', function () {
    \App\Models\WhatsappAgente::create(['user_id' => $this->marketing->id, 'ativo' => false]);
    expect(array_keys(\App\Support\AdminNav::gruposPara($this->marketing)['mensageria']['filhos']))->toBe(['marketing', 'funil', 'materiais']);
    $html = actingAs($this->marketing)->get('/app/marketing')->assertOk()->getContent();
    expect($html)->not->toContain('href="/app/whatsapp"');
    actingAs($this->marketing)->get('/app/whatsapp')->assertForbidden();
    actingAs($this->marketing)->get('/app/whatsapp/lista')->assertForbidden();
    $conversa = \App\Models\WhatsappConversa::create(['remote_jid' => '5511999999999@s.whatsapp.net', 'instance' => 'teste']);
    actingAs($this->marketing)->post('/app/whatsapp/'.$conversa->id.'/enviar', [])->assertForbidden();
});

it('cliente e visitante não recebem grupos do console', function () {
    expect(\App\Support\AdminNav::gruposPara($this->cliente))->toBe([])
        ->and(\App\Support\AdminNav::gruposPara(null))->toBe([]);
    actingAs($this->cliente)->get('/app/marketing')->assertForbidden();
    actingAs($this->cliente)->get('/app/admin')->assertForbidden();
    actingAs($this->cliente)->get('/app/whatsapp')->assertForbidden();
});

it('as quatro abas entregam a estrutura compartilhada também por SPA', function () {
    foreach ([
        '/app/whatsapp' => 'whatsapp',
        '/app/marketing' => 'clientes',
        '/app/marketing/funil' => 'funil',
        '/app/admin/novidades' => 'novidades',
    ] as $url => $tab) {
        $response = actingAs($this->admin)->get($url, ['X-Requested-With' => 'XMLHttpRequest']);
        $response->assertOk()
            ->assertSee('data-comunicacao-tab="'.$tab.'"', false)
            ->assertSee('comunicacao.css', false)
            ->assertSee('data-comunicacao-destino="novidades"', false)
            ->assertDontSee('<html', false);
    }
});

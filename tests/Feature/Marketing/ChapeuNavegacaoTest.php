<?php

// tests/Feature/Marketing/ChapeuNavegacaoTest.php
use App\Models\User;
use App\Support\Admin\MenuAdmin;
use App\Support\NavegacaoComunicacao;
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

it('o painel administrativo exibe suas abas e separa os destinos de cliente', function () {
    $html = actingAs($this->admin)->get('/app/admin/dinheiro?gaveta=analytics')->assertOk()->getContent();
    expect($html)->toContain('class="adm-rail"', 'Clientes', 'Dinheiro', 'Fontes', 'Ofertas', 'Sistema')
        ->not->toContain('>Meus Arquivos<', 'Status dos serviços');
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

    expect(actingAs($this->admin)->get('/app/admin/dinheiro')->assertOk()->getContent())
        ->not->toContain('aria-label="Visão da navegação"');

    expect(actingAs($this->marketing)->get('/app/marketing')->getContent())
        ->not->toContain('aria-label="Visão da navegação"');
});

it('o catálogo antigo abre a aba Fontes', function () {
    actingAs($this->admin)->get('/app/admin/fontes/catalogo')->assertRedirect(route('app.admin.fontes'));
});

it('as abas de celular e desktop compartilham destinos e rótulos', function () {
    $this->actingAs($this->admin);
    foreach (MenuAdmin::itens('sistema') as $item) {
        expect(MenuAdmin::destinos()[$item['href']])->toBe($item['rotulo']);
    }
});

it('o console e o marketing oferecem saída para o produto', function () {
    $noConsole = actingAs($this->admin)->get('/app/admin/dinheiro')->assertOk()->getContent();
    expect($noConsole)->toContain('Voltar ao Estúdio', route('app.investigacao.estudio.index'));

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

it('admin alcança as sete abas no painel e Comunicação pelo menu de marketing', function () {
    $painel = actingAs($this->admin)->get('/app/admin/dinheiro')->assertOk();
    foreach (MenuAdmin::destinos() as $href => $rotulo) {
        $painel->assertSee($href, false);
    }
    $painel->assertSee('href="/app/whatsapp"', false);
    foreach (['/app/marketing', '/app/marketing/funil'] as $rota) {
        $html = actingAs($this->admin)->get($rota)->assertOk()->getContent();
        preg_match('/<aside\b.*?<\/aside>/s', $html, $matches);
        expect($matches[0])->toContain('href="/app/admin"');
        foreach (NavegacaoComunicacao::itens($this->admin) as [$rotulo, $href]) {
            expect($matches[0])->toContain('href="'.$href.'"');
        }
    }
});

it('marketing não recebe destinos administrativos e não acessa URLs administrativas', function () {
    expect(array_keys(NavegacaoComunicacao::itens($this->marketing)))
        ->toBe(['whatsapp', 'clientes', 'funil', 'materiais']);
    $html = actingAs($this->marketing)->get('/app/marketing')->assertOk()->getContent();
    preg_match('/<aside\b.*?<\/aside>/s', $html, $matches);
    expect($matches[0])->not->toContain('href="/app/admin');
    actingAs($this->marketing)->get('/app/admin/usuarios')->assertForbidden();
    actingAs($this->marketing)->post('/app/admin/usuarios', [])->assertForbidden();
});

it('revogar WhatsApp oculta o destino e bloqueia leitura e envio', function () {
    \App\Models\WhatsappAgente::create(['user_id' => $this->marketing->id, 'ativo' => false]);
    expect(array_keys(NavegacaoComunicacao::itens($this->marketing)))->toBe(['clientes', 'funil', 'materiais']);
    $html = actingAs($this->marketing)->get('/app/marketing')->assertOk()->getContent();
    expect($html)->not->toContain('href="/app/whatsapp"');
    actingAs($this->marketing)->get('/app/whatsapp')->assertForbidden();
    actingAs($this->marketing)->get('/app/whatsapp/lista')->assertForbidden();
    $conversa = \App\Models\WhatsappConversa::create(['remote_jid' => '5511999999999@s.whatsapp.net', 'instance' => 'teste']);
    actingAs($this->marketing)->post('/app/whatsapp/'.$conversa->id.'/enviar', [])->assertForbidden();
});

it('cliente e visitante não recebem grupos do console', function () {
    expect(NavegacaoComunicacao::itens($this->cliente))->toBe([])
        ->and(NavegacaoComunicacao::itens(null))->toBe([]);
    actingAs($this->cliente)->get('/app/marketing')->assertForbidden();
    actingAs($this->cliente)->get('/app/admin')->assertForbidden();
    actingAs($this->cliente)->get('/app/whatsapp')->assertForbidden();
});

it('as abas de comunicação entregam a estrutura compartilhada também por SPA', function () {
    actingAs($this->admin)->get('/app/admin/novidades', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertRedirect(route('app.admin.sistema', ['gaveta' => 'novidades']));
    foreach ([
        '/app/whatsapp' => 'whatsapp',
        '/app/marketing' => 'clientes',
        '/app/marketing/funil' => 'funil',
    ] as $url => $tab) {
        $response = actingAs($this->admin)->get($url, ['X-Requested-With' => 'XMLHttpRequest']);
        $response->assertOk()
            ->assertSee('data-comunicacao-tab="'.$tab.'"', false)
            ->assertSee('comunicacao.css', false)
            ->assertSee('data-comunicacao-destino="novidades"', false)
            ->assertDontSee('<html', false);
    }
});

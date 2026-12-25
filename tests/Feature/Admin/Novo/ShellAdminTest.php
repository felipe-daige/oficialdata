<?php

use App\Models\User;
use App\Support\Admin\MenuAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]));
});

it('admin vê o menu com as sete abas na ordem', function () {
    $tela = $this->view('admin.layout', ['aba' => 'hoje'])
        ->assertSeeInOrder(['Hoje', 'Clientes', 'Consultas', 'Dinheiro', 'Fontes', 'Ofertas', 'Sistema'])
        ->assertSee('Voltar ao Estúdio')
        ->assertSee('href="'.route('app.investigacao.estudio.index').'"', false);

    // Cada rótulo sai duas vezes (rail e faixa do celular): a ordem vale dentro de cada menu.
    foreach (['adm-rail', 'adm-atalhos'] as $menu) {
        preg_match('/<nav class="'.$menu.'".*?<\/nav>/s', (string) $tela, $trecho);
        expect(preg_replace('/\s+/', ' ', strip_tags($trecho[0])))
            ->toContain('Hoje Clientes Consultas Dinheiro Fontes Ofertas Sistema Voltar ao Estúdio');
    }
});

it('abas ainda não refeitas apontam para a tela atual', function () {
    $tela = $this->view('admin.layout', ['aba' => 'hoje']);

    foreach (['/app/admin/consultas', '/app/admin/analytics', '/app/admin/fontes', '/app/admin/planos', '/app/admin/sistema'] as $caminho) {
        $tela->assertSee('href="'.url($caminho).'"', false);
    }
});

it('o layout carrega os tokens do Estúdio e o script do tema', function () {
    $this->view('admin.layout', ['aba' => 'hoje'])
        ->assertSee('/css/estudio-base.css', false)
        ->assertSee('/css/admin.css', false)
        ->assertSee('/js/admin.js', false)
        ->assertSee('od-admin-tema', false);
});

it('texto do shell não tem travessão', function () {
    $html = view('admin.layout', ['aba' => 'hoje'])->render();

    expect($html)->not->toContain('—');
});

it('o menu marca só a aba atual e só Hoje leva contagem', function () {
    $itens = MenuAdmin::itens('clientes');

    expect(array_column($itens, 'chave'))->toBe(['hoje', 'clientes', 'consultas', 'dinheiro', 'fontes', 'ofertas', 'sistema'])
        ->and(array_keys(array_filter(array_column($itens, 'atual', 'chave'))))->toBe(['clientes'])
        ->and(array_sum(array_column($itens, 'contagem')))->toBe(0);

    $html = view('admin.layout', ['aba' => 'clientes'])->render();
    expect(substr_count($html, 'aria-current="page"'))->toBe(2) // rail e faixa do celular
        ->and($html)->toMatch('/<a\b[^>]*aria-current="page"[^>]*>(?:(?!<\/a>).)*Clientes/s')
        ->and($html)->not->toMatch('/<a\b[^>]*aria-current="page"[^>]*>(?:(?!<\/a>).)*Hoje/s');
});

it('a gaveta sai como dialog com título, corpo, rodapé e botão de fechar', function () {
    $this->blade(<<<'BLADE'
        @component('admin.partials.gaveta', ['id' => 'teste-gaveta', 'titulo' => 'Pedidos de trial', 'icone' => 'estrela', 'larga' => true])
            <p>Corpo da gaveta</p>
            @slot('rodape')<button type="submit">Aprovar</button>@endslot
        @endcomponent
        BLADE)
        ->assertSee('<dialog', false)
        ->assertSee('id="teste-gaveta"', false)
        ->assertSee('Pedidos de trial')
        ->assertSee('Corpo da gaveta')
        ->assertSee('Aprovar')
        ->assertSee('data-fechar', false)
        ->assertSee('larga', false);
});

it('a gaveta pedida pela página, pela URL ou pelo erro de formulário vai marcada no body', function () {
    $this->view('admin.layout', ['aba' => 'hoje', 'gavetaAberta' => 'fila-qualificacoes'])
        ->assertSee('data-gaveta-aberta="fila-qualificacoes"', false);

    request()->query->set('gaveta', 'fila-pendencias');
    $this->view('admin.layout', ['aba' => 'hoje'])
        ->assertSee('data-gaveta-aberta="fila-pendencias"', false);

    request()->query->remove('gaveta');
    $this->view('admin.layout', ['aba' => 'hoje'])
        ->assertDontSee('data-gaveta-aberta', false);

    request()->setLaravelSession(app('session.store'));
    session()->flashInput(['_gaveta' => 'cliente-saldo']);
    $this->view('admin.layout', ['aba' => 'clientes'])
        ->assertSee('data-gaveta-aberta="cliente-saldo"', false);
});

it('a gaveta do formulário que voltou com erro vence a gaveta da página e a da URL', function () {
    // /app/admin?fila=qualificacoes: a página pede a fila, mas o envio com erro veio de outra gaveta.
    request()->setLaravelSession(app('session.store'));
    session()->flashInput(['_gaveta' => 'fila-pendencias']);
    request()->query->set('gaveta', 'fila-cartorio');

    $this->view('admin.layout', ['aba' => 'hoje', 'gavetaAberta' => 'fila-qualificacoes'])
        ->assertSee('data-gaveta-aberta="fila-pendencias"', false)
        ->assertDontSee('data-gaveta-aberta="fila-qualificacoes"', false);

    request()->query->remove('gaveta');
});

<?php

use App\Models\FichaPedido;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/*
 * Logado na Ficha só vê a área `/app` (Felipe, 13/12/2026), admin também: cada página do site tem par na
 * área (`FichaLogadoSoNaArea`), e nenhuma tela da área aponta para o site.
 */

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function lsaConta(array $s = []): User
{
    return User::factory()->create($s + ['origem_cadastro' => 'ficha', 'email' => 'lsa@exemplo.com', 'email_verified_at' => now()]);
}

function lsaPedido(User $u): FichaPedido
{
    return FichaPedido::create(['token' => Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $u->id, 'autor_user_id' => $u->id,
        'status' => FichaPedido::AGUARDANDO_PAGAMENTO, 'valor' => 133.51, 'emolumento' => 23.86,
        'dados' => ['imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Campinas', 'uf' => 'SP'],
            'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']]]]);
}

beforeEach(function () {
    config(['app.ficha_compra' => true, 'app.papel' => 'ficha']);
    Notification::fake();
    $this->h = 'https://fichadoimovel.com.br';
});

it('logado, cliente ou admin, sai de toda página do site para a área, com a consulta', function (bool $admin) {
    $u = lsaConta(['is_admin' => $admin]);
    $p = lsaPedido($u);
    $this->actingAs($u);

    foreach ([
        '/' => '/app/relatorios',
        '/?utm_source=x' => '/app/relatorios',
        '/?ficha=posso-comprar&pedir=1' => '/app/relatorios',
        '/produtos/posso-comprar' => '/app/relatorios',
        '/certidoes' => '/app/certidoes',
        '/documentos/matricula' => '/app/certidoes',
        '/produtos/posso-comprar/pedir?uf=SP' => '/app/relatorios/posso-comprar/pedir?uf=SP',
        '/documentos/matricula/pedir' => '/app/certidoes/matricula/pedir',
        '/planos' => '/app/planos',
        '/planos?plano=ficha_corretor' => '/app/planos?plano=ficha_corretor',
        '/pedidos/'.$p->token => '/app/relatorios/'.$p->token,
        '/senha' => '/app/senha',
        '/entrar' => '/app/relatorios',
        '/criar-conta' => '/app/relatorios',
    ] as $de => $para) {
        $this->get($this->h.$de)->assertRedirect($this->h.$para);
    }
})->with(['cliente' => false, 'admin' => true]);

it('visitante que abre um par da área volta para a página do site', function () {
    $p = lsaPedido(lsaConta());

    $this->get($this->h.'/app/relatorios/posso-comprar/pedir?uf=SP')->assertRedirect($this->h.'/produtos/posso-comprar/pedir?uf=SP');
    $this->get($this->h.'/app/certidoes/matricula/pedir')->assertRedirect($this->h.'/documentos/matricula/pedir');
    $this->get($this->h.'/app/planos?plano=ficha_corretor')->assertRedirect($this->h.'/planos?plano=ficha_corretor');
    $this->get($this->h.'/app/relatorios/'.$p->token)->assertRedirect($this->h.'/pedidos/'.$p->token);
    $this->get($this->h.'/app/senha')->assertRedirect($this->h.'/senha');
    $this->get($this->h.'/')->assertOk();
    $this->get($this->h.'/pedidos/'.$p->token)->assertOk();
});

it('o aviso da tela atravessa o desvio para a área', function () {
    $this->actingAs(lsaConta())->withSession(['_flash' => ['new' => [], 'old' => ['status']], 'status' => 'Enviamos o link.'])
        ->get($this->h.'/senha')->assertRedirect($this->h.'/app/senha');
    $this->get($this->h.'/app/senha')->assertOk()->assertSee('Enviamos o link.');
});

it('o JSON do pedido e a compra seguem no mesmo endereço para o logado', function () {
    $u = lsaConta();
    $p = lsaPedido($u);
    $this->actingAs($u)->getJson($this->h.'/pedidos/'.$p->token.'/situacao')->assertOk();
});

it('nenhuma tela da área aponta para o site', function () {
    config(['app.ficha_posso_alugar' => 'admin', 'app.ficha_kit_escritura' => 'admin', 'app.ficha_vigia' => 'admin']);
    $u = lsaConta();
    $p = lsaPedido($u);
    $outro = lsaPedido(lsaConta(['email' => 'outra@exemplo.com']));
    $this->actingAs($u);

    foreach (['/app/relatorios', '/app/certidoes', '/app/pedidos', '/app/plano', '/app/equipe', '/app/perfil', '/app/planos',
        '/app/planos?plano=ficha_corretor', '/app/senha', '/app/relatorios/posso-comprar/pedir', '/app/certidoes/matricula/pedir',
        '/app/relatorios/'.$p->token, '/app/relatorios/'.$outro->token] as $tela) {
        $html = $this->get($this->h.$tela)->assertOk()->getContent();
        // Só o que se clica: o `<link rel="canonical">` aponta para o início e não leva ninguém a ele.
        preg_match_all('#<a\b[^>]*\bhref="'.preg_quote($this->h, '#').'(/[^"?\#]*)?[^"]*"#', $html, $m);
        foreach ($m[1] as $caminho) {
            expect($caminho)->toMatch('#^/(app(/|$)|css/|js/|images/|pedidos/[A-Za-z0-9]{40}/documento$)#', "{$tela} aponta para {$caminho}");
        }
    }
});

it('planos do logado ficam no menu da área, sem topo nem rodapé do site', function () {
    $html = $this->actingAs(lsaConta())->get($this->h.'/app/planos')->assertOk()->getContent();

    expect($html)->toContain('class="a a-app"')->not->toContain('class="fi-topo"')->not->toContain('class="fi-rodape"');
});

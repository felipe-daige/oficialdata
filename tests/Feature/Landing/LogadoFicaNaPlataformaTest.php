<?php

use App\Models\User;
use App\Support\AccountContext;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// Cliente logado não vê o marketing: fica na plataforma (Felipe, 10/12/2026).

const LFP_MARKETING_OFICIALDATA = ['/', '/sobre', '/precos', '/advocacia', '/imobiliarias', '/credito-e-cobranca', '/empresas', '/solucoes/imoveis'];
const LFP_FICHA = 'https://fichadoimovel.com.br';

it('visitante vê as páginas de marketing da OficialData', function () {
    foreach (LFP_MARKETING_OFICIALDATA as $url) {
        $this->get($url)->assertOk();
    }
});

it('cliente logado que abre o marketing da OficialData vai para a tela inicial da plataforma', function () {
    $u = User::factory()->create();
    $destino = AccountContext::rotaInicialParaUsuario($u);

    foreach (LFP_MARKETING_OFICIALDATA as $url) {
        $this->actingAs($u)->get($url)->assertRedirect($destino);
    }
});

it('admin e marketing também vão para dentro, cada um para a própria tela inicial', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $marketing = User::factory()->create(['perfil' => User::PERFIL_MARKETING]);

    $this->actingAs($admin)->get('/')->assertRedirect(AccountContext::rotaInicialParaUsuario($admin));
    $this->actingAs($marketing)->get('/precos')->assertRedirect(AccountContext::ROTA_MARKETING);
});

it('a navegação AJAX do site público recebe o destino no corpo', function () {
    $u = User::factory()->create();

    $this->actingAs($u)->get('/precos', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertJson(['redirect' => AccountContext::rotaInicialParaUsuario($u)]);
});

it('termos, privacidade e o catálogo de APIs seguem abertos para quem está logado', function () {
    $u = User::factory()->create();

    foreach (['/termos', '/privacidade', '/apis'] as $url) {
        $this->actingAs($u)->get($url)->assertOk();
    }
});

describe('Ficha do Imóvel', function () {
    beforeEach(function () {
        config(['app.ficha_compra' => true]);
        Notification::fake();
    });

    it('cliente logado da Ficha vai para a área dele; a compra segue, dentro da área', function () {
        $u = User::factory()->create(['origem_cadastro' => 'ficha']);

        foreach (['/', '/produtos/posso-comprar', '/?ficha=posso-comprar'] as $url) {
            $this->actingAs($u)->get(LFP_FICHA.$url)->assertRedirect(LFP_FICHA.'/app/relatorios');
        }
        $this->actingAs($u)->get(LFP_FICHA.'/documentos/matricula')->assertRedirect(LFP_FICHA.'/app/certidoes');
        $this->actingAs($u)->get(LFP_FICHA.'/produtos/posso-comprar/pedir')->assertRedirect(LFP_FICHA.'/app/relatorios/posso-comprar/pedir');
        $this->actingAs($u)->get(LFP_FICHA.'/app/relatorios/posso-comprar/pedir')->assertOk();
    });

    it('visitante vê o início da Ficha, e /planos sem plano escolhido leva à seção do início', function () {
        $this->get(LFP_FICHA.'/')->assertOk();
        $this->get(LFP_FICHA.'/planos')->assertRedirect(LFP_FICHA.'/#planos');
    });

    it('logado, /planos leva aos planos dentro da área, sem passar pelo início', function () {
        $u = User::factory()->create(['origem_cadastro' => 'ficha']);
        (new Database\Seeders\SubscriptionPlanSeeder)->run();

        $this->actingAs($u)->get(LFP_FICHA.'/planos')->assertRedirect(LFP_FICHA.'/app/planos');
        $this->actingAs($u)->get(LFP_FICHA.'/app/planos')->assertOk()->assertSee('data-plano="ficha_corretor"', false);
    });

    it('a área não aponta mais para o início: marca e planos ficam dentro dela', function () {
        $u = User::factory()->create(['origem_cadastro' => 'ficha']);

        $html = $this->actingAs($u)->get(LFP_FICHA.'/app/plano')->assertOk()->getContent();
        // A canonical aponta para o início; link clicável (`<a href>`) não.
        expect($html)->not->toMatch('#<a [^>]*href="'.preg_quote(LFP_FICHA, '#').'/(\#planos)?"#');
    });

    it('admin da Ficha também não vê o site: vai para a área (Felipe, 13/12/2026)', function () {
        config(['app.papel' => 'ficha']);
        $admin = User::factory()->create(['is_admin' => true, 'origem_cadastro' => 'ficha']);

        $this->actingAs($admin)->get(LFP_FICHA.'/')->assertRedirect(LFP_FICHA.'/app/relatorios');
        $this->actingAs($admin)->get(LFP_FICHA.'/produtos/posso-comprar')->assertRedirect(LFP_FICHA.'/app/relatorios');
    });

    it('conta da OficialData que cai no host da Ficha segue vendo a página', function () {
        $u = User::factory()->create();

        $this->actingAs($u)->get(LFP_FICHA.'/')->assertOk();
    });
});

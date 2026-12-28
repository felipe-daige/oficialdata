<?php

use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\ChamadasPortalApi;
use App\Services\Api\SessaoPortalApi;
use App\Support\AccountContext;
use App\Support\Api\PortalApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
});

function donoPortalApi(): User
{
    $dono = User::factory()->create(['terms_version' => config('legal.terms_version'),
        'privacy_version' => config('legal.privacy_version')]);
    app(AccountService::class)->ensureForOwner($dono);
    liberarApiTeste($dono);

    return $dono->fresh();
}

it('a raiz pública apresenta a documentação e reserva o login ao painel', function () {
    $this->get('https://api.oficialdata.com.br/')
        ->assertRedirect('https://api.oficialdata.com.br/docs')
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get('https://api.oficialdata.com.br/docs')->assertOk()
        ->assertSee('API OficialData')
        ->assertSee('class="lp-header"', false)->assertSee('data-public-header="api"', false)
        ->assertDontSee('class="docs-top"', false)
        ->assertSee('href="/css/tipografia.css?v=', false)
        ->assertSee('href="/css/navegacao-publica.css?v=', false)
        ->assertSee('src="/js/layout.js?v=', false)
        ->assertSee('src="/build/assets/motion-', false)
        ->assertDontSee('https://oficialdata.com.br/build/assets/motion-', false)
        ->assertSee('href="https://api.oficialdata.com.br/entrar"', false)
        ->assertSee('href="https://oficialdata.com.br/cadastro"', false)
        ->assertSee('Entrar')->assertSee('Criar conta grátis');
    $this->get('https://api.oficialdata.com.br/tokens')
        ->assertRedirect('https://api.oficialdata.com.br/entrar?destino=%2Ftokens');
    $this->get('https://api.oficialdata.com.br/entrar?destino=/tokens')->assertRedirectContains('https://oficialdata.com.br/app/api/conectar');
    $this->get('https://api.oficialdata.com.br/app/dashboard')->assertNotFound();
    $this->get('https://api.oficialdata.com.br/cadastro')->assertNotFound();
    $this->get('https://api.oficialdata.com.br/v1/token')->assertUnauthorized();
});

it('a documentação do portal mantém referência guia e contratos dentro do login', function () {
    $dono = donoPortalApi();
    foreach (['/documentacao', '/documentacao/guia', '/documentacao/visualizacao-matricula'] as $path) {
        expect(PortalApi::destino($path))->toBe($path);
        $this->get('https://api.oficialdata.com.br'.$path)
            ->assertRedirect('https://api.oficialdata.com.br/entrar?destino='.rawurlencode($path));
    }
    $this->actingAs($dono);
    foreach (['/', '/documentacao', '/documentacao/guia', '/documentacao/visualizacao-matricula'] as $path) {
        $r = $this->get('https://api.oficialdata.com.br'.$path)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('portal-sidebar', false)->assertSee('data-layout-header', false)
            ->assertSee('href="https://api.oficialdata.com.br/documentacao"', false)
            ->assertDontSee('<header class="lp-header"', false)
            ->assertDontSee('href="https://api.oficialdata.com.br/docs"', false);
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$r->getContent());
        $xpath = new DOMXPath($dom);
        $links = $xpath->query('//a[@href="https://api.oficialdata.com.br/documentacao"]');
        expect($links->length)->toBeGreaterThanOrEqual(3);
        foreach ($links as $link) {
            expect($link->hasAttribute('target'))->toBeFalse();
        }
        if ($path !== '/') {
            expect($xpath->query('//nav[contains(@class,"sidebar__nav")]//a[@href="https://api.oficialdata.com.br/documentacao"][@aria-current="page"]')->length)->toBe(1);
        }
    }
    $this->get('https://api.oficialdata.com.br/documentacao')->assertOk()
        ->assertSee('href="https://api.oficialdata.com.br/documentacao/guia"', false)
        ->assertSee('href="https://api.oficialdata.com.br/documentacao/visualizacao-matricula"', false)
        // Desde 07/12/2026 o índice mostra a escada de volume (Padrão e Atacado), não o assinante.
        ->assertSee('Atacado')->assertDontSee('Assinante');
    $this->get('https://api.oficialdata.com.br/documentacao/nao-existe')->assertNotFound();
    // Documentação pública e API Bearer continuam independentes da sessão do painel.
    $this->get('https://api.oficialdata.com.br/docs')->assertOk()->assertDontSee('portal-sidebar', false);
    $this->get('https://api.oficialdata.com.br/guia')->assertOk()->assertDontSee('portal-sidebar', false);
    $this->get('https://api.oficialdata.com.br/v1/token')->assertUnauthorized();
    Http::assertNothingSent();
});

it('a entrada API apresenta login próprio e conserva o destino da passagem', function (bool $ajax) {
    $entrada = $this->get('https://api.oficialdata.com.br/entrar?destino=/tokens');
    $ponte = $entrada->headers->get('Location');
    $this->get($ponte)->assertRedirect('/login')->assertSessionHas('url.intended');
    $intended = session('url.intended');
    expect(parse_url($intended, PHP_URL_PATH))->toBe('/app/api/conectar');
    parse_str(parse_url($ponte, PHP_URL_QUERY), $parametrosPonte);
    parse_str(parse_url($intended, PHP_URL_QUERY), $parametrosIntended);
    expect($parametrosIntended)->toEqual($parametrosPonte);

    $response = $this->get('https://oficialdata.com.br/login', $ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : []);
    $response->assertOk()->assertHeader('Cache-Control')
        ->assertSee('api-login.css')->assertSee('Entre para conectar.')
        ->assertSee('Suas integrações.')->assertSee('Entrar no espaço API')
        ->assertSee('action="/login"', false)->assertSee('id="login-form"', false)
        ->assertDontSee('Enquanto você esteve fora,')
        ->assertSessionHas('url.intended', $intended);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    if (! $ajax) {
        $response->assertViewHas('initialView', 'auth.login-api')->assertSee('js/login.js');
    }

    $this->post('https://oficialdata.com.br/login', ['email' => 'inexistente@example.test', 'password' => 'SenhaIncorreta123'], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertUnauthorized()->assertJsonPath('message', 'Email ou senha inválidos')
        ->assertSessionHas('url.intended', $intended);
    $this->get('https://oficialdata.com.br/login')->assertOk()->assertSee('Entrar no espaço API');
    Http::assertNothingSent();
})->with([false, true]);

it('o login da plataforma usa seu painel próprio fora da passagem API', function () {
    $this->get('https://oficialdata.com.br/login')->assertOk()
        ->assertViewHas('initialView', 'auth.login')
        ->assertSee('Bem-vindo de volta')->assertSee('Mais contexto.')
        ->assertSee('plataforma-login.css')->assertDontSee('Enquanto você esteve fora,')
        ->assertDontSee('api-login.css')->assertDontSee('Entrar no espaço API');
});

it('o login iniciado pela API chega ao portal com ou sem sessão na plataforma', function (bool $autenticado, bool $ajax) {
    $dono = donoPortalApi();
    $dono->forceFill(['password' => 'SenhaCorreta123'])->save();
    if ($autenticado) {
        $this->actingAs($dono);
    }

    $ponte = $this->get('https://api.oficialdata.com.br/entrar?destino=/tokens')->headers->get('Location');
    if (! $autenticado) {
        $this->get($ponte)->assertRedirect('/login');
        $this->get('https://oficialdata.com.br/login')->assertOk()->assertSee('Entrar no espaço API');
        $login = $this->post('https://oficialdata.com.br/login', ['email' => $dono->email, 'password' => 'SenhaCorreta123'],
            $ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : []);
        if ($ajax) {
            $login->assertOk();
        } else {
            $login->assertRedirect();
        }
        $ponte = $ajax ? $login->json('redirect') : $login->headers->get('Location');
        expect(parse_url($ponte, PHP_URL_PATH))->toBe('/app/api/conectar');
    }

    $conexao = $this->get($ponte)->assertOk();
    $this->post('https://api.oficialdata.com.br/conectar', [
        'estado' => $conexao->viewData('estado'), 'token' => $conexao->viewData('token'),
    ])->assertRedirect('https://api.oficialdata.com.br/tokens');
    $this->get('https://api.oficialdata.com.br/tokens')->assertOk();
    Http::assertNothingSent();
})->with([false, true])->with([false, true]);

it('a retomada após pendências aceita somente a passagem canônica e filtra o destino', function () {
    foreach ([null, [], 'https://malicioso.test/app/api/conectar', '//oficialdata.com.br/app/api/conectar', '/app/perfil', '/app/api/conectar/extra', '/\\malicioso.test/app/api/conectar'] as $intended) {
        expect(PortalApi::entradaAposPendencia($intended))->toBeNull();
    }
    expect(PortalApi::entradaAposPendencia('/app/api/conectar?destino=%2Ftokens&estado=antigo'))
        ->toBe('https://api.oficialdata.com.br/entrar?destino=%2Ftokens')
        ->and(PortalApi::entradaAposPendencia('/app/api/conectar?destino=https%3A%2F%2Fmalicioso.test'))
        ->toBe('https://api.oficialdata.com.br/entrar?destino=%2F')
        ->and(PortalApi::entradaAposPendencia('/app/api/conectar?destino[]=tokens'))
        ->toBe('https://api.oficialdata.com.br/entrar?destino=%2F');
});

it('a entrada API retoma o portal depois das pendências obrigatórias', function (string $origem, string $pendencia) {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    $dono = donoPortalApi();
    $dono->forceFill([
        'password' => 'InicialTeste123',
        'password_change_required' => $pendencia !== 'termos',
        'terms_version' => $pendencia !== 'senha' ? null : config('legal.terms_version'),
        'privacy_version' => $pendencia !== 'senha' ? null : config('legal.privacy_version'),
    ])->save();
    $retorno = 'https://api.oficialdata.com.br/entrar?destino=%2Ftokens';

    if ($origem === 'api') {
        $this->actingAs($dono)->get('https://api.oficialdata.com.br/tokens')->assertRedirect($retorno);
    }
    $ponte = $this->get($retorno)->headers->get('Location');
    if ($origem === 'visitante') {
        $this->get($ponte)->assertRedirect('/login');
        $login = $this->post('https://oficialdata.com.br/login', ['email' => $dono->email, 'password' => 'InicialTeste123']);
        if ($pendencia !== 'termos') {
            $login->assertRedirect(route('password.initial.show'));
        } else {
            $this->get($login->headers->get('Location'))->assertRedirect(route('app.reaceite.show'));
        }
    } else {
        $this->actingAs($dono)->get($ponte)->assertRedirect(route($pendencia === 'termos' ? 'app.reaceite.show' : 'password.initial.show'));
    }

    if ($pendencia !== 'termos') {
        $this->post('https://oficialdata.com.br/trocar-senha-inicial', [
            'current_password' => 'InicialTeste123', 'password' => 'NovaEscolha456', 'password_confirmation' => 'NovaEscolha456',
        ])->assertRedirect($retorno);
        $this->actingAs($dono->fresh());
        if ($pendencia === 'ambas') {
            $novaPonte = $this->get($retorno)->headers->get('Location');
            $this->get($novaPonte)->assertRedirect(route('app.reaceite.show'));
        }
    }
    if ($pendencia !== 'senha') {
        $this->post('https://oficialdata.com.br/app/reaceite', ['documentos' => ['termos', 'privacidade']])->assertRedirect($retorno);
        $this->actingAs($dono->fresh());
    }

    $novaPonte = $this->get($retorno)->headers->get('Location');
    $conexao = $this->get($novaPonte)->assertOk()->assertSee('Abrindo o espaço API');
    $this->post('https://api.oficialdata.com.br/conectar', [
        'estado' => $conexao->viewData('estado'), 'token' => $conexao->viewData('token'),
    ])->assertRedirect('https://api.oficialdata.com.br/tokens');
    $this->get('https://api.oficialdata.com.br/tokens')->assertOk();
})->with(['visitante', 'plataforma', 'api'])->with(['senha', 'termos', 'ambas']);

it('a passagem de sessão expira, é de uso único e exige o estado correto', function () {
    $dono = donoPortalApi();
    $sessoes = app(SessaoPortalApi::class);
    $estado = str_repeat('a', 64);
    $token = $sessoes->emitir($dono, $estado, 'sessao-origem', '/tokens');
    expect($sessoes->consumir($token, str_repeat('b', 64)))->toBeNull();
    expect($sessoes->consumir($token, $estado)['ator'])->toBe($dono->id);
    expect($sessoes->consumir($token, $estado))->toBeNull();
    $outro = $sessoes->emitir($dono, $estado, 'origem', '/');
    $this->travel(61)->seconds();
    expect($sessoes->consumir($outro, $estado))->toBeNull();
});

it('conecta sem segunda senha, sem emitir token de API e sem aceitar replay', function () {
    $dono = donoPortalApi();
    $estado = str_repeat('a', 64);
    $token = app(SessaoPortalApi::class)->emitir($dono, $estado, 'origem', '/tokens');
    $this->withSession(['portal_api.estado' => $estado])->post('https://api.oficialdata.com.br/conectar', compact('token', 'estado'))
        ->assertRedirect('https://api.oficialdata.com.br/tokens');
    $this->assertAuthenticatedAs($dono);
    expect($dono->ownedAccount->tokens()->count())->toBe(0);
    $this->withSession(['portal_api.estado' => $estado])->post('https://api.oficialdata.com.br/conectar', compact('token', 'estado'))->assertRedirect('https://api.oficialdata.com.br/entrar');
});

it('a passagem recusa estado ausente e credencial de usuário suspenso', function () {
    $dono = donoPortalApi();
    $estado = str_repeat('a', 64);
    $token = app(SessaoPortalApi::class)->emitir($dono, $estado, 'origem', '/');
    $this->post('https://api.oficialdata.com.br/conectar', compact('token', 'estado'))->assertRedirect('https://api.oficialdata.com.br/entrar');
    $dono->forceFill(['bloqueado_em' => now()])->save();
    $this->withSession(['portal_api.estado' => $estado])->post('https://api.oficialdata.com.br/conectar', compact('token', 'estado'))->assertForbidden();
});

it('destinos de outro host e rotas da plataforma não entram na passagem', function () {
    foreach (['https://malicioso.test/tokens', '//malicioso.test', '/\\malicioso.test', '/app/admin', '/tokens/../app/admin'] as $destino) {
        expect(PortalApi::destino($destino))->toBe('/');
    }
    expect(PortalApi::destino('/chamadas?protocolo=123'))->toBe('/chamadas?protocolo=123');
});

it('escolher API não muda o destino do login e voltar restaura a profissão', function () {
    $dono = donoPortalApi();
    $dono->forceFill(['dashboard_prefs' => ['visao' => 'advogado', 'outra' => 'preservada']])->save();
    PortalApi::escolher($dono, 'api');
    expect($dono->dashboard_prefs['visao'])->toBe('api')
        ->and($dono->visaoNavegacao())->toBe('advogado')
        ->and(AccountContext::rotaInicialParaUsuario($dono))->toBe('/app/dashboard');
    PortalApi::escolher($dono, 'plataforma');
    expect($dono->dashboard_prefs['visao'])->toBe('advogado')->and($dono->dashboard_prefs['outra'])->toBe('preservada')
        ->and(AccountContext::rotaInicialParaUsuario($dono))->toBe('/app/dashboard');
});

it('liberação da API mantém a plataforma como entrada e a escolha de espaço disponível', function () {
    $dono = donoPortalApi();
    expect(AccountContext::rotaInicialParaUsuario($dono))->toBe('/app/dashboard');
    $this->actingAs($dono)->get('https://oficialdata.com.br/app/espacos')->assertOk()->assertSee('Uma conta, dois espaços');
});

it('login comum abre a plataforma mesmo depois de escolher API', function (bool $ajax) {
    $dono = donoPortalApi();
    $dono->forceFill(['password' => \Illuminate\Support\Facades\Hash::make('senhaCorreta123')])->save();
    PortalApi::escolher($dono, 'api');
    $response = $this->post('https://oficialdata.com.br/login', [
        'email' => $dono->email, 'password' => 'senhaCorreta123',
    ], $ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : []);
    if ($ajax) {
        $response->assertOk();
        expect($response->json('redirect'))->toEndWith('/app/dashboard');
    } else {
        $response->assertRedirect('/app/dashboard');
    }
    $this->assertAuthenticatedAs($dono);
})->with([false, true]);

it('login conserva o destino explícito da plataforma ou da entrada API', function (string $destino) {
    $dono = donoPortalApi();
    $dono->forceFill(['password' => \Illuminate\Support\Facades\Hash::make('senhaCorreta123')])->save();
    PortalApi::escolher($dono, 'api');
    $this->withSession(['url.intended' => 'https://oficialdata.com.br'.$destino])
        ->post('https://oficialdata.com.br/login', ['email' => $dono->email, 'password' => 'senhaCorreta123'])
        ->assertRedirect('https://oficialdata.com.br'.$destino);
})->with(['/app/perfil', '/app/api/conectar?estado='.str_repeat('a', 64).'&destino=%2Ftokens']);

it('trocar de espaço mostra carregamento e oferece continuação para o destino correto', function (string $espaco, string $origem, string $destino) {
    $dono = donoPortalApi();
    PortalApi::escolher($dono, 'api');
    $this->actingAs($dono)->post($origem, compact('espaco'))->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('data-transicao-destino', false)->assertSee('href="'.$destino.'"', false)
        ->assertSee($espaco === 'api' ? 'Abrindo o espaço API' : 'Abrindo a plataforma')
        ->assertSee('espaco-transicao.js')->assertSee('espaco-transicao.css');
    expect(app(AccountContext::class)->rotaInicialDoProduto())->toBe('/app/dashboard');
    Http::assertNothingSent();
})->with([
    ['api', 'https://oficialdata.com.br/app/espacos', 'https://api.oficialdata.com.br/entrar'],
    ['plataforma', 'https://api.oficialdata.com.br/espacos', 'https://oficialdata.com.br/app/dashboard'],
]);

it('a passagem estilizada mantém o segredo no POST e conecta ao destino solicitado', function () {
    $dono = donoPortalApi();
    $estado = str_repeat('a', 64);
    $response = $this->actingAs($dono)->get('https://oficialdata.com.br/app/api/conectar?'.http_build_query([
        'estado' => $estado, 'destino' => '/tokens',
    ]))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertSee('Abrindo o espaço API')->assertSee('espaco-transicao.css');
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());
    $xpath = new DOMXPath($dom);
    $form = $xpath->query('//form[@id="conectar-api"]')->item(0);
    expect($form->getAttribute('method'))->toBe('POST')
        ->and($form->getAttribute('action'))->toBe('https://api.oficialdata.com.br/conectar');
    $token = $xpath->query('.//input[@name="token"]', $form)->item(0)->getAttribute('value');
    expect($token)->toHaveLength(64);
    $this->withSession(['portal_api.estado' => $estado])
        ->post('https://api.oficialdata.com.br/conectar', compact('token', 'estado'))
        ->assertRedirect('https://api.oficialdata.com.br/tokens');
});

it('as páginas do portal usam menu próprio e não autenticam a API com sessão de browser', function () {
    $dono = donoPortalApi();
    $this->actingAs($dono)->get('https://api.oficialdata.com.br/catalogo')
        ->assertStatus(301)->assertRedirect('https://api.oficialdata.com.br/documentacao');
    $this->get('https://api.oficialdata.com.br/catalogo/visualizacao-matricula')
        ->assertStatus(301)->assertRedirect('https://api.oficialdata.com.br/documentacao/visualizacao-matricula');
    foreach (['/', '/tokens', '/chamadas', '/saldo', '/suporte', '/documentacao', '/documentacao/guia', '/documentacao/visualizacao-matricula'] as $path) {
        $r = $this->actingAs($dono)->get('https://api.oficialdata.com.br'.$path)->assertOk();
        $r->assertSee('portal-sidebar', false)->assertSee('Trocar para Plataforma')
            ->assertSee('css/api-paleta.css', false)->assertSee('css/layout-canonico.css', false)
            ->assertSee('sidebar__panel', false)->assertSee('data-layout-header', false)
            ->assertSee('topbar__plano-resumo', false)->assertSee('topbar__saldo', false)
            ->assertSee('topbar__perfil', false)->assertDontSee('portal-topbar', false);
        $r->assertDontSee('data-sidebar-visao', false);
        if ($dir = getenv('PORTAL_API_RENDER_DIR')) {
            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            file_put_contents($dir.'/'.(trim(str_replace('/', '-', $path), '-') ?: 'inicio').'.html', $r->getContent());
        }
    }
    if ($dir = getenv('PORTAL_API_RENDER_DIR')) {
        foreach (['/app/espacos' => 'espacos', '/app/dashboard' => 'plataforma'] as $path => $arquivo) {
            $r = $this->actingAs($dono)->get('https://oficialdata.com.br'.$path)->assertOk();
            file_put_contents($dir.'/'.$arquivo.'.html', $r->getContent());
        }
    }
    $docs = $this->get('https://api.oficialdata.com.br/docs')->assertOk()->assertSee('css/api-paleta.css', false);
    if ($dir = getenv('PORTAL_API_RENDER_DIR')) {
        file_put_contents($dir.'/documentacao-publica.html', $docs->getContent());
    }
    $this->get('https://api.oficialdata.com.br/v1/token')->assertUnauthorized();
});

it('webhook só abre para ator admin e mantém o selo lateral canônico', function () {
    $dono = donoPortalApi();
    $inicio = $this->actingAs($dono)->get('https://api.oficialdata.com.br/')->assertOk()
        ->assertDontSee('href="https://oficialdata.com.br/app/admin"', false)->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$inicio);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//div[contains(@class,"sidebar__user-menu")]//a[@href="https://api.oficialdata.com.br/saldo"]')->length)->toBe(1)
        ->and($xpath->query('//div[contains(@class,"sidebar__user-menu")]//a[@href="https://oficialdata.com.br/app/perfil"]')->length)->toBe(1)
        ->and($xpath->query('//div[contains(@class,"sidebar__user-menu")]//a[@href="https://oficialdata.com.br/app/status"]')->length)->toBe(1)
        ->and($xpath->query('//div[contains(@class,"sidebar__user-menu")]//a[@href="https://api.oficialdata.com.br/suporte"]')->length)->toBe(1);
    $item = $xpath->query('//nav[contains(@class,"sidebar__nav")]//a[contains(@href,"/webhook")]')->item(0);
    expect($item)->not->toBeNull();
    expect(trim($xpath->query('./span[contains(@class,"sidebar__item-label")]', $item)->item(0)->textContent))->toBe('Webhook');
    expect($xpath->query('./span[not(@class)]', $item)->item(0)->textContent)->toBe('Em breve');
    $this->get('https://api.oficialdata.com.br/webhook')->assertForbidden();
    $dono->forceFill(['is_admin' => true])->save();
    $admin = $this->actingAs($dono->fresh())->get('https://api.oficialdata.com.br/webhook')->assertOk()->assertSee('Acompanhe pelo protocolo');
    $admin->assertSee('href="https://oficialdata.com.br/app/admin"', false);
    if ($dir = getenv('PORTAL_API_RENDER_DIR')) {
        file_put_contents($dir.'/webhook-admin.html', $admin->getContent());
    }
    $membro = User::factory()->create(['terms_version' => config('legal.terms_version'), 'privacy_version' => config('legal.privacy_version')]);
    AccountMember::create(['account_id' => $dono->ownedAccount->id, 'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_LEITURA, 'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_LEITURA)]);
    $this->actingAs($membro)->get('https://api.oficialdata.com.br/webhook')->assertForbidden();
    $membroInicio = $this->get('https://api.oficialdata.com.br/')->assertOk()
        ->assertDontSee('href="https://oficialdata.com.br/app/admin"', false)
        ->assertSee($membro->email)->getContent();
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$membroInicio);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//div[contains(@class,"sidebar__user-menu")]//a[@href="https://api.oficialdata.com.br/saldo"]')->length)->toBe(0)
        ->and($xpath->query('//div[contains(@class,"sidebar__user-menu")]//a[@href="https://oficialdata.com.br/app/perfil"]')->length)->toBe(1);
    Http::assertNothingSent();
});

it('header do portal mostra saldo e cota do dono e avatar do membro', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    $dono = donoPortalApi();
    $dono->forceFill(['credits' => 123.45, 'trial_used' => true, 'trial_started_at' => now(), 'trial_expires_at' => now()->addDays(7),
        'trial_source' => 'trial_empresarial_admin'])->save();
    $membro = User::factory()->create(['name' => 'Maria', 'sobrenome' => 'Silva', 'credits' => 7,
        'terms_version' => config('legal.terms_version'), 'privacy_version' => config('legal.privacy_version')]);
    AccountMember::create(['account_id' => $dono->ownedAccount->id, 'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_LEITURA, 'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_LEITURA)]);
    $html = $this->actingAs($membro)->get('https://api.oficialdata.com.br/')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    $header = $xpath->query('//header[@data-layout-header]')->item(0);
    expect($header)->not->toBeNull();
    $texto = $header->textContent;
    // O trial empresta o Escritório: o cabeçalho conta usadas sobre o limite do dia (75).
    expect($texto)->toContain('123,45')->toContain('Plano Trial')->toContain('Consultas0/75');
    expect($xpath->query('.//*[contains(@class,"avatar-usuario")]', $header)->item(0)->textContent)->toBe('MS');
    expect($xpath->query('.//a[contains(@class,"topbar__recarregar")]', $header)->length)->toBe(0);
});

it('emissão e revogação de token usam as mesmas regras e voltam para o portal', function () {
    $dono = donoPortalApi();
    $this->actingAs($dono)->post('https://api.oficialdata.com.br/tokens', ['nome' => 'ERP'])
        ->assertRedirect('https://api.oficialdata.com.br/tokens');
    $token = $dono->ownedAccount->tokens()->firstOrFail();
    expect($token->abilities)->toBe(['consultas:todas']);
    $outro = donoPortalApi();
    $this->actingAs($outro)->deleteJson('https://api.oficialdata.com.br/tokens/'.$token->id)->assertUnprocessable();
    $this->actingAs($dono)->delete('https://api.oficialdata.com.br/tokens/'.$token->id)->assertRedirect('https://api.oficialdata.com.br/tokens');
    expect($dono->ownedAccount->tokens()->count())->toBe(0);
});

it('o acesso pendente não oferece emissão e o webhook continua desabilitado', function () {
    $dono = donoPortalApi();
    $dono->ownedAccount->forceFill(['api_liberada_em' => null])->save();
    $this->actingAs($dono)->get('https://api.oficialdata.com.br/tokens')->assertOk()->assertSee('liberação assistida');
    $this->post('https://api.oficialdata.com.br/tokens', ['nome' => 'ERP'])->assertForbidden();
    $this->post('https://api.oficialdata.com.br/webhook', ['webhook_url' => 'https://exemplo.test'])->assertForbidden();
    $this->actingAs(donoPortalApi())->post('https://api.oficialdata.com.br/webhook', ['webhook_url' => 'https://exemplo.test'])->assertStatus(503);
});

it('chamadas contam somente pedidos da conta e conciliam estornos no total e na linha', function () {
    $dono = donoPortalApi();
    $outro = donoPortalApi();
    $criar = fn ($user, $origem) => ConsultaLote::create(['user_id' => $user->id, 'origem' => $origem,
        'status' => ConsultaLote::STATUS_CONCLUIDO, 'fontes_selecionadas' => ['registradores_matricula'],
        'creditos_cobrados' => 30, 'total_participantes' => 1]);
    $lote = $criar($dono, 'api');
    $criar($dono, 'consultas');
    $alheio = $criar($outro, 'api');
    SaldoTransacao::create(['user_id' => $dono->id, 'amount' => 20, 'balance_after' => 20,
        'type' => 'consulta_refund', 'description' => 'Estorno parcial', 'source_type' => ConsultaLote::class, 'source_id' => $lote->id]);
    $servico = app(ChamadasPortalApi::class);
    expect($servico->resumo($dono))->toMatchArray(['consultas' => 1, 'gasto_liquido' => 10.0]);
    $linha = $servico->listar($dono, [])->items()[0];
    expect($linha['preco'])->toBe(10.0)->and($linha['estornado'])->toBe(20.0);
    $this->actingAs($dono)->get('https://api.oficialdata.com.br/chamadas?protocolo='.$alheio->id)
        ->assertOk()->assertSee('Nenhuma chamada encontrada');
    $this->get('https://api.oficialdata.com.br/chamadas?protocolo='.$lote->id)->assertOk()->assertSee(\App\Support\Dinheiro::brl(10));
});

/*
 * 🔴 **A CNDT era o exemplo de "porta fechada" desta asserção, e ela ABRIU em 10/11/2026** — o
 * `cndt.md` dizia "aberta desde 16/10" e o código seguia `somenteAdmin()`. A regra testada não era
 * sobre a CNDT: é que a página de catálogo de uma API SEM porta ao cliente não publica os exemplos
 * executáveis (`data-aba-codigo="node"`), porque exemplo de chamada que devolve 404 é convite ao
 * erro. O exemplo passou para `cnd-estadual-ma` (SP abriu em 08/12/2026; desde 09/12 o teste fecha o gate do MA na própria configuração); e a CNDT entra
 * pelo lado oposto, provando que a página de uma API ABERTA publica os exemplos.
 */
it('filtros inválidos não provocam consulta externa e o portal não publica exemplo de porta fechada', function () {
    // Exemplo de porta fechada: fecha o gate do MA só aqui (MA abriu em 09/12/2026), sem depender do config.
    config()->set('advocacia.fontes_publicas_liberadas', array_values(array_diff((array) config('advocacia.fontes_publicas_liberadas'), ['cnd_estadual_direta_ma'])));
    config(['rpa.sefaz_pi.base_url' => 'http://rpa-pi.test:3032']);
    app()->forgetInstance(\App\Services\Api\CatalogoApisProprias::class);
    $dono = donoPortalApi();
    $this->actingAs($dono)->getJson('https://api.oficialdata.com.br/chamadas?protocolo=errado')->assertUnprocessable();

    $this->get('https://api.oficialdata.com.br/documentacao/cnd-estadual-ma')->assertOk()
        ->assertDontSee('data-aba-codigo="node"', false);
    $this->get('https://api.oficialdata.com.br/documentacao/cndt')->assertOk()
        ->assertSee('data-aba-codigo="node"', false);
    $this->get('https://api.oficialdata.com.br/documentacao/cnd-estadual-pi')->assertOk()
        ->assertSee('data-aba-codigo="node"', false);

    Http::assertNothingSent();
});

it('a escolha de um membro não altera o dono e não concede gestão financeira ou tokens', function () {
    $dono = donoPortalApi();
    $membro = User::factory()->create(['terms_version' => config('legal.terms_version'), 'privacy_version' => config('legal.privacy_version')]);
    AccountMember::create(['account_id' => $dono->ownedAccount->id, 'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_LEITURA, 'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_LEITURA)]);
    $this->actingAs($membro)->post('https://oficialdata.com.br/app/espacos', ['espaco' => 'api'])->assertOk()
        ->assertSee('https://api.oficialdata.com.br/entrar');
    expect($membro->fresh()->dashboard_prefs['visao'])->toBe('api')
        ->and($dono->fresh()->dashboard_prefs['visao'] ?? null)->not->toBe('api');
    $this->actingAs($membro)->get('https://api.oficialdata.com.br/saldo')->assertForbidden();
    $this->get('https://api.oficialdata.com.br/tokens')->assertForbidden();
});

it('a passagem dispensa CSRF apenas no callback e mantém proteção para criar token', function () {
    $dono = donoPortalApi();
    $estado = str_repeat('c', 64);
    $token = app(SessaoPortalApi::class)->emitir($dono, $estado, 'origem', '/tokens');
    app()->instance('env', 'local');
    try {
        $this->withSession(['portal_api.estado' => $estado])->post('https://api.oficialdata.com.br/conectar', compact('token', 'estado'))
            ->assertRedirect('https://api.oficialdata.com.br/tokens');
        $this->postJson('https://api.oficialdata.com.br/tokens', ['nome' => 'CSRF ausente'])->assertStatus(419);
        expect($dono->ownedAccount->tokens()->count())->toBe(0);
    } finally {
        app()->instance('env', 'testing');
    }
});

it('sessão de origem expirada ou encerrada invalida a passagem e o logout apaga somente sua origem', function () {
    $dono = donoPortalApi();
    $outro = donoPortalApi();
    config(['session.driver' => 'database']);
    $db = Illuminate\Support\Facades\DB::table('sessions');
    $db->insert(['id' => 'origem-valida', 'user_id' => $outro->id, 'payload' => base64_encode(serialize([Auth::guard('web')->getName() => $dono->id])), 'last_activity' => now()->timestamp]);
    $db->insert(['id' => 'origem-alheia', 'user_id' => $outro->id, 'payload' => base64_encode(serialize([Auth::guard('web')->getName() => $outro->id])), 'last_activity' => now()->timestamp]);
    $servico = app(SessaoPortalApi::class);
    expect($servico->origemAtiva('origem-valida', $dono->id))->toBeTrue()
        ->and($servico->origemAtiva('origem-alheia', $dono->id))->toBeFalse();
    $servico->encerrarOrigem('origem-alheia', $dono->id);
    expect($servico->origemAtiva('origem-alheia', $outro->id))->toBeTrue();
    $servico->encerrarOrigem('origem-valida', $dono->id);
    expect($servico->origemAtiva('origem-valida', $dono->id))->toBeFalse();
});

it('filtra dias no horário brasileiro e mantém os timestamps persistidos em UTC', function () {
    $dono = donoPortalApi();
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'origem' => 'api', 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'fontes_selecionadas' => ['registradores_matricula'], 'creditos_cobrados' => 10,
        'total_participantes' => 1]);
    $lote->forceFill(['created_at' => '2026-10-16 02:30:00'])->save();
    $servico = app(ChamadasPortalApi::class);
    expect($servico->listar($dono, ['de' => '2026-10-15', 'ate' => '2026-10-15'])->total())->toBe(1)
        ->and($servico->listar($dono, ['de' => '2026-10-16', 'ate' => '2026-10-16'])->total())->toBe(0);
});

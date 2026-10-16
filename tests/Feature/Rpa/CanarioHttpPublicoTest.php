<?php

use App\Models\User;
use App\Notifications\JuntaSessaoCaiuAdmin;
use App\Services\Consultas\FonteRegistry;
use App\Services\Rpa\CanariosHttpPublicos;
use App\Services\Rpa\JuntasSessaoVigia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    Notification::fake();
    Storage::fake('local');
    Http::preventStrayRequests();
    config(['rpa.canario.ativo' => true, 'consultas.certificado_a1.caminho' => '', 'consultas.certificado_a1.senha' => '',
        'consultas.spu_dados_imoveis_provider' => 'spu_cadastro',
        'rpa.vigilancia.raiz_app' => Storage::disk('local')->path('raiz-app')]);
});

it('schema esperado prova somente acesso/contrato e não precisa de dado de imóvel ou pessoa', function () {
    $spec = CanariosHttpPublicos::catalogo()['http_datageo'];
    $tipo = explode(':', $spec['camada'])[1];
    $corpo = json_encode(['featureTypes' => [['typeName' => $tipo,
        'properties' => array_map(fn ($nome) => ['name' => $nome], $spec['campos'])]]]);
    expect(CanariosHttpPublicos::interpretar($spec, 200, $corpo)['estado'])->toBe('VIVO');
    $alterado = str_replace('Municipio', 'municipio_novo', $corpo);
    expect(CanariosHttpPublicos::interpretar($spec, 200, $alterado)['estado'])->toBe('CONTRATO_ALTERADO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, str_replace($tipo, 'outra_camada', $corpo))['estado'])->toBe('CONTRATO_ALTERADO');
});

it('vazio, XML de exceção, HTML de login e JSON desconhecido nunca aprovam schema', function (string $corpo) {
    $spec = CanariosHttpPublicos::catalogo()['http_datageo'];
    expect(CanariosHttpPublicos::interpretar($spec, 200, $corpo)['estado'])->toBe('CONTRATO_ALTERADO');
})->with(['', '[]', '{"featureTypes":"erro"}', '<ows:ExceptionReport/>', '<form><input name="senha"></form>', str_repeat('x', 262145)]);

it('confere campos reais de formulário e não texto ou comentários parecidos', function () {
    $spec = CanariosHttpPublicos::catalogo()['http_siam'];
    expect(CanariosHttpPublicos::interpretar($spec, 200, '<form><input name="cpf_cnpj"><input name="cpf_cnpj_emp"></form>')['estado'])->toBe('VIVO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, '<!-- name="cpf_cnpj" name="cpf_cnpj_emp" -->')['estado'])->toBe('CONTRATO_ALTERADO');
});

it('SPU confere opções CPF e CNPJ sem pesquisar documento', function () {
    $spec = CanariosHttpPublicos::catalogo()['http_spu'];
    $form = '<form><select name="SelRIP"><option value="CPF">CPF</option><option value="CNPJ">CNPJ</option></select><input name="TextRip"></form>';
    expect(CanariosHttpPublicos::interpretar($spec, 200, $form)['estado'])->toBe('VIVO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, str_replace('value="CNPJ"', 'value="NOVO"', $form))['estado'])->toBe('CONTRATO_ALTERADO');
});

it('distingue recusa de autenticação, bloqueio, rede e forma sem resultado negativo', function (int $http, string $estado) {
    expect(CanariosHttpPublicos::interpretar(CanariosHttpPublicos::catalogo()['http_siam'], $http, 'erro')['estado'])->toBe($estado);
})->with([[401, 'AUTENTICACAO_RECUSADA'], [403, 'BLOQUEADO'], [429, 'BLOQUEADO'], [202, 'BLOQUEADO'],
    [500, 'ERRO_REDE'], [404, 'CONTRATO_ALTERADO'], [302, 'CONTRATO_ALTERADO']]);

it('a sonda faz apenas GET do contrato sem POST, alvo, solver ou credencial', function () {
    $spec = CanariosHttpPublicos::catalogo()['http_datageo'];
    config([$spec['config'] => 'https://origem.example/wfs']);
    Http::fake(['*' => Http::response(['featureTypes' => [['typeName' => explode(':', $spec['camada'])[1],
        'properties' => array_map(fn ($nome) => ['name' => $nome], $spec['campos'])]]])]);
    expect(app(CanariosHttpPublicos::class)->medir($spec)['estado'])->toBe('VIVO');
    Http::assertSent(function ($r) {
        return $r->method() === 'GET' && $r['request'] === 'DescribeFeatureType'
            && ! $r->hasHeader('Authorization') && ! isset($r['cpf'], $r['cnpj'])
            && ! str_contains($r->url(), 'GetFeature&');
    });
    Http::assertSentCount(1);
});

it('conexão recusada e configuração inválida não interrompem ou inventam negativa', function () {
    $spec = CanariosHttpPublicos::catalogo()['http_siam'];
    config([$spec['config'] => '']);
    expect(app(CanariosHttpPublicos::class)->medir($spec)['estado'])->toBe('CONFIGURACAO_INVALIDA');
    Http::assertNothingSent();
    config([$spec['config'] => 'https://origem.example']);
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('simulada'));
    expect(app(CanariosHttpPublicos::class)->medir($spec)['estado'])->toBe('ERRO_REDE');
});

it('todo alvo tem fonte real e cada camada geosampa tem identidade independente', function () {
    $registry = app(FonteRegistry::class);
    $fontes = [];
    foreach (CanariosHttpPublicos::catalogo() as $id => $spec) {
        expect(JuntasSessaoVigia::catalogo())->toHaveKey($id);
        $encontradas = array_filter($registry->todas(), fn ($f) => $f->provider() === $spec['provider']
            && (! isset($spec['slugs']) || in_array($f->slug(), $spec['slugs'], true)));
        expect($encontradas)->not->toBeEmpty();
        foreach ($encontradas as $f) {
            $fontes[$f->chave()] = true;
        }
    }
    expect(count($fontes))->toBe(12);
});

it('aprovação de outra camada não mascara falha ou silêncio do alvo', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $vigia = app(JuntasSessaoVigia::class);
    $vigia->registrar(['http_siam' => ['estado' => 'CONTRATO_ALTERADO']]);
    $vigia->registrar(['http_spu' => ['estado' => 'VIVO']]);
    expect($vigia->verificar(false))->toHaveKey('http_siam', 'contrato_publico');
    Notification::assertSentToTimes($admin, JuntaSessaoCaiuAdmin::class, 1);
    $this->travel(6)->hours();
    $vigia->verificar();
    Notification::assertSentToTimes($admin, JuntaSessaoCaiuAdmin::class, 2);
    $vigia->registrar(['http_siam' => ['estado' => 'VIVO'], 'http_spu' => ['estado' => 'VIVO']]);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->motivo === 'recuperou' && $n->juntas === ['http_siam']);
    $this->travel(381)->minutes();
    $vigia->registrar(['http_spu' => ['estado' => 'VIVO']]);
    expect($vigia->verificar(false))->toHaveKey('http_siam', 'silencio_canario');
});

it('rede tem reteste e prazo de confirmação sem chamar o problema de sessão expirada', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $vigia = app(JuntasSessaoVigia::class);
    $vigia->registrar(['http_siam' => ['estado' => 'ERRO_REDE']]);
    Notification::assertNothingSent();
    $this->travel(21)->minutes();
    $vigia->registrar(['http_siam' => ['estado' => 'ERRO_REDE']]);
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, function ($n) use ($admin) {
        $texto = implode('\n', $n->toMail($admin)->introLines);

        return $n->motivo === 'falha_publica' && ! str_contains($texto, 'encadear --rotulo');
    });
});

it('CLI lista sem rede, respeita intervalo e permite validação sem aviso externo', function () {
    $this->artisan('rpa:canario-publico --listar --alvo=http_siam')->assertSuccessful();
    Http::assertNothingSent();
    Http::fake(['*' => Http::response('<form><input name="cpf_cnpj"><input name="cpf_cnpj_emp"></form>')]);
    $this->artisan('rpa:canario-publico --alvo=http_siam --sem-aviso --json')->assertSuccessful();
    $this->artisan('rpa:canario-publico --alvo=http_siam')->assertSuccessful();
    Http::assertSentCount(1);
    Notification::assertNothingSent();
    $this->travel(361)->minutes();
    $this->artisan('rpa:canario-publico --alvo=http_siam --sem-aviso')->assertSuccessful();
    Http::assertSentCount(2);
});

it('um alvo com exceção não impede relato do outro e --sem-aviso não notifica', function () {
    User::factory()->create(['is_admin' => true]);
    $mock = Mockery::mock(CanariosHttpPublicos::class);
    $mock->shouldReceive('medir')->once()->with(Mockery::on(fn ($s) => $s['provider'] === 'siam'))->andThrow(new LogicException('bug simulado'));
    $mock->shouldReceive('medir')->once()->with(Mockery::on(fn ($s) => $s['provider'] === 'spu_cadastro'))->andReturn(['estado' => 'VIVO', 'http' => 200]);
    app()->instance(CanariosHttpPublicos::class, $mock);
    $this->artisan('rpa:canario-publico --alvo=http_siam --alvo=http_spu --sem-aviso')->assertFailed();
    expect(Cache::get('rpa:juntas:estado:http_siam')['estado'])->toBe('INDEFINIDO')
        ->and(Cache::get('rpa:juntas:estado:http_spu')['estado'])->toBe('VIVO');
    Notification::assertNothingSent();
});

it('troca para revenda não gera manutenção artificial nem falsa recuperação', function () {
    User::factory()->create(['is_admin' => true]);
    $vigia = app(JuntasSessaoVigia::class);
    $vigia->registrar(['http_spu' => ['estado' => 'CONTRATO_ALTERADO']]);
    expect(Cache::has('rpa:juntas:incidente:http_spu'))->toBeTrue();
    config(['consultas.spu_dados_imoveis_provider' => 'infosimples']);
    $this->travel(7)->hours();
    expect($vigia->verificar(false))->not->toHaveKey('http_spu');
    $this->artisan('rpa:canario-publico --alvo=http_spu --forcar')->assertSuccessful();
    Http::assertNothingSent();
    expect(Cache::has('rpa:juntas:incidente:http_spu'))->toBeTrue();
});

it('canário desativado e alvo desconhecido não fazem requisição', function () {
    config(['rpa.canario.ativo' => false]);
    $this->artisan('rpa:canario-publico --alvo=http_siam --forcar')->assertSuccessful();
    $this->artisan('rpa:canario-publico --alvo=inventado')->assertExitCode(2);
    Http::assertNothingSent();
    Notification::assertNothingSent();
});

it('cadência do canário é 10min com trava curta, independente do vigia', function () {
    $eventos = array_values(array_filter(app(\Illuminate\Console\Scheduling\Schedule::class)->events(),
        fn ($e) => str_contains($e->command ?? '', 'rpa:canario-publico')));
    expect($eventos)->toHaveCount(1)
        ->and($eventos[0]->expression)->toBe('*/10 * * * *')
        ->and($eventos[0]->expiresAt)->toBe(8);
});

it('cache limpo não apaga silêncio nem reinicia falha prolongada dos canários', function () {
    $vigia = app(JuntasSessaoVigia::class);
    $vigia->registrar(['http_siam' => ['estado' => 'ERRO_REDE']], false);
    $inicio = Cache::get('rpa:juntas:estado:http_siam')['falha_desde'];
    $this->travel(30)->minutes();
    Cache::flush();
    expect($vigia->verificar(false))->toHaveKey('http_siam', 'falha_publica');
    $vigia->registrar(['http_siam' => ['estado' => 'ERRO_REDE']], false);
    expect(Cache::get('rpa:juntas:estado:http_siam')['falha_desde'])->toBe($inicio);
    $this->travel(381)->minutes();
    Cache::flush();
    expect($vigia->verificar(false))->toHaveKey('http_siam', 'silencio_canario');
});

it('duas camadas do mesmo provider mantêm incidentes independentes', function () {
    $ids = array_keys(array_filter(CanariosHttpPublicos::catalogo(), fn ($s) => $s['provider'] === 'geosampa'));
    $vigia = app(JuntasSessaoVigia::class);
    $vigia->registrar([$ids[0] => ['estado' => 'CONTRATO_ALTERADO'], $ids[1] => ['estado' => 'VIVO']], false);
    expect($vigia->verificar(false))->toHaveKey($ids[0], 'contrato_publico')->not->toHaveKey($ids[1]);
});

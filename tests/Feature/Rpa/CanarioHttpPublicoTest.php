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
        'consultas.ceis_provider' => 'portal_transparencia', 'consultas.cnep_provider' => 'portal_transparencia',
        'consultas.cepim_provider' => 'portal_transparencia', 'consultas.leniencia_provider' => 'portal_transparencia',
        'consultas.ceaf_provider' => 'portal_transparencia',
        'consultas.inpi_marcas_titular_provider' => 'inpi_pepi', 'consultas.sefaz_mg_protesto_provider' => 'siare_mg',
        'consultas.improbidade_provider' => 'cnj_improbidade', 'consultas.bcb_valores_receber_provider' => 'bcb_svr',
        'consultas.providers.trf1_pje.habilitado' => true,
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
        if (in_array($id, ['http_geo_terrabrasilis', 'http_geo_funai'], true)) {
            // A consulta por documento não usa as camadas do futuro mapa por CAR.
            expect($encontradas)->toBe([])->and($spec['derruba_venda'])->toBeFalse();

            continue;
        }
        expect($encontradas)->not->toBeEmpty();
        foreach ($encontradas as $f) {
            $fontes[$f->chave()] = true;
        }
    }
    // 21 até 20/10/2026; +28 com as portas das certidões (e-SAJ TJSP/TJMS/TJAL, STJ, CNJ, Bombeiros, CADIN, TJRS);
    // +1 com o SICAR (`car_imovel`); +20 com as APIs JSON (TCU 5, BCB 1, TJMT 6, TJDFT 4, PJe TJDFT 2, TJBA SAJ 2);
    // +8 com os formulários da leva 2 (TJRJ 4, TRF4 2, MPT 1, WebCidadão 1);
    // +15 na leva 3 (TJBA certidões 11, TJBA PJe 2, TJMT processos 1, PGE-SP 1);
    // -3 em 23/11/2026: TJMS cível, falência e inventários saíram do e-SAJ para o portal eproc.
    // 91 conferido em 05/12/2026, depois da separação por grau de 01/12 (TJMT processos: geral, 1º e 2º grau).
    // +1 em 07/12/2026: `avcb_imovel`, irmã por endereço digitado, no mesmo alvo do Bombeiros SP.
    expect($fontes)->toHaveKey('ambiental_documento');
    expect(count($fontes))->toBe(93);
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
        ->and($eventos[0]->expression)->toBe('5-59/10 * * * *')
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

it('CGU confere schema de cada endpoint sem consultar documento', function (string $fonte) {
    $spec = CanariosHttpPublicos::catalogo()['http_cgu_'.$fonte];
    $corpo = file_get_contents(base_path('tests/Fixtures/Consultas/portal-transparencia/'.$fonte.'-positivo.json'));
    expect(CanariosHttpPublicos::interpretar($spec, 200, $corpo)['estado'])->toBe('VIVO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, '{}')['estado'])->toBe('CONTRATO_ALTERADO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, '[]')['estado'])->toBe('CONTRATO_ALTERADO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, '[{"erro":"contrato"}]')['estado'])->toBe('CONTRATO_ALTERADO');
})->with(['ceis', 'cnep', 'cepim', 'leniencia', 'ceaf']);

it('DataJud aprova somente match_none íntegro e separa auth de indisponibilidade', function () {
    $spec = CanariosHttpPublicos::catalogo()['http_datajud_tjsp'];
    $bom = ['timed_out' => false, '_shards' => ['failed' => 0], 'hits' => ['hits' => [], 'total' => ['value' => 0, 'relation' => 'eq']]];
    expect(CanariosHttpPublicos::interpretar($spec, 200, json_encode($bom))['estado'])->toBe('VIVO');
    foreach ([['timed_out' => true], ['_shards' => ['failed' => 1]]] as $mudanca) {
        expect(CanariosHttpPublicos::interpretar($spec, 200, json_encode(array_replace_recursive($bom, $mudanca)))['estado'])->toBe('ERRO_REDE');
    }
    foreach ([['error' => 'recusado'],
        ['hits' => ['total' => ['relation' => 'gte']]], ['hits' => ['total' => ['value' => 1]]]] as $mudanca) {
        expect(CanariosHttpPublicos::interpretar($spec, 200, json_encode(array_replace_recursive($bom, $mudanca)))['estado'])->toBe('CONTRATO_ALTERADO');
    }
    expect(CanariosHttpPublicos::interpretar($spec, 403, '')['estado'])->toBe('AUTENTICACAO_RECUSADA')
        ->and(CanariosHttpPublicos::interpretar(CanariosHttpPublicos::catalogo()['http_cgu_ceis'], 403, '')['estado'])->toBe('BLOQUEADO');
});

it('DataJud usa APIKey só no header e POST sem processo em cada índice', function () {
    config(['consultas.providers.datajud.api_key' => 'segredo-simulado', 'consultas.providers.datajud.base_url' => 'https://datajud.example']);
    Http::fake(['*' => Http::response(['timed_out' => false, '_shards' => ['failed' => 0], 'hits' => ['hits' => [], 'total' => ['value' => 0, 'relation' => 'eq']]])]);
    expect(app(CanariosHttpPublicos::class)->medir(CanariosHttpPublicos::catalogo()['http_datajud_tjsp'])['estado'])->toBe('VIVO');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/api_publica_tjsp/_search')
        && $r->hasHeader('Authorization', 'APIKey segredo-simulado')
        && json_decode($r->body(), true) === ['size' => 0, 'query' => ['match_none' => []]]
        && ! str_contains($r->url().$r->body(), 'segredo-simulado') && str_contains($r->body(), '"match_none":{}'));
    Http::assertSentCount(1);
});

it('CGU envia apenas pagina=1, sem filtros pessoais ou persistência do corpo', function () {
    config(['consultas.providers.portal_transparencia.api_key' => 'segredo-simulado', 'consultas.providers.portal_transparencia.base_url' => 'https://cgu.example']);
    Http::fake(['*' => Http::response(file_get_contents(base_path('tests/Fixtures/Consultas/portal-transparencia/ceis-positivo.json')))]);
    $this->artisan('rpa:canario-publico --alvo=http_cgu_ceis --sem-aviso --json')->assertSuccessful();
    Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->data() === ['pagina' => 1]
        && $r->hasHeader('chave-api-dados', 'segredo-simulado') && ! str_contains($r->url(), 'segredo-simulado'));
    $espelho = Storage::disk('local')->get('rpa/canarios-publicos/status.json');
    expect($espelho)->not->toContain('segredo-simulado', 'pessoa', 'cnpjFormatado', 'corpo');
    Notification::assertNothingSent();
});

it('credencial ausente ou HTTP sem TLS não sai à rede', function () {
    foreach (['http_cgu_ceis', 'http_datajud_tjsp'] as $id) {
        $spec = CanariosHttpPublicos::catalogo()[$id];
        config(['consultas.providers.'.$spec['provider'].'.api_key' => '']);
        expect(app(CanariosHttpPublicos::class)->medir($spec)['estado'])->toBe('CONFIGURACAO_INVALIDA');
        config(['consultas.providers.'.$spec['provider'].'.api_key' => 'segredo', $spec['config'] => 'http://origem.example']);
        expect(app(CanariosHttpPublicos::class)->medir($spec)['estado'])->toBe('CONFIGURACAO_INVALIDA');
    }
    Http::assertNothingSent();
});

it('DataJud não usa sucesso de um índice para encerrar falha de outro', function () {
    $vigia = app(JuntasSessaoVigia::class);
    $vigia->registrar(['http_datajud_tjsp' => ['estado' => 'AUTENTICACAO_RECUSADA'], 'http_datajud_tjmg' => ['estado' => 'VIVO']], false);
    expect($vigia->verificar(false))->toHaveKey('http_datajud_tjsp', 'autenticacao_publica')->not->toHaveKey('http_datajud_tjmg');
    // Um índice por sigla do `TribunalCnj`: 58 + STJ e TSE (20/11/2026) + os três TJMs (21/11/2026).
    expect(count(array_filter(CanariosHttpPublicos::catalogo(), fn ($s) => $s['tipo'] === 'datajud')))->toBe(62);
});

it('ciclo com origem lenta adia os demais e dá vez ao mais antigo na próxima rodada', function () {
    $mock = Mockery::mock(CanariosHttpPublicos::class);
    $mock->shouldReceive('medir')->once()->with(Mockery::on(fn ($s) => $s['provider'] === 'siam'))->andReturnUsing(function () {
        $this->travel(301)->seconds();

        return ['estado' => 'VIVO', 'http' => 200];
    });
    $mock->shouldReceive('medir')->once()->with(Mockery::on(fn ($s) => $s['provider'] === 'spu_cadastro'))->andReturn(['estado' => 'VIVO', 'http' => 200]);
    app()->instance(CanariosHttpPublicos::class, $mock);
    $this->artisan('rpa:canario-publico --alvo=http_siam --alvo=http_spu --sem-aviso')->assertSuccessful();
    expect(Cache::get('rpa:juntas:estado:http_spu')['estado'])->toBe('INICIANDO');
    $this->travel(10)->minutes();
    $this->artisan('rpa:canario-publico --alvo=http_siam --alvo=http_spu --sem-aviso')->assertSuccessful();
    expect(Cache::get('rpa:juntas:estado:http_spu')['estado'])->toBe('VIVO');
});

it('recusa compartilhada de credencial agrupa o aviso e mantém incidentes separados', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $mock = Mockery::mock(CanariosHttpPublicos::class);
    $mock->shouldReceive('medir')->twice()->andReturn(['estado' => 'AUTENTICACAO_RECUSADA', 'http' => 401]);
    app()->instance(CanariosHttpPublicos::class, $mock);
    $this->artisan('rpa:canario-publico --alvo=http_datajud_tjsp --alvo=http_datajud_tjmg')->assertFailed();
    Notification::assertSentToTimes($admin, JuntaSessaoCaiuAdmin::class, 1);
    expect(Cache::has('rpa:juntas:incidente:http_datajud_tjsp'))->toBeTrue()
        ->and(Cache::has('rpa:juntas:incidente:http_datajud_tjmg'))->toBeTrue();
});

it('alvo público adiado antes da primeira leitura não é falha comprovada em vinte minutos', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $vigia = app(JuntasSessaoVigia::class);
    $vigia->registrar(['http_datajud_tjsp' => ['estado' => 'INICIANDO']], false);
    $this->travel(21)->minutes();
    expect($vigia->verificar(false))->not->toHaveKey('http_datajud_tjsp');
    $vigia->verificar();
    Notification::assertNothingSent();
    $this->travel(360)->minutes();
    expect($vigia->verificar(false))->toHaveKey('http_datajud_tjsp', 'silencio_canario');
    $vigia->verificar();
    Notification::assertSentTo($admin, JuntaSessaoCaiuAdmin::class, fn ($n) => $n->motivo === 'silencio_canario');
});

it('prazo de falha técnica começa com a primeira medição que falhou, após a espera', function () {
    $vigia = app(JuntasSessaoVigia::class);
    $vigia->registrar(['http_datajud_tjsp' => ['estado' => 'INICIANDO']], false);
    $this->travel(40)->minutes();
    $vigia->registrar(['http_datajud_tjsp' => ['estado' => 'ERRO_REDE']], false);
    $this->travel(21)->minutes();
    expect($vigia->verificar(false))->not->toHaveKey('http_datajud_tjsp');
    $this->travel(100)->minutes();
    expect($vigia->verificar(false))->toHaveKey('http_datajud_tjsp', 'falha_publica');
});

it('reinscrição após cache limpo conserva falha comprovada e data da medição', function () {
    $vigia = app(JuntasSessaoVigia::class);
    $vigia->registrar(['http_datajud_tjsp' => ['estado' => 'ERRO_REDE']], false);
    $antes = Cache::get('rpa:juntas:estado:http_datajud_tjsp');
    $this->travel(121)->minutes();
    Cache::flush();
    $vigia->registrar(['http_datajud_tjsp' => ['estado' => 'INICIANDO']], false);
    expect($vigia->verificar(false))->toHaveKey('http_datajud_tjsp', 'falha_publica');
    $vigia->registrar(['http_datajud_tjsp' => ['estado' => 'ERRO_REDE']], false);
    expect(Cache::get('rpa:juntas:estado:http_datajud_tjsp')['falha_desde'])->toBe($antes['falha_desde']);
});

it('SIARE aceita opções efêmeras por rótulo e recusa form sem CPF ou CNPJ', function () {
    $spec = CanariosHttpPublicos::catalogo()['http_siare'];
    $html = file_get_contents(base_path('tests/Fixtures/SiareMg/formulario.html'));
    expect(CanariosHttpPublicos::interpretar($spec, 200, $html)['estado'])->toBe('VIVO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, str_replace('CNPJ', 'OUTRO', $html))['estado'])->toBe('CONTRATO_ALTERADO');
});

/** Resposta real da API do TRF1 ao número zerado (13/11/2026): vazio legítimo, sem captcha. */
function canarioTrf1Vazio(): string
{
    return '{"status":"ok","code":"200","messages":[],"result":[],"pageInfo":{"current":1,"last":0,"size":1,"count":0}}';
}

it('TRF1 pergunta à API JSON pelo número zerado e só aprova o vazio íntegro, nos dois graus', function () {
    foreach (['http_trf1_1g' => 'pje1g', 'http_trf1_2g' => 'pje2g'] as $id => $host) {
        $spec = CanariosHttpPublicos::catalogo()[$id];
        expect(CanariosHttpPublicos::interpretar($spec, 200, canarioTrf1Vazio())['estado'])->toBe('VIVO')
            // Captcha religado no servidor: a busca sem token volta como erro.
            ->and(CanariosHttpPublicos::interpretar($spec, 200, '{"status":"error","code":"400","messages":["Por favor, complete a verificação do CAPTCHA."]}')['estado'])->toBe('CONTRATO_ALTERADO')
            // Filtro ignorado: lista cheia para um número que não existe.
            ->and(CanariosHttpPublicos::interpretar($spec, 200, str_replace(['"result":[]', '"count":0'], ['"result":[{"x":1}]', '"count":1'], canarioTrf1Vazio()))['estado'])->toBe('CONTRATO_ALTERADO')
            // A SPA antiga respondendo HTML no lugar da API.
            ->and(CanariosHttpPublicos::interpretar($spec, 200, '<!doctype html><html lang="en">')['estado'])->toBe('CONTRATO_ALTERADO');

        Http::fake(['*' => Http::response(canarioTrf1Vazio())]);
        expect(app(CanariosHttpPublicos::class)->medir($spec)['estado'])->toBe('VIVO');
        Http::assertSent(fn ($r) => $r->method() === 'GET'
            && str_starts_with($r->url(), "https://{$host}-consultapublica.trf1.jus.br/consultapublica/api/v1/processos?")
            && $r['numeroProcesso'] === '0000000-00.0000.4.01.0000' && (int) $r['size'] === 1 && ! isset($r['documento']));
    }
});

it('INPI abre apenas sessão anônima própria e reutiliza o mesmo jar no formulário', function () {
    config(['consultas.providers.inpi_pepi.base_url' => 'https://inpi.example/pePI']);
    $pedidos = [];
    Http::fake(function ($request, $options) use (&$pedidos) {
        $pedidos[] = ['jar' => $options['cookies'] ?? null, 'metodo' => $request->method(), 'url' => $request->url()];
        if (str_contains($request->url(), 'LoginController')) {
            return Http::response('<title>INPI</title>');
        }

        return Http::response('<form>'.implode('', array_map(fn ($c) => '<input name="'.$c.'">', CanariosHttpPublicos::catalogo()['http_inpi']['campos'])).'</form>');
    });
    expect(app(CanariosHttpPublicos::class)->medir(CanariosHttpPublicos::catalogo()['http_inpi'])['estado'])->toBe('VIVO')
        ->and($pedidos)->toHaveCount(2)->and($pedidos[0]['jar'])->toBeInstanceOf(\GuzzleHttp\Cookie\CookieJar::class)
        ->and($pedidos[1]['jar'])->toBe($pedidos[0]['jar'])
        ->and(array_column($pedidos, 'metodo'))->toBe(['GET', 'GET']);
    Http::assertSentCount(2);
});

it('entrada INPI recusada não abre formulário nem envia documento', function () {
    Http::fake(['*' => Http::response('', 403)]);
    expect(app(CanariosHttpPublicos::class)->medir(CanariosHttpPublicos::catalogo()['http_inpi'])['estado'])->toBe('BLOQUEADO');
    Http::assertSentCount(1);
});

it('SIARE e TRF1 usam IPv4 como o transporte do provider', function () {
    $ipv4 = [];
    Http::fake(function ($r, $options) use (&$ipv4) {
        $ipv4[] = $options['force_ip_resolve'] ?? null;

        return Http::response(file_get_contents(base_path('tests/Fixtures/SiareMg/formulario.html')));
    });
    app(CanariosHttpPublicos::class)->medir(CanariosHttpPublicos::catalogo()['http_siare']);
    app(CanariosHttpPublicos::class)->medir(CanariosHttpPublicos::catalogo()['http_trf1_1g']);
    expect($ipv4)->toBe(['v4', 'v4']);
});

it('TRF1 ainda sem configuração habilitada não exige sinal nem cria falsa recuperação', function () {
    $vigia = app(JuntasSessaoVigia::class);
    $vigia->registrar(['http_trf1_1g' => ['estado' => 'CONFIGURACAO_INVALIDA']], false);
    config(['consultas.providers.trf1_pje.habilitado' => false]);
    expect(CanariosHttpPublicos::fontesPorAlvo(app(FonteRegistry::class))['http_trf1_1g'])->toBe([])
        ->and($vigia->verificar(false))->not->toHaveKey('http_trf1_1g');
    $this->artisan('rpa:canario-publico --alvo=http_trf1_1g --alvo=http_trf1_2g --forcar')->assertSuccessful();
    Http::assertNothingSent();
    Notification::assertNothingSent();
});

/** Corpo entregue por inteiro com a conexão presa aberta: a leitura seguinte estoura o read_timeout. */
function canarioCorpoSemFimDeConexao(string $corpo): \GuzzleHttp\Promise\PromiseInterface
{
    $fonte = \GuzzleHttp\Psr7\Utils::streamFor($corpo);
    $stream = \GuzzleHttp\Psr7\FnStream::decorate($fonte, [
        'eof' => fn () => false,
        'isSeekable' => fn () => false,
        'read' => fn ($n) => $fonte->eof() ? throw new \RuntimeException('Unable to read from stream') : $fonte->read($n),
    ]);

    return \GuzzleHttp\Promise\Create::promiseFor(new \GuzzleHttp\Psr7\Response(200, [], $stream));
}

it('origem que entrega a resposta e prende a conexão aberta segue VIVO, nunca INDEFINIDO', function () {
    // Medido no TRF1 em 2026-10-16 (ainda PJe 1.x): página inteira em 0,2 s e a conexão aberta até o read_timeout.
    Http::fake(fn () => canarioCorpoSemFimDeConexao(canarioTrf1Vazio()));
    expect(app(CanariosHttpPublicos::class)->medir(CanariosHttpPublicos::catalogo()['http_trf1_1g'])['estado'])->toBe('VIVO');
});

it('conexão cortada antes do contrato completo é rede, não contrato alterado nem VIVO', function () {
    Http::fake(fn () => canarioCorpoSemFimDeConexao(substr(canarioTrf1Vazio(), 0, 40)));
    expect(app(CanariosHttpPublicos::class)->medir(CanariosHttpPublicos::catalogo()['http_trf1_1g'])['estado'])->toBe('ERRO_REDE');
});

it('porta quebrada em duas rodadas tira a fonte do formulário da venda e avisa no WhatsApp', function () {
    Illuminate\Support\Facades\Queue::fake([App\Jobs\AvisarPortaAdminJob::class]);
    // Já passou antes (há 7 h): só porta que um dia funcionou derruba a venda.
    Cache::forever('rpa:juntas:estado:http_siam', ['estado' => 'VIVO', 'em' => now()->subHours(7)->toIso8601String(),
        'vivo_em' => now()->subHours(7)->toIso8601String()]);
    App\Models\IntegracaoStatus::create(['chave' => 'siam_processos', 'nome' => 'SIAM', 'grupo' => 'consultas',
        'status' => 'operacional', 'origem' => 'auto']);
    $origemVoltou = false;
    Http::fake(function () use (&$origemVoltou) {
        return $origemVoltou ? Http::response('<form><input name="cpf_cnpj"><input name="cpf_cnpj_emp"></form>') : Http::response('erro', 500);
    });

    $this->artisan('rpa:canario-publico --alvo=http_siam');
    expect(App\Models\IntegracaoStatus::where('chave', 'siam_processos')->value('status'))->toBe('operacional');

    $this->travel(11)->minutes();
    $this->artisan('rpa:canario-publico --alvo=http_siam');

    expect(App\Models\IntegracaoStatus::where('chave', 'siam_processos')->value('status'))->toBe('fora');
    Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\AvisarPortaAdminJob::class, 1);

    $origemVoltou = true;
    $this->travel(11)->minutes();
    $this->artisan('rpa:canario-publico --alvo=http_siam')->assertSuccessful();

    expect(App\Models\IntegracaoStatus::where('chave', 'siam_processos')->value('status'))->toBe('operacional');
});

it('só o DataJud fica fora da regra de tirar da venda — 58 índices alimentam as mesmas fontes', function () {
    foreach (CanariosHttpPublicos::catalogo() as $id => $spec) {
        expect($spec['derruba_venda'])->toBe($spec['tipo'] !== 'datajud' && $spec['provider'] !== 'geo_publico', $id);
    }
});

/** Formulário mínimo com o id e os campos dados: o que a página de entrada precisa provar. */
function formularioDePorta(string $formId, array $campos, string $extra = ''): string
{
    return '<form id="'.$formId.'">'.implode('', array_map(fn ($c) => '<input name="'.$c.'">', $campos)).'</form>'.$extra;
}

it('portas de certidão: cada alvo conhece as fontes do seu portal', function () {
    $mapa = CanariosHttpPublicos::fontesPorAlvo(app(FonteRegistry::class));

    expect($mapa['http_saj_tjsp'])->toHaveCount(5)->toContain('certidao_tjsp_civel_direta')
        // Cível, falência e inventários saíram do e-SAJ em 23/11/2026 (portal eproc).
        ->and($mapa['http_saj_tjms'])->toHaveCount(2)->toContain('certidao_tjms_criminal', 'certidao_tjms_crime_militar')
        ->and($mapa['http_saj_tjal'])->toHaveCount(3)->not->toContain('certidao_tjsp_civel_direta')
        ->and($mapa['http_stj_certidao'])->toBe(['certidao_stj_direta'])
        ->and($mapa['http_cnj_improbidade'])->toBe(['improbidade'])
        ->and($mapa['http_bombeiros_sp'])->toBe(['pm_sp_licenca_bombeiros', 'avcb_imovel'])
        ->and($mapa['http_cadin_sp'])->toBe(['pref_sp_cadin'])
        ->and($mapa['http_tjrs_certidao'])->toHaveCount(11);
});

it('porta de certidão aprova só o formulário real e acusa campo sumido', function (string $alvo, string $html, string $semCampo) {
    $spec = CanariosHttpPublicos::catalogo()[$alvo];

    expect(CanariosHttpPublicos::interpretar($spec, 200, $html)['estado'])->toBe('VIVO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, str_replace('name="'.$semCampo.'"', 'name="outro"', $html))['estado'])->toBe('CONTRATO_ALTERADO')
        ->and($spec['derruba_venda'])->toBeTrue();
})->with([
    'TJSP' => ['http_saj_tjsp', formularioDePorta('cadastroForm', ['entity.cdModelo', 'entity.tpPessoa', 'entity.nmPesquisa', 'entity.nuCpfFormatado', 'entity.nuCnpjFormatado']), 'entity.nuCpfFormatado'],
    'Bombeiros' => ['http_bombeiros_sp', formularioDePorta('form1', ['__VIEWSTATE', 'MunicipioPesquisa', 'txtLogradouroPesquisa', 'txtNumero', 'Captcha$txtCaptcha']), 'txtLogradouroPesquisa'],
    'CADIN' => ['http_cadin_sp', formularioDePorta('Form1', ['__VIEWSTATE', 'txt_CNPJ', 'cmd_Pesq'], '<img src="CaptchaImage.aspx?guid=abc">'), 'txt_CNPJ'],
    'CNJ' => ['http_cnj_improbidade', formularioDePorta('frmConsulta', ['tipoPessoa', 'num_cpf_cnpj', 'nom_requerido']), 'num_cpf_cnpj'],
    'STJ' => ['http_stj_certidao', formularioDePorta('frmCertidao', ['certidaoTipo', 'parteNome', 'parteCPF', 'parteCNPJ']), 'parteCPF'],
    'TJRS' => ['http_tjrs_certidao', formularioDePorta('alvara', ['tipoDocumento', 'tipoPessoa', 'nome', 'cpf', 'cnpj'], '<a href="gera_alvara.php">'), 'cpf'],
]);

it('CADIN sem a imagem de captcha e TJRS sem o envio não aprovam', function () {
    $cat = CanariosHttpPublicos::catalogo();

    expect(CanariosHttpPublicos::interpretar($cat['http_cadin_sp'], 200, formularioDePorta('Form1', ['__VIEWSTATE', 'txt_CNPJ', 'cmd_Pesq']))['estado'])->toBe('CONTRATO_ALTERADO')
        ->and(CanariosHttpPublicos::interpretar($cat['http_tjrs_certidao'], 200, formularioDePorta('alvara', ['tipoDocumento', 'tipoPessoa', 'nome', 'cpf', 'cnpj']))['estado'])->toBe('CONTRATO_ALTERADO');
});

it('alvo novo que nunca passou não derruba a fonte, mesmo falhando duas vezes', function () {
    Illuminate\Support\Facades\Queue::fake([App\Jobs\AvisarPortaAdminJob::class]);
    App\Models\IntegracaoStatus::create(['chave' => 'siam_processos', 'nome' => 'SIAM', 'grupo' => 'consultas',
        'status' => 'operacional', 'origem' => 'auto']);
    Http::fake(['*' => Http::response('<html>outra página</html>')]);

    $this->artisan('rpa:canario-publico --alvo=http_siam');
    $this->travel(11)->minutes();
    $this->artisan('rpa:canario-publico --alvo=http_siam');

    expect(App\Models\IntegracaoStatus::where('chave', 'siam_processos')->value('status'))->toBe('operacional');
    Illuminate\Support\Facades\Queue::assertNotPushed(App\Jobs\AvisarPortaAdminJob::class);
});

/** Corpos medidos em 20/10/2026 nas origens (valores aleatórios do desafio trocados por fixos). */
function corpoApiJson(string $alvo): string
{
    return match ($alvo) {
        'http_tcu_certidoes' => '{"parameters":{"algorithm":"PBKDF2/SHA-256","nonce":"f8f2b93e","salt":"47cffe0b","cost":2000,'
            .'"keyLength":32,"keyPrefix":"114d2ea1","keySignature":"b2bc0fcc","memoryCost":null,"parallelism":null,'
            .'"expiresAt":1792530539,"data":{"internalKey":"5790ea56"}},"signature":"0a6e0440"}',
        'http_bcb_svr' => '{"imagemBase64":"iVBORw0KGgo=","hash":"abc123"}',
        'http_tjmt_sec' => '{"$id":"1","tipoSituacao":[{"$id":"2"}],"tipoParte":[],"tipoCertidao":[{"key":"1","value":"Criminal"}],'
            .'"tipoAcao":[],"estados":[]}',
        'http_tjmt_sec2', 'http_tjdft_certidao' => '[]',
        'http_pje_tjdft_1g', 'http_pje_tjdft_2g' => '{"status":"ok","code":"200","messages":[],"result":[],'
            .'"pageInfo":{"current":1,"last":0,"size":1,"count":0}}',
    };
}

it('API JSON sem documento aprova o contrato medido e acusa mudança', function (string $alvo, string $mudado) {
    $spec = CanariosHttpPublicos::catalogo()[$alvo];

    expect($spec['tipo'])->toBe('json')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, corpoApiJson($alvo))['estado'])->toBe('VIVO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, $mudado)['estado'])->toBe('CONTRATO_ALTERADO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, '<html>Requisição rejeitada</html>')['estado'])->toBe('CONTRATO_ALTERADO')
        ->and($spec['derruba_venda'])->toBeTrue();
})->with([
    'TCU sem assinatura' => ['http_tcu_certidoes', str_replace('"signature"', '"assinatura"', corpoApiJson('http_tcu_certidoes'))],
    'TCU algoritmo que o AltchaPow não resolve' => ['http_tcu_certidoes', str_replace('PBKDF2/SHA-256', 'SHA-256', corpoApiJson('http_tcu_certidoes'))],
    'BCB sem hash' => ['http_bcb_svr', '{"imagemBase64":"iVBORw0KGgo="}'],
    'TJMT sem tipos de certidão' => ['http_tjmt_sec', str_replace('"tipoCertidao"', '"outro"', corpoApiJson('http_tjmt_sec'))],
    'TJMT 2º grau ignora o filtro' => ['http_tjmt_sec2', '[{"codigoPedido":"123"}]'],
    'TJDFT ignora o código' => ['http_tjdft_certidao', '[{"id":1}]'],
    'TJDFT erro em objeto' => ['http_tjdft_certidao', '{"mensagem":"Parâmetro faltando ou vazio: codigo"}'],
    'PJe 1º grau com processo no número zero' => ['http_pje_tjdft_1g', str_replace('"count":0', '"count":1', corpoApiJson('http_pje_tjdft_1g'))],
    'PJe 2º grau sem status ok' => ['http_pje_tjdft_2g', str_replace('"ok"', '"erro"', corpoApiJson('http_pje_tjdft_2g'))],
]);

it('TJBA SAJ aprova só o 204 vazio do número inexistente; rota sumida ou corpo é contrato alterado', function () {
    $spec = CanariosHttpPublicos::catalogo()['http_tjba_saj'];

    expect(CanariosHttpPublicos::interpretar($spec, 204, '')['estado'])->toBe('VIVO')
        ->and(CanariosHttpPublicos::interpretar($spec, 404, '{"status":404,"error":"Not Found"}')['estado'])->toBe('CONTRATO_ALTERADO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, '[{"numero":"1"}]')['estado'])->toBe('CONTRATO_ALTERADO')
        ->and(CanariosHttpPublicos::interpretar($spec, 204, 'algo')['estado'])->toBe('CONTRATO_ALTERADO')
        ->and(CanariosHttpPublicos::interpretar($spec, 502, '')['estado'])->toBe('ERRO_REDE');
});

it('API JSON vai à origem só com GET, sem CPF/CNPJ, e com os cabeçalhos do provider', function () {
    config(['consultas.providers.bcb_svr.base_url' => 'https://bcb.example/publico/rest',
        'consultas.providers.pje_consulta_publica.portais.tjdft.primeiro-grau.url' => 'https://pje.example',
        'consultas.providers.tjba_saj.url' => 'https://tjba.example/api/processos']);
    Http::fake([
        'bcb.example/*' => Http::response(corpoApiJson('http_bcb_svr')),
        'pje.example/*' => Http::response(corpoApiJson('http_pje_tjdft_1g')),
        'tjba.example/*' => Http::response('', 204),
    ]);
    $cat = CanariosHttpPublicos::catalogo();

    foreach (['http_bcb_svr', 'http_pje_tjdft_1g', 'http_tjba_saj'] as $alvo) {
        expect(app(CanariosHttpPublicos::class)->medir($cat[$alvo])['estado'])->toBe('VIVO', $alvo);
    }

    Http::assertSentCount(3);
    Http::assertSent(fn ($r) => $r->url() === 'https://bcb.example/publico/rest/captcha'
        && $r->hasHeader('Referer', 'https://valoresareceber.bcb.gov.br/publico/'));
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://pje.example/v1/processos?')
        && $r['numeroProcesso'] === '00000000000000000000' && (int) $r['size'] === 1);
    Http::assertSent(fn ($r) => $r->url() === 'https://tjba.example/api/processos/numProcessoCnj/00000000000000000000');
    Http::assertNotSent(fn ($r) => $r->method() !== 'GET' || $r->hasHeader('Authorization')
        || preg_match('/cpf|cnpj|documento/i', $r->url()) === 1);
});

it('APIs JSON: cada alvo conhece as fontes do seu portal e a consolidada do TCU fica de fora', function () {
    config(['consultas.providers.tjba_saj.habilitado' => true, 'consultas.providers.tjmt_sec.habilitado' => true,
        // As três certidões do TCU pelo portal próprio, como em produção.
        'consultas.certidao_tcu_provider' => 'tcu_certidoes', 'consultas.tcu_cni_inidoneo_provider' => 'tcu_certidoes',
        'consultas.tcu_cni_inabilitado_provider' => 'tcu_certidoes']);
    $mapa = CanariosHttpPublicos::fontesPorAlvo(app(FonteRegistry::class));

    expect($mapa['http_tcu_certidoes'])->toHaveCount(5)->not->toContain('certidao_tcu')
        ->and($mapa['http_bcb_svr'])->toBe(['bcb_valores_receber'])
        ->and($mapa['http_tjmt_sec'])->toEqualCanonicalizing(['certidao_tjmt_civel', 'certidao_tjmt_criminal', 'certidao_tjmt_eleitoral_1g'])
        ->and($mapa['http_tjmt_sec2'])->toEqualCanonicalizing(['certidao_tjmt_civel_2g', 'certidao_tjmt_criminal_2g', 'certidao_tjmt_eleitoral_2g'])
        ->and($mapa['http_tjdft_certidao'])->toHaveCount(4)
        ->and($mapa['http_pje_tjdft_1g'])->toBe(['tjdft_pje_primeiro_grau'])
        ->and($mapa['http_pje_tjdft_2g'])->toBe(['tjdft_pje_segundo_grau'])
        ->and($mapa['http_tjba_saj'])->toEqualCanonicalizing(['tjba_saj_primeiro_grau', 'tjba_saj_segundo_grau']);

    config(['consultas.providers.tjba_saj.habilitado' => false, 'consultas.providers.tjmt_sec.habilitado' => false]);
    $desligados = CanariosHttpPublicos::fontesPorAlvo(app(FonteRegistry::class));
    expect($desligados['http_tjba_saj'])->toBe([])->and($desligados['http_tjmt_sec'])->toBe([])->and($desligados['http_tjmt_sec2'])->toBe([]);
});

it('formulários da leva 2 aprovam a página real e acusam o que o robô usa sumir', function (string $alvo, string $html, string $sem) {
    $spec = CanariosHttpPublicos::catalogo()[$alvo];

    expect(CanariosHttpPublicos::interpretar($spec, 200, $html)['estado'])->toBe('VIVO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, str_replace($sem, 'outro', $html))['estado'])->toBe('CONTRATO_ALTERADO')
        ->and($spec['derruba_venda'])->toBeTrue();
})->with([
    'TJRJ' => ['http_tjrj_certidao', '<form id="myForm1">'.implode('', array_map(fn ($m) => '<input type="hidden" name="TipoModelo" value="'.$m.'Capital">',
        ['CV', 'CR', 'AF', 'FC'])).'</form>', 'CRCapital'],
    'TRF4' => ['http_trf4_consulta', formularioDePorta('frmValidaPesquisa', ['selForma', 'selOrigem', 'txtValor', 'hdnInfraCaptcha', 'sbmContinuar'],
        '<div class="cf-turnstile" data-sitekey="0x4AAA"></div>'), 'cf-turnstile'],
    'MPT' => ['http_mpt_certidao', formularioDePorta('extratoCertidaonegForm', ['codin_criterio_certidao', 'cnpj', 'cpf', 'codigo_autenticidade_consulta'],
        '<input id="tokenProcedimento" name="92e39d4ded170e73980f2bf57b344cd8"><div data-sitekey="6Lcr4rUUAAAAALkZBmt-0hVS4rsMbwiZLtJ51--R"></div>'), 'tokenProcedimento'],
    'WebCidadão' => ['http_webcidadao', '<form id="formularioDefault"><input name="formularioDefault:j_idt72:cpfCnpj" class="ui-inputfield cpfOuCnpj">'
        .'<input name="javax.faces.ViewState" value="x"><a onclick="PrimeFaces.addSubmitParam(\'formularioDefault\',{})">Pesquisar</a></form>'
        .'<script>grecaptcha.render("c",{sitekey:"6LffSNUS"})</script>', 'cpfOuCnpj'],
]);

it('WebCidadão abre a sessão do município pelo 302, no mesmo jar e com o navegador do provider', function () {
    config(['consultas.providers.webcidadao.base_url' => 'https://wc.example/web-cidadao-web']);
    $pedidos = [];
    Http::fake(function ($request, $options) use (&$pedidos) {
        $pedidos[] = ['jar' => $options['cookies'] ?? null, 'url' => $request->url(), 'ua' => $request->header('User-Agent')[0] ?? ''];
        if (str_contains($request->url(), '/login?')) {
            return Http::response('', 302, ['Location' => 'http://wc.example/web-cidadao-web/pages/certidaodebitos/certidaodebitos.xhtml']);
        }

        return Http::response('<input class="cpfOuCnpj" name="f:cpf"><input name="javax.faces.ViewState" value="1">'
            .'<a onclick="PrimeFaces.addSubmitParam(1)"></a><script>{sitekey:"k"}</script>');
    });

    expect(app(CanariosHttpPublicos::class)->medir(CanariosHttpPublicos::catalogo()['http_webcidadao'])['estado'])->toBe('VIVO')
        ->and($pedidos)->toHaveCount(2)
        ->and($pedidos[0]['url'])->toContain('codAux=9CHJUT')->toContain('pagina=CERTIDAO_DEBITO')
        ->and($pedidos[1]['url'])->toBe('https://wc.example/web-cidadao-web/pages/certidaodebitos/certidaodebitos.xhtml')
        ->and($pedidos[1]['jar'])->toBe($pedidos[0]['jar'])->toBeInstanceOf(\GuzzleHttp\Cookie\CookieJar::class)
        ->and($pedidos[1]['ua'])->toContain('Chrome/');
});

it('MPT mede a página da PRT2 que o provider abre, sem chave de config', function () {
    Http::fake(['www.prt2.mpt.mp.br/*' => Http::response(formularioDePorta('extratoCertidaonegForm',
        ['codin_criterio_certidao', 'cnpj', 'cpf', 'codigo_autenticidade_consulta'],
        '<input id="tokenProcedimento" name="0123456789abcdef0123456789abcdef"><b data-sitekey="'.App\Services\Consultas\Providers\MptCertidoesProvider::SITEKEY.'"></b>'))]);

    expect(app(CanariosHttpPublicos::class)->medir(CanariosHttpPublicos::catalogo()['http_mpt_certidao'])['estado'])->toBe('VIVO');
    Http::assertSent(fn ($r) => $r->method() === 'GET'
        && $r->url() === App\Services\Consultas\Providers\MptCertidoesProvider::paginaDaPrt(2));
    Http::assertSentCount(1);
});

it('formulários da leva 2: cada alvo conhece as fontes do seu portal', function () {
    config(['consultas.providers.trf4_consulta.habilitado' => true]);
    $mapa = CanariosHttpPublicos::fontesPorAlvo(app(FonteRegistry::class));

    expect($mapa['http_tjrj_certidao'])->toEqualCanonicalizing(['certidao_tjrj_civel', 'certidao_tjrj_criminal', 'certidao_tjrj_falencia', 'certidao_tjrj_fazendaria'])
        ->and($mapa['http_trf4_consulta'])->toEqualCanonicalizing(['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau'])
        ->and($mapa['http_mpt_certidao'])->toBe(['certidao_mpt_direta'])
        ->and($mapa['http_webcidadao'])->toBe(['cnd_municipal_direta']);
});

it('leva 3: portas grátis aprovam o contrato medido e acusam mudança', function (string $alvo, string $corpo, string $mudado) {
    $spec = CanariosHttpPublicos::catalogo()[$alvo];

    expect(CanariosHttpPublicos::interpretar($spec, 200, $corpo)['estado'])->toBe('VIVO')
        ->and(CanariosHttpPublicos::interpretar($spec, 200, $mudado)['estado'])->toBe('CONTRATO_ALTERADO')
        ->and($spec['derruba_venda'])->toBeTrue();
})->with([
    'TJBA certidões' => ['http_tjba_certidoes', '["Abaré","Salvador","Feira de Santana"]', '[]'],
    'TJBA certidões sem a capital' => ['http_tjba_certidoes', '["Abaré","Salvador"]', '["Abaré",{"x":1}]'],
    'TJMT processos' => ['http_tjmt_processos', '{"pagina":0,"totalPaginas":0,"totalRegistros":0,"itens":null}',
        '{"pagina":0,"totalPaginas":3,"totalRegistros":50,"itens":[]}'],
    'TJBA PJe 1º grau' => ['http_tjba_pje_1g', '{"result":{"provedor":"TENCENT","chave":"189956587"}}',
        '{"result":{"provedor":"TENCENT","chave":""}}'],
    'TJBA PJe 2º grau' => ['http_tjba_pje_2g', '{"result":{"provedor":"RECAPTCHA","chave":"site-key"}}',
        '{"result":{"provedor":"TENCENT"}}'],
    'PGE-SP' => ['http_pge_sp', formularioDePorta('consultaDebitoForm', ['javax.faces.ViewState', 'consultaDebitoForm:decLblTipoConsulta:opcoesPesquisa',
        'consultaDebitoForm:decTxtTipoConsulta:cdaEtiqueta', 'consultaDebitoForm:modalSelecionarDebitoOpenedState'], '<div data-sitekey="6Le9"></div>'),
        formularioDePorta('consultaDebitoForm', ['javax.faces.ViewState'], '<div data-sitekey="6Le9"></div>')],
]);

it('leva 3: cada alvo conhece as fontes do seu portal', function () {
    config(['consultas.providers.tjba_pje.habilitado' => true, 'consultas.providers.tjmt_consulta.habilitado' => true,
        'consultas.providers.trf1_pje.habilitado' => true,
        'rpa.proxy_isp' => ['ativo' => true, 'host' => 'isp.example', 'porta' => 8080]]);
    $mapa = CanariosHttpPublicos::fontesPorAlvo(app(FonteRegistry::class));

    expect($mapa['http_tjba_certidoes'])->toHaveCount(11)->toContain('tjba_carteira_cnpj', 'certidao_tjba_civel')
        ->and($mapa['http_tjba_pje_1g'])->toBe(['tjba_pje_primeiro_grau'])
        ->and($mapa['http_tjba_pje_2g'])->toBe(['tjba_pje_segundo_grau'])
        ->and($mapa['http_tjmt_processos'])->toBe(['tjmt_processos', 'tjmt_processos_primeiro_grau', 'tjmt_processos_segundo_grau'])
        ->and($mapa['http_pge_sp'])->toBe(['pge_sp_divida_ativa'])
        // Cada grau do TRF1 é um host: o canário de um grau não derruba o outro (03/12/2026).
        ->and($mapa['http_trf1_1g'])->toBe(['trf1_pje_primeiro_grau'])
        ->and($mapa['http_trf1_2g'])->toBe(['trf1_pje_segundo_grau']);
});

it('canário do PJe TJBA 2º grau fica inativo sem a saída ISP', function () {
    config(['consultas.providers.tjba_pje.habilitado' => true, 'rpa.proxy_isp.ativo' => false]);
    expect(\App\Support\Egresso\Egresso::para('tjba_pje_segundo_grau')->tipo === 'direto'
        && ! \App\Support\Egresso\Egresso::para('tjba_pje_segundo_grau')->recusa())->toBeFalse()
        ->and(\App\Support\Egresso\Egresso::para('tjba_pje_primeiro_grau')->tipo)->toBe('direto');

    $mapa = CanariosHttpPublicos::fontesPorAlvo(app(FonteRegistry::class));
    expect($mapa['http_tjba_pje_2g'])->toBe([])
        ->and($mapa['http_tjba_pje_1g'])->toBe(['tjba_pje_primeiro_grau']);

    $this->artisan('rpa:canario-publico --alvo=http_tjba_pje_2g --forcar --sem-aviso')->assertSuccessful();
    Http::assertNothingSent();
});

it('canário do PJe TJBA 2º grau mede apenas a configuração do captcha pelo ISP', function () {
    config(['consultas.providers.tjba_pje.habilitado' => true,
        'rpa.proxy_isp' => ['ativo' => true, 'host' => 'isp.example', 'porta' => 8080]]);
    $spec = CanariosHttpPublicos::catalogo()['http_tjba_pje_2g'];
    Http::fake(function ($request, $options) {
        expect($request->url())->toBe('https://pje2g-consulta-api.tjba.jus.br/v1/captcha/configuracao')
            ->and($options['proxy'])->toBe('http://isp.example:8080');

        return Http::response(['result' => ['provedor' => 'TENCENT', 'chave' => '189956587']]);
    });

    expect(CanariosHttpPublicos::fontesPorAlvo(app(FonteRegistry::class))['http_tjba_pje_2g'])->toBe(['tjba_pje_segundo_grau'])
        ->and(app(CanariosHttpPublicos::class)->medir($spec)['estado'])->toBe('VIVO');
    Http::assertSentCount(1);
});

it('canário do TRF4 mede pela mesma saída ISP da fonte e, sem ela, não sai', function () {
    Http::preventStrayRequests();
    config(['consultas.providers.trf4_consulta.habilitado' => true, 'consultas.providers.trf4_consulta.proxy_isp' => true,
        'consultas.providers.trf4_consulta.url' => 'https://consulta.trf4.test/trf4', 'egresso.sobrepor' => '',
        'rpa.proxy_isp' => ['ativo' => true, 'host' => 'isp.example', 'porta' => 8080]]);
    $spec = CanariosHttpPublicos::catalogo()['http_trf4_consulta'];
    Http::fake(function ($request, $options) {
        expect($request->url())->toStartWith('https://consulta.trf4.test/trf4/controlador.php?acao=consulta_processual_valida_pesquisa')
            ->and($options['proxy'])->toBe('http://isp.example:8080');

        return Http::response(formularioDePorta('frmValidaPesquisa', ['selForma', 'selOrigem', 'txtValor', 'hdnInfraCaptcha', 'sbmContinuar'],
            '<div class="cf-turnstile" data-sitekey="0x4AAA"></div>'));
    });

    expect($spec['ponto_egresso'])->toBe('trf4_consulta')
        ->and(app(CanariosHttpPublicos::class)->medir($spec)['estado'])->toBe('VIVO')
        ->and(CanariosHttpPublicos::fontesPorAlvo(app(FonteRegistry::class))['http_trf4_consulta'])
        ->toEqualCanonicalizing(['trf4_processos_primeiro_grau', 'trf4_processos_segundo_grau']);
    Http::assertSentCount(1);

    config(['rpa.proxy_isp.host' => '']);
    expect(app(CanariosHttpPublicos::class)->medir($spec)['estado'])->toBe('CONFIGURACAO_INVALIDA');
    Http::assertSentCount(1);
});

it('TJMT processos pergunta só pelo número zerado, sem documento', function () {
    config(['consultas.providers.tjmt_consulta.url' => 'https://tjmt.example/consultaprocessual']);
    Http::fake(['*' => Http::response(['pagina' => 0, 'totalPaginas' => 0, 'totalRegistros' => 0, 'itens' => null])]);

    expect(app(CanariosHttpPublicos::class)->medir(CanariosHttpPublicos::catalogo()['http_tjmt_processos'])['estado'])->toBe('VIVO');
    Http::assertSent(fn ($r) => $r->method() === 'GET' && str_starts_with($r->url(), 'https://tjmt.example/consultaprocessual/ProcessosJudiciais/v2?')
        && $r['numeroUnico'] === '00000000000000000000' && (int) $r['Take'] === 1);
});

/** Índices do DataJud com este estado agora, sem avisar: só o `verificar()` do teste avisa. */
function datajudRelata(array $estados): void
{
    app(JuntasSessaoVigia::class)->registrar(array_combine(array_map(fn ($t) => 'http_datajud_'.$t, array_keys($estados)),
        array_map(fn ($e) => ['estado' => $e], $estados)), false);
}

it('DataJud em falha é retestado de hora em hora; os outros alvos seguem em dez minutos', function () {
    config(['consultas.providers.datajud.api_key' => 'x']);
    $medidos = [];
    $mock = Mockery::mock(CanariosHttpPublicos::class);
    $mock->shouldReceive('medir')->andReturnUsing(function ($s) use (&$medidos) {
        $medidos[] = $s['provider'];

        return ['estado' => 'BLOQUEADO', 'http' => 429];
    });
    app()->instance(CanariosHttpPublicos::class, $mock);
    $rodar = fn () => $this->artisan('rpa:canario-publico --alvo=http_siam --alvo=http_datajud_tjsp --sem-aviso')->run();
    $rodar();
    $this->travel(11)->minutes();
    $rodar();
    expect(array_count_values($medidos))->toBe(['siam' => 2, 'datajud' => 1]);
    $this->travel(50)->minutes();
    $rodar();
    expect(array_count_values($medidos))->toBe(['siam' => 3, 'datajud' => 2]);
});

it('DataJud fora avisa uma vez por queda, lembra uma vez por dia e só diz que voltou com todos de volta', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $vigia = app(JuntasSessaoVigia::class);
    $avisos = fn () => Notification::sent($admin, JuntaSessaoCaiuAdmin::class)->map(fn ($n) => $n->motivo.':'.count($n->juntas))->all();

    datajudRelata(['tjsp' => 'BLOQUEADO', 'tjmg' => 'VIVO', 'tjrj' => 'VIVO']);
    $this->travel(121)->minutes();
    $vigia->verificar();
    expect($avisos())->toBe(['falha_publica:1']);

    // Outros tribunais caem e voltam no meio da mesma queda: nenhum aviso, e o estado de cada um continua próprio.
    datajudRelata(['tjmg' => 'ERRO_REDE', 'tjrj' => 'BLOQUEADO']);
    $this->travel(121)->minutes();
    $vigia->verificar();
    datajudRelata(['tjsp' => 'VIVO']);
    $vigia->verificar();
    expect($avisos())->toBe(['falha_publica:1'])
        ->and(Cache::has('rpa:juntas:incidente:http_datajud_tjsp'))->toBeFalse()
        ->and(Cache::has('rpa:juntas:ultima_queda:http_datajud_tjsp'))->toBeTrue()
        ->and(Cache::get('rpa:juntas:incidente:http_datajud_tjmg')['motivo'])->toBe('falha_publica');

    $this->travel(23)->hours();
    datajudRelata(['tjsp' => 'VIVO', 'tjmg' => 'ERRO_REDE', 'tjrj' => 'BLOQUEADO']);
    $vigia->verificar();
    $vigia->verificar();
    expect($avisos())->toBe(['falha_publica:1', 'falha_publica:2']);

    datajudRelata(['tjmg' => 'VIVO']);
    $vigia->verificar();
    expect($avisos())->toHaveCount(2);
    datajudRelata(['tjrj' => 'VIVO']);
    $vigia->verificar();
    $vigia->verificar();
    expect($avisos())->toHaveCount(3)->and($avisos()[2])->toStartWith('recuperou:');
});

it('chave recusada do DataJud avisa na hora, mesmo com a queda já avisada', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $vigia = app(JuntasSessaoVigia::class);
    datajudRelata(['tjsp' => 'BLOQUEADO']);
    $this->travel(121)->minutes();
    $vigia->verificar();
    datajudRelata(['tjmg' => 'AUTENTICACAO_RECUSADA']);
    $vigia->verificar();
    datajudRelata(['tjrj' => 'AUTENTICACAO_RECUSADA']);
    $vigia->verificar();

    expect(Notification::sent($admin, JuntaSessaoCaiuAdmin::class)->map(fn ($n) => $n->motivo)->all())->toBe(['falha_publica', 'autenticacao_publica']);
});

it('queda do DataJud não esconde nem atrasa o aviso dos outros canários', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $vigia = app(JuntasSessaoVigia::class);
    datajudRelata(['tjsp' => 'BLOQUEADO']);
    $this->travel(121)->minutes();
    $vigia->verificar();
    $vigia->registrar(['http_siam' => ['estado' => 'ERRO_REDE']], false);
    $this->travel(21)->minutes();
    $vigia->verificar();

    expect(Notification::sent($admin, JuntaSessaoCaiuAdmin::class)->last()->juntas)->toBe(['http_siam']);
});

it('aviso do DataJud que não saiu tenta de novo, e canário desligado não vira recuperação', function () {
    $vigia = app(JuntasSessaoVigia::class);
    datajudRelata(['tjsp' => 'BLOQUEADO']);
    $this->travel(121)->minutes();
    $vigia->verificar(); // sem admin: nada saiu
    $admin = User::factory()->create(['is_admin' => true]);
    $vigia->verificar();
    Notification::assertSentToTimes($admin, JuntaSessaoCaiuAdmin::class, 1);

    config(['rpa.canario.ativo' => false]);
    $vigia->verificar();
    Notification::assertSentToTimes($admin, JuntaSessaoCaiuAdmin::class, 1);
});

it('a mensagem do DataJud conta os tribunais e diz o prazo certo, sem listar dezenas de nomes', function () {
    $alvos = array_slice(array_values(array_filter(array_keys(CanariosHttpPublicos::catalogo()), fn ($id) => str_starts_with($id, 'http_datajud_'))), 0, 32);
    $n = new JuntaSessaoCaiuAdmin($alvos, 'falha_publica');
    $texto = json_encode([$n->toTelegram(new User), $n->toMail(new User)->subject], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR).print_r($n->toTelegram(new User), true);

    expect($n->toMail(new User)->subject)->toBe('[AÇÃO] falha_publica: DataJud · 32 tribunais')
        ->and($texto)->toContain('pelo menos 2h')->not->toContain('20min');
    expect((new JuntaSessaoCaiuAdmin(['http_datajud_tjsp'], 'falha_publica'))->toMail(new User)->subject)->toBe('[AÇÃO] falha_publica: DataJud · TJSP');
});

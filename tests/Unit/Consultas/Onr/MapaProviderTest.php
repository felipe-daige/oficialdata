<?php

use App\Services\Consultas\Onr\Mapa\CatalogoCamadas;
use App\Services\Consultas\Onr\Mapa\HttpMapa;
use App\Services\Consultas\Providers\OnrMapaProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['onr_mapa.ativo' => true, 'egresso.sobrepor' => 'onr_mapa=direto', 'egresso.contador.ativo' => false]);
    Cache::flush();
    Http::preventStrayRequests();
    $this->entrada = ['modo' => 'ponto', 'camadas' => ['rib'], 'latitude' => -22.9, 'longitude' => -47.06];
    $this->vazio = ['features' => [], 'spatialReference' => ['wkid' => 4326], 'exceededTransferLimit' => false];
    $this->pagina = "<script>const sTokenArcGis = 'visitante-ficticio-1234567890';</script>";
    $this->url = CatalogoCamadas::BASE.'imoveis_georreferenciamento/FeatureServer/0/query';
});

it('gate fechado impede até a leitura da credencial', function () {
    config(['onr_mapa.ativo' => false]);
    Http::fake();
    $r = app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada]);
    expect($r->status)->toBe('nao_aplicavel')->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('leitura visitante usa hosts fixos, POST, campos permitidos e filtro público', function () {
    Http::fake(['https://mapa.onr.org.br/' => Http::response($this->pagina), $this->url => Http::response($this->vazio)]);
    $r = app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada, 'url' => 'https://invalido.test']);
    expect($r->status)->toBe('nao_encontrado')->and($r->origemRespondeu)->toBeNull()->and($r->price)->toBe(0.0);
    Http::assertSent(fn ($req) => $req->url() === $this->url && $req->method() === 'POST'
        && $req['where'] === 'nivel_acesso = 1' && $req['orderByFields'] === 'objectid ASC'
        && $req['outSR'] === 4326 && $req['token'] === 'visitante-ficticio-1234567890'
        && ! isset($req['distance']) && ! str_contains($req['outFields'], '*'));
    expect(Cache::get('onr_mapa:visitante:v1'))->not->toContain('visitante-ficticio');
    Http::assertSentCount(2);
});

it('renova uma vez por GET público após token recusado', function (int $codigo) {
    Cache::put('onr_mapa:visitante:v1', Crypt::encryptString('visitante-antigo-1234567890'), 300);
    Http::fake(['https://mapa.onr.org.br/' => Http::response($this->pagina),
        $this->url => Http::sequence()->push(['error' => ['code' => $codigo]])->push($this->vazio)]);
    expect(app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada])->status)->toBe('nao_encontrado');
    Http::assertSentCount(3);
})->with([498, 499]);

it('segunda recusa de token termina sem loop e sem segredo da origem', function () {
    Http::fake(['https://mapa.onr.org.br/' => Http::response($this->pagina),
        $this->url => Http::response(['error' => ['code' => 499, 'message' => 'segredo-ficticio']])]);
    $r = app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada]);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe(['erro' => 'credencial_expirada'])->and($r->origemRespondeu)->toBeTrue();
    Http::assertSentCount(4);
});

it('classifica erro ArcGIS mesmo em HTTP 200', function (int $codigo, string $motivo, bool $neutra) {
    Http::fake(['https://mapa.onr.org.br/' => Http::response($this->pagina), $this->url => Http::response(['error' => ['code' => $codigo]])]);
    $r = app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada]);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe(['erro' => $motivo])
        ->and($r->origemRespondeu)->toBe($neutra ? true : null)->and($r->billable)->toBeFalse();
})->with([[400, 'consulta_recusada', true], [403, 'acesso_recusado', true], [429, 'limite_origem', true], [500, 'erro_origem', false]]);

it('HTTP de falha nunca vira vazio', function (int $codigo, string $motivo) {
    Http::fake(['https://mapa.onr.org.br/' => Http::response($this->pagina), $this->url => Http::response('', $codigo)]);
    $r = app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada]);
    expect($r->status)->toBe('retry')->and($r->raw['erro'])->toBe($motivo);
})->with([[401, 'acesso_recusado'], [403, 'acesso_recusado'], [429, 'limite_origem'], [503, 'falha_http'], [302, 'redirecionamento_recusado']]);

it('timeout permanece falha técnica com custo zero', function () {
    Http::fake(['https://mapa.onr.org.br/' => Http::response($this->pagina), $this->url => Http::failedConnection()]);
    $r = app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada]);
    expect($r->status)->toBe('retry')->and($r->raw['erro'])->toBe('falha_transporte')->and($r->origemRespondeu)->toBeNull();
});

it('schema inválido não indica ausência de imóveis', function (mixed $corpo) {
    Http::fake(['https://mapa.onr.org.br/' => Http::response($this->pagina), $this->url => Http::response($corpo)]);
    expect(app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada])->status)->toBe('retry');
})->with([
    'html' => '<html>manutenção</html>', 'objeto vazio' => [[]], 'erro sem código' => [['error' => []]],
    'feição sem atributos' => [['features' => [[]]]],
    'id ausente' => [['features' => [['attributes' => ['matricula' => '123']]]]],
    'id negativo' => [['features' => [['attributes' => ['objectid' => -1]]]]],
    'feições como objeto' => [['features' => ['x' => ['attributes' => ['objectid' => 1]]]]],
    'truncamento inválido' => [['features' => [], 'exceededTransferLimit' => 'false']],
]);

it('recusa feição restrita mesmo quando origem ignora filtro público', function () {
    Http::fake(['https://mapa.onr.org.br/' => Http::response($this->pagina),
        $this->url => Http::response(['features' => [['attributes' => ['objectid' => 1, 'nivel_acesso' => 2]]]])]);
    expect(app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada])->raw)->toBe(['erro' => 'publicidade_incompativel']);
});

it('retira campos estranhos e não devolve credencial', function () {
    Http::fake(['https://mapa.onr.org.br/' => Http::response($this->pagina),
        $this->url => Http::response(['features' => [['attributes' => [
            'objectid' => 1, 'nivel_acesso' => 1, 'matricula' => '00123', 'token' => 'segredo', 'url_mat' => 'https://exemplo.test',
        ]]]])]);
    $r = app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada]);
    expect($r->status)->toBe('sucesso')->and($r->raw['features'][0]['attributes'])->toBe(['objectid' => 1, 'nivel_acesso' => 1, 'matricula' => '00123']);
});

it('bloqueia proxy pago ou egresso recusado antes da rede', function (string $saida) {
    config(['egresso.sobrepor' => 'onr_mapa='.$saida,
        'rpa.proxy_residencial' => ['ativo' => true, 'host' => 'proxy.test', 'porta' => 123, 'usuario' => 'u', 'senha' => 'p', 'tipo' => 'http']]);
    Http::fake();
    expect(app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada])->raw)->toBe(['erro' => 'egresso_nao_gratuito']);
    Http::assertNothingSent();
})->with(['residencial', 'bloqueado']);

it('recusa caminho de serviço não permitido', function () {
    Http::fake();
    expect(fn () => app(HttpMapa::class)->consultar(['servico' => '../outro'], []))->toThrow(\App\Services\Consultas\Onr\Mapa\FalhaMapa::class);
    Http::assertNothingSent();
});

it('prazo esgotado impede até o GET da credencial', function () {
    Http::fake();
    $r = app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada, 'prazo' => microtime(true) - 1]);
    expect($r->raw)->toBe(['erro' => 'prazo_global']);
    Http::assertNothingSent();
});

it('entrada incompatível ou slug alternativo não escapa do contrato observado', function (string $slug, mixed $entrada) {
    Http::fake();
    $r = app(OnrMapaProvider::class)->consultar($slug, ['entrada' => $entrada]);
    expect($r->status)->toBe('erro_participante');
    Http::assertNothingSent();
})->with([
    ['mapa/rib', 'texto'],
    ['mapa/mosaicos_rurais', ['modo' => 'ponto', 'camadas' => ['mosaicos_rurais'], 'latitude' => -23, 'longitude' => -47]],
]);

it('limita bytes e número de feições', function (bool $porBytes) {
    config(['onr_mapa.max_bytes' => $porBytes ? 1024 : 10000]);
    $corpo = $porBytes ? str_repeat('x', 1025) : ['features' => array_fill(0, 51, ['attributes' => ['objectid' => 1, 'nivel_acesso' => 1]])];
    Http::fake(['https://mapa.onr.org.br/' => Http::response($this->pagina), $this->url => Http::response($corpo)]);
    $r = app(OnrMapaProvider::class)->consultar('mapa/rib', ['entrada' => $this->entrada]);
    expect($r->status)->toBe('retry')->and($r->raw['erro'])->toBe($porBytes ? 'resposta_muito_grande' : 'schema_incompativel');
})->with([true, false]);

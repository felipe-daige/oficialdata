<?php

use App\Support\Seo\RastreadorVerificado;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Rastreamento das páginas públicas de CNPJ, que o sitemap de empresas oferece ao buscador.
 *
 * Protege, em ordem de gravidade:
 * 1. a minhareceita (serviço gratuito e voluntário que também sustenta a fonte paga `cadastro`)
 *    nunca recebe mais que o orçamento de robôs, venha o robô de onde vier;
 * 2. o Googlebot VERIFICADO não toma 429 do limite por IP — senão o sitemap é inútil;
 * 3. quem só escreve "Googlebot" no User-Agent continua limitado como qualquer visitante.
 */
const CNPJ_RASTREIO = '33000167000101';

const UA_GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

function payloadRastreio(string $cnpj = CNPJ_RASTREIO): array
{
    return [
        'cnpj' => $cnpj,
        'razao_social' => 'PETROLEO BRASILEIRO S A PETROBRAS',
        'situacao_cadastral' => 2,
        'descricao_situacao_cadastral' => 'ATIVA',
        'identificador_matriz_filial' => 1,
        'uf' => 'RJ',
        'municipio' => 'RIO DE JANEIRO',
        'qsa' => [],
    ];
}

/** DNS falso: `$reverso` é o nome que o IP devolve; `$direto` os IPs que esse nome resolve. */
function dnsFalso(string $reverso, array $direto): void
{
    app()->instance(RastreadorVerificado::class, new class($reverso, $direto) extends RastreadorVerificado
    {
        public int $consultas = 0;

        public function __construct(private string $r, private array $d) {}

        protected function reverso(string $ip): string
        {
            $this->consultas++;

            return $this->r;
        }

        protected function direto(string $nome): array
        {
            return $this->d;
        }
    });
}

beforeEach(function () {
    Cache::flush();
    Http::fake(['minhareceita.org/*' => Http::response(payloadRastreio())]);
});

it('reconhece o googlebot pelo dns reverso e direto', function () {
    dnsFalso('crawl-66-249-66-1.googlebot.com', ['66.249.66.1']);
    $request = Illuminate\Http\Request::create('/', 'GET', server: ['REMOTE_ADDR' => '66.249.66.1', 'HTTP_USER_AGENT' => UA_GOOGLEBOT]);

    expect(app(RastreadorVerificado::class)->verificado($request))->toBeTrue();
});

it('recusa impostor cujo dns nao fecha o circuito', function (string $reverso, array $direto) {
    dnsFalso($reverso, $direto);
    $request = Illuminate\Http\Request::create('/', 'GET', server: ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => UA_GOOGLEBOT]);

    expect(app(RastreadorVerificado::class)->verificado($request))->toBeFalse();
})->with([
    'reverso fora do google' => ['host.provedor-qualquer.com', ['203.0.113.9']],
    'dominio que so termina parecido' => ['crawl.fakegooglebot.com', ['203.0.113.9']],
    'direto aponta outro ip' => ['crawl-1.googlebot.com', ['66.249.66.1']],
    'sem reverso' => ['203.0.113.9', []],
]);

it('nem consulta dns para quem nao se declara buscador', function () {
    dnsFalso('crawl-66-249-66-1.googlebot.com', ['66.249.66.1']);
    $request = Illuminate\Http\Request::create('/', 'GET', server: ['REMOTE_ADDR' => '66.249.66.1', 'HTTP_USER_AGENT' => 'Mozilla/5.0 Firefox/130']);

    expect(app(RastreadorVerificado::class)->verificado($request))->toBeFalse()
        ->and(app(RastreadorVerificado::class)->consultas)->toBe(0);
});

it('deixa o googlebot verificado passar do limite por ip', function () {
    dnsFalso('crawl-66-249-66-1.googlebot.com', ['66.249.66.1']);

    foreach (range(1, 35) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '66.249.66.1'])
            ->withHeader('User-Agent', UA_GOOGLEBOT)
            ->get('/consulta/'.CNPJ_RASTREIO)
            ->assertOk();
    }
});

it('limita o impostor por ip como qualquer visitante', function () {
    dnsFalso('host.provedor-qualquer.com', ['198.51.100.7']);
    $status = [];

    foreach (range(1, 31) as $i) {
        $status[] = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->withHeader('User-Agent', UA_GOOGLEBOT)
            ->get('/consulta/'.CNPJ_RASTREIO)
            ->getStatusCode();
    }

    expect(end($status))->toBe(429);
});

it('segura robo em 503 quando o orcamento de chamadas a origem acaba', function () {
    config(['consultas.publico.origem_por_minuto_robos' => 2]);
    dnsFalso('crawl-66-249-66-1.googlebot.com', ['66.249.66.1']);
    $cnpjs = ['33000167000101', '00000000000191', '60746948000112'];
    $respostas = [];

    foreach ($cnpjs as $cnpj) {
        $respostas[] = $this->withServerVariables(['REMOTE_ADDR' => '66.249.66.1'])
            ->withHeader('User-Agent', UA_GOOGLEBOT)
            ->get('/consulta/'.$cnpj);
    }

    expect($respostas[0]->getStatusCode())->toBe(200)
        ->and($respostas[1]->getStatusCode())->toBe(200)
        ->and($respostas[2]->getStatusCode())->toBe(503)
        ->and($respostas[2]->headers->get('Retry-After'))->not->toBeNull();
    Http::assertSentCount(2);
});

it('nao gasta orcamento com pagina que ja esta em cache', function () {
    config(['consultas.publico.origem_por_minuto_robos' => 1]);
    dnsFalso('crawl-66-249-66-1.googlebot.com', ['66.249.66.1']);

    foreach (range(1, 3) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '66.249.66.1'])
            ->withHeader('User-Agent', UA_GOOGLEBOT)
            ->get('/consulta/'.CNPJ_RASTREIO)
            ->assertOk();
    }

    Http::assertSentCount(1);
});

it('nao aplica orcamento de robo a visitante humano', function () {
    config(['consultas.publico.origem_por_minuto_robos' => 0]);

    $this->withHeader('User-Agent', 'Mozilla/5.0 Firefox/130')
        ->get('/consulta/'.CNPJ_RASTREIO)
        ->assertOk();
});

it('da orcamento proprio ao robo que nao e buscador verificado', function () {
    config(['consultas.publico.origem_por_minuto_robos' => 5, 'consultas.publico.origem_por_minuto_outros_robos' => 1]);
    dnsFalso('host.provedor-qualquer.com', ['198.51.100.7']);

    $primeira = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->withHeader('User-Agent', 'AhrefsBot/7.0')->get('/consulta/33000167000101');
    $segunda = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->withHeader('User-Agent', 'AhrefsBot/7.0')->get('/consulta/00000000000191');

    expect($primeira->getStatusCode())->toBe(200)->and($segunda->getStatusCode())->toBe(503);
});

/** O que o log recebeu desde `$antes` (o arquivo é grande: lê só o trecho novo). */
function logRastreioDesde(int $antes): string
{
    clearstatcache();
    $f = fopen(storage_path('logs/laravel.log'), 'rb');
    fseek($f, $antes);
    $novo = (string) stream_get_contents($f);
    fclose($f);

    return $novo;
}

function tamanhoLogRastreio(): int
{
    clearstatcache();

    return file_exists(storage_path('logs/laravel.log')) ? filesize(storage_path('logs/laravel.log')) : 0;
}

it('o freio de robô não entra no log como erro: é recusa combinada, não defeito', function () {
    config(['consultas.publico.origem_por_minuto_outros_robos' => 1]);
    $antes = tamanhoLogRastreio();
    $ua = ['User-Agent' => 'Mozilla/5.0 (compatible; Applebot/0.1)'];

    $this->get('/consulta/11222333000181', $ua)->assertOk();
    $this->get('/consulta/11444777000161', $ua)->assertStatus(503);

    expect(logRastreioDesde($antes))->toMatch('~NOTICE: GET \\S+/consulta/11444777000161 \\| .*Status: 503~')
        ->toMatch('~NOTICE: GET \\S+/consulta/11444777000161 - 503~')
        ->not->toContain('ERROR: GET');
});

it('a origem fora do ar segue no log como erro', function () {
    $this->mock(App\Services\Consultas\Providers\MinhaReceitaProvider::class)->shouldReceive('consultar')->andThrow(new RuntimeException('fora do ar'));
    $antes = tamanhoLogRastreio();

    $this->get('/consulta/19131243000197')->assertStatus(503);

    expect(logRastreioDesde($antes))->toMatch('~ERROR: GET \\S+/consulta/19131243000197 \\| .*Status: 503~');
});

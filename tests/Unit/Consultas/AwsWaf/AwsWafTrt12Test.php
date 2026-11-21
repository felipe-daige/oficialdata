<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\AwsWaf\AwsWafFalhou;
use App\Services\Consultas\AwsWaf\PassaporteAwsWaf;
use App\Services\Consultas\AwsWaf\RenovadorAwsWaf;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\Trt12PjeConsultaApiPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\Trt12PjeConsultaApiSegundoGrauFonte;
use App\Services\Consultas\PjeConsultaApi\FichaParser;
use App\Services\Consultas\Providers\PjeConsultaApiProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * TRT12 atrás do AWS WAF (13/11/2026): o token sai do Chrome honesto do `rpa-tjes`, é PRESO AO IP,
 * e o provider usa token + sessão residencial do passaporte nas três chamadas.
 * Contrato: docs/provedores/trt12/README.md.
 */
beforeEach(function () {
    config()->set('consultas.providers.pje_consulta_api.portais.trt12', ['url' => 'https://trt12.test', 'aws_waf' => true]);
    config()->set('rpa.proxy_residencial.ativo', false);
    Cache::forget('pje_consulta_api:aws_waf:trt12');
    Cache::forget('pje_consulta_api:aws_waf:trt12:veto');
});

/** RpaClient que devolve o que a rota `/aws-waf/token` devolveria, contando as chamadas. */
function wafRpa(array $resposta, array &$chamadas): RpaClient
{
    return new class($resposta, $chamadas) extends RpaClient
    {
        public function __construct(private array $resposta, private array &$chamadas) {}

        public function awsWafToken(string $url, string $sessao): array
        {
            $this->chamadas[] = compact('url', 'sessao');

            return $this->resposta + ['sessao' => $sessao];
        }
    };
}

function wafSolver(): TwoCaptcha
{
    return new class extends TwoCaptcha
    {
        public function __construct()
        {
            parent::__construct('chave-de-teste');
        }

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            return 'abc123';
        }
    };
}

it('renova: pede o token na sessão escolhida e só aceita o que a API aprovou', function () {
    $chamadas = [];
    Http::fake(['trt12.test/pje-consulta-api/api/propriedades' => Http::response(['versao' => '2.22'])]);

    $p = (new RenovadorAwsWaf(wafRpa(['estado' => 'SUCESSO', 'token' => 'tok-1'], $chamadas)))->renovar('trt12');

    expect($p['token'])->toBe('tok-1')
        ->and($p['sessao'])->toMatch('/^waf[0-9a-f]{10}$/')
        ->and($chamadas[0]['sessao'])->toBe($p['sessao'])
        ->and($chamadas[0]['url'])->toBe('https://trt12.test/consultaprocessual/');
    Http::assertSent(fn ($r) => ($r->header('Cookie')[0] ?? '') === 'aws-waf-token=tok-1');
    // Sem client hints o WAF recusa o token válido no mesmo IP (medido 13/11/2026).
    Http::assertSent(fn ($r) => str_contains($r->header('sec-ch-ua')[0] ?? '', 'Google Chrome') && $r->hasHeader('Sec-Fetch-Mode'));
});

it('renova: token que a API recusa NÃO vira passaporte', function () {
    $chamadas = [];
    Http::fake(['trt12.test/*' => Http::response('', 403)]);

    expect(fn () => (new RenovadorAwsWaf(wafRpa(['estado' => 'SUCESSO', 'token' => 'tok-1'], $chamadas)))->renovar('trt12'))
        ->toThrow(AwsWafFalhou::class);
});

it('CAPTCHA de imagem (TRT3) fica vetado: a segunda consulta não abre outro Chrome', function () {
    $chamadas = [];
    $passaporte = new PassaporteAwsWaf(new RenovadorAwsWaf(wafRpa(['estado' => 'FALHA', 'codigo' => 'CAPTCHA_VISIVEL', 'mensagem' => 'imagem'], $chamadas)));

    foreach ([1, 2] as $_) {
        try {
            $passaporte->obter('trt12');
        } catch (AwsWafFalhou $e) {
            expect($e->recuperavel)->toBeFalse();
        }
    }

    expect($chamadas)->toHaveCount(1);
});

it('o passaporte guardado é reusado — um Chrome por janela de validade, não por consulta', function () {
    $chamadas = [];
    Http::fake(['trt12.test/*' => Http::response(['versao' => '2.22'])]);
    $passaporte = new PassaporteAwsWaf(new RenovadorAwsWaf(wafRpa(['estado' => 'SUCESSO', 'token' => 'tok-1'], $chamadas)));

    $a = $passaporte->obter('trt12');
    $b = $passaporte->obter('trt12');

    expect($a)->toBe($b)->and($chamadas)->toHaveCount(1);
});

it('provider manda o cookie do passaporte em TODAS as chamadas do portal aws_waf', function () {
    Cache::put('pje_consulta_api:aws_waf:trt12', ['token' => 'tok-9', 'sessao' => 'wafabc12345'], 600);
    Http::fake(['trt12.test/*' => Http::response('', 204)]);
    $passaporte = new PassaporteAwsWaf(new RenovadorAwsWaf(new RpaClient));

    $r = (new PjeConsultaApiProvider(new FichaParser, wafSolver(), null, $passaporte))
        ->consultar('pje-consulta-api/trt12/primeiro-grau', ['processo' => '0000522-87.2016.5.12.0040']);

    expect($r->status)->toBe('nao_encontrado');
    Http::assertSent(fn ($r) => ($r->header('Cookie')[0] ?? '') === 'aws-waf-token=tok-9');
    Http::assertNotSent(fn ($r) => ! $r->hasHeader('Cookie'));
    Http::assertNotSent(fn ($r) => ! $r->hasHeader('sec-ch-ua'));
});

it('403 no portal aws_waf: retry de graça e passaporte invalidado para a próxima renovar', function () {
    Cache::put('pje_consulta_api:aws_waf:trt12', ['token' => 'tok-9', 'sessao' => 'wafabc12345'], 600);
    Http::fake(['trt12.test/*' => Http::response('<HTML>ERROR</HTML>', 403)]);
    $passaporte = new PassaporteAwsWaf(new RenovadorAwsWaf(new RpaClient));

    $r = (new PjeConsultaApiProvider(new FichaParser, wafSolver(), null, $passaporte))
        ->consultar('pje-consulta-api/trt12/primeiro-grau', ['processo' => '0000522-87.2016.5.12.0040']);

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toBe(PjeConsultaApiProvider::MSG_AWS_WAF)
        ->and($r->price)->toBe(0.0)
        ->and($passaporte->ler('trt12'))->toBeNull();
});

it('sem passaporte possível, responde retry ANTES de tocar a origem', function () {
    $chamadas = [];
    Http::fake();
    $passaporte = new PassaporteAwsWaf(new RenovadorAwsWaf(wafRpa(['estado' => 'FALHA', 'codigo' => 'RPA_INALCANCAVEL', 'mensagem' => 'fora'], $chamadas)));

    $r = (new PjeConsultaApiProvider(new FichaParser, wafSolver(), null, $passaporte))
        ->consultar('pje-consulta-api/trt12/primeiro-grau', ['processo' => '0000522-87.2016.5.12.0040']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('portal sem aws_waf não pede passaporte nem manda cookie', function () {
    config()->set('consultas.providers.pje_consulta_api.portais.trt24', ['url' => 'https://trt24.test']);
    Http::fake(['trt24.test/*' => Http::response('', 204)]);

    (new PjeConsultaApiProvider(new FichaParser, wafSolver()))
        ->consultar('pje-consulta-api/trt24/primeiro-grau', ['processo' => '0024067-19.2020.5.24.0007']);

    Http::assertNotSent(fn ($r) => $r->hasHeader('Cookie'));
});

it('as duas fontes do TRT12 estão no registro, com segmento 5.12 e o grau certo', function () {
    $registro = app(FonteRegistry::class);

    foreach ([[new Trt12PjeConsultaApiPrimeiroGrauFonte, 1], [new Trt12PjeConsultaApiSegundoGrauFonte, 2]] as [$fonte, $grau]) {
        expect($registro->fontesDe([$fonte->chave()]))->toHaveCount(1)
            ->and($fonte->tribunaisAtendidos())->toBe(['5.12'])
            ->and($fonte->grausAtendidos())->toBe([$grau])
            ->and($fonte->slug())->toBe('pje-consulta-api/trt12/'.($grau === 1 ? 'primeiro' : 'segundo').'-grau');
    }
});

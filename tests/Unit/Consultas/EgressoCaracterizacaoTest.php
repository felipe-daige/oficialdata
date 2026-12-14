<?php

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Cndt\CndtOrigem;
use App\Services\Consultas\PortalTransparencia\PortalWafToken;
use App\Services\Consultas\Providers\EprocProvider;
use App\Services\Consultas\Providers\EsajProvider;
use App\Services\Consultas\Providers\PjeConsultaApiProvider;
use App\Services\Consultas\Providers\ProjudiPublicoProvider;
use App\Services\Consultas\Providers\ProjudiTjgoProvider;
use App\Services\Consultas\Providers\TjrjCertidoesProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/*
 * CARACTERIZAÇÃO do egresso — por onde cada consulta sai HOJE (2026-09-28), antes de centralizar
 * a decisão num componente único. Não é teste de desejo: é a fotografia do comportamento atual,
 * inclusive das esquisitices, para a migração provar que não mudou o egresso de ninguém.
 *
 * Duas camadas:
 *  1. MATRIZ — a regra de cada provider aplicada ao config versionado com os toggles de produção
 *     (residencial ligado, Oracle desligada com host ainda no .env, CNDT pelo residencial). O
 *     literal é o que o baseline tirou do config VIVO de app-1, worker-1..3 e scheduler-1.
 *  2. COMPORTAMENTO — o `proxy` que cada requisição realmente leva, capturado no `Http::fake`.
 *
 * ⚠️ Esquisitices congeladas de propósito (mudar é decisão, não refactor):
 *  - e-SAJ com `via_proxy => true` NÃO sai pelo residencial: `via_proxy` é a Oracle, desligada
 *    desde 2026-09-06, então os seis e-SAJ saem DIRETO.
 *  - O captcha do Portal da Transparência (`PortalWafToken`) repassa `rpa.proxy` sem olhar
 *    `ativo`: com o host no .env, o CapSolver resolve pela Oracle "desligada".
 */
const EGC_RES = 'res.egc.test';
const EGC_ORA = 'ora.egc.test';

function egcSaidas(bool $residencial, bool $oracle): void
{
    config()->set('rpa.proxy_residencial', [
        'ativo' => $residencial, 'host' => EGC_RES, 'porta' => 12321, 'usuario' => 'u', 'senha' => 's',
        'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
    // O host fica preenchido mesmo desligada — é assim que está o .env de produção.
    config()->set('rpa.proxy', [
        'ativo' => $oracle, 'host' => EGC_ORA, 'porta' => 44311, 'usuario' => 'o', 'senha' => 'p', 'tipo' => 'http',
    ]);
}

function egcSaida(mixed $proxy): string
{
    $proxy = (string) ($proxy ?? '');

    return match (true) {
        $proxy === '' => 'direto',
        str_contains($proxy, EGC_RES) => 'residencial',
        str_contains($proxy, EGC_ORA) => 'oracle',
        default => 'outro:'.$proxy,
    };
}

/**
 * Grava a saída de TODA requisição. `$rotas` casa por trecho de URL; o resto recebe HTML vazio —
 * o fluxo pode parar cedo, o que importa aqui é por onde a requisição saiu.
 */
function egcGravar(array $rotas = [], string $padrao = '<html><body></body></html>'): ArrayObject
{
    $log = new ArrayObject;

    Http::fake(function ($request, array $options) use ($rotas, $log, $padrao) {
        $log[] = ['url' => $request->url(), 'saida' => egcSaida($options['proxy'] ?? null)];

        foreach ($rotas as $trecho => $resposta) {
            if (str_contains($request->url(), $trecho)) {
                return is_callable($resposta) ? $resposta($request) : Http::response($resposta);
            }
        }

        return Http::response($padrao, 200);
    });

    return $log;
}

/** @return list<string> as saídas distintas usadas pelas requisições que casam com `$trecho` */
function egcSaidasDe(ArrayObject $log, string $trecho = ''): array
{
    $saidas = [];
    foreach ($log as $linha) {
        if ($trecho === '' || str_contains($linha['url'], $trecho)) {
            $saidas[$linha['saida']] = true;
        }
    }

    return array_keys($saidas);
}

/** A regra de cada provider, lida do config — cópia fiel do baseline tirado de produção. */
function egcMatrizLegada(): array
{
    $res = App\Support\ProxyResidencial::url('x') !== null;
    $ora = (bool) config('rpa.proxy.ativo') && (string) config('rpa.proxy.host') !== '' && (int) config('rpa.proxy.porta') > 0;
    $oraBruto = (string) config('rpa.proxy.host') !== '' && (int) config('rpa.proxy.porta') > 0;

    $m = ['cndt' => config('rpa.cndt.via_proxy_residencial') ? ($res ? 'residencial' : 'direto') : 'direto'];

    foreach ((array) config('consultas.providers.pje_consulta_api.portais') as $trt => $p) {
        $flag = is_array($p) ? (bool) ($p['via_proxy_residencial'] ?? true) : true;
        foreach (['primeiro_grau', 'segundo_grau'] as $g) {
            $m["{$trt}_pje_consulta_api_{$g}"] = $flag ? ($res ? 'residencial' : 'direto(fonte-nao-pronta)') : 'direto';
        }
    }

    foreach ((array) config('consultas.providers.eproc.portais') as $t => $gs) {
        foreach ((array) $gs as $g => $p) {
            if (! is_array($p)) {
                continue;
            }
            $k = $t.'_eproc_'.str_replace('-', '_', (string) $g);
            $m[$k] = ($p['via_proxy_residencial'] ?? false)
                ? ($res ? 'residencial' : 'recusa')
                : ((($p['via_proxy'] ?? false) && $ora) ? 'oracle' : 'direto');
        }
    }

    foreach ((array) config('consultas.providers.esaj.portais') as $t => $p) {
        $m["{$t}_esaj"] = (is_array($p) && ($p['via_proxy'] ?? false) && $ora) ? 'oracle' : 'direto';
        if (is_array($p) && isset($p['consulta_unificada'])) {
            $m["{$t}_esaj_porta_eproc"] = $ora ? 'oracle' : ($res ? 'residencial' : 'recusa');
        }
    }

    foreach ((array) config('consultas.providers.projudi.portais') as $t => $gs) {
        foreach ((array) $gs as $g => $p) {
            $m[$t.'_projudi_'.str_replace('-', '_', (string) $g)] = $res ? 'residencial' : 'recusa';
        }
    }
    foreach (['', '_primeiro_grau', '_segundo_grau'] as $grau) {
        $m['tjgo_projudi_processos'.$grau] = $res ? 'residencial' : 'recusa';
    }

    $m['tjrj_certidoes'] = config('consultas.providers.tjrj_certidoes.via_proxy') ? ($oraBruto ? 'oracle(ignora-ativo)' : 'direto') : 'direto';
    $m['portal_transparencia_waf_captcha'] = config('consultas.providers.portal_transparencia.comprovante_oficial')
        ? ($oraBruto ? 'oracle(ignora-ativo)' : 'sem-proxy-recusa') : 'desligado';

    // PJe do TJBA: ponto é a chave da FONTE, não portal de config, então entra à mão. Só o 2º grau
    // sai pelo residencial — o 1º responde direto (medido em 02/11/2026).
    $m['tjba_pje_segundo_grau'] = $res ? 'residencial' : 'recusa';

    ksort($m);

    return $m;
}

// ------------------------------------------------------------------ 1. matriz de produção

it('a matriz de egresso do config versionado bate com a medida em produção em 2026-09-28', function () {
    egcSaidas(residencial: true, oracle: false);
    config()->set('rpa.cndt.via_proxy_residencial', true);
    config()->set('consultas.providers.tjrj_certidoes.via_proxy', false);
    config()->set('consultas.providers.portal_transparencia.comprovante_oficial', true);

    $naoDiretos = array_filter(egcMatrizLegada(), fn ($s) => $s !== 'direto');

    $pje = [];
    // TRT12 (SC) entrou com AWS WAF, residencial declarado em `consultas.providers.pje_consulta_api`.
    foreach ([1, 2, 4, 5, 7, 12, 13, 14, 15, 17, 19, 21, 22] as $t) {
        $pje["trt{$t}_pje_consulta_api_primeiro_grau"] = 'residencial';
        $pje["trt{$t}_pje_consulta_api_segundo_grau"] = 'residencial';
    }

    $esperado = $pje + [
        'cndt' => 'residencial',
        'portal_transparencia_waf_captcha' => 'oracle(ignora-ativo)',
        'tjgo_projudi_processos' => 'residencial',
        'tjgo_projudi_processos_primeiro_grau' => 'residencial',
        'tjgo_projudi_processos_segundo_grau' => 'residencial',
        // eproc de TJMS e TJSE (2026-10-01): o datacenter leva `403` do ELB / `405` do AWS WAF.
        'tjms_eproc_primeiro_grau' => 'residencial',
        'tjms_eproc_segundo_grau' => 'residencial',
        'tjse_eproc_primeiro_grau' => 'residencial',
        'tjpr_projudi_primeiro_grau' => 'residencial',
        'tjpr_projudi_segundo_grau' => 'residencial',
        'tjrj_eproc_segundo_grau' => 'residencial',
        'tjsp_esaj_porta_eproc' => 'residencial',
        // eproc do TJAL (2026-11-02): declarado residencial ao criar a fonte; o 403 do balanceador
        // resiste aos quatro transportes, então a fonte nasceu fechada — mas o PONTO é residencial.
        'tjal_eproc_primeiro_grau' => 'residencial',
        'tjal_eproc_segundo_grau' => 'residencial',
        // PJe do TJBA 2º grau (2026-11-02): 403 pelo datacenter, abre pelo residencial, e o controle
        // por número do DJEN voltou na 1ª tentativa. O 1º grau segue direto e não entra aqui.
        'tjba_pje_segundo_grau' => 'residencial',
    ];
    ksort($esperado);

    expect($naoDiretos)->toBe($esperado);
});

it('os seis e-SAJ declaram via_proxy mas saem direto, porque via_proxy é a Oracle desligada', function () {
    egcSaidas(residencial: true, oracle: false);

    $m = egcMatrizLegada();

    foreach (['tjsp', 'tjal', 'tjce', 'tjac', 'tjam', 'tjms'] as $t) {
        expect($m["{$t}_esaj"] ?? null)->toBe('direto', "{$t} e-SAJ");
    }
});

// ------------------------------------------------------------------ 2. comportamento: CNDT

it('CNDT: sai pelo residencial com o gate ligado, direto com ele desligado ou sem saída', function (bool $gate, bool $residencial, string $esperado) {
    egcSaidas($residencial, oracle: true);   // a Oracle ligada não pode interferir
    config()->set('rpa.cndt.via_proxy_residencial', $gate);
    config()->set('rpa.cndt.tentativas_transporte', 1);

    $log = egcGravar([
        '/api/captcha' => ['token' => 'tok', 'imagem' => base64_encode("\xFF\xD8\xFFjpeg")],
        '/gerarCertidao' => '<input id="cpfCnpj"><input id="captcha-resposta"><input id="captcha-token"><button id="botao-emitir">',
        'tst.jus.br' => '<a href="/gerarCertidao">Emitir certidão</a>',
    ]);

    (new CndtOrigem)->canario(false);

    expect(count($log))->toBeGreaterThan(0)
        ->and(egcSaidasDe($log))->toBe([$esperado]);
})->with([
    'gate ligado + residencial' => [true, true, 'residencial'],
    'gate desligado' => [false, true, 'direto'],
    'gate ligado, residencial fora' => [true, false, 'direto'],
]);

// ------------------------------------------------------------------ PJe (TRTs)

function egcPje(): PjeConsultaApiProvider
{
    $solver = new class extends TwoCaptcha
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

    return new PjeConsultaApiProvider(new App\Services\Consultas\PjeConsultaApi\FichaParser, $solver);
}

it('PJe: o flag por tribunal decide; sem a saída residencial o provider cai direto', function (?bool $flag, bool $residencial, string $esperado) {
    egcSaidas($residencial, oracle: true);
    $portal = ['url' => 'https://trtx.egc.test'];
    if ($flag !== null) {
        $portal['via_proxy_residencial'] = $flag;
    }
    config()->set('consultas.providers.pje_consulta_api.portais.trtx', $portal);

    $log = egcGravar(['trtx.egc.test' => fn () => Http::response(['mensagem' => 'nao'], 404)]);

    egcPje()->consultar('pje-consulta-api/trtx/primeiro-grau', ['processo' => '0000000-00.2020.5.02.0001']);

    expect(count($log))->toBeGreaterThan(0)
        ->and(egcSaidasDe($log))->toBe([$esperado]);
})->with([
    'flag ligado' => [true, true, 'residencial'],
    'flag ausente = default ligado' => [null, true, 'residencial'],
    'flag desligado' => [false, true, 'direto'],
    'flag ligado, residencial fora' => [true, false, 'direto'],
]);

// ------------------------------------------------------------------ eproc

function egcEproc(): EprocProvider
{
    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstileSemProxy')->andReturn('tok');
    $capsolver->shouldReceive('resolverTurnstile')->andReturn('tok');
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldReceive('resolverImagem')->andReturn('abc');

    return new EprocProvider(solver: $solver, capsolver: $capsolver, dns: fn () => []);
}

it('eproc: residencial por portal, Oracle só com via_proxy E Oracle ligada, senão direto', function (array $flags, bool $residencial, bool $oracle, string $esperado) {
    egcSaidas($residencial, $oracle);
    config()->set('consultas.providers.eproc.pausa_ms', 0);
    config()->set('consultas.providers.eproc.portais.tjx.primeiro-grau', ['url' => 'https://eproc.egc.test', 'app' => 'eproc'] + $flags);

    $log = egcGravar();

    egcEproc()->consultar('eproc/tjx/primeiro-grau', ['processo' => '00000000020208190001']);

    expect(count($log))->toBeGreaterThan(0)
        ->and(egcSaidasDe($log))->toBe([$esperado]);
})->with([
    'residencial' => [['via_proxy_residencial' => true], true, true, 'residencial'],
    'via_proxy + Oracle ligada' => [['via_proxy' => true], true, true, 'oracle'],
    'via_proxy + Oracle desligada' => [['via_proxy' => true], true, false, 'direto'],
    'sem flag' => [[], true, true, 'direto'],
]);

it('eproc: portal residencial sem a saída recusa sem requisição', function () {
    egcSaidas(residencial: false, oracle: true);
    config()->set('consultas.providers.eproc.portais.tjx.primeiro-grau', [
        'url' => 'https://eproc.egc.test', 'app' => 'eproc', 'via_proxy_residencial' => true,
    ]);
    $log = egcGravar();

    $r = egcEproc()->consultar('eproc/tjx/primeiro-grau', ['processo' => '00000000020208190001']);

    expect($r->status)->toBe('retry')->and(count($log))->toBe(0);
});

// ------------------------------------------------------------------ e-SAJ

it('e-SAJ: via_proxy é a ORACLE — ligada sai por ela, desligada sai direto; sem via_proxy sempre direto', function (bool $viaProxy, bool $oracle, string $esperado) {
    egcSaidas(residencial: true, oracle: $oracle);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('consultas.providers.esaj.portais.tjx', $viaProxy
        ? ['url' => 'https://esaj.egc.test', 'via_proxy' => true]
        : 'https://esaj.egc.test');

    $log = egcGravar();

    (new EsajProvider(capsolver: Mockery::mock(CapSolver::class)))
        ->consultar('esaj/tjx/primeiro-grau', ['processo' => '00000000020208260001']);

    expect(count($log))->toBeGreaterThan(0)
        ->and(egcSaidasDe($log))->toBe([$esperado]);
})->with([
    'via_proxy + Oracle ligada' => [true, true, 'oracle'],
    'via_proxy + Oracle desligada (produção hoje)' => [true, false, 'direto'],
    'sem via_proxy, Oracle ligada' => [false, true, 'direto'],
]);

it('e-SAJ TJSP: a porta do eproc sai pela Oracle se ligada, senão pelo residencial; o e-SAJ segue direto', function (bool $oracle, string $portaEsperada) {
    egcSaidas(residencial: true, oracle: $oracle);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.egc.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.egc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
            'custo_captcha' => 0.01,
        ],
    ]);

    $captchaPor = [];
    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')
        ->andReturnUsing(function ($sitekey, $url, $proxy) use (&$captchaPor) {
            $captchaPor[] = $proxy['host'];

            return 'tok';
        });

    $log = egcGravar([
        'esaj.egc.test' => file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_sem_resultado.html')),
        'eproc.egc.test' => file_get_contents(base_path('tests/Fixtures/Eproc/tjsp_unificada_ficha.html')),
    ]);

    (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    expect(egcSaidasDe($log, 'esaj.egc.test'))->toBe(['direto'])
        ->and(egcSaidasDe($log, 'eproc.egc.test'))->toBe([$portaEsperada])
        // O captcha sai pelo MESMO endereço do POST.
        ->and(array_unique($captchaPor))->toBe([$portaEsperada === 'oracle' ? EGC_ORA : EGC_RES]);
})->with([
    'Oracle desligada (produção hoje)' => [false, 'residencial'],
    'Oracle ligada' => [true, 'oracle'],
]);

// ------------------------------------------------------------------ Projudi

it('Projudi TJPR: sempre pelo residencial; sem ele, recusa sem requisição', function (bool $residencial) {
    egcSaidas($residencial, oracle: true);
    config()->set('consultas.providers.projudi.portais.tjpr.primeiro-grau', [
        'habilitado' => true, 'url' => 'https://projudi.egc.test', 'opcao' => '1', 'custo_captcha' => 0.03,
    ]);
    Cache::flush();

    $captchaPor = [];
    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverRecaptchaV2Enterprise')
        ->andReturnUsing(function (...$args) use (&$captchaPor) {
            foreach ($args as $a) {
                if (is_array($a) && isset($a['host'])) {
                    $captchaPor[] = $a['host'];
                }
            }

            return 'tok';
        });

    $log = egcGravar();

    $r = (new ProjudiPublicoProvider(capsolver: $capsolver))
        ->consultar('projudi/tjpr/primeiro-grau', ['documento' => '76483817000120']);

    if ($residencial) {
        expect(count($log))->toBeGreaterThan(0)
            ->and(egcSaidasDe($log))->toBe(['residencial'])
            ->and(array_unique($captchaPor) ?: [EGC_RES])->toBe([EGC_RES]);
    } else {
        expect($r->status)->toBe('retry')->and(count($log))->toBe(0);
    }
})->with(['residencial ligado' => [true], 'residencial fora' => [false]]);

it('Projudi TJGO: sempre pelo residencial; sem ele, recusa sem requisição', function (bool $residencial) {
    egcSaidas($residencial, oracle: true);
    config()->set('consultas.providers.projudi_tjgo', [
        'habilitado' => true, 'url' => 'https://tjgo.egc.test', 'timeout' => 10, 'user_agent' => 'teste',
        'custo_captcha' => 0.03, 'sitekey' => '0xTESTE',
    ]);
    Cache::flush();

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->andReturn('tok');

    $log = egcGravar();

    $r = (new ProjudiTjgoProvider(capsolver: $capsolver))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);

    if ($residencial) {
        expect(count($log))->toBeGreaterThan(0)->and(egcSaidasDe($log))->toBe(['residencial']);
    } else {
        expect($r->status)->toBe('retry')->and(count($log))->toBe(0);
    }
})->with(['residencial ligado' => [true], 'residencial fora' => [false]]);

// ------------------------------------------------------------------ Oracle legada: TJRJ certidões e WAF

it('TJRJ certidões: HTTP pela Oracle só com via_proxy E Oracle ligada; o captcha recebe rpa.proxy cru', function (bool $viaProxy, bool $oracle, string $httpEsperado, ?string $captchaHost) {
    egcSaidas(residencial: true, oracle: $oracle);
    config()->set('consultas.providers.tjrj_certidoes', [
        'url' => 'https://www3.tjrj.jus.br/CJE', 'timeout' => 30, 'pausa_ms' => 0, 'custo_captcha' => 0.03,
        'via_proxy' => $viaProxy,
    ]);
    config()->set('advocacia.tjrj.telefone', '(21)3133-2000');

    $captcha = new class extends TwoCaptcha
    {
        public array $proxies = [];

        public function __construct() {}

        public function resolverHCaptcha(string $siteKey, string $pageUrl, array $proxy = [], bool $invisivel = true, ?string $userAgent = null, ?int $tetoSegundos = null): ?string
        {
            $this->proxies[] = $proxy['host'] ?? null;

            return 'tok';
        }
    };

    $log = egcGravar([
        'validarequerido' => '<html><body><select name="FinalidadeCombo"><option value="172">Auditoria</option></select></body></html>',
        'validafinalidade' => '<html><body><form action="/CJE/certidao/judicial/validaresumo" method="post"><div id="divRecaptcha"></div>'
            ."<input name=\"ReCAPTCHA\" type=\"hidden\" value=\"\" /></form><script>hcaptcha.render('divRecaptcha', {'sitekey': '62febbd2-c2ac-4156-b9d9-e37347e954b5'});</script></body></html>",
        'validaresumo' => '<html><body><h2>Requerimento Finalizado</h2><p>Número do Requerimento: 2026.1.1-1</p></body></html>',
    ], '<html><body>ok</body></html>');

    (new TjrjCertidoesProvider($captcha))->consultar('tjrj-certidoes/pedido', [
        'competencia' => 'CV', 'ramo' => 'capital', 'comarca' => 'Capital', 'comarca_id' => null, 'finalidade' => '172',
        'complemento' => 'Auditoria', 'tipo_pessoa' => 'PJ', 'documento' => '33000167000101',
        'nome' => 'PETROLEO BRASILEIRO S A PETROBRAS', 'email' => 'x@oficialdata.com.br',
    ]);

    expect(egcSaidasDe($log))->toBe([$httpEsperado])
        ->and($captcha->proxies)->toBe([$captchaHost]);
})->with([
    'via_proxy desligado (produção hoje)' => [false, false, 'direto', null],
    'via_proxy ligado, Oracle desligada: HTTP direto, captcha pela Oracle' => [true, false, 'direto', EGC_ORA],
    'via_proxy ligado, Oracle ligada' => [true, true, 'oracle', EGC_ORA],
]);

it('Portal da Transparência: o captcha AWS WAF recebe rpa.proxy sem olhar ativo (Oracle desligada ainda é usada)', function () {
    egcSaidas(residencial: true, oracle: false);
    config()->set('consultas.providers.portal_transparencia.comprovante_oficial', true);
    Cache::flush();

    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldReceive('resolverAwsWaf')->once()
        ->withArgs(fn ($url, $proxy) => ($proxy['host'] ?? null) === EGC_ORA && ($proxy['ativo'] ?? null) === false)
        ->andReturn('tok');

    expect((new PortalWafToken($solver))->renovar())->toBe('tok');
});

// ------------------------------------------------------------------ 3. pronta() — quem nasce sem saída

/*
 * ⚠️ Esquisitice congelada: o PJe exige o residencial LIGADO até no TRT que sai direto (trt24),
 * porque o `pronta()` da base olha `rpa.proxy_residencial.ativo` sem olhar o flag do tribunal.
 */
it('pronta(): PJe exige residencial ligado até em TRT direto; eproc só com flag; Projudi sempre', function (bool $residencial, array $esperado) {
    egcSaidas($residencial, oracle: true);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('advocacia.fontes_publicas_liberadas', [
        'trt24_pje_consulta_api_primeiro_grau', 'trt15_pje_consulta_api_primeiro_grau',
        'tjrj_eproc_segundo_grau', 'tjrs_eproc_primeiro_grau',
        'tjpr_projudi_primeiro_grau', 'tjgo_projudi_processos',
    ]);
    config()->set('consultas.providers.pje_consulta_api.portais.trt24', ['url' => 'https://trt24.test', 'via_proxy_residencial' => false]);
    config()->set('consultas.providers.pje_consulta_api.portais.trt15', ['url' => 'https://trt15.test', 'via_proxy_residencial' => true]);
    config()->set('consultas.providers.eproc.portais.tjrj.segundo-grau', ['url' => 'https://x.test', 'app' => 'eproc', 'via_proxy_residencial' => true]);
    config()->set('consultas.providers.eproc.portais.tjrs.primeiro-grau', ['url' => 'https://y.test', 'app' => 'eproc']);
    config()->set('consultas.providers.projudi.portais.tjpr.primeiro-grau', ['habilitado' => true, 'url' => 'https://p.test', 'opcao' => '1']);
    config()->set('consultas.providers.projudi_tjgo.habilitado', true);

    $fontes = [
        'trt24' => new App\Services\Consultas\Fontes\Advocacia\Trt24PjeConsultaApiPrimeiroGrauFonte,
        'trt15' => new App\Services\Consultas\Fontes\Advocacia\Trt15PjeConsultaApiPrimeiroGrauFonte,
        'tjrj2' => new App\Services\Consultas\Fontes\Advocacia\TjrjEprocSegundoGrauFonte,
        'tjrs1' => new App\Services\Consultas\Fontes\Advocacia\TjrsEprocPrimeiroGrauFonte,
        'tjpr1' => new App\Services\Consultas\Fontes\Advocacia\TjprProjudiPrimeiroGrauFonte,
        'tjgo' => new App\Services\Consultas\Fontes\Advocacia\TjgoProjudiProcessosFonte,
    ];

    expect(array_map(fn ($f) => $f->pronta(), $fontes))->toBe($esperado);
})->with([
    'residencial ligado' => [true, ['trt24' => true, 'trt15' => true, 'tjrj2' => true, 'tjrs1' => true, 'tjpr1' => true, 'tjgo' => true]],
    'residencial fora' => [false, ['trt24' => false, 'trt15' => false, 'tjrj2' => false, 'tjrs1' => true, 'tjpr1' => false, 'tjgo' => false]],
]);

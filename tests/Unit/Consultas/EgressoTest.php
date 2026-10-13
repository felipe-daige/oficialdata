<?php

use App\Support\Egresso\Egresso;
use App\Support\ProxyResidencial;
use Illuminate\Support\Facades\Log;

function egtSaidas(array $sobrepor = []): void
{
    config()->set('rpa.proxy_residencial', [
        'ativo' => true, 'host' => 'res.test', 'porta' => 12321, 'usuario' => 'u@x', 'senha' => 'p:w',
        'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
    config()->set('rpa.proxy_mobile', [
        'ativo' => true, 'host' => 'mob.test', 'porta' => 12321, 'usuario' => 'm', 'senha' => 's',
        'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
    config()->set('rpa.proxy_isp', ['ativo' => true, 'host' => 'isp.test', 'porta' => 12323, 'usuario' => 'i', 'senha' => 'j', 'tipo' => 'http']);
    config()->set('rpa.proxy', ['ativo' => false, 'host' => 'ora.test', 'porta' => 44311, 'usuario' => 'o', 'senha' => 'p', 'tipo' => 'http']);
    config()->set('rpa.cndt.via_proxy_residencial', true);
    config()->set('consultas.providers.pje_consulta_api.portais.trt2', ['url' => 'https://trt2.test', 'via_proxy_residencial' => true]);
    config()->set('consultas.providers.pje_consulta_api.portais.trt6', ['url' => 'https://trt6.test', 'via_proxy_residencial' => false]);
    config()->set('egresso.sobrepor', implode(';', array_map(fn ($k, $v) => "{$k}={$v}", array_keys($sobrepor), $sobrepor)));
}

it('monta a URL residencial igual à ProxyResidencial, com a mesma sessão', function () {
    egtSaidas();

    expect(Egresso::para('cndt', 'abc')->url())->toBe(ProxyResidencial::url('abc'))
        ->and(Egresso::para('cndt', 'abc')->campos())->toBe(ProxyResidencial::campos('abc'));
});

it('sufixos só no residencial e no mobile; oracle e isp nunca', function () {
    egtSaidas(['cndt' => 'mobile', '@trts' => 'isp']);
    config()->set('rpa.proxy.ativo', true);

    expect(Egresso::para('cndt', 's1')->url())->toBe('http://m:s_country-br_session-s1_lifetime-30m@mob.test:12321')
        ->and(Egresso::para('trt2_pje_consulta_api_primeiro_grau', 's1')->url())->toBe('http://i:j@isp.test:12323');
});

it('reconhece a saída pela URL, separando residencial de mobile pelo usuário', function () {
    egtSaidas();

    expect(App\Support\Egresso\Saida::tipoDaUrl(Egresso::para('cndt', 'z')->url()))->toBe('residencial')
        ->and(App\Support\Egresso\Saida::tipoDaUrl('http://m:s@mob.test:12321'))->toBe('mobile')
        ->and(App\Support\Egresso\Saida::tipoDaUrl('http://x:y@outro.test:1'))->toBe('desconhecida');
});

it('sessões diferentes dão senhas diferentes', function () {
    egtSaidas();

    expect(Egresso::para('cndt', 'a')->url())->not->toBe(Egresso::para('cndt', 'b')->url());
});

it('precedência: fonte > grupo > global > declarada', function () {
    egtSaidas(['*' => 'direto', '@trts' => 'mobile', 'trt2_pje_consulta_api_primeiro_grau' => 'isp']);

    expect(Egresso::para('trt2_pje_consulta_api_primeiro_grau')->tipo)->toBe('isp')
        ->and(Egresso::para('trt2_pje_consulta_api_segundo_grau')->tipo)->toBe('mobile')
        ->and(Egresso::para('cndt')->tipo)->toBe('direto');

    egtSaidas();
    expect(Egresso::para('cndt')->tipo)->toBe('residencial')
        ->and(Egresso::para('trt6_pje_consulta_api_primeiro_grau')->tipo)->toBe('direto');
});

it('entrada inválida é ignorada com log, e vale a declarada', function () {
    Log::spy();
    egtSaidas(['cndt' => 'residencal']);
    config()->set('egresso.sobrepor', config('egresso.sobrepor').';lixo;=x');

    expect(Egresso::para('cndt')->tipo)->toBe('residencial');
    Log::shouldHaveReceived('warning')->atLeast()->once();
});

it('saída declarada indisponível: recusa quem é obrigatório, direto quem não é', function () {
    egtSaidas();
    config()->set('rpa.proxy_residencial.porta', 0);   // ativo=true, mas sem porta

    expect(Egresso::para('cndt')->tipo)->toBe('direto')
        ->and(Egresso::para('cndt')->recusa())->toBeFalse()
        ->and(Egresso::para('tjpr_projudi_primeiro_grau')->recusa())->toBeTrue()
        ->and(Egresso::para('tjpr_projudi_primeiro_grau')->url())->toBeNull()
        // pronto() olha só `ativo`, como os pronta() de hoje.
        ->and(Egresso::pronto('tjpr_projudi_primeiro_grau'))->toBeTrue();
});

it('bloqueado recusa; direto num ponto NÃO obrigatório libera', function () {
    egtSaidas(['trt2_pje_consulta_api_primeiro_grau' => 'direto', 'cndt' => 'bloqueado']);
    config()->set('rpa.proxy_residencial.ativo', false);

    expect(Egresso::para('trt2_pje_consulta_api_primeiro_grau')->tipo)->toBe('direto')
        ->and(Egresso::para('trt2_pje_consulta_api_primeiro_grau')->recusa())->toBeFalse()
        ->and(Egresso::pronto('trt2_pje_consulta_api_primeiro_grau'))->toBeTrue()
        ->and(Egresso::para('cndt')->recusa())->toBeTrue()
        ->and(Egresso::pronto('cndt'))->toBeFalse();
});

it('porta do eproc: oracle primeiro, residencial depois, senão recusa', function () {
    egtSaidas();
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://e.test', 'consulta_unificada' => ['url' => 'x']]);

    expect(Egresso::para('tjsp_esaj_porta_eproc')->tipo)->toBe('residencial');
    config()->set('rpa.proxy.ativo', true);
    expect(Egresso::para('tjsp_esaj_porta_eproc')->tipo)->toBe('oracle');
    config()->set('rpa.proxy.ativo', false);
    config()->set('rpa.proxy_residencial.ativo', false);
    expect(Egresso::para('tjsp_esaj_porta_eproc')->recusa())->toBeTrue();
});

it('WAF usa a Oracle sem olhar ativo e devolve o config cru', function () {
    egtSaidas();

    expect(Egresso::para('portal_transparencia_waf')->tipo)->toBe('oracle')
        ->and(Egresso::para('portal_transparencia_waf')->campos())->toBe(config('rpa.proxy'));
});

it('sobreposição não alcança ponto decidido pelo compose', function () {
    egtSaidas(['*' => 'direto', 'crf_fgts' => 'residencial']);

    expect(Egresso::tabela()['crf_fgts']['efetiva'])->toBe('isp')
        ->and(Egresso::tabela()['crf_fgts']['onde'])->toBe('compose');
});

it('a tabela lista toda fonte do registro e os pontos auxiliares', function () {
    egtSaidas();
    $tabela = Egresso::tabela();

    foreach (array_keys(app(App\Services\Consultas\FonteRegistry::class)->todas()) as $chave) {
        expect($tabela)->toHaveKey($chave);
    }
    foreach (App\Support\Egresso\Catalogo::auxiliares() as $ponto) {
        expect($tabela)->toHaveKey($ponto);
    }
});

// ------------------------------------------------------------------ revisão final (2026-09-28)

it('saída bloqueada não deixa sair requisição nenhuma, nem pelo aplicar()', function () {
    egtSaidas(['cndt' => 'bloqueado']);
    // O stub faz o papel da REDE. (`assertNothingSent` não serve: o gravador do fake registra a
    // tentativa antes dos middlewares.)
    $chegou = 0;
    Illuminate\Support\Facades\Http::fake(function () use (&$chegou) {
        $chegou++;

        return Illuminate\Support\Facades\Http::response('ok');
    });

    $saida = Egresso::para('cndt');

    expect(fn () => $saida->aplicar(Illuminate\Support\Facades\Http::timeout(5))->get('https://origem.test/'))
        ->toThrow(Illuminate\Http\Client\ConnectionException::class)
        ->and($chegou)->toBe(0);
});

it('direto sobreposto a ponto obrigatório recusa e tira a fonte da vitrine', function () {
    egtSaidas(['tjpr_projudi_primeiro_grau' => 'direto']);

    expect(Egresso::para('tjpr_projudi_primeiro_grau')->recusa())->toBeTrue()
        ->and(Egresso::pronto('tjpr_projudi_primeiro_grau'))->toBeFalse()
        // Ponto NÃO obrigatório: direto é direto.
        ->and(Egresso::para('cndt')->recusa())->toBeFalse();
});

it('CNDT e e-SAJ saem da vitrine quando bloqueados', function () {
    egtSaidas(['cndt' => 'bloqueado', '@esaj' => 'bloqueado']);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test']);

    expect((new App\Services\Consultas\Fontes\CndtFonte)->pronta())->toBeFalse()
        ->and((new App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte)->pronta())->toBeFalse();
});

it('e-SAJ bloqueado não manda requisição', function () {
    egtSaidas(['@esaj' => 'bloqueado']);
    config()->set('consultas.providers.esaj.portais.tjx', 'https://esaj.egt.test');
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    Illuminate\Support\Facades\Http::fake();

    $r = (new App\Services\Consultas\Providers\EsajProvider(capsolver: Mockery::mock(App\Services\Captcha\CapSolver::class)))
        ->consultar('esaj/tjx/primeiro-grau', ['processo' => '00000000020208260001']);

    Illuminate\Support\Facades\Http::assertNothingSent();
    expect($r->status)->not->toBe('sucesso');
});

it('TJGO separa a ficha gratuita das buscas e centraliza a saída de certidões', function () {
    egtSaidas();
    expect(Egresso::para('tjgo_ficha_publica_numero')->url())->toBeNull()
        ->and(Egresso::para('tjgo_certidoes', 'abc')->url())->toBe(ProxyResidencial::url('abc'))
        ->and(Egresso::para('tjgo_certidoes', 'abc')->campos())->toBe(ProxyResidencial::campos('abc'));
    config(['egresso.sobrepor' => 'tjgo_ficha_publica_numero=bloqueado;tjgo_certidoes=bloqueado']);
    expect(Egresso::para('tjgo_ficha_publica_numero')->recusa())->toBeTrue()
        ->and(Egresso::para('tjgo_certidoes')->recusa())->toBeTrue();
});

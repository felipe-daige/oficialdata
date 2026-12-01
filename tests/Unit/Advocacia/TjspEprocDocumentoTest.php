<?php

use App\Services\Api\EspecificacaoProcessosTjspEprocPrimeiroGrau;
use App\Services\Api\EspecificacaoProcessosTjspEprocSegundoGrau;
use App\Services\Captcha\CapSolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjspEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEprocSegundoGrauFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\TjspEprocPublicoProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * eproc do TJSP por CPF/CNPJ pela consulta avançada PÚBLICA (`tjsp@consulta_publica_eproc`), sem login.
 *
 * Medido em 01/12/2026 (docs/provedores/tjsp/smokes.md): um Turnstile valida a sessão
 * (`validar_captcha`) e a ação assinada `consultar_processos_por_documento_parte` responde JSON uma vez
 * por órgão (`SP`, `EF`, `CR` no 1º grau; `TJSP` no 2º), com teto de 1.000 linhas por órgão. As
 * fixtures são o formulário real e respostas reais com os nomes de pessoa trocados.
 */
beforeEach(function () {
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128, 'tipo' => 'http']);
    config()->set('consultas.providers.tjsp_eproc.habilitado', true);
    config()->set('consultas.providers.tjsp_eproc.pausa_ms', 0);
});

function eprocAvancada(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Eproc/{$nome}"));
}

/** Resposta da ação de consulta para o órgão pedido no corpo. */
function eprocAvancadaPorOrgao(array $porOrgao): Closure
{
    return function (Request $r) use ($porOrgao) {
        if ($r->method() === 'GET') {
            return Http::response(eprocAvancada(str_contains($r->url(), 'eproc2g') ? 'tjsp_consulta_avancada_2g.html' : 'tjsp_consulta_avancada_1g.html'));
        }
        if (str_contains($r->url(), 'validar_captcha')) {
            return Http::response('{"Status":"Ok"}');
        }

        return $porOrgao[$r->data()['orgao'] ?? ''] ?? Http::response('', 500);
    };
}

function eprocAvancadaCaptcha(int $vezes = 1): CapSolver
{
    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->times($vezes)->andReturn('token-de-teste');

    return $capsolver;
}

it('busca o CNPJ nos três órgãos do 1º grau com um captcha e entrega no formato da família', function () {
    Http::fake(eprocAvancadaPorOrgao([
        'SP' => Http::response(eprocAvancada('tjsp_consulta_avancada_sp.json')),
        'EF' => Http::response(eprocAvancada('tjsp_consulta_avancada_ef.json')),
        'CR' => Http::response(eprocAvancada('tjsp_consulta_avancada_cr.json')),
    ]));

    $r = (new TjspEprocPublicoProvider(eprocAvancadaCaptcha()))
        ->consultar('tjsp-eproc/primeiro-grau', ['documento' => '63025530000104']);

    $data = $r->raw['data'][0];
    $primeiro = $data['processos'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.01)
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($data['processos'])->toHaveCount(6)
        ->and($data['total_encontrado'])->toBe(6)
        ->and($data['acervos'])->toBe(['SP' => 3, 'EF' => 3, 'CR' => 0])
        ->and($data['relacao_limitada'])->toBeFalse()
        ->and($primeiro['processo'])->toBe('4001598-63.2025.8.26.0609')
        ->and($primeiro['distribuicao'])->toBe('24/08/2025')
        ->and($primeiro['classe'])->toBe('PROCEDIMENTO DO JUIZADO ESPECIAL CÍVEL')
        ->and($primeiro['vara'])->toContain('Taboão da Serra')
        ->and($primeiro['reu'])->toBe('UNIVERSIDADE DE SAO PAULO')
        ->and($primeiro['ultimas_movimentacoes'])->toBe([['data' => '15/10/2025', 'movimento' => 'Baixa Definitiva']])
        ->and($primeiro['acervo'])->toBe('SP')
        ->and($primeiro['leitura_rasa'])->toBeTrue()
        ->and($primeiro['ficha_url'])->toStartWith('https://eproc-consulta.tjsp.jus.br/consulta_1g/externo_controlador.php?acao=tjsp@consulta_publica_eproc/exibir_processo');

    Http::assertSent(fn (Request $q) => $q->method() === 'POST'
        && str_contains($q->url(), 'acao=tjsp@consulta_publica_eproc/consultar_processos_por_documento_parte&hash=')
        && $q->data()['tipoPesquisa'] === 'CP'
        && $q->data()['strDocParte'] === '63.025.530/0001-04'
        && ($q->data()['chkExibirBaixados'] ?? null) === 'on'
        && $q->data()['cf-turnstile-response'] === 'token-de-teste');
    expect(Http::recorded()->map(fn ($par) => $par[0]->header('User-Agent')[0] ?? '')->unique()->values()->all())
        ->toBe(['GuzzleHttp/7']);
});

it('junta duas partes do mesmo polo e lê o CPF com a máscara de CPF', function () {
    Http::fake(eprocAvancadaPorOrgao([
        'SP' => Http::response(eprocAvancada('tjsp_consulta_avancada_vazio.json')),
        'EF' => Http::response(eprocAvancada('tjsp_consulta_avancada_ef.json')),
        'CR' => Http::response(eprocAvancada('tjsp_consulta_avancada_vazio.json')),
    ]));

    $r = (new TjspEprocPublicoProvider(eprocAvancadaCaptcha()))
        ->consultar('tjsp-eproc/primeiro-grau', ['documento' => '52998224725']);

    expect($r->raw['data'][0]['processos'][2]['autor'])->toBe('PESSOA FICTICIA 1 | PESSOA FICTICIA 2');
    Http::assertSent(fn (Request $q) => ($q->data()['strDocParte'] ?? null) === '529.982.247-25');
});

it('aponta em que polo está o alvo, pelo nome que a fonte manda junto do documento', function () {
    Http::fake(eprocAvancadaPorOrgao([
        'SP' => Http::response(eprocAvancada('tjsp_consulta_avancada_sp.json')),
        'EF' => Http::response(eprocAvancada('tjsp_consulta_avancada_vazio.json')),
        'CR' => Http::response(eprocAvancada('tjsp_consulta_avancada_vazio.json')),
    ]));
    $fonte = new TjspEprocPrimeiroGrauFonte;
    $params = $fonte->params(['cnpj' => '63025530000104', 'razao_social' => 'Universidade de São Paulo']);

    $r = (new TjspEprocPublicoProvider(eprocAvancadaCaptcha()))->consultar($fonte->slug(), $params);

    expect($params['alvo_nome'])->toBe('Universidade de São Paulo')
        ->and($r->raw['data'][0]['processos'][0]['parte_consultada'])->toBe('UNIVERSIDADE DE SAO PAULO')
        ->and($r->raw['data'][0]['processos'][0]['parte_consultada_polo'])->toBe('Reu');
});

it('vazio nos três órgãos é nada consta e declara o captcha gasto', function () {
    $vazio = Http::response(eprocAvancada('tjsp_consulta_avancada_vazio.json'));
    Http::fake(eprocAvancadaPorOrgao(['SP' => $vazio, 'EF' => $vazio, 'CR' => $vazio]));

    $r = (new TjspEprocPublicoProvider(eprocAvancadaCaptcha()))
        ->consultar('tjsp-eproc/primeiro-grau', ['documento' => '63112970000107']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->price)->toBe(0.01)
        ->and($r->raw['data'][0]['acervos'])->toBe(['SP' => 0, 'EF' => 0, 'CR' => 0]);
});

it('captcha recusado é retry com o custo declarado, nunca ausência', function () {
    Http::fake(function (Request $r) {
        if ($r->method() === 'GET') {
            return Http::response(eprocAvancada('tjsp_consulta_avancada_1g.html'));
        }

        return Http::response('<?xml version="1.0" encoding="iso-8859-1"?><erros><erro descricao="Captcha Inválido"/></erros>', 500);
    });

    $r = (new TjspEprocPublicoProvider(eprocAvancadaCaptcha()))
        ->consultar('tjsp-eproc/primeiro-grau', ['documento' => '63025530000104']);

    expect($r->status)->toBe('retry')
        ->and($r->price)->toBe(0.01)
        ->and($r->mensagem)->toContain('Captcha Inválido');
    Http::assertNotSent(fn (Request $q) => str_contains($q->url(), 'por_documento_parte'));
});

it('um órgão que não responde JSON derruba a consulta para retry, sem afirmar o que veio dos outros', function () {
    Http::fake(eprocAvancadaPorOrgao([
        'SP' => Http::response(eprocAvancada('tjsp_consulta_avancada_sp.json')),
        'EF' => Http::response('<html>Falha no processamento</html>', 200),
        'CR' => Http::response(eprocAvancada('tjsp_consulta_avancada_vazio.json')),
    ]));

    $r = (new TjspEprocPublicoProvider(eprocAvancadaCaptcha()))
        ->consultar('tjsp-eproc/primeiro-grau', ['documento' => '63025530000104']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.01)->and($r->mensagem)->toContain('EF');
});

it('órgão que chega perto das 1.000 linhas marca a relação como limitada', function () {
    $sp = json_decode(eprocAvancada('tjsp_consulta_avancada_sp.json'), true);
    $linha = $sp['resultados'][0];
    $sp['resultados'] = array_map(fn (int $i) => ['nr_processo' => sprintf('4%06d6320258260609', $i)] + $linha, range(1, 995));
    $vazio = Http::response(eprocAvancada('tjsp_consulta_avancada_vazio.json'));
    Http::fake(eprocAvancadaPorOrgao(['SP' => Http::response(json_encode($sp)), 'EF' => $vazio, 'CR' => $vazio]));

    $r = (new TjspEprocPublicoProvider(eprocAvancadaCaptcha()))
        ->consultar('tjsp-eproc/primeiro-grau', ['documento' => '29979036000140']);
    $bloco = (new TjspEprocPrimeiroGrauFonte)->normalizar($r->raw, $r->status)['tjsp_eproc_primeiro_grau'];

    expect($r->raw['data'][0]['relacao_limitada'])->toBeTrue()
        ->and($bloco['relacao_limitada'])->toBeTrue()
        ->and($bloco['total_registros'])->toBe(995)
        ->and($bloco['mensagem'])->toContain('1.000');
});

it('documento inválido ou número de processo não saem para a origem', function () {
    Http::fake();
    $p = new TjspEprocPublicoProvider(Mockery::mock(CapSolver::class));

    expect($p->consultar('tjsp-eproc/primeiro-grau', ['documento' => '123'])->status)->toBe('erro_participante')
        ->and($p->consultar('tjsp-eproc/primeiro-grau', ['processo' => '40015986320258260609'])->status)->toBe('erro_participante')
        ->and($p->consultar('tjsp-eproc/terceiro-grau', ['documento' => '63025530000104'])->status)->toBe('erro_participante');
    Http::assertNothingSent();
});

it('o 2º grau pergunta no host próprio, só ao órgão TJSP', function () {
    Http::fake(eprocAvancadaPorOrgao(['TJSP' => Http::response(eprocAvancada('tjsp_consulta_avancada_ef.json'))]));

    $r = (new TjspEprocPublicoProvider(eprocAvancadaCaptcha()))
        ->consultar('tjsp-eproc/segundo-grau', ['documento' => '63025530000104']);

    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['acervos'])->toBe(['TJSP' => 3]);
    Http::assertSent(fn (Request $q) => str_starts_with($q->url(), 'https://eproc2g-consulta.tjsp.jus.br/eproc/'));
    Http::assertNotSent(fn (Request $q) => str_starts_with($q->url(), 'https://eproc-consulta.tjsp.jus.br/'));
});

it('sem saída residencial nada sai e não se gasta captcha', function () {
    config()->set('rpa.proxy', ['ativo' => false]);
    config()->set('rpa.proxy_residencial', ['ativo' => false]);
    Http::fake();

    $r = (new TjspEprocPublicoProvider(Mockery::mock(CapSolver::class)))
        ->consultar('tjsp-eproc/primeiro-grau', ['documento' => '63025530000104']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('as fontes só buscam por documento e nunca disputam número', function () {
    foreach ([[new TjspEprocPrimeiroGrauFonte, 'tjsp_eproc_primeiro_grau', 'tjsp-eproc/primeiro-grau', [1]],
        [new TjspEprocSegundoGrauFonte, 'tjsp_eproc_segundo_grau', 'tjsp-eproc/segundo-grau', [2]]] as [$f, $chave, $slug, $graus]) {
        expect($f->chave())->toBe($chave)
            ->and($f->slug())->toBe($slug)
            ->and($f->provider())->toBe('tjsp_eproc')
            ->and($f->grausAtendidos())->toBe($graus)
            ->and($f->tribunaisAtendidos())->toBe(['8.26'])
            ->and($f->sistema())->toBe('eproc')
            ->and($f->aceitaNumeroProcesso())->toBeFalse()
            ->and($f->reconheceNumero('40015986320258260609'))->toBeFalse()
            ->and($f->aceitaPessoa())->toBe(['PF', 'PJ'])
            ->and($f->custoCreditos())->toBe(0.01)
            ->and($f->tetoDaRelacao())->toBe(1000);
    }

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new TjspEprocPrimeiroGrauFonte)->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_eproc_primeiro_grau']);
    expect((new TjspEprocPrimeiroGrauFonte)->pronta())->toBeTrue();

    config()->set('consultas.providers.tjsp_eproc.habilitado', false);
    expect((new TjspEprocPrimeiroGrauFonte)->pronta())->toBeFalse();
});

it('fontes e provider estão registrados, e o roteador por número continua no e-SAJ', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_eproc_primeiro_grau']);

    $chaves = collect(app(FonteRegistry::class)->todas())->map->chave()->all();

    expect($chaves)->toContain('tjsp_eproc_primeiro_grau', 'tjsp_eproc_segundo_grau')
        ->and(app(ProviderResolver::class)->resolver('tjsp_eproc')->nome())->toBe('tjsp_eproc')
        ->and(app(\App\Services\Monitoramento\TribunalRouter::class)->resolver('40015986320258260609', 1)?->chave())
        ->toBe('tjsp_esaj_primeiro_grau');
});

it('está publicada na tela, na busca nacional e na API, na faixa de caminho próprio', function () {
    $chaves = ['tjsp_eproc_primeiro_grau', 'tjsp_eproc_segundo_grau'];
    $catalogo = app(\App\Services\Api\CatalogoApisProprias::class)->todas();

    foreach ($chaves as $chave) {
        expect(config('advocacia.fontes_publicas_liberadas'))->toContain($chave)
            ->and(config('advocacia.grupos.processual.fontes'))->toContain($chave)
            ->and(config("varredura_judicial.fontes.{$chave}.pessoas"))->toBe(['PF', 'PJ'])
            ->and(config('varredura_judicial.pendencias'))->not->toHaveKey($chave)
            ->and(config('planos.ordinarias'))->toContain($chave);
    }
    expect(config('api.provedores_proprios'))->toContain('tjsp_eproc')
        ->and($catalogo)->toHaveKeys(['processos-tjsp-eproc-primeiro-grau', 'processos-tjsp-eproc-segundo-grau']);
});

it('a API é só por CPF/CNPJ, com slug próprio, e está aberta', function () {
    foreach ([[app(EspecificacaoProcessosTjspEprocPrimeiroGrau::class), 'processos-tjsp-eproc-primeiro-grau', 'tjsp_eproc_primeiro_grau'],
        [app(EspecificacaoProcessosTjspEprocSegundoGrau::class), 'processos-tjsp-eproc-segundo-grau', 'tjsp_eproc_segundo_grau']] as [$spec, $slug, $chave]) {
        expect($spec->slug())->toBe($slug)
            ->and($spec->chaveFonte())->toBe($chave)
            ->and($spec->integravel())->toBeTrue()
            ->and(array_column($spec->parametros(), 'nome'))->toBe(['cpf_cnpj']);
    }
});

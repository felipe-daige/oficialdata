<?php

use App\Services\Consultas\Dto\TjtoCertidaoConsultaV1;
use App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte;
use App\Services\Consultas\Providers\TjtoCertidoesProvider;
use App\Services\Consultas\Tjto\CertidaoTjtoDocumento;
use Illuminate\Support\Facades\Http;

function tjtoCertFixture(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/TjtoCertidoes/'.$nome));
}

beforeEach(function () {
    config()->set('consultas.providers.tjto_certidoes.capacidades', [2 => ['civel' => ['PJ' => true]]]);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjto_civel_2g']);
    Http::preventStrayRequests();
});

it('lê os nove títulos oficiais PF e metadados sem inventar abrangência', function () {
    foreach ([1 => ['civel', 'criminal', 'falencia', 'execucao_fiscal', 'geral', 'tutela_curatela'], 2 => ['civel', 'criminal', 'geral']] as $g => $tipos) {
        foreach ($tipos as $tipo) {
            $d = CertidaoTjtoDocumento::texto(tjtoCertFixture("{$tipo}_{$g}g_pf.txt"));
            expect($d->tipo)->toBe($tipo)->and($d->grau)->toBe($g)
                ->and($d->veredito)->toBe('NEGATIVA')->and($d->validadeDias)->toBe(60)
                ->and($d->documento)->toBe('00000000000')->and($d->paraArray()['acervos'])->toBe(['eproc']);
        }
    }
});

it('extrai PDF oficial real e recusa HTML, título desconhecido e corpo positivo sem contrato', function () {
    $pdf = tjtoCertFixture('civel_2g_pj.pdf');
    $txt = tjtoCertFixture('civel_2g_pf.txt');
    expect(CertidaoTjtoDocumento::de($pdf)->codigo)->toBe('965df408')
        ->and(CertidaoTjtoDocumento::de('<html>Negativa</html>')->veredito)->toBeNull()
        ->and(CertidaoTjtoDocumento::texto(str_replace('NÃO CONSTAM', 'CONSTAM', $txt))->veredito)->toBeNull()
        ->and(CertidaoTjtoDocumento::texto(str_replace('AÇÕES E EXECUÇÕES CÍVEIS', 'CERTIDÃO DESCONHECIDA', $txt))->veredito)->toBeNull();
});

it('emite com fallback local, confere PDF e consulta verificador; jar não compartilha cookies', function () {
    $jars = [];
    Http::fake(function ($request, $options) use (&$jars) {
        $jars[] = $options['cookies'];
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);

        return match ($q['acao']) {
            'cj_online' => Http::response(tjtoCertFixture($request->method() === 'GET' ? 'formulario.html' : 'consulta_local.html')),
            'cj_online_off' => Http::response(tjtoCertFixture('emitida.html')),
            'visualizar_pdf_certidao_judicial' => Http::response(tjtoCertFixture('civel_2g_pj.pdf'), 200, ['Content-Type' => 'application/pdf']),
            'cj' => Http::response(tjtoCertFixture('verificada.html')),
        };
    });
    $p = new TjtoCertidoesProvider;
    $params = ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'];
    $a = $p->consultar('tjto-certidoes/2/civel/emitir', $params);
    $b = $p->consultar('tjto-certidoes/2/civel/emitir', $params);
    expect($a->status)->toBe('sucesso')->and($b->status)->toBe('sucesso')->and($a->price)->toBe(0.0)
        ->and($a->raw['data'][0]['verificada'])->toBeTrue()->and($jars[0])->toBe($jars[4])->not->toBe($jars[5]);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'acao=cj_online_off') && $r['txtStrParte'] === $params['nome'] && $r['txtCpfCnpj'] === $params['cnpj'] && $r['competencia'] === '2');
    $fonte = new TjtoCertidaoFonte('civel', 2);
    $bloco = $fonte->normalizar($a->raw)['certidao_tjto_civel_2g'];
    expect($bloco['nada_consta'])->toBeTrue()->and($bloco['emissao_data'])->toBe('07/10/2026')
        ->and($bloco['data_validade'])->toBe('06/12/2026');
});

it('encaminhamento manual não cria protocolo, não decide veredito e é fatal estornável', function () {
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))->push(tjtoCertFixture('consulta_local.html'))->push(tjtoCertFixture('manual.html'));
    $r = (new TjtoCertidoesProvider)->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '29979036000140', 'nome' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL']);
    expect($r->status)->toBe('fatal')->and($r->origemRespondeu)->toBeTrue()->and($r->raw['motivo'])->toBe('REQUERIMENTO_MANUAL')
        ->and($r->raw)->not->toHaveKey('protocolo');
    $bloco = (new TjtoCertidaoFonte('civel', 2))->normalizar($r->raw, $r->status)['certidao_tjto_civel_2g'];
    expect($bloco['nada_consta'])->toBeNull()->and($bloco['status'])->toBe('INDETERMINADO');
    Http::assertSentCount(3);
});

it('recusa PDF de outro alvo, grau ou modalidade antes de conferir sucesso', function ($slug, $params) {
    config()->set('consultas.providers.tjto_certidoes.capacidades.1.civel.PJ', true);
    config()->set('consultas.providers.tjto_certidoes.capacidades.2.criminal.PJ', true);
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))->push(tjtoCertFixture('emitida.html'))->push(tjtoCertFixture('civel_2g_pj.pdf'));
    $r = (new TjtoCertidoesProvider)->consultar($slug, $params);
    expect($r->status)->toBe('fatal')->and($r->raw['motivo'])->toBe('DOCUMENTO_DIVERGENTE');
    Http::assertSentCount(3);
})->with([
    ['tjto-certidoes/2/civel/emitir', ['cnpj' => '29979036000140', 'nome' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL']],
    ['tjto-certidoes/1/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']],
    ['tjto-certidoes/2/criminal/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']],
]);

it('HTML login, vazio ou URL externa não concluem certidão', function ($html) {
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))->push($html);
    $r = (new TjtoCertidoesProvider)->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']);
    expect($r->status)->toBe('retry');
    Http::assertSentCount(2);
})->with(['<html>Login gov.br</html>', '', "window_certidao = window.open('https://example.test/externo_controlador.php?acao=visualizar_pdf_certidao_judicial&idCertidao=965df408', 'tjto_certidao');"]);

it('verificador divergente não autoriza entrega do PDF', function () {
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))->push(tjtoCertFixture('emitida.html'))
        ->push(tjtoCertFixture('civel_2g_pj.pdf'))->push(str_replace('965df408', '12345678', tjtoCertFixture('verificada.html')));
    expect((new TjtoCertidoesProvider)->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'])->status)->toBe('retry');
});

it('gate PF/PJ é independente e custas PJ não se abrem por engano', function () {
    config()->set('consultas.providers.tjto_certidoes.capacidades.1.falencia', ['PF' => true, 'PJ' => true]);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjto_falencia_1g']);
    expect((new TjtoCertidaoFonte('falencia', 1))->aceitaPessoa())->toBe(['PF']);
    $p = new TjtoCertidoesProvider;
    expect($p->consultar('tjto-certidoes/1/falencia/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'])->status)->toBe('fatal')
        ->and($p->consultar('tjto-certidoes/2/civel/emitir', ['cpf' => '00000000000', 'nome' => 'PESSOA DE TESTE'])->status)->toBe('fatal');
    Http::assertNothingSent();
    expect(TjtoCertidaoConsultaV1::de(['cnpj' => '63112970000107'])->valida())->toBeFalse();
});

it('segue somente o redirecionamento medido para a consulta local', function () {
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))
        ->push('', 302, ['Location' => 'externo_controlador.php?acao=cj_online_off&mensagem=S'])
        ->push(tjtoCertFixture('consulta_local.html'))->push(tjtoCertFixture('emitida.html'))
        ->push(tjtoCertFixture('civel_2g_pj.pdf'))->push(tjtoCertFixture('verificada.html'));
    expect((new TjtoCertidoesProvider)->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'])->status)->toBe('sucesso');
    Http::assertSentCount(6);
});

it('redirecionamento externo e timeout não são seguidos nem certificados', function ($location) {
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))->push('', 302, ['Location' => $location]);
    expect((new TjtoCertidoesProvider)->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'])->status)->toBe('retry');
    Http::assertSentCount(2);
})->with(['https://example.test/externo_controlador.php?acao=cj_online_off&mensagem=S', '/login']);

it('as nove chaves registradas têm card, sigla, órgão, modalidade e exemplo real', function () {
    $p = new ReflectionClass(App\Services\Consultas\ResultadoDetalhePresenter::class);
    foreach ([1 => ['civel', 'criminal', 'falencia', 'execucao_fiscal', 'geral', 'tutela_curatela'], 2 => ['civel', 'criminal', 'geral']] as $g => $tipos) {
        foreach ($tipos as $tipo) {
            $key = "certidao_tjto_{$tipo}_{$g}g";
            $f = app(App\Services\Consultas\FonteRegistry::class)->get($key);
            expect($f)->toBeInstanceOf(TjtoCertidaoFonte::class)
                ->and($p->getConstant('ORDEM'))->toContain($key)
                ->and($p->getConstant('SIGLAS'))->toHaveKey($key)
                ->and($p->getConstant('ORGAO'))->toHaveKey($key)
                ->and(config('advocacia.esferas.'.$key))->toBe('estadual')
                ->and(is_file(base_path($f->manifesto()->exemplo)))->toBeTrue();
        }
    }
});

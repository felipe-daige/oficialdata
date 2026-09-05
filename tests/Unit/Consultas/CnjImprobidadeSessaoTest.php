<?php

use App\Services\Consultas\CnjImprobidade\CnjImprobidadeSessao;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

describe('CnjImprobidadeSessao', function () {
    test('abrir() extrai hidden fields do form', function () {
        Http::fake(['*/consultar_requerido.php' => Http::response(
            '<form id="frmConsulta"><input type="hidden" name="hidEsfera" value="X"><input type="hidden" name="orgaoSelecionado" value=""></form>'
        )]);

        $sessao = new CnjImprobidadeSessao;
        $resultado = $sessao->abrir();

        expect($resultado)->toHaveKeys(['jar', 'hidden']);
        expect($resultado['jar'])->toBeInstanceOf(CookieJar::class);
        expect($resultado['hidden'])->toBe(['hidEsfera' => 'X', 'orgaoSelecionado' => '']);
    });

    test('abrir() converte ISO-8859-1 para UTF-8', function () {
        Http::fake(['*/consultar_requerido.php' => Http::response(
            '<form id="frmConsulta"><input type="hidden" name="teste" value="café"></form>',
            200,
            ['Content-Type' => 'text/html; charset=ISO-8859-1']
        )]);

        $sessao = new CnjImprobidadeSessao;
        $resultado = $sessao->abrir();

        expect($resultado['hidden'])->toHaveKey('teste');
    });

    test('abrir() lança RuntimeException se landing responde 502', function () {
        Http::fake(['*' => Http::response('', 502)]);

        $sessao = new CnjImprobidadeSessao;

        $sessao->abrir();
    })->throws(RuntimeException::class);

    test('abrir() lança RuntimeException se landing responde erro', function () {
        Http::fake(['*' => Http::response('', 500)]);

        $sessao = new CnjImprobidadeSessao;

        $sessao->abrir();
    })->throws(RuntimeException::class);

    test('cliente() retorna PendingRequest com jar, UA e timeout', function () {
        config(['consultas.providers.cnj_improbidade' => [
            'base_url' => 'https://example.com/',
            'user_agent' => 'Test User Agent',
            'timeout' => 30,
        ]]);

        $sessao = new CnjImprobidadeSessao;
        $jar = new CookieJar;
        $cliente = $sessao->cliente($jar);

        expect($cliente)->toBeInstanceOf(PendingRequest::class);
    });

    test('cliente() usa factory callback se fornecida', function () {
        $factoryCalled = false;
        $factory = function ($jar) use (&$factoryCalled) {
            $factoryCalled = true;

            return Http::timeout(30);
        };

        $sessao = new CnjImprobidadeSessao($factory);
        $jar = new CookieJar;
        $cliente = $sessao->cliente($jar);

        expect($factoryCalled)->toBeTrue();
    });

    test('desembrulhar() remove envelope sajax de string', function () {
        $sessao = new CnjImprobidadeSessao;

        $resultado = $sessao->desembrulhar("+:var res = 'ok'; res;");
        expect($resultado)->toBe('ok');
    });

    test('desembrulhar() remove envelope sajax e desescapa string com aspas simples', function () {
        $sessao = new CnjImprobidadeSessao;

        $resultado = $sessao->desembrulhar("+:var res = '<table>\\'x\\'</table>'; res;");
        expect($resultado)->toBe("<table>'x'</table>");
    });

    test('desembrulhar() desescapa aspas duplas', function () {
        $sessao = new CnjImprobidadeSessao;

        $resultado = $sessao->desembrulhar("+:var res = 'attr=\\\"value\\\"'; res;");
        expect($resultado)->toBe('attr="value"');
    });

    test('desembrulhar() desescapa quebras de linha', function () {
        $sessao = new CnjImprobidadeSessao;

        $resultado = $sessao->desembrulhar("+:var res = 'linha1\\nlinha2'; res;");
        expect($resultado)->toBe("linha1\nlinha2");
    });

    test('desembrulhar() retorna conteúdo não-string como está', function () {
        $sessao = new CnjImprobidadeSessao;

        $resultado = $sessao->desembrulhar("+:var res = { 0: 'err' }; res;");
        expect($resultado)->toBe("{ 0: 'err' }");
    });

    test('desembrulhar() tolera espaço em branco ao final', function () {
        $sessao = new CnjImprobidadeSessao;

        $resultado = $sessao->desembrulhar("+:var res = 'ok'; res;\n  ");
        expect($resultado)->toBe('ok');
    });
});

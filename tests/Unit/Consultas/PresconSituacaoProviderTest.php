<?php

use App\Services\Consultas\Providers\PresconSituacaoProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Situação fiscal do imóvel em Itapecerica da Serra (Prescon, Oracle APEX), por HTTP. Páginas REAIS
 * colhidas em 07/12/2026, com nome, CPF e endereço do dono trocados por valores fictícios.
 */
function paginaPrescon(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/Prescon/{$arquivo}"));
}

function fakePrescon(string $posLogin = 'iptu.html', string|int $divida = 'divida-sem.html'): void
{
    Http::fake(function (Request $request) use ($posLogin, $divida) {
        $url = $request->url();
        if ($request->method() === 'POST' && str_contains($url, 'wwv_flow.accept')) {
            return Http::response(paginaPrescon($posLogin), 200);
        }
        if (str_contains($url, 'f?p=1679:25:')) {
            return is_int($divida) ? Http::response('', $divida) : Http::response(paginaPrescon($divida), 200);
        }
        if (str_contains($url, 'f?p=1679:3:')) {
            return Http::response(paginaPrescon('login.html'), 200);
        }

        return Http::response(paginaPrescon('inicio.html'), 200);
    });
}

function paramsPrescon(string $inscricao = '22212.22.73.0001.00.000'): array
{
    return [
        'inscricao' => $inscricao,
        'base_url' => 'https://itapecericadaserra.presconinformatica.com.br/ords/pmis/',
        'app' => '1679',
        'municipio' => 'Itapecerica da Serra',
        'uf' => 'SP',
    ];
}

it('lê o IPTU em aberto e a dívida ativa vazia', function () {
    fakePrescon();

    $resp = (new PresconSituacaoProvider)->consultar('x', paramsPrescon());

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->raw['iptu_em_aberto'])->toBe([
            ['exercicio' => '2026', 'tributo' => '406 - IPTU', 'total' => 13627.38],
        ])
        ->and($resp->raw['total_iptu'])->toBe(13627.38)
        ->and($resp->raw['divida_ativa'])->toBe([])
        ->and($resp->raw['total_divida'])->toBe(0.0)
        ->and($resp->raw['tem_debito'])->toBeTrue()
        ->and($resp->raw['inscricao'])->toBe('22212.22.73.0001.00.000');
});

it('envia a inscrição mascarada e o tipo de inscrição que a página não carrega', function (string $digitada) {
    fakePrescon();

    (new PresconSituacaoProvider)->consultar('x', paramsPrescon($digitada));

    Http::assertSent(function (Request $r) {
        if ($r->method() !== 'POST') {
            return false;
        }
        $json = json_decode((string) ($r->data()['p_json'] ?? ''), true);
        $itens = collect($json['pageItems']['itemsToSubmit'] ?? [])->pluck('v', 'n');

        return ($r->data()['p_request'] ?? null) === 'LOGIN'
            && $itens['P101_TIPO_INSCRICAO'] === 'I'
            && $itens['P101_IMOB_ID'] === '22212.22.73.0001.00.000'
            && ($json['salt'] ?? '') !== ''
            && ($json['pageItems']['protected'] ?? '') !== '';
    });
})->with(['22212.22.73.0001.00.000', '222122273000100000', '22212 22 73 0001 00 000']);

it('inscrição que a prefeitura não reconhece é nao_encontrado', function () {
    fakePrescon(posLogin: 'login-invalida.html');

    $resp = (new PresconSituacaoProvider)->consultar('x', paramsPrescon('99999.99.99.9999.99.999'));

    expect($resp->status)->toBe('nao_encontrado')
        ->and($resp->mensagem)->toContain('inscrição');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'f?p=1679:25:'));
});

it('inscrição fora do formato de Itapecerica não chama a prefeitura', function () {
    Http::fake();

    $resp = (new PresconSituacaoProvider)->consultar('x', paramsPrescon('123'));

    expect($resp->status)->toBe('nao_encontrado');
    Http::assertNothingSent();
});

it('dívida ativa fora do ar é retry, nunca "sem débitos"', function () {
    fakePrescon(divida: 500);

    $resp = (new PresconSituacaoProvider)->consultar('x', paramsPrescon());

    expect($resp->status)->toBe('retry')
        ->and($resp->raw)->not->toHaveKey('tem_debito');
});

it('página de dívida ativa em formato desconhecido é retry', function () {
    fakePrescon(divida: 'login.html');

    $resp = (new PresconSituacaoProvider)->consultar('x', paramsPrescon());

    expect($resp->status)->toBe('retry');
});

it('nome, CPF e endereço do dono nunca saem do driver', function () {
    fakePrescon();

    $resp = (new PresconSituacaoProvider)->consultar('x', paramsPrescon());
    $tudo = json_encode([$resp->raw, $resp->mensagem], JSON_UNESCAPED_UNICODE);

    expect($tudo)->not->toContain('PROPRIETARIO EXEMPLO')
        ->not->toContain('000.000.000-00')
        ->not->toContain('RUA EXEMPLO');
});

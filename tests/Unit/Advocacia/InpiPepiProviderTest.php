<?php

use App\Services\Consultas\Fontes\Advocacia\InpiMarcasTitularFonte;
use App\Services\Consultas\Inpi\PepiParser;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\InpiPepiProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Caminho próprio da `inpi_marcas_titular`: a busca pública do pePI. As páginas são as REAIS,
 * em bytes (ISO-8859-1), colhidas em 2026-09-30 (docs/provedores/inpi/inpi-marcas-titular.md): os
 * dois titulares do CNPJ da Petrobras, a 1ª página de processos de um deles (1.022, 52 páginas) e
 * a resposta de documento sem titular.
 */
function paginaInpi(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/Inpi/{$arquivo}"));
}

/** Login → busca de titulares (POST) → marcas de cada titular (GET `searchMarca`). */
function fakePepi(string $titulares, ?callable $marcas = null): void
{
    Http::fake(function (Request $r) use ($titulares, $marcas) {
        if (str_contains($r->url(), 'LoginController')) {
            return Http::response('<html>login</html>', 200);
        }
        if ($r->method() === 'POST') {
            return Http::response(paginaInpi($titulares), 200);
        }

        return $marcas !== null ? $marcas($r) : Http::response(paginaInpi('marcas-titular-pos0-pagina1.html'), 200);
    });
}

beforeEach(function () {
    config()->set('consultas.providers.inpi_pepi.base_url', 'https://inpi.test/pePI');
    config()->set('advocacia.fontes_publicas_liberadas', ['inpi_marcas_titular']);
});

it('parser: os dois titulares do mesmo CNPJ, na ordem e com o índice da origem', function () {
    $parser = new PepiParser;

    expect($parser->titulares($parser->decodificar(paginaInpi('titulares-cnpj-petrobras.html'))))->toBe([
        ['pos' => 0, 'nome' => 'PETRÓLEO BRASILEIRO S.A. - PETROBRAS'],
        ['pos' => 1, 'nome' => 'PETRÓLEO BRASILEIRO S.A. - PETROBRÁS'],
    ])
        ->and($parser->titulares($parser->decodificar(paginaInpi('titular-nao-encontrado.html'))))->toBe([])
        ->and($parser->titulares('<html>fora do ar</html>'))->toBeNull();
});

it('parser: a página de processos sai no formato processos[] da revenda', function () {
    $parser = new PepiParser;
    $pagina = $parser->processos($parser->decodificar(paginaInpi('marcas-titular-pos0-pagina1.html')));

    expect($pagina['total'])->toBe(1022)
        ->and($pagina['pagina_atual'])->toBe(1)
        ->and($pagina['total_paginas'])->toBe(52)
        ->and($pagina['processos'])->toHaveCount(20)
        ->and($pagina['processos'][2])->toBe([
            'numero' => '200065254',
            'prioridade' => '17/06/1958',
            'tipo' => 'Marca Mista',
            'marca' => 'PETROBRAS',
            'registro' => 'Marca Registrada',
            'situacao' => 'Registro de marca em vigor',
            'titular' => 'PETRÓLEO BRASILEIRO S.A. - PETROBRÁS',
            'classe' => 'NCL(8) 05',
        ]);
});

/**
 * 🔴 `pos=0` e `pos=1` devolvem a MESMA relação (medido ao vivo: 1.022 e os mesmos números): a
 * lista é do documento. A 1ª versão abria cada titular e somava — anunciou 2.044.
 */
it('provider: abre só o 1º titular — a lista é do documento, somar dobraria o acervo', function () {
    fakePepi('titulares-cnpj-petrobras.html');

    $resp = (new InpiPepiProvider)->consultar('inpi/marcas-titular', ['cnpj' => '33000167000101']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->price)->toBe(0.0)
        ->and($resp->billable)->toBeFalse()
        ->and($resp->origemRespondeu)->toBeTrue()
        ->and($resp->raw['data'][0]['processos'])->toHaveCount(20)
        ->and($resp->raw['data'][0]['processos_total'])->toBe(1022)
        ->and($resp->raw['data'][0]['total_paginas'])->toBe(52)
        ->and($resp->raw['data'][0]['titulares'])->toHaveCount(2)
        ->and($resp->paginas)->toHaveCount(2);

    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['cpf_cgc_numINPI'] === '33000167000101' && $r['tipoPesquisa'] === 'BY_CNPJ_NOME');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'pos=0'));
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'pos=1'));
});

it('provider: sem titular é nada consta, com a tela da busca como evidência', function () {
    fakePepi('titular-nao-encontrado.html');

    $resp = (new InpiPepiProvider)->consultar('x', ['cpf' => '111.444.777-35']);

    expect($resp->status)->toBe('nao_encontrado')
        ->and($resp->raw['code'])->toBe(612)
        ->and($resp->paginas)->toHaveCount(1);
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['cpf_cgc_numINPI'] === '11144477735');
});

it('provider: busca não reconhecida é retry', function () {
    Http::fake(fn () => Http::response('<html>manutenção</html>', 200));

    expect((new InpiPepiProvider)->consultar('x', ['cnpj' => '33000167000101'])->status)->toBe('retry');
});

it('provider: titular listado cujos processos não abrem é retry, nunca nada consta', function () {
    fakePepi('titulares-cnpj-petrobras.html', fn () => Http::response('', 500));

    expect((new InpiPepiProvider)->consultar('x', ['cnpj' => '33000167000101'])->status)->toBe('retry');
});

it('provider: origem fora do ar é retry; documento inválido é fatal sem sair para a rede', function () {
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));
    expect((new InpiPepiProvider)->consultar('x', ['cnpj' => '33000167000101'])->status)->toBe('retry');

    Http::fake();
    $resp = (new InpiPepiProvider)->consultar('x', ['cnpj' => '123']);
    expect($resp->status)->toBe('fatal')->and($resp->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('contrato: a saída passa pelo normalizar() da fonte sem ramo novo', function () {
    fakePepi('titulares-cnpj-petrobras.html');
    $fonte = new InpiMarcasTitularFonte;

    $resp = (new InpiPepiProvider)->consultar($fonte->slug(), ['cnpj' => '33000167000101']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['inpi_marcas_titular'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_registros'])->toBe(1022)
        ->and($bloco['registros'])->toHaveCount(20)
        ->and($bloco['registros'][0]['marca'])->toBe('ISOVOLT PETROBRÁS')
        ->and($bloco['tem_mais_paginas'])->toBeTrue()
        // Sem `site_receipt`: vazio, e o job gera o comprovante nosso (`empty()` no job).
        ->and($bloco['comprovante'] ?? null)->toBeNull();
});

it('contrato: sem titular vira Negativa', function () {
    fakePepi('titular-nao-encontrado.html');
    $fonte = new InpiMarcasTitularFonte;

    $resp = (new InpiPepiProvider)->consultar($fonte->slug(), ['cnpj' => '11222333000181']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['inpi_marcas_titular'];

    expect($bloco['status'])->toBe('Negativa');
});

it('troca por env: provider e gate seguem a chave, sem token da revenda', function () {
    config()->set('consultas.infosimples_ativo', false);

    config()->set('consultas.inpi_marcas_titular_provider', 'infosimples');
    expect((new InpiMarcasTitularFonte)->pronta())->toBeFalse();

    config()->set('consultas.inpi_marcas_titular_provider', 'inpi_pepi');
    expect((new InpiMarcasTitularFonte)->provider())->toBe('inpi_pepi')
        ->and((new InpiMarcasTitularFonte)->pronta())->toBeTrue()
        ->and(app(ProviderResolver::class)->resolver('inpi_pepi')->nome())->toBe('inpi_pepi');
});

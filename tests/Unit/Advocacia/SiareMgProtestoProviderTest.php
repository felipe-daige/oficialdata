<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\SefazMgProtestoFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Providers\SiareMgProtestoProvider;
use Illuminate\Support\Facades\Http;

/**
 * Caminho próprio da `sefaz_mg_protesto`: a consulta pública de protesto do SIARE (SEF/MG). As
 * três páginas são as REAIS, em bytes ISO-8859-1, colhidas em 2026-10-01: o formulário, um CNPJ
 * sem PTA e um com 5 PTAs. Os blobs Java serializados dos checkboxes (que carregam e-mail,
 * telefone e CPF de terceiros) saíram como `SERIALIZADO_REMOVIDO`.
 */
function paginaSiareMg(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/SiareMg/{$arquivo}"));
}

function fakeSiareMg(string $resultado): void
{
    Http::fake([
        '*CONSULTA_001?ACAO=VISUALIZAR' => Http::response(paginaSiareMg('formulario.html'), 200),
        '*CONSULTA_001' => Http::response(paginaSiareMg($resultado), 200),
    ]);
}

beforeEach(function () {
    config()->set('consultas.providers.siare_mg.base_url', 'https://siare.test/sol/ctrl/SOL/DIVATIV/CONSULTA_001');
    config()->set('advocacia.fontes_publicas_liberadas', ['sefaz_mg_protesto']);
});

it('provider: CNPJ com PTAs vira sucesso com a relação inteira, R$ 0 e a página para o comprovante', function () {
    fakeSiareMg('protesto-positivo-5.html');

    $resp = (new SiareMgProtestoProvider)->consultar('sefaz/mg/protesto', ['cnpj' => '52693827000121']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->price)->toBe(0.0)
        ->and($resp->billable)->toBeFalse()
        ->and($resp->origemRespondeu)->toBeTrue()
        ->and($resp->raw['data'][0]['total'])->toBe(5)
        ->and($resp->raw['data'][0]['nome'])->toBe('RAZERA AGRICOLA LTDA')
        ->and($resp->raw['data'][0]['lista_protestos'])->toHaveCount(5)
        ->and($resp->raw['data'][0]['lista_protestos'][0])->toBe([
            'pta' => '58.000013492-54',
            'tipo_tributo' => 'TAXA JUDICIARIA',
            'responsabilidade' => 'Sujeito passivo principal',
        ])
        ->and($resp->raw['data'][0]['lista_protestos'][2]['tipo_tributo'])->toBe('CUSTAS JUDICIAIS')
        ->and($resp->paginas)->toHaveCount(1);
});

it('provider: o POST leva o tipo de identificação lido do formulário e o documento formatado', function () {
    fakeSiareMg('protesto-negativo.html');

    (new SiareMgProtestoProvider)->consultar('x', ['cnpj' => '43952304000161']);

    Http::assertSent(function ($r) {
        if ($r->method() !== 'POST') {
            return false;
        }
        $corpo = $r->data();

        return $corpo['ACAO'] === 'PESQUISAR'
            && $corpo['numeroIdentificacao'] === '43.952.304/0001-61'
            // O value da <option> CNPJ é um objeto Java serializado: só serve o lido da página.
            && str_starts_with($corpo['identificacao'], 'rO0AB')
            && str_contains(base64_decode($corpo['identificacao']), 'TipoIdentificacao');
    });
});

it('provider: CPF usa a opção CPF e a máscara de CPF', function () {
    fakeSiareMg('protesto-negativo.html');

    (new SiareMgProtestoProvider)->consultar('x', ['cpf' => '11144477735']);

    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->data()['numeroIdentificacao'] === '111.444.777-35');
});

it('provider: "não retornou nenhum PTA" é nada consta (612), com a página como evidência', function () {
    fakeSiareMg('protesto-negativo.html');

    $resp = (new SiareMgProtestoProvider)->consultar('x', ['cnpj' => '43952304000161']);

    expect($resp->status)->toBe('nao_encontrado')
        ->and($resp->raw['code'])->toBe(612)
        ->and($resp->billable)->toBeFalse()
        ->and($resp->paginas)->toHaveCount(1);
});

it('provider: página que não se reconhece é retry, nunca nada consta', function () {
    Http::fake([
        '*CONSULTA_001?ACAO=VISUALIZAR' => Http::response(paginaSiareMg('formulario.html'), 200),
        '*CONSULTA_001' => Http::response('<html><body>Erro de ambiente do Framework</body></html>', 200),
    ]);

    expect((new SiareMgProtestoProvider)->consultar('x', ['cnpj' => '43952304000161'])->status)->toBe('retry');
});

it('provider: formulário sem a opção do tipo é retry', function () {
    Http::fake(['*' => Http::response('<html>manutenção</html>', 200)]);

    expect((new SiareMgProtestoProvider)->consultar('x', ['cnpj' => '43952304000161'])->status)->toBe('retry');
});

it('provider: origem fora do ar é retry', function () {
    Http::fake(['*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

    expect((new SiareMgProtestoProvider)->consultar('x', ['cnpj' => '43952304000161'])->status)->toBe('retry');
});

it('provider: documento inválido é fatal sem cobrança e não sai para a rede', function () {
    Http::fake();

    $resp = (new SiareMgProtestoProvider)->consultar('x', ['cnpj' => '123']);

    expect($resp->status)->toBe('fatal')->and($resp->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('contrato: a saída do provider passa pelo normalizar() da fonte sem ramo novo', function () {
    fakeSiareMg('protesto-positivo-5.html');
    $fonte = new SefazMgProtestoFonte;

    $resp = (new SiareMgProtestoProvider)->consultar($fonte->slug(), ['cnpj' => '52693827000121']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['sefaz_mg_protesto'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_registros'])->toBe(5)
        ->and($bloco['registros'][0])->toBe([
            'pta' => '58.000013492-54',
            'tipo_tributo' => 'TAXA JUDICIARIA',
            'responsabilidade' => 'Sujeito passivo principal',
        ]);
});

it('contrato: o nada consta vira Negativa', function () {
    fakeSiareMg('protesto-negativo.html');
    $fonte = new SefazMgProtestoFonte;

    $resp = (new SiareMgProtestoProvider)->consultar($fonte->slug(), ['cnpj' => '43952304000161']);
    $bloco = $fonte->normalizar($resp->raw, $resp->status)['sefaz_mg_protesto'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['total_registros'])->toBe(0);
});

it('troca por env: provider e gate seguem a chave, sem token da revenda', function () {
    config()->set('consultas.infosimples_ativo', false);

    config()->set('consultas.sefaz_mg_protesto_provider', 'infosimples');
    expect((new SefazMgProtestoFonte)->provider())->toBe('infosimples')
        ->and((new SefazMgProtestoFonte)->pronta())->toBeFalse();

    config()->set('consultas.sefaz_mg_protesto_provider', 'siare_mg');
    expect((new SefazMgProtestoFonte)->provider())->toBe('siare_mg')
        ->and((new SefazMgProtestoFonte)->pronta())->toBeTrue()
        ->and(app(ProviderResolver::class)->resolver('siare_mg')->nome())->toBe('siare_mg');

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new SefazMgProtestoFonte)->pronta())->toBeFalse();
});

it('registry: a chave da fonte não muda com o caminho', function () {
    config()->set('consultas.sefaz_mg_protesto_provider', 'siare_mg');

    expect(app(FonteRegistry::class)->get('sefaz_mg_protesto'))->toBeInstanceOf(SefazMgProtestoFonte::class);
});

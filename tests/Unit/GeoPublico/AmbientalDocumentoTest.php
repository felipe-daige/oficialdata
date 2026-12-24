<?php

use App\Services\Consultas\Fontes\Advocacia\AmbientalDocumentoFonte;
use App\Services\Consultas\Providers\GeoPublicoProvider;
use Illuminate\Support\Facades\Http;

uses(Tests\TestCase::class);

function retornoAmbiental(string $arquivo): array
{
    return json_decode(file_get_contents(base_path("tests/Fixtures/GeoPublico/$arquivo.json")), true, flags: JSON_THROW_ON_ERROR);
}

function consultarAmbiental(string $documento, ?string $abrangencia = null, string $statusEsperado = 'sucesso'): array
{
    $fonte = new AmbientalDocumentoFonte;
    $provider = new GeoPublicoProvider;
    $resposta = $provider->consultar($fonte->slug(), $fonte->params(['cnpj_abrangencia' => $abrangencia, 'documento' => $documento, 'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ']));
    expect($resposta->status)->toBe($statusEsperado)->and($resposta->billable)->toBeFalse()->and($resposta->price)->toBe(0.0);

    return $fonte->normalizar($resposta->raw, $resposta->status)[$fonte->chave()];
}

beforeEach(function () {
    Http::preventStrayRequests();
});

it('consulta a raiz da SLC por padrão e separa a filial quando solicitado', function () {
    $amostra = retornoAmbiental('slc');
    foreach (['89096457901', '12890964570001', '89096457001', ''] as $outro) {
        $feicao = $amostra['features'][0];
        $feicao['attributes']['cpf_cnpj_embargado'] = $outro;
        $amostra['features'][] = $feicao;
    }
    $amostra['features'][0]['attributes']['cpf_cnpj_embargado'] = '89.096.457/0001-55';
    Http::fake(['*adm_embargos*' => Http::response($amostra), '*' => Http::response(['features' => []])]);
    $raiz = consultarAmbiental('89.096.457/0025-22');
    $filial = consultarAmbiental('89096457002522', 'estabelecimento');
    expect($raiz['busca'])->toBe('Todos os estabelecimentos da raiz 89.096.457')
        ->and($raiz['resumo']['embargos'])->toBe(2)
        ->and($raiz['resumo']['estabelecimentos'])->toBe(2)
        ->and($raiz['resumo']['area_embargada_ha'])->toBeGreaterThan(1200)
        ->and($raiz['registros'][1]['municipio'])->toBe('Balsas')
        ->and($raiz['registros'][1]['estabelecimento'])->toBe('matriz')
        ->and($raiz['registros'][1]['cnpj'])->toBe('89.096.457/0001-55')
        ->and($raiz['resumo']['mais_recente']['data'])->toBe('2026-11-25')
        ->and($filial['busca'])->toBe('Só o CNPJ 89.096.457/0025-22')
        ->and($filial['resumo']['embargos'])->toBe(1)
        ->and($filial['registros'][0]['municipio'])->toBe('Jaborandi')
        ->and($filial['registros'][0]['estabelecimento'])->toBe('filial')
        ->and($filial['registros'][0]['cnpj'])->toBe('89.096.457/0025-22')
        ->and((new AmbientalDocumentoFonte)->fichasComprovante($raiz))->toHaveCount(3);
    Http::assertSent(fn ($r) => str_contains($r['where'] ?? '', "LIKE '89096457%'") && str_contains($r['where'], "LIKE '89.096.457%'"));
    Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), "strStartsWith(cpf_cnpj,'89096457')=true"));
});

it('separa a chave de reuso por abrangência, com opção desconhecida igual à raiz e CPF exato', function () {
    $fonte = new AmbientalDocumentoFonte;
    $pj = ['cnpj' => '89096457002522', 'tipo_pessoa' => 'PJ'];
    $pf = ['cpf' => '12345678901', 'tipo_pessoa' => 'PF'];
    expect($fonte->params($pj))->toBe($pjSemTipo = ['cnpj' => '89096457002522', 'cnpj_abrangencia' => 'raiz'])
        ->and($fonte->params($pj + ['cnpj_abrangencia' => 'outro']))->toBe($pjSemTipo)
        ->and($fonte->params($pj + ['cnpj_abrangencia' => 'estabelecimento']))->not->toBe($pjSemTipo)
        ->and($fonte->params($pf + ['cnpj_abrangencia' => 'raiz']))->toBe(['cpf' => '12345678901']);
});

it('junta os órgãos, soma só embargos e reconhece documento pontuado', function () {
    $doc = '12345678901';
    $dados = retornoAmbiental('ic');
    $dados['features'][0]['properties'] += ['cpf_cnpj' => '123.456.789-01', 'processo' => 'teste'];
    $dados['features'][0]['properties']['area'] = 2.5;
    $auto = retornoAmbiental('auto');
    $auto['exceededTransferLimit'] = false;
    $auto['features'][0]['attributes']['cpf_cnpj_infrator'] = $doc;
    $auto['features'][0]['attributes']['qt_area'] = 50;
    Http::fake(['*adm_auto*' => Http::response($auto), '*ICMBio*' => Http::response($dados), '*' => Http::response(['features' => []])]);
    $bloco = consultarAmbiental($doc);
    expect($bloco['resumo']['area_embargada_ha'])->toBe(2.5)
        ->and($bloco['resumo']['autos'])->toBe(1)
        ->and($bloco['resumo']['embargos'])->toBe(1)
        ->and($bloco['registros'][0]['orgao'])->toBe('ICMBio')
        ->and($bloco['registros'][1]['valor'])->toEqual(107);
});

it('só anuncia ausência com três bases vazias', function () {
    Http::fake(['*' => Http::response(['features' => []])]);
    $bloco = consultarAmbiental('12345678901');
    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['parcial'])->toBeFalse()
        ->and($bloco['mensagem'])->toBe('Nenhum embargo ou auto encontrado nas bases abertas do Ibama e do ICMBio');
    Http::assertSentCount(3);
});

it('preserva o sucesso parcial quando uma base falta e há registros', function ($padrao, $rotulo) {
    Http::fake([
        $padrao => Http::response('<ServiceExceptionReport/>'),
        '*adm_embargos*' => Http::response(retornoAmbiental('slc')),
        '*' => Http::response(['features' => []]),
    ]);
    $bloco = consultarAmbiental('89096457000155');
    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['status'])->toBe('SUCESSO')
        ->and($bloco['parcial'])->toBeTrue()
        ->and($bloco['indisponiveis'])->toBe([$rotulo])
        ->and($bloco['mensagem'])->toBe("Encontrados 2 embargo(s) e 0 auto(s) nas bases que responderam. Sem resposta de $rotulo: pode haver mais.")
        ->and($bloco['registros'])->toHaveCount(2);
})->with([['*ICMBio*', 'Embargos do ICMBio'], ['*adm_auto*', 'Autos de infração do Ibama']]);

it('mantém indeterminado quando uma base falta e as demais voltam vazias', function () {
    Http::fake([
        '*adm_embargos*' => Http::response('<ServiceExceptionReport/>'),
        '*' => Http::response(['features' => []]),
    ]);
    $bloco = consultarAmbiental('89096457000155', statusEsperado: 'indeterminado');
    expect($bloco['status_consulta'])->toBe('INDETERMINADO')
        ->and($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['mensagem'])->toContain('Embargos do Ibama')->not->toContain('Nenhum')
        ->and($bloco['indisponiveis'])->toBe(['Embargos do Ibama'])
        ->and($bloco['registros'])->toBe([]);
});

it('abre depois da prova real e recusa documento inválido sem disparar consulta', function () {
    Http::fake();
    $fonte = new AmbientalDocumentoFonte;
    $r = (new GeoPublicoProvider)->consultar($fonte->slug(), ['cpf' => "1' OR '1'='1"]);
    expect($fonte->pronta())->toBeTrue()->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('recusa ausência de consulta como ausência de autuações', function () {
    Http::fake(['*' => Http::response('<html>Indisponível</html>', 503)]);
    $bloco = consultarAmbiental('12345678901', 'raiz', 'indeterminado');
    expect($bloco['status_consulta'])->toBe('INDETERMINADO')
        ->and($bloco['indisponiveis'])->toHaveCount(3)
        ->and($bloco['mensagem'])->not->toContain('Nenhum')
        ->and(array_column((new AmbientalDocumentoFonte)->fichasComprovante($bloco), 'meta'))->toBe(array_fill(0, 3, 'Base indisponível'));
    Http::assertSentCount(3);
});

it('consulta CPF por igualdade nas três bases mesmo com opção de raiz', function () {
    Http::fake(['*' => Http::response(['features' => []])]);
    $bloco = consultarAmbiental('12345678901', 'raiz');
    expect($bloco['busca'])->toBe('CPF informado');
    Http::assertSentCount(3);
    foreach (Http::recorded() as [$request]) {
        $filtro = $request['where'] ?? urldecode($request->url());
        expect($filtro)->toContain('12345678901', '123.456.789-01')->not->toContain('LIKE');
    }
});

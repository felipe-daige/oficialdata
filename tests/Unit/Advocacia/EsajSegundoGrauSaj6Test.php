<?php

use App\Services\Consultas\Fontes\Advocacia\TjacEsajSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjamEsajSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjceEsajSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmsEsajPrimeiroGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Http;

/**
 * 2º grau do e-SAJ nos portais SAJ6 — contrato MEDIDO em 2026-09-02, via proxy BR, sem captcha.
 *
 * Existe porque o veto anterior ("o `cposg` destes tribunais devolve 503/404") errou DUAS coisas,
 * e as duas voltariam calado:
 *
 *   1. **O caminho.** O SAJ6 renomeou: `cposg5` no TJAL/TJCE/TJAC/TJMS, `cposgcr` no TJAM. O 503
 *      e o 404 eram verdadeiros — do endereço da geração anterior.
 *   2. **O eixo.** A medição buscou por NÚMERO. Estes acervos respondem por DOCUMENTO: 1.857 ·
 *      783 · 456 · 431 · 10 processos num só CNPJ.
 *
 * E há uma terceira armadilha, que é NOSSA e é silenciosa: o conjunto de campos do formulário
 * era escolhido comparando o CAMINHO com a string `'cposg'`. Com `cposg5`, essa comparação vira
 * `false`, o 1º grau manda os campos dele ao 2º e o portal devolve o FORMULÁRIO com `200` — que o
 * parser lê como "nada consta". Num produto de prazo, é assim que se perde intimação. Por isso os
 * testes abaixo afirmam sobre os CAMPOS ENVIADOS, não só sobre o resultado.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', [
        'tjac_esaj_segundo_grau', 'tjce_esaj_segundo_grau', 'tjam_esaj_segundo_grau',
    ]);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('consultas.providers.esaj.max_fichas', 25);
    config()->set('consultas.providers.esaj.portais.tjac', [
        'url' => 'https://tjac.test', 'cadernos' => ['segundo-grau' => 'cposg5'],
    ]);
    config()->set('consultas.providers.esaj.portais.tjce', [
        'url' => 'https://tjce.test', 'cadernos' => ['segundo-grau' => 'cposg5'],
    ]);
    config()->set('consultas.providers.esaj.portais.tjam', [
        'url' => 'https://tjam.test', 'cadernos' => ['segundo-grau' => 'cposgcr'],
    ]);
});

function saj6Fixture(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Esaj/{$nome}.html"));
}

// ------------------------------------------------------------------ caminho

it('usa o caminho que a config declara, e não o cpopg/cposg presumido', function () {
    Http::fake(['*' => Http::response(saj6Fixture('tjce_cposg5_relacao_documento'))]);

    app(EsajProvider::class)->consultar('esaj/tjce/segundo-grau', ['documento' => '02558157000162']);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/cposg5/search.do'));
});

it('usa cposgcr no TJAM, que não tem portal SAJ6 e ficou no caminho do Colégio Recursal', function () {
    Http::fake(['*' => Http::response(saj6Fixture('tjce_cposg5_relacao_documento'))]);

    app(EsajProvider::class)->consultar('esaj/tjam/segundo-grau', ['documento' => '02558157000162']);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/cposgcr/search.do'));
});

it('cai no cpopg/cposg quando o tribunal não declara caderno', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', 'https://tjsp.test');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    Http::fake(['*' => Http::response(saj6Fixture('tjsp_cpopg_sem_resultado'))]);

    app(EsajProvider::class)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '02558157000162']);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/cpopg/search.do'));
});

it('ignora caderno com barra, que viraria path traversal na montagem da URL', function () {
    config()->set('consultas.providers.esaj.portais.tjce.cadernos.segundo-grau', '../../etc');
    Http::fake(['*' => Http::response(saj6Fixture('tjce_cposg5_relacao_documento'))]);

    app(EsajProvider::class)->consultar('esaj/tjce/segundo-grau', ['documento' => '02558157000162']);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/cposg/search.do'));
});

// ------------------------------------------------------------------ campos

it('manda os campos do 2º GRAU mesmo com o caminho renomeado para cposg5', function () {
    Http::fake(['*' => Http::response(saj6Fixture('tjce_cposg5_relacao_documento'))]);

    app(EsajProvider::class)->consultar('esaj/tjce/segundo-grau', ['documento' => '02558157000162']);

    // 🔴 O coração deste arquivo. Enquanto o teste era o caminho (`=== 'cposg'`), `cposg5` caía
    // no ramo do 1º grau e o portal devolvia o formulário com `200`.
    Http::assertSent(function ($r) {
        $url = $r->url();

        return str_contains($url, 'dePesquisa=02558157000162')
            && str_contains($url, 'localPesquisa.cdLocal=-1')
            && ! str_contains($url, 'dadosConsulta.valorConsulta=');
    });
});

it('manda os campos do 1º grau no 1º grau, sem contaminar', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', 'https://tjsp.test');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    Http::fake(['*' => Http::response(saj6Fixture('tjsp_cpopg_sem_resultado'))]);

    app(EsajProvider::class)->consultar('esaj/tjsp/primeiro-grau', ['documento' => '02558157000162']);

    Http::assertSent(fn ($r) => str_contains($r->url(), 'dadosConsulta.valorConsulta=02558157000162')
        && ! str_contains($r->url(), 'localPesquisa.cdLocal'));
});

// ------------------------------------------------------------------ relação por número

it('abre as fichas quando UM número devolve mais de um recurso, em vez de dizer que não entendeu', function () {
    // HTML real do TJAC: `0700728-77.2020.8.01.0007` responde "2 Processos encontrados" — dois
    // recursos do MESMO processo no 2º grau. Antes disto o desfecho era `retry` com "não
    // respondeu num formato reconhecido": a origem tinha respondido certo.
    Http::fake(['*' => Http::response(saj6Fixture('tjac_cposg5_relacao_por_numero'))]);

    $r = app(EsajProvider::class)->consultar('esaj/tjac/segundo-grau', [
        'processo' => '0700728-77.2020.8.01.0007',
    ]);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(2)
        ->and($r->raw['data'][0]['processos'])->toHaveCount(2);
});

// ------------------------------------------------------------------ contrato das fontes

it('declara busca por documento no 2º grau — o inverso do TJSP, e é medição', function () {
    // `TjspEsajSegundoGrauFonte` devolve `false` porque o `cposg` de lá respondeu "Não existem
    // informações" a um CNPJ com 1.000 processos no 1º grau. Aquilo é o TJSP, não a família.
    expect((new TjceEsajSegundoGrauFonte)->aceitaBuscaPorDocumento())->toBeTrue()
        ->and((new TjacEsajSegundoGrauFonte)->aceitaBuscaPorDocumento())->toBeTrue()
        ->and((new TjamEsajSegundoGrauFonte)->aceitaBuscaPorDocumento())->toBeTrue()
        ->and((new TjceEsajSegundoGrauFonte)->grausAtendidos())->toBe([2]);
});

it('mantém o 1º grau do TJMS desligado mesmo com a família liberada', function () {
    // A trava é dupla de propósito: o gesto natural de quem abre tribunais em série é adicionar a
    // chave em `fontes_publicas_liberadas`. Sozinho, isso NÃO pode acender uma fonte cujo captcha
    // não está plugado — ela responderia o formulário, e formulário é "nada consta" para o parser.
    config()->set('advocacia.fontes_publicas_liberadas', ['tjms_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjms', [
        'url' => 'https://tjms.test',
        'captcha_pronto' => false,
        'cadernos' => ['primeiro-grau' => 'cpopg5'],
    ]);

    expect((new TjmsEsajPrimeiroGrauFonte)->pronta())->toBeFalse();

    config()->set('consultas.providers.esaj.portais.tjms.captcha_pronto', true);

    expect((new TjmsEsajPrimeiroGrauFonte)->pronta())->toBeTrue();
});

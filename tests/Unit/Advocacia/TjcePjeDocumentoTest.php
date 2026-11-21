<?php

use App\Services\Consultas\Fontes\Advocacia\TjcePjePrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjcePjeSegundoGrauFonte;
use App\Services\Consultas\Providers\TjcePjeProvider;
use App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * PJe do TJCE por CPF/CNPJ no 1º grau (13/11/2026). Fixtures: relação real do Banco do Brasil
 * (`00.000.000/0001-91`) num domingo (11 processos) e sem data (30, com o aviso de corte), nomes de
 * pessoas trocados por fictícios. Contrato: docs/provedores/tjce/pje.md § Busca por documento.
 */

if (! function_exists('tjceDocFixture')) {
    function tjceDocFixture(string $nome): string
    {
        return file_get_contents(base_path('tests/Fixtures/TjcePje/'.$nome));
    }
}

if (! function_exists('tjceDocPosts')) {
    function tjceDocPosts(): Illuminate\Support\Collection
    {
        return collect(Http::recorded())->map(fn ($par) => $par[0])->filter(fn ($r) => $r->method() === 'POST')->values();
    }
}

/** Uma busca = GET do formulário + POST da relação. */
if (! function_exists('tjceDocBuscas')) {
    function tjceDocBuscas(string ...$relacoes): void
    {
        $seq = Http::fakeSequence();
        foreach ($relacoes as $relacao) {
            $seq->push(tjceDocFixture('formulario-1g.html'))->push(tjceDocFixture($relacao));
        }
    }
}

beforeEach(function () {
    config([
        'consultas.providers.tjce_pje.habilitado' => true,
        'consultas.providers.tjce_pje.busca_documento' => true,
        'consultas.providers.tjce_pje.max_fichas' => 0,
        'consultas.providers.tjce_pje.max_buscas' => 12,
        'consultas.providers.tjce_pje.pausa_retentativa_ms' => 0,
        'consultas.providers.tjce_pje.pausa_entre_requisicoes_ms' => 0,
    ]);
    Http::preventStrayRequests();
});

it('busca por CNPJ manda o documento COM pontuação e lê classe, assunto, partes e último ato da linha', function () {
    tjceDocBuscas('relacao-documento-1g.html');

    $r = app(TjcePjeProvider::class)->consultar('tjce-pje/primeiro-grau', ['documento' => '00000000000191']);
    $relacao = $r->raw['data'][0];
    $p = $relacao['processos'][0];

    // 🔴 Dígitos crus voltam a tabela vazia, sem mensagem: seria "nada consta" falso.
    expect(tjceDocPosts()->first()['fPP:dpDec:documentoParte'])->toBe('00.000.000/0001-91')
        ->and($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.0)
        ->and($relacao['total_encontrado'])->toBe(11)
        ->and($relacao['relacao_truncada'])->toBeFalse()
        ->and($relacao['buscas_realizadas'])->toBe(1)
        ->and($p['processo'])->toBe('3001434-31.2026.8.06.6173')
        ->and($p['classe'])->toBe('PROCEDIMENTO DO JUIZADO ESPECIAL CÍVEL')
        ->and($p['assunto'])->toBe('Contratos Bancários')
        ->and($p['partes'])->toBe('PARTE FICTICIA 1 X BANCO DO BRASIL SA')
        ->and($p['ultimas_movimentacoes'][0]['data'])->toBe('11/11/2026 00:00:00')
        ->and($p['identidade_confirmada'])->toBeTrue()
        ->and($p['grau'])->toBe(1)
        ->and($p['movimentacoes_nao_servidas'])->toBeTrue();
});

it('relação cortada em 30 divide a autuação, mais recente primeiro, e junta tudo sem pendência', function () {
    tjceDocBuscas('relacao-documento-cheia-1g.html', 'relacao-documento-1g.html', 'relacao-vazia-1g.html');

    $r = app(TjcePjeProvider::class)->consultar('tjce-pje/primeiro-grau', ['documento' => '00000000000191']);
    $relacao = $r->raw['data'][0];
    $posts = tjceDocPosts();

    expect($r->status)->toBe('sucesso')
        ->and($relacao['total_encontrado'])->toBe(41)
        ->and($relacao['relacao_truncada'])->toBeFalse()
        ->and($relacao['relacao_raiz'])->toBe(['declarados' => 30, 'limitada' => true])
        ->and($relacao['buscas_realizadas'])->toBe(3)
        // A raiz vai sem data; a 1ª fatia é a metade recente (até hoje); a 2ª começa em 1900.
        ->and($posts[0]['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'] ?? '')->toBe('')
        ->and($posts[1]['fPP:dataAutuacaoDecoration:dataAutuacaoFimInputDate'])->toBe(now('America/Sao_Paulo')->format('d/m/Y'))
        ->and($posts[2]['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'])->toBe('01/01/1900');
});

it('orçamento esgotado declara os períodos não pesquisados e o card avisa que a lista está incompleta', function () {
    config(['consultas.providers.tjce_pje.max_buscas' => 2]);
    tjceDocBuscas('relacao-documento-cheia-1g.html', 'relacao-documento-cheia-1g.html');

    $r = app(TjcePjeProvider::class)->consultar('tjce-pje/primeiro-grau', ['documento' => '00000000000191']);
    $relacao = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($relacao['total_encontrado'])->toBe(30)
        ->and($relacao['relacao_truncada'])->toBeTrue()
        ->and(array_column($relacao['periodos_pendentes'], 'motivo'))->toBe(['nao_pesquisado', 'nao_pesquisado', 'nao_pesquisado']);

    $card = (new TjcePjePrimeiroGrauFonte)->normalizar($r->raw, $r->status)['tjce_pje_primeiro_grau'];
    expect($card['mensagem'])->toContain('Lista incompleta')->toContain('30 processos')
        ->and($card['relacao_limitada'])->toBeTrue();
});

it('nada consta só com a tabela vazia e sem aviso', function () {
    tjceDocBuscas('relacao-vazia-1g.html');

    $r = app(TjcePjeProvider::class)->consultar('tjce-pje/primeiro-grau', ['documento' => '11144477735']);

    expect($r->status)->toBe('nao_encontrado')
        ->and(tjceDocPosts()->first()['fPP:dpDec:documentoParte'])->toBe('111.444.777-35');
});

it('aviso desconhecido da origem nunca vira nada consta', function () {
    Http::fake(fn (Request $req) => $req->method() === 'GET'
        ? Http::response(tjceDocFixture('formulario-1g.html'))
        : Http::response(str_replace('somente os 30 primeiros', 'serviço temporariamente indisponível', tjceDocFixture('relacao-documento-cheia-1g.html'))));

    $r = app(TjcePjeProvider::class)->consultar('tjce-pje/primeiro-grau', ['documento' => '00000000000191']);

    expect($r->status)->toBe('retry');
});

it('busca por documento fica fechada no 2º grau e com a chave desligada', function () {
    Http::fake();

    expect(app(TjcePjeProvider::class)->consultar('tjce-pje/segundo-grau', ['documento' => '00000000000191'])->status)->toBe('fatal');

    config(['consultas.providers.tjce_pje.busca_documento' => false]);
    expect(app(TjcePjeProvider::class)->consultar('tjce-pje/primeiro-grau', ['documento' => '00000000000191'])->status)->toBe('fatal')
        ->and((new TjcePjePrimeiroGrauFonte)->aceitaBuscaPorDocumento())->toBeFalse()
        ->and((new TjcePjePrimeiroGrauFonte)->aplicavelPara(['documento' => '00000000000191']))->toBeFalse();
    Http::assertNothingSent();
});

it('a fonte do 1º grau aceita documento e entra na varredura de CPF e CNPJ; o 2º grau segue só por número', function () {
    config()->set('varredura_judicial.pessoas_lancamento', ['PF', 'PJ']);
    $fonte = new TjcePjePrimeiroGrauFonte;
    $regra = new ElegibilidadeVarreduraJudicial;

    expect($fonte->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '111.444.777-35']))->toBeTrue()
        ->and($fonte->aplicavelPara(['processo' => '3036376-49.2024.8.06.0001']))->toBeTrue()
        ->and($regra->evidencia($fonte, 'PF'))->not->toBeNull()
        ->and($regra->evidencia($fonte, 'PJ'))->not->toBeNull()
        ->and((new TjcePjeSegundoGrauFonte)->aceitaBuscaPorDocumento())->toBeFalse();
});

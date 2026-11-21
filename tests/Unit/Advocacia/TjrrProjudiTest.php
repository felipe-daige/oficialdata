<?php

use App\Services\Captcha\TencentCaptcha;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjrrProjudiPrimeiroGrauFonte;
use App\Services\Consultas\Providers\TjrrProjudiProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * Projudi TJRR (`consilium-api`), 14/11/2026. Formatos copiados das respostas medidas em produção.
 */

beforeEach(function () {
    config(['consultas.providers.tjrr_projudi.habilitado' => true, 'consultas.providers.tjrr_projudi.pausa_ms' => 0,
        'consultas.providers.tjrr_projudi.max_fichas' => 0, 'services.twocaptcha.key' => 'teste']);
    Http::preventStrayRequests();
    $this->mock(TencentCaptcha::class)->shouldReceive('resolver')->andReturn(['ret' => 0, 'appid' => '189992716', 'ticket' => 'tk', 'randstr' => 'rs']);
});

if (! function_exists('tjrrMov')) {
    function tjrrMov(int $seq): array
    {
        return ['descricao' => $seq.' - 1'.($seq % 9).'/10/2026 12:00:00 - JUNTADA DE PETIÇÃO '.$seq, 'sequencial' => $seq, 'visibilidadeexterna' => true, 'arquivos' => []];
    }

    function tjrrLinha(string $numero): array
    {
        return ['numeroUnico' => $numero, 'classe' => 'Execução Fiscal', 'assunto' => 'CADIN',
            'versusDescricao' => 'MUNICÍPIO DE BOA VISTA - RR  X BANCO DO BRASIL S.A.',
            'ultimaMovimentacaoDescricao' => '17/12/2020 05:42:28 - ARQUIVADO DEFINITIVAMENTE', 'recurso' => false];
    }

    function tjrrExcedeu()
    {
        return Http::response(['errors' => ['A consulta excedeu o limite de resultados. Por favor, refine a busca.']], 400);
    }
}

it('por número lê a ficha, completa a trilha paginada e separa evento, data e texto', function () {
    Http::fake([
        '*/processos/0807559-21.2026.8.23.0010/movimentacoes*' => Http::sequence()
            ->push(['data' => array_map('tjrrMov', range(25, 6)), 'totalElements' => 25])
            ->push(['data' => array_map('tjrrMov', range(5, 1)), 'totalElements' => 25]),
        '*/processos/0807559-21.2026.8.23.0010' => Http::response([
            'numeroUnico' => '0807559-21.2026.8.23.0010', 'dataDistribuicao' => 1772115401582, 'classe' => 'Procedimento Comum Cível',
            'assunto' => 'EMPRÉSTIMO CONSIGNADO', 'vara' => '2ª Vara Cível de Boa Vista', 'comarca' => 'BOA VISTA', 'recurso' => false,
            'polosAtivos' => [['descricao' => 'CLEBER VIANA COELHO', 'advogados' => ['JEFFERSON - 356B-RR']]],
            'polosPassivos' => [['descricao' => 'BANCO BMG S.A', 'advogados' => ['FERNANDA - 32766N-PE']]],
            'movimentacoes' => array_map('tjrrMov', range(25, 6)), 'totalMovimentacoes' => 25,
        ]),
    ]);

    $r = app(TjrrProjudiProvider::class)->consultar('tjrr-projudi/primeiro-grau', ['processo' => '08075592120268230010']);
    $p = $r->raw['data'][0]['processos'][0];
    $movs = (new TjrrProjudiPrimeiroGrauFonte)->movimentacoesDe($p);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.04)
        ->and($p['polo_passivo'])->toBe('BANCO BMG S.A')
        ->and($p['advogados'])->toHaveCount(2)
        ->and($movs)->toHaveCount(25)
        ->and($movs[0]['texto'])->toBe('JUNTADA DE PETIÇÃO 25')
        ->and($movs[0]['evento'])->toBe(25);
    Http::assertSent(fn (Request $req) => $req->header('Authorization')[0] === 'rs:tk');
});

it('número inexistente é nada consta; número de outro tribunal nem sai', function () {
    Http::fake(['*/processos/*' => Http::response(['errors' => ['Item não encontrado']], 404)]);
    $p = app(TjrrProjudiProvider::class);

    expect($p->consultar('tjrr-projudi/primeiro-grau', ['processo' => '00000010020268230010'])->status)->toBe('nao_encontrado')
        ->and($p->consultar('tjrr-projudi/primeiro-grau', ['processo' => '30363764920248060001'])->status)->toBe('fatal');
    Http::assertSentCount(1);
});

it('CPF/CNPJ acima do teto desce comarca → vara e declara a vara que ainda estoura', function () {
    Http::fake(function (Request $req) {
        $u = $req->url();
        parse_str((string) parse_url($u, PHP_URL_QUERY), $q);

        return match (true) {
            str_ends_with(parse_url($u, PHP_URL_PATH), '/comarcas') => Http::response([['id' => 10, 'descricao' => 'BOA VISTA'], ['id' => 60, 'descricao' => 'SÃO LUIZ']]),
            str_ends_with(parse_url($u, PHP_URL_PATH), '/varas') => Http::response([
                ['id' => 1, 'descricao' => 'Vara Única de São Luiz', 'comarcaId' => 60],
                ['id' => 2, 'descricao' => 'Juizado de São Luiz', 'comarcaId' => 60],
                ['id' => 3, 'descricao' => '1ª Vara Cível de Boa Vista', 'comarcaId' => 10],
            ]),
            ! isset($q['comarca']) => tjrrExcedeu(),
            $q['comarca'] === '10' => Http::response(['data' => [tjrrLinha('0707047-21.2012.8.23.0010')], 'totalElements' => 1, 'totalPages' => 1, 'size' => 10]),
            ! isset($q['vara']) => tjrrExcedeu(),
            $q['vara'] === '1' => tjrrExcedeu(),
            default => Http::response(['data' => [tjrrLinha('0800630-65.2016.8.23.0060')], 'totalElements' => 1, 'totalPages' => 1, 'size' => 10]),
        };
    });

    $r = app(TjrrProjudiProvider::class)->consultar('tjrr-projudi/primeiro-grau', ['documento' => '00000000000191']);
    $card = (new TjrrProjudiPrimeiroGrauFonte)->normalizar($r->raw, $r->status)['tjrr_projudi_primeiro_grau'];

    expect($r->status)->toBe('sucesso')
        ->and(array_column($r->raw['data'][0]['processos'], 'processo'))->toBe(['0707047-21.2012.8.23.0010', '0800630-65.2016.8.23.0060'])
        ->and($r->raw['data'][0]['relacao_truncada'])->toBeTrue()
        ->and($card['relacao_limitada'])->toBeTrue()
        ->and($card['mensagem'])->toContain('Lista incompleta')->toContain('nem assim couberam (Vara Única de São Luiz)')->not->toContain('Juizado de São Luiz')->not->toContain('tempo desta pesquisa');
    Http::assertNotSent(fn (Request $req) => str_contains($req->url(), 'vara=3'));
});

it('relação pagina em base 0 até totalPages', function () {
    Http::fake(['*/processos?*' => Http::sequence()
        ->push(['data' => [tjrrLinha('0000001-00.2020.8.23.0010')], 'totalElements' => 2, 'totalPages' => 2, 'size' => 10])
        ->push(['data' => [tjrrLinha('0000002-00.2020.8.23.0010')], 'totalElements' => 2, 'totalPages' => 2, 'size' => 10])]);

    $r = app(TjrrProjudiProvider::class)->consultar('tjrr-projudi/primeiro-grau', ['documento' => '00000000000191']);

    expect($r->raw['data'][0]['total_encontrado'])->toBe(2);
    Http::assertSent(fn (Request $req) => str_contains($req->url(), 'page=1'));
});

it('401 é ticket gasto: compra outro; esgotado o orçamento de captchas, retry sem veredito', function () {
    config(['consultas.providers.tjrr_projudi.max_captchas' => 2]);
    $this->mock(TencentCaptcha::class)->shouldReceive('resolver')->twice()->andReturn(['ret' => 0, 'appid' => '189992716', 'ticket' => 'tk', 'randstr' => 'rs']);
    Http::fake(['*' => Http::response(['errors' => ['Captcha expirado. Resolva o captcha novamente.']], 401)]);

    $r = app(TjrrProjudiProvider::class)->consultar('tjrr-projudi/primeiro-grau', ['documento' => '00000000000191']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('captcha')->and($r->price)->toBe(0.08);
});

it('recusa desconhecida da origem não vira nada consta', function () {
    Http::fake(['*' => Http::response(['errors' => ['Parâmetro inválido']], 400)]);

    expect(app(TjrrProjudiProvider::class)->consultar('tjrr-projudi/primeiro-grau', ['documento' => '00000000000191'])->status)->toBe('retry');
});

it('a fonte está no registro, reconhece o 8.23 e entra na busca por documento', function () {
    $chaves = array_map(fn ($f) => $f->chave(), app(FonteRegistry::class)->todas());
    $f = new TjrrProjudiPrimeiroGrauFonte;

    expect($chaves)->toContain('tjrr_projudi_primeiro_grau')
        ->and($f->tribunaisAtendidos())->toBe(['8.23'])
        ->and($f->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($f->aplicavelPara(['documento' => '00000000000191']))->toBeTrue()
        ->and($f->provider())->toBe('tjrr_projudi');
});

<?php

use App\Models\EprocDistribuicao;
use App\Models\EprocDistribuicaoColeta;
use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Eproc\CalendarioDistribuicaoTjsp;
use App\Services\Consultas\Eproc\ColetorDistribuicaoEproc;
use App\Services\Consultas\Eproc\ListaDistribuicaoParser;
use App\Services\Consultas\Providers\IndiceDistribuicaoProvider;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(DatabaseTransactions::class);

beforeEach(function () {
    expect(DB::selectOne('select current_database() as db')->db)->toStartWith('oficialdata_test');
    $this->artisan('tjsp:estrutura-vigilancia', ['--aplicar' => true])->assertSuccessful();
    Http::preventStrayRequests();
    Bus::fake();
    Notification::fake();
});

function registrosIndiceContinuidade(int $quantidade, int $grau = 1): void
{
    $rows = [];
    for ($i = 1; $i <= $quantidade; $i++) {
        $rows[] = ['tribunal' => '8.26', 'grau' => $grau, 'numero_cnj' => str_pad((string) ($grau * 10000 + $i), 20, '0', STR_PAD_LEFT),
            'dia_lista' => '2026-10-14', 'distribuido_em' => '2026-10-14 10:00:00'];
    }
    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('eproc_distribuicoes')->insert($chunk);
    }
    $partes = EprocDistribuicao::where('grau', $grau)->get()->map(fn ($d) => [
        'eproc_distribuicao_id' => $d->id, 'nome' => 'EMPRESA DE CONTROLE SA', 'nome_normalizado' => 'EMPRESA DE CONTROLE SA',
        'polo' => 'passivo', 'papel' => 'RÉU',
    ])->all();
    foreach (array_chunk($partes, 500) as $chunk) {
        DB::table('eproc_distribuicao_partes')->insert($chunk);
    }
}

it('atravessa o corte2000 com cursor e graus independentes sem perder registros ou incluir atrasado no snapshot', function () {
    registrosIndiceContinuidade(2001);
    registrosIndiceContinuidade(1, 2);
    $p = new IndiceDistribuicaoProvider;
    $r = $p->consultar('indice/tjsp', ['alvo_nome' => 'EMPRESA DE CONTROLE SA', 'grau' => 1]);
    $a = $r->raw['data'][0];
    expect($a['total_encontrado'])->toBe(2001)->and($a['processos'])->toHaveCount(2000)
        ->and($a['truncado'])->toBeTrue()->and($a['proximo_cursor'])->toBeString();
    $nova = EprocDistribuicao::create(['tribunal' => '8.26', 'grau' => 1, 'numero_cnj' => '99999999999999999999',
        'dia_lista' => '2026-10-14', 'distribuido_em' => '2026-10-14 09:00:00']);
    $nova->partes()->create(['nome' => 'EMPRESA DE CONTROLE SA', 'nome_normalizado' => 'EMPRESA DE CONTROLE SA', 'polo' => 'passivo']);
    $b = $p->consultar('indice/tjsp', ['alvo_nome' => 'EMPRESA DE CONTROLE SA', 'grau' => 1, 'cursor' => $a['proximo_cursor']])->raw['data'][0];
    expect($b['processos'])->toHaveCount(1)->and($b['truncado'])->toBeFalse()->and($b['proximo_cursor'])->toBeNull()
        ->and(array_intersect(array_column($a['processos'], 'processo'), array_column($b['processos'], 'processo')))->toBe([])
        ->and($p->consultar('indice/tjsp', ['alvo_nome' => 'EMPRESA DE CONTROLE SA', 'grau' => 1])->raw['data'][0]['total_encontrado'])->toBe(2002)
        ->and($p->consultar('indice/tjsp', ['alvo_nome' => 'EMPRESA DE CONTROLE SA', 'grau' => 2])->raw['data'][0]['total_encontrado'])->toBe(1)
        ->and($p->consultar('indice/tjsp', ['alvo_nome' => 'EMPRESA DE CONTROLE SA', 'grau' => 2, 'cursor' => $a['proximo_cursor']])->status)->toBe('erro_participante');
});

it('calendário não preenche buraco intermediário a partir da primeira e última data', function () {
    foreach (['2026-10-12', '2026-10-14'] as $dia) {
        EprocDistribuicaoColeta::create(['tribunal' => '8.26', 'grau' => 1, 'dia' => $dia,
            'status' => 'completa', 'total_declarado' => 0, 'total_gravado' => 0, 'ultima_completa_em' => now()]);
    }
    $r = (new CalendarioDistribuicaoTjsp)->resumo('2026-10-12', '2026-10-14', [1]);
    expect($r['completo'])->toBeFalse()->and($r['dias_grau_sem_prova'])->toBe(1)
        ->and($r['dias'][1]['status'])->toBe('sem_evidencia')->and($r['dias'][1]['necessita_recoleta'])->toBeTrue();
});

it('falha após primeiro bloco de500 reverte todo o dia e registra necessidade de recoleta', function () {
    Http::fake(fn ($req) => Http::response($req->method() === 'GET' ? '<div data-sitekey="controle"></div>' : '<html>lista simulada</html>'));
    $parser = Mockery::mock(ListaDistribuicaoParser::class);
    $linhas = [];
    for ($i = 1; $i <= 501; $i++) {
        $linhas[] = ['numero_cnj' => str_pad((string) $i, 20, '0', STR_PAD_LEFT), 'classe' => null, 'assunto' => null,
            'localidade' => null, 'orgao' => null, 'distribuido_em' => '2026-10-14 12:00:00',
            'partes' => [['nome' => 'Parte teste', 'polo' => $i === 501 ? str_repeat('x', 20) : 'ativo', 'papel' => null]]];
    }
    $parser->shouldReceive('totalDeclarado')->once()->andReturn(501);
    $parser->shouldReceive('linhas')->once()->andReturn($linhas);
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldReceive('resolverTurnstileSemProxy')->once()->andReturn('simulado');
    $coletor = new ColetorDistribuicaoEproc($parser, $solver);
    expect(fn () => $coletor->coletar(\Carbon\Carbon::parse('2026-10-14'), 2))->toThrow(\Illuminate\Database\QueryException::class);
    expect(EprocDistribuicao::whereDate('dia_lista', '2026-10-14')->count())->toBe(0)
        ->and(EprocDistribuicaoColeta::whereDate('dia', '2026-10-14')->where('grau', 2)->firstOrFail()->status)->toBe('falha');
});

/**
 * 🔴 A base EF do eproc (execução fiscal e Fazenda Pública) publica a lista em host próprio,
 * `consulta_1gef`. Medido em 2026-10-20: a lista do `consulta_1g` não a traz — o índice tinha 3
 * processos de Vara da Fazenda e nenhuma execução fiscal. A contagem do dia é por base: misturar
 * com a lista SP do mesmo grau faria o total nunca fechar.
 */
it('coleta a lista da base EF no host próprio sem misturar com a lista SP do 1º grau', function () {
    config()->set('rpa.proxy', ['ativo' => false]);
    config()->set('rpa.proxy_residencial', [
        'ativo' => true, 'host' => 'residencial.test', 'porta' => 12321, 'usuario' => 'u', 'senha' => 's',
        'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
    $sp = EprocDistribuicao::create(['tribunal' => '8.26', 'grau' => 1, 'numero_cnj' => '40000010020268260100',
        'dia_lista' => '2026-10-19', 'distribuido_em' => '2026-10-19 10:00:00']);
    Http::fake(fn ($req) => Http::response($req->method() === 'GET' ? '<div data-sitekey="controle"></div>' : '<html>lista EF</html>'));
    $parser = Mockery::mock(ListaDistribuicaoParser::class);
    $parser->shouldReceive('totalDeclarado')->once()->andReturn(2);
    $parser->shouldReceive('linhas')->once()->andReturn(array_map(fn ($n) => [
        'numero_cnj' => $n, 'classe' => 'EXECUÇÃO FISCAL', 'assunto' => 'IPTU', 'localidade' => 'São Paulo',
        'orgao' => 'Vara das Execuções Fiscais Municipais', 'distribuido_em' => '2026-10-19 11:00:00',
        'partes' => [['nome' => 'MUNICIPIO DE SAO PAULO', 'polo' => 'ativo', 'papel' => 'EXEQUENTE']],
    ], ['40000020020268260090', '40000030020268260090']));
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldReceive('resolverTurnstile')->once()->andReturn('simulado');

    $r = (new ColetorDistribuicaoEproc($parser, $solver))->coletar(\Carbon\Carbon::parse('2026-10-19'), 1, 'EF');

    expect($r['status'])->toBe('sucesso')->and($r['linhas'])->toBe(2)
        ->and(EprocDistribuicao::where('base', 'EF')->whereDate('dia_lista', '2026-10-19')->count())->toBe(2)
        ->and($sp->fresh()->base)->toBe('')
        ->and(EprocDistribuicaoColeta::where('grau', 1)->where('base', 'EF')->whereDate('dia', '2026-10-19')->firstOrFail()->status)->toBe('completa')
        ->and(EprocDistribuicaoColeta::where('grau', 1)->where('base', '')->whereDate('dia', '2026-10-19')->exists())->toBeFalse();
    Http::assertSent(fn ($req) => str_starts_with($req->url(), 'https://eproc-consulta.tjsp.jus.br/consulta_1gef/'));
    Http::assertNotSent(fn ($req) => str_starts_with($req->url(), 'https://eproc-consulta.tjsp.jus.br/consulta_1g/'));
});

it('o comando coleta por padrão as listas SP e EF do 1º grau e a do 2º grau', function () {
    config()->set('consultas.providers.eproc_distribuicao.habilitado', true);
    $coletor = Mockery::mock(ColetorDistribuicaoEproc::class);
    foreach ([[1, ''], [1, 'EF'], [2, '']] as [$g, $b]) {
        $coletor->shouldReceive('coletar')->once()
            ->withArgs(fn ($dia, $grau, $base = '') => $grau === $g && $base === $b)
            ->andReturn(['status' => 'sucesso', 'grau' => $g, 'base' => $b, 'dia' => '2026-10-19', 'linhas' => 0,
                'partes' => 0, 'total_declarado' => 0, 'mensagem' => null]);
    }
    app()->instance(ColetorDistribuicaoEproc::class, $coletor);
    $vigilancias = Mockery::mock(\App\Services\Monitoramento\VigilanciaPartes::class);
    $vigilancias->shouldReceive('varrerIndiceDistribuicao')->andReturn(0);
    app()->instance(\App\Services\Monitoramento\VigilanciaPartes::class, $vigilancias);

    $this->artisan('eproc:distribuicao-coletar', ['--dia' => '2026-10-19'])
        ->expectsOutputToContain('1º grau (EF)')
        ->assertExitCode(0);
});

it('a coleta não se declara navegador ao host da lista', function () {
    Http::fake(fn ($req) => Http::response($req->method() === 'GET' ? '<div data-sitekey="controle"></div>' : 'Nenhum registro encontrado'));
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldReceive('resolverTurnstileSemProxy')->once()->andReturn('simulado');

    (new ColetorDistribuicaoEproc(new ListaDistribuicaoParser, $solver))->coletar(\Carbon\Carbon::parse('2026-10-14'), 2);

    expect(Http::recorded()->map(fn ($par) => $par[0]->header('User-Agent')[0] ?? '')->unique()->values()->all())
        ->toBe(['GuzzleHttp/7']);
});

/**
 * 🔴 De 18/10 a 24/11/2026 quase todo dia útil ficou com a coleta das 11h: um processo que SAIU da
 * lista (redistribuído, sigiloso) deixava a contagem do dia maior que o total publicado, e a
 * gravação inteira era revertida em todas as leituras seguintes.
 */
it('processo que saiu da lista não impede gravar os novos nem é apagado', function () {
    EprocDistribuicao::create(['tribunal' => '8.26', 'grau' => 2, 'numero_cnj' => '40000010020268260000',
        'dia_lista' => '2026-10-14', 'distribuido_em' => '2026-10-14 10:00:00']);
    Http::fake(fn ($req) => Http::response($req->method() === 'GET' ? '<div data-sitekey="controle"></div>' : '<html>lista</html>'));
    $parser = Mockery::mock(ListaDistribuicaoParser::class);
    $parser->shouldReceive('totalDeclarado')->once()->andReturn(2);
    $parser->shouldReceive('linhas')->once()->andReturn(array_map(fn ($n) => [
        'numero_cnj' => $n, 'classe' => null, 'assunto' => null, 'localidade' => null, 'orgao' => null,
        'distribuido_em' => '2026-10-14 12:00:00', 'partes' => [],
    ], ['40000020020268260000', '40000030020268260000']));
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldReceive('resolverTurnstileSemProxy')->once()->andReturn('simulado');

    $r = (new ColetorDistribuicaoEproc($parser, $solver))->coletar(\Carbon\Carbon::parse('2026-10-14'), 2);

    expect($r['status'])->toBe('sucesso')->and($r['linhas'])->toBe(2)->and($r['fora_da_lista'])->toBe(1)
        ->and(EprocDistribuicao::where('grau', 2)->whereDate('dia_lista', '2026-10-14')->orderBy('numero_cnj')->pluck('numero_cnj')->all())
        ->toBe(['40000010020268260000', '40000020020268260000', '40000030020268260000']);
});

it('uma lista que estoura não impede o comando de coletar as outras', function () {
    config()->set('consultas.providers.eproc_distribuicao.habilitado', true);
    $coletor = Mockery::mock(ColetorDistribuicaoEproc::class);
    $coletor->shouldReceive('coletar')->once()->withArgs(fn ($dia, $grau, $base = '') => $grau === 1 && $base === '')
        ->andThrow(new RuntimeException('estouro simulado'));
    foreach ([[1, 'EF'], [2, '']] as [$g, $b]) {
        $coletor->shouldReceive('coletar')->once()
            ->withArgs(fn ($dia, $grau, $base = '') => $grau === $g && $base === $b)
            ->andReturn(['status' => 'sucesso', 'grau' => $g, 'base' => $b, 'dia' => '2026-10-19', 'linhas' => 0,
                'partes' => 0, 'total_declarado' => 0, 'mensagem' => null]);
    }
    app()->instance(ColetorDistribuicaoEproc::class, $coletor);
    $vigilancias = Mockery::mock(\App\Services\Monitoramento\VigilanciaPartes::class);
    $vigilancias->shouldReceive('varrerIndiceDistribuicao')->once()->andReturn(0);
    app()->instance(\App\Services\Monitoramento\VigilanciaPartes::class, $vigilancias);

    $this->artisan('eproc:distribuicao-coletar', ['--dia' => '2026-10-19'])
        ->expectsOutputToContain('estouro simulado')
        ->assertExitCode(1);
});

it('recusa base EF fora do 1º grau', function () {
    expect(fn () => (new ColetorDistribuicaoEproc)->coletar(\Carbon\Carbon::parse('2026-10-19'), 2, 'EF'))
        ->toThrow(\InvalidArgumentException::class);
});

it('coleta bem sucedida do dia corrente fica aberta e não declara dia completo', function () {
    Http::fake(fn ($req) => Http::response($req->method() === 'GET' ? '<div data-sitekey="controle"></div>' : 'Nenhum registro encontrado'));
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldReceive('resolverTurnstileSemProxy')->once()->andReturn('simulado');
    $dia = now('America/Sao_Paulo')->startOfDay();
    $r = (new ColetorDistribuicaoEproc(new ListaDistribuicaoParser, $solver))->coletar($dia, 2);
    $c = EprocDistribuicaoColeta::whereDate('dia', $dia->toDateString())->where('grau', 2)->firstOrFail();
    expect($r['status'])->toBe('sucesso')->and($c->status)->toBe('aberta')->and($c->ultima_completa_em)->toBeNull()
        ->and((new CalendarioDistribuicaoTjsp)->resumo($dia->toDateString(), $dia->toDateString(), [2])['completo'])->toBeFalse();
});

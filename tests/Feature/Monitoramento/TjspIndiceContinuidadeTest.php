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
    expect(DB::selectOne('select current_database() as db')->db)->toBe('oficialdata_test');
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

<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\ParticipanteScore;
use App\Models\User;
use App\Services\Risk\Export\RiskScoreReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->user->forceFill([
        'trial_used' => true,
        'trial_started_at' => now(),
        'trial_expires_at' => now()->addDays(30),
        'trial_credits_remaining' => 50,
    ])->save();

    $this->clienteA = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '10000000000100',
        'razao_social' => 'CLIENTE ALFA',
    ]);
    $this->clienteB = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '20000000000200',
        'razao_social' => 'CLIENTE BETA',
    ]);

    $this->alto = Participante::create([
        'user_id' => $this->user->id,
        'cliente_id' => $this->clienteA->id,
        'documento' => '11222333000181',
        'razao_social' => 'FORNECEDOR ALTO RISCO',
        'nome_fantasia' => 'ALTO',
        'uf' => 'SP',
    ]);
    app(\App\Services\RiskScoreService::class)->atualizarScore($this->alto, [
        'situacao_cadastral' => 'ATIVA',
        'cnd_federal' => ['status' => 'Positiva'],
        'cndt' => ['status' => 'Negativa'],
        'regime_tributario' => 'MEI',
    ]);

    $this->baixo = Participante::create([
        'user_id' => $this->user->id,
        'cliente_id' => $this->clienteB->id,
        'documento' => '22333444000192',
        'razao_social' => 'FORNECEDOR BAIXO RISCO',
        'uf' => 'RJ',
    ]);
    app(\App\Services\RiskScoreService::class)->atualizarScore($this->baixo, [
        'situacao_cadastral' => 'ATIVA',
        'cnd_federal' => ['status' => 'Negativa'],
        'cndt' => ['status' => 'Negativa'],
        'protestos' => ['status' => 'Negativa', 'nada_consta' => true, 'total_titulos' => 0],
    ]);

    $this->pendente = Participante::create([
        'user_id' => $this->user->id,
        'cliente_id' => $this->clienteA->id,
        'documento' => '33444555000103',
        'razao_social' => 'FORNECEDOR PENDENTE',
        'uf' => 'MG',
    ]);

    Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id,
        'documento' => '12345678901',
        'razao_social' => 'PESSOA CPF DENTRO',
    ]);
    Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id,
        'documento' => '44555666000114',
        'razao_social' => 'DUPLICATA PROPRIO FORA',
        'origem_tipo' => 'PROPRIO',
    ]);

    $outro = User::factory()->create();
    Participante::create([
        'cliente_id' => donoTeste($outro->id),
        'user_id' => $outro->id,
        'documento' => '55666777000125',
        'razao_social' => 'OUTRO USUARIO FORA',
    ]);
});

function riskExportBody($response): string
{
    $base = $response->baseResponse;
    if ($base instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
        return (string) file_get_contents($base->getFile()->getPathname());
    }
    if ($base instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
        return $response->streamedContent();
    }

    return (string) $response->getContent();
}

it('monta o recorte completo sem paginação, com CPF, sem PROPRIO nem outro usuário', function () {
    $relatorio = app(RiskScoreReportBuilder::class)->montar($this->user->id, []);
    $nomes = collect($relatorio['registros'])->pluck('razao_social');

    expect($nomes)->toContain('FORNECEDOR ALTO RISCO', 'FORNECEDOR BAIXO RISCO', 'FORNECEDOR PENDENTE', 'PESSOA CPF DENTRO')
        ->not->toContain('DUPLICATA PROPRIO FORA', 'OUTRO USUARIO FORA')
        ->and($relatorio['kpis']['avaliados'])->toBe(2);
});

it('respeita cliente, classificação e busca e mantém não consultados no filtro de risco', function () {
    $relatorio = app(RiskScoreReportBuilder::class)->montar($this->user->id, [
        'cliente_id' => $this->clienteA->id,
        'classificacao' => 'alto',
        'busca' => 'FORNECEDOR',
    ]);
    $nomes = collect($relatorio['registros'])->pluck('razao_social');

    expect($nomes)->toContain('FORNECEDOR ALTO RISCO', 'FORNECEDOR PENDENTE')
        ->not->toContain('FORNECEDOR BAIXO RISCO', 'CLIENTE ALFA')
        ->and($relatorio['kpis']['avaliados'])->toBe(1)
        ->and($relatorio['kpis']['nao_consultados'])->toBe(1);
});

it('renderiza o botão único com os três formatos e overlay', function () {
    actingAs($this->user)->withHeader('X-Requested-With', 'XMLHttpRequest')->get('/app/score-risco')
        ->assertOk()
        ->assertSee('data-export-menu="modal-exportar-score"', false)
        ->assertSee('data-export-option="pdf"', false)
        ->assertSee('data-export-option="xlsx"', false)
        ->assertSee('data-export-option="csv"', false)
        ->assertSee('download-overlay-score', false)
        ->assertSee('papel A4 retrato', false);
});

it('metodologiaEixos() expõe eixos, gravidades e a regra de cobertura', function () {
    $met = app(\App\Services\RiskScoreService::class)->metodologiaEixos();

    expect(collect($met['eixos'])->pluck('label')->all())->toContain('Judicial', 'Crédito')
        ->and(collect($met['gravidades'])->pluck('fonte')->all())->toContain('Protestos')
        ->and($met['cobertura'])->toContain('2 eixos');
});

it('PDF do score traz a seção de metodologia por eixos (view renderizada)', function () {
    $relatorio = app(RiskScoreReportBuilder::class)->montar($this->user->id, []);
    $html = view('reports.risk-score', ['relatorio' => $relatorio])->render();

    expect($html)->toContain('Como o risco é classificado')
        ->and($html)->toContain('Eixos')
        ->and($html)->toContain('Gravidade de cada apontamento')
        ->and($html)->toContain('Protestos')
        ->and($html)->not->toContain('Fontes, pesos e penalidades');
});

it('PDF traz o motivo da conclusão por alvo, cobrindo risco, baixo e não consultado', function () {
    $relatorio = app(RiskScoreReportBuilder::class)->montar($this->user->id, []);
    $html = view('reports.risk-score', ['relatorio' => $relatorio])->render();

    expect($html)->toContain('Motivo da conclusão')                 // cabeçalho da coluna
        ->and($html)->toContain('CND Federal (Receita/PGFN) positiva')   // alto → motivo do eixo fiscal
        ->and($html)->toContain('Sem apontamentos nas fontes consultadas') // baixo
        ->and($html)->toContain('Ainda não consultado')                  // pendente
        ->and($html)->toContain('Judicial');                             // coluna por eixo
});

it('motivo_conclusao explica cada classificação a partir dos eixos', function () {
    // Inconclusivo: só cadastral consultada.
    $p = Participante::create([
        'user_id' => $this->user->id,
        'cliente_id' => $this->clienteB->id,
        'documento' => '66777888000136',
        'razao_social' => 'FORNECEDOR INCONCLUSIVO',
    ]);
    $inconclusivo = app(\App\Services\RiskScoreService::class)->atualizarScore($p, ['situacao_cadastral' => 'ATIVA'])->fresh();

    $altoScore = ParticipanteScore::where('participante_id', $this->alto->id)->first();
    $baixoScore = ParticipanteScore::where('participante_id', $this->baixo->id)->first();

    expect($altoScore->motivo_conclusao)->toBe('CND Federal (Receita/PGFN) positiva')
        ->and($baixoScore->motivo_conclusao)->toBe('Sem apontamentos nas fontes consultadas')
        ->and($inconclusivo->motivo_conclusao)->toContain('Para concluir');
});

it('baixa PDF A4 retrato com os dados do recorte', function () {
    $response = actingAs($this->user)->get('/app/score-risco/exportar-pdf?cliente_id='.$this->clienteA->id);

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr(riskExportBody($response), 0, 4))->toBe('%PDF');
});

it('baixa XLSX com planilha válida', function () {
    $response = actingAs($this->user)->get('/app/score-risco/exportar-xlsx');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('spreadsheetml')
        ->and(substr(riskExportBody($response), 0, 2))->toBe('PK');
});

it('baixa CSV canônico com todos os campos e seta o cookie do overlay', function () {
    $response = actingAs($this->user)->get('/app/score-risco/exportar-csv?download_token=score123');

    $response->assertOk()->assertCookie('bi_download', 'score123');
    $csv = riskExportBody($response);

    expect($response->headers->get('content-type'))->toContain('text/csv')
        ->and($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($csv)->toContain('Score total')
        ->and($csv)->toContain('Judicial')
        ->and($csv)->toContain('FORNECEDOR ALTO RISCO')
        ->and($csv)->toContain('FORNECEDOR PENDENTE')
        ->and($csv)->not->toContain('OUTRO USUARIO FORA');
});

it('colunas por eixo seguem Eixo::TODOS, inclusive Imóvel', function () {
    $colunas = RiskScoreReportBuilder::COLUNAS;
    $inicio = array_search('Cadastral', $colunas, true);

    expect(array_slice($colunas, $inicio, count(\App\Services\Risco\Eixo::TODOS)))
        ->toBe(array_map(fn ($e) => \App\Services\Risco\Eixo::label($e), \App\Services\Risco\Eixo::TODOS))
        ->and(count(RiskScoreReportBuilder::linha(app(RiskScoreReportBuilder::class)->montar($this->user->id, [])['registros'][0])))
        ->toBe(count($colunas));
});

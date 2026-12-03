<?php

use App\Models\IndiceEconomicoCache;
use App\Services\Correcao\BcbClient;
use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\IpeadataClient;
use App\Services\Correcao\Regime\Fase;
use App\Services\Correcao\Regime\RegimePersonalizado;
use App\Services\Correcao\SidraClient;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;

// Sem trait de banco, os processos do paralelo dividem o mesmo banco e um apaga as linhas do outro.
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->mock(IpeadataClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(SidraClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(BcbClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    // Sem RefreshDatabase na suíte (ver tests/Pest.php): o array cache do
    // RepositorioIndices sobrevive o processo inteiro e venceria estas linhas.
    Cache::flush();
    // IGP-M plano (sem correção) entre ago e out/2024. Agosto é a BASE de um débito de setembro:
    // o fator inclui a inflação do mês da data-base (convenção da Calculadora do Cidadão do BCB).
    IndiceEconomicoCache::truncate();
    IndiceEconomicoCache::insert([
        ['indice' => 'igpm', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'igpm', 'mes_referencia' => '2024-09-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'igpm', 'mes_referencia' => '2024-10-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
    ]);
});

function regimePersonalizado(array $fases): RegimePersonalizado
{
    return new RegimePersonalizado(app(CorrecaoMonetaria::class), $fases);
}

// ─── Invariante: 1 fase reproduz os números de hoje ───────────────────────────

it('1 fase simples: índice escolhido + juros simples (= comportamento atual)', function () {
    // 60 dias; correção igpm = 0; juros 1% × 60/30 = 2% = 2000.
    $r = regimePersonalizado([new Fase('igpm', 1.0, false, null)])
        ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['correcao_cents'])->toBe(0)->and($r['juros_cents'])->toBe(2000);
});

it('1 fase composta: juros capitalizados (= comportamento atual)', function () {
    // 60 dias = 2 meses: 100000 × ((1.01)^2 − 1) = 2010.
    $r = regimePersonalizado([new Fase('igpm', 1.0, true, null)])
        ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['juros_cents'])->toBe(2010);
});

// ─── Multi-fase ───────────────────────────────────────────────────────────────

it('2 fases: correção encadeia (fator A × fator B)', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca',  'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca',  'mes_referencia' => '2024-09-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipcae', 'mes_referencia' => '2024-09-01', 'valor' => 200, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipcae', 'mes_referencia' => '2024-11-01', 'valor' => 220, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Fronteiras: IPCA ago→set (base = mês anterior à data), IPCA-E set→nov (outubro já é da
    // fase nova). Fase 1 IPCA (aberta) até 01/10; Fase 2 IPCA-E a partir de 01/10. Sem juros.
    $r = regimePersonalizado([
        new Fase('ipca', 0.0, false, null),
        new Fase('ipcae', 0.0, false, Carbon::parse('2024-10-01')),
    ])->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-11-30'), rendeJuros: true);

    // 100000 × (110/100) × (220/200) = 121000 → correção 21000.
    expect($r['correcao_cents'])->toBe(21000)->and($r['juros_cents'])->toBe(0);
});

it('2 fases: juros por fase (fase 1 com 0%, fase 2 com taxa)', function () {
    // igpm plano (correção 0). Fase 1 sem juros até 01/10; Fase 2 1% a.m. de 01/10 a 31/10 (30 dias) = 1000.
    $r = regimePersonalizado([
        new Fase('igpm', 0.0, false, null),
        new Fase('igpm', 1.0, false, Carbon::parse('2024-10-01')),
    ])->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['correcao_cents'])->toBe(0)->and($r['juros_cents'])->toBe(1000);
});

it('recorta a fase ao intervalo: lançamento que começa no meio usa a fase vigente', function () {
    // de 15/10 a 31/10 = 16 dias; fase vigente em 15/10 é a 2ª (início 01/10). juros 1% × 16/30 = 533.
    $r = regimePersonalizado([
        new Fase('igpm', 0.0, false, null),
        new Fase('igpm', 1.0, false, Carbon::parse('2024-10-01')),
    ])->aplicar(100000, Carbon::parse('2024-10-15'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['correcao_cents'])->toBe(0)->and($r['juros_cents'])->toBe(533);
});

it('índice indisponível numa fase → nominal + erro', function () {
    // inpc sem dados no banco e IPEADATA offline → corrigir lança → erro, correção 0.
    $r = regimePersonalizado([new Fase('inpc', 1.0, false, null)])
        ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['correcao_cents'])->toBe(0)->and($r['erro'])->not->toBeNull();
});

it('índice "nenhum": sem correção, label —', function () {
    $r = regimePersonalizado([new Fase('nenhum', 0.0, false, null)])
        ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['correcao_cents'])->toBe(0)->and($r['juros_cents'])->toBe(0)->and($r['indice_label'])->toBe('-');
});

it('label multi-fase concatena os índices distintos na ordem', function () {
    $r = regimePersonalizado([
        new Fase('ipca', 0.0, false, null),
        new Fase('ipcae', 0.0, false, Carbon::parse('2024-10-01')),
    ])->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-11-30'), rendeJuros: true);

    expect($r['indice_label'])->toBe('IPCA (IBGE) · IPCA-E (IBGE)');
});

it('deJuros posterga o início dos juros dentro do intervalo', function () {
    // IGP-M sem correção (100→100). Juros 1% a.m. simples.
    // de=set01, ate=out31 (60 dias). Sem deJuros: 60 dias × 1%/30 = 2% = 2000.
    // Com deJuros=out01: 30 dias × 1%/30 = 1% = 1000.
    $regime = regimePersonalizado([new Fase('igpm', 1.0, false, null)]);

    $r = $regime->aplicar(
        100000,
        Carbon::parse('2024-09-01'),
        Carbon::parse('2024-10-31'),
        rendeJuros: true,
        deJuros: Carbon::parse('2024-10-01'),
    );

    expect($r['juros_cents'])->toBe(1000)
        ->and($r['correcao_cents'])->toBe(0);
});

// ─── Juros indexados (série como taxa de juros) ───────────────────────────────

it('juros indexados: fase com juros pela poupança usa o fator da série', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'poupanca', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2024-10-01', 'valor' => 101, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // IGP-M plano (correção 0); poupança ago→out = 1% (set e out) → juros 1% de 100000 = 1000.
    $r = regimePersonalizado([new Fase('igpm', 0.0, false, null, 'poupanca')])
        ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['correcao_cents'])->toBe(0)->and($r['juros_cents'])->toBe(1000);
});

it('juros indexados respeitam deJuros (só rendem após o início dos juros)', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'igpm', 'mes_referencia' => '2024-11-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2024-09-01', 'valor' => 101, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2024-11-01', 'valor' => 102.01, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // deJuros = 01/10: só outubro e novembro rendem (base set). Fator 102.01/101 = 1,01 → 1000.
    $r = regimePersonalizado([new Fase('igpm', 0.0, false, null, 'poupanca')])
        ->aplicar(
            100000,
            Carbon::parse('2024-09-01'),
            Carbon::parse('2024-11-30'),
            rendeJuros: true,
            deJuros: Carbon::parse('2024-10-01'),
        );

    expect($r['juros_cents'])->toBe(1000);
});

it('fase mista: % fixa numa fase e poupança na outra', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'igpm', 'mes_referencia' => '2024-11-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2024-09-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2024-11-01', 'valor' => 101, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Fase 1 (set, 30 dias): 1% fixo = 1000. Fase 2 (out→nov): poupança 1% = 1000.
    $r = regimePersonalizado([
        new Fase('igpm', 1.0, false, null),
        new Fase('igpm', 0.0, false, Carbon::parse('2024-10-01'), 'poupanca'),
    ])->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-11-30'), rendeJuros: true);

    expect($r['juros_cents'])->toBe(2000);
});

it('série de juros indisponível → juros nominais + erro', function () {
    // Sem dados de poupança no banco e clients offline.
    $r = regimePersonalizado([new Fase('igpm', 0.0, false, null, 'poupanca')])
        ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['juros_cents'])->toBe(0)->and($r['erro'])->not->toBeNull();
});

it('label da fase inclui o índice de juros', function () {
    $r = regimePersonalizado([new Fase('tr', 0.0, false, null, 'poupanca')])
        ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['indice_label'])->toBe('TR (BCB) + Poupança (BCB)');
});

// ─── Rastreio da correção (trechos) ───────────────────────────────────────────

it('2 fases: um trecho por índice, cada um com seu fator', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca',  'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca',  'mes_referencia' => '2024-09-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipcae', 'mes_referencia' => '2024-09-01', 'valor' => 200, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipcae', 'mes_referencia' => '2024-11-01', 'valor' => 220, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $r = regimePersonalizado([
        new Fase('ipca', 0.0, false, null),
        new Fase('ipcae', 0.0, false, Carbon::parse('2024-10-01')),
    ])->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-11-30'), rendeJuros: true);

    expect(array_column($r['trechos'], 'indice'))->toBe(['ipca', 'ipcae'])
        ->and($r['trechos'][0]['mes_de'])->toBe('2024-08')
        ->and($r['trechos'][0]['fator'])->toBe(1.1)
        ->and($r['trechos'][1]['mes_ate'])->toBe('2024-11')
        ->and($r['trechos'][1]['fator'])->toBe(1.1);
});

it('corte só de juros não parte o trecho do índice em dois', function () {
    // deJuros no meio corta o intervalo em 2 segmentos do MESMO índice — para quem confere, é
    // uma correção só: ago→nov, 100→121, fator 1,21.
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-09-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-11-01', 'valor' => 121, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $r = regimePersonalizado([new Fase('ipca', 1.0, false, null)])->aplicar(
        100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-11-01'),
        rendeJuros: true, deJuros: Carbon::parse('2024-10-01'),
    );

    expect($r['trechos'])->toHaveCount(1)
        ->and($r['trechos'][0])->toMatchArray(['indice' => 'ipca', 'mes_de' => '2024-08', 'indice_de' => 100.0, 'mes_ate' => '2024-11', 'indice_ate' => 121.0])
        ->and(round($r['trechos'][0]['fator'], 6))->toBe(1.21);
});

it('juros por série que não cobre o início viram aviso, não zero calado', function () {
    // Bug de 2026-09-24: preset Fazenda com débito de 2010 — poupança só existe desde 2012 e a
    // fase inteira "TR + poupança" saía com juros ZERO, sem aviso.
    IndiceEconomicoCache::insert([
        ['indice' => 'poupanca', 'mes_referencia' => '2024-10-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $r = regimePersonalizado([new Fase('igpm', 0.0, false, null, 'poupanca')])
        ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['avisos'])->toHaveCount(1)
        ->and($r['avisos'][0])->toContain('Poupança (BCB)')->toContain('08/2024');
});

// ─── Juros pela Taxa Legal numa fase (preset particular depois da Lei 14.905) ─

it('fase com juros_indice taxa_legal: soma simples das taxas oficiais, pro rata die', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2024-07-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-10-01', 'valor' => 102, 'created_at' => now(), 'updated_at' => now()],
        // Taxa Legal 0,5% a.m. em ago, set e out (variação do número-índice).
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-07-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-08-01', 'valor' => 100.5, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-09-01', 'valor' => 101.0025, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-10-01', 'valor' => 101.5075125, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // 30/08 → 31/10: ago 2/31 × 0,5 + set 0,5 + out 30/31 × 0,5 = 1,016129%.
    // Corrigido: 100000 × 102/100 = 102000. Juros: 102000 × 1,016129% = 1036,45 → 1036.
    $r = regimePersonalizado([new Fase('ipca', 0.0, false, null, 'taxa_legal')])
        ->aplicar(100000, Carbon::parse('2024-08-30'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['correcao_cents'])->toBe(2000)
        ->and($r['juros_cents'])->toBe(1036)
        ->and($r['avisos'])->toBe([]);
});

it('taxa_legal: mês sem taxa (nem oficial nem SELIC − IPCA) vira aviso, não zero calado', function () {
    // As séries EXISTEM, mas não publicaram setembro — o caso do mês corrente.
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2024-07-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-09-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2024-07-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2024-08-01', 'valor' => 101, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-07-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-08-01', 'valor' => 100.5, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $r = regimePersonalizado([new Fase('ipca', 0.0, false, null, 'taxa_legal')])
        ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-09-30'), rendeJuros: true);

    expect($r['juros_cents'])->toBe(0)
        ->and($r['erro'])->toBeNull()
        ->and(implode(' ', $r['avisos']))->toContain('Taxa Legal ainda sem número para 09/2024');
});

it('taxa_legal com a série inacessível vira erro, como os outros juros indexados', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-09-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $r = regimePersonalizado([new Fase('ipca', 0.0, false, null, 'taxa_legal')])
        ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-09-30'), rendeJuros: true);

    expect($r['juros_cents'])->toBe(0)
        ->and($r['erro'])->toBe('Não foi possível corrigir agora, exibindo valores nominais.');
});

it('poupanca_juros: juros da poupança SEM a TR (a série 196 já inclui a TR)', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'tr', 'mes_referencia' => '2013-12-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'tr', 'mes_referencia' => '2014-12-01', 'valor' => 105, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2013-12-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2014-12-01', 'valor' => 106, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Corrigido pela TR: 100000 × 1,05 = 105000. Juros: 105000 × (1,06/1,05 − 1) = 1000.
    // Com 'poupanca' puro seriam 6300 — a TR contada duas vezes.
    $r = regimePersonalizado([new Fase('tr', 0.0, false, null, 'poupanca_juros')])
        ->aplicar(100000, Carbon::parse('2014-01-01'), Carbon::parse('2014-12-31'), rendeJuros: true);

    expect($r['correcao_cents'])->toBe(5000)->and($r['juros_cents'])->toBe(1000);
});

it('poupanca_juros tem rótulo legível na memória', function () {
    $r = regimePersonalizado([new Fase('tr', 0.0, false, null, 'poupanca_juros')])
        ->aplicar(100000, Carbon::parse('2014-01-01'), Carbon::parse('2014-12-31'), rendeJuros: true);

    // A sigla "Poupança" precisa estar no rótulo: é por ela que o PDF cita a fonte da série
    // (CatalogoIndices::citadosEm casa sigla exata).
    expect($r['indice_label'])->toContain('Poupança (BCB), só os juros')
        ->and(\App\Services\Correcao\CatalogoIndices::citadosEm([$r['indice_label']]))->toContain('poupanca');
});

// ─── Juros ANTERIORES à data de correção (Súm. 362 + Súm. 54 / art. 405 CC) ────

it('juros desde data anterior à data-base: o trecho anterior rende juros sobre o valor nominal', function () {
    // Dano moral: corrige desde o arbitramento (01/10), juros desde a citação (01/09).
    // IGP-M plano (beforeEach) → sem correção. 01/09→01/10 (30 dias) sobre 100000 = 1000;
    // 01/10→31/10 (30 dias) sobre 100000 = 1000. Antes o trecho anterior sumia e dava 1000.
    $r = regimePersonalizado([new Fase('igpm', 1.0, false, null)])
        ->aplicar(100000, Carbon::parse('2024-10-01'), Carbon::parse('2024-10-31'), rendeJuros: true, deJuros: Carbon::parse('2024-09-01'));

    expect($r['correcao_cents'])->toBe(0)
        ->and($r['juros_cents'])->toBe(2000)
        ->and($r['juros_desde'])->toBe('2024-09-01');
});

it('juros anteriores não corrigem o valor antes da data-base', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2024-07-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-08-01', 'valor' => 150, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-09-01', 'valor' => 150, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-10-01', 'valor' => 150, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // A inflação de agosto (+50%) é ANTERIOR à data-base (01/10, base = setembro): não corrige.
    $r = regimePersonalizado([new Fase('ipca', 1.0, false, null)])
        ->aplicar(100000, Carbon::parse('2024-10-01'), Carbon::parse('2024-10-31'), rendeJuros: true, deJuros: Carbon::parse('2024-08-02'));

    expect($r['correcao_cents'])->toBe(0)
        // 02/08→01/10 = 60 dias → 2000; 01/10→31/10 = 30 dias → 1000.
        ->and($r['juros_cents'])->toBe(3000);
});

it('custas não rendem juros nem com data de juros anterior', function () {
    $r = regimePersonalizado([new Fase('igpm', 1.0, false, null)])
        ->aplicar(100000, Carbon::parse('2024-10-01'), Carbon::parse('2024-10-31'), rendeJuros: false, deJuros: Carbon::parse('2024-09-01'));

    expect($r['juros_cents'])->toBe(0);
});

it('juros anteriores à data-base numa fase só-SELIC viram aviso, não somem calados', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'selic', 'mes_referencia' => '2023-02-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2023-03-01', 'valor' => 101, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Fazenda depois da EC 113: fase SELIC sem juros próprios. Citação (01/2022) antes do
    // arbitramento (03/2023): o trecho anterior não tem regra de juros sem correção.
    $r = regimePersonalizado([
        new Fase('ipcae', 0.0, false, null),
        new Fase('selic', 0.0, false, Carbon::parse('2021-12-09')),
    ])->aplicar(100000, Carbon::parse('2023-03-01'), Carbon::parse('2023-03-31'), rendeJuros: true, deJuros: Carbon::parse('2022-01-10'));

    expect($r['juros_cents'])->toBe(0)
        ->and(implode(' ', $r['avisos']))->toContain('Juros de 10/01/2022 a 01/03/2023 não entraram');
});

it('trecho pré-base que atravessa fases: poupança sem TR rende, a parte em SELIC vira aviso', function () {
    IndiceEconomicoCache::insert([
        ['indice' => 'poupanca', 'mes_referencia' => '2021-05-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2021-11-01', 'valor' => 103, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'tr', 'mes_referencia' => '2021-05-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'tr', 'mes_referencia' => '2021-11-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2022-02-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2022-03-01', 'valor' => 101, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Juros desde 01/06/2021, correção desde 01/03/2022. Pré-base: 01/06 → 09/12/2021 na fase
    // IPCA-E + poupança sem TR (poupança +3%, TR plana → 3% sobre o NOMINAL = 3000); 09/12/2021 →
    // 01/03/2022 na fase SELIC, sem juros próprios → aviso. Depois da base: só a SELIC corrige.
    $r = regimePersonalizado([
        new Fase('ipcae', 0.0, false, null, 'poupanca_juros'),
        new Fase('selic', 0.0, false, Carbon::parse('2021-12-09')),
    ])->aplicar(100000, Carbon::parse('2022-03-01'), Carbon::parse('2022-03-31'), rendeJuros: true, deJuros: Carbon::parse('2021-06-01'));

    expect($r['correcao_cents'])->toBe(1000)
        ->and($r['juros_cents'])->toBe(3000)
        ->and($r['juros_desde'])->toBe('2021-06-01')
        ->and(implode(' ', $r['avisos']))->toContain('Juros de 09/12/2021 a 01/03/2022 não entraram');
});

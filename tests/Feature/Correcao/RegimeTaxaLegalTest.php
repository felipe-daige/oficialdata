<?php

use App\Models\IndiceEconomicoCache;
use App\Services\Correcao\BcbClient;
use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\IpeadataClient;
use App\Services\Correcao\Regime\RegimeFactory;
use App\Services\Correcao\Regime\RegimeIpcaPuro;
use App\Services\Correcao\Regime\RegimeTaxaLegal;
use App\Services\Correcao\RepositorioIndices;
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
    // Taxa Legal oficial vem do BCB: offline aqui, os testes de fórmula caem no SELIC − IPCA.
    $this->mock(BcbClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));

    // Sem RefreshDatabase na suíte (ver tests/Pest.php): a unique
    // (indice, mes_referencia) colidiria na 2ª rodada, e o array cache do
    // RepositorioIndices sobrevive o processo inteiro.
    Cache::flush();
    IndiceEconomicoCache::truncate();

    // IPCA número-índice: ago=100, set=100 (0%), out=110 (+10%), nov=110 (0%).
    // SELIC número-índice: ago=100, set=105 (+5%), out=110 (+~4.76%), nov=110.
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-09-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-10-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-11-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2024-09-01', 'valor' => 105, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2024-10-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2024-11-01', 'valor' => 110, 'created_at' => now(), 'updated_at' => now()],
    ]);
});

it('Taxa Legal: correção IPCA + juros SELIC−IPCA, mês negativo zera', function () {
    $regime = new RegimeTaxaLegal(app(CorrecaoMonetaria::class), app(RepositorioIndices::class));

    // de 2024-09-01 a 2024-11-01:
    //   correção IPCA set→nov: 110/100 = 1.1 → 100000 vira 110000 (correcao 10000).
    //   juros set: SELIC 5% − IPCA 0% = 5%. out: SELIC 4.76% − IPCA 10% < 0 → 0%.
    //   soma 5% sobre o corrigido: 110000 × 5% = 5500.
    $r = $regime->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-11-01'), rendeJuros: true);

    expect($r['correcao_cents'])->toBe(10000)
        ->and($r['juros_cents'])->toBe(5500)
        ->and($r['indice_label'])->toBe('IPCA (IBGE)');
});

it('Taxa Legal: custas só corrigem (sem juros)', function () {
    $regime = new RegimeTaxaLegal(app(CorrecaoMonetaria::class), app(RepositorioIndices::class));

    $r = $regime->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-11-01'), rendeJuros: false);

    expect($r['correcao_cents'])->toBe(10000)->and($r['juros_cents'])->toBe(0);
});

it('Taxa Legal: deJuros adia o início dos juros sem afetar a correção', function () {
    $regime = new RegimeTaxaLegal(app(CorrecaoMonetaria::class), app(RepositorioIndices::class));

    // Sem deJuros: juros de set(5%) + out(0%) = 5% sobre corrigido 110000 = 5500.
    $semDeJuros = $regime->aplicar(
        100000,
        Carbon::parse('2024-09-01'),
        Carbon::parse('2024-11-01'),
        rendeJuros: true,
    );
    expect($semDeJuros['juros_cents'])->toBe(5500);

    // Com deJuros = out: só computa out (SELIC 4.76% - IPCA 10% < 0 → zerado) = 0.
    // A correção IPCA set→nov = 10% permanece igual.
    $comDeJuros = $regime->aplicar(
        100000,
        Carbon::parse('2024-09-01'),
        Carbon::parse('2024-11-01'),
        rendeJuros: true,
        deJuros: Carbon::parse('2024-10-01'),
    );
    expect($comDeJuros['juros_cents'])->toBe(0)
        ->and($comDeJuros['correcao_cents'])->toBe(10000);
});

it('IPCA puro: só a correção pelo IPCA do IBGE, sem juros', function () {
    // Pedido de cliente (2026-09-24): cumprimento de sentença com "IPCA/IBGE" puro. Antes só
    // existia escondido no Personalizado (que nasce com 1% a.m. de juros).
    $regime = app(RegimeFactory::class)->criar('ipca_puro');

    // set→nov: 110/100 → correção 10000; rendeJuros=true e ainda assim juros = 0.
    $r = $regime->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-11-01'), rendeJuros: true);

    expect($regime)->toBeInstanceOf(RegimeIpcaPuro::class)
        ->and($r['correcao_cents'])->toBe(10000)
        ->and($r['juros_cents'])->toBe(0)
        ->and($r['indice_label'])->toBe('IPCA (IBGE)')
        ->and($regime->rotulo())->toContain('IBGE');
});

it('IPCA puro é aceito pelo endpoint da prévia', function () {
    $user = \App\Models\User::factory()->create();

    $this->actingAs($user)->postJson(route('app.atualizacao-judicial.previa'), [
        'regime' => 'ipca_puro',
        'data_correcao' => '2024-11-01',
        'lancamentos' => [['tipo' => 'debito', 'descricao' => 'Principal', 'valor_cents' => 100000, 'data' => '2024-09-01']],
    ])->assertOk()->assertJsonPath('memoria.principal_atualizado_cents', 110000);
});

it('Taxa Legal e IPCA puro expõem o trecho do IPCA para a memória', function () {
    foreach (['taxa_legal', 'ipca_puro'] as $slug) {
        $r = app(RegimeFactory::class)->criar($slug)
            ->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-11-01'), rendeJuros: true);

        expect($r['trechos'])->toBe([[
            'indice' => 'ipca', 'mes_de' => '2024-08', 'indice_de' => 100.0,
            'mes_ate' => '2024-11', 'indice_ate' => 110.0, 'fator' => 1.1,
        ]]);
    }
});

it('Taxa Legal: usa a série OFICIAL do BCB (SGS 29543) quando publicada', function () {
    // Bug de 2026-09-24: o SELIC − IPCA do mesmo mês não é a Taxa Legal. O CMN (Res. 5.171/2024)
    // define outra conta, e o BCB publica o número — 100 mil desde 10/09/2024 davam R$ 392,89 a
    // mais de juros que a série oficial.
    // Taxa legal número-índice: set = +0,5%, out = +0,2% (a fórmula antiga daria 5% e 0%).
    IndiceEconomicoCache::insert([
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-09-01', 'valor' => 100.5, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-10-01', 'valor' => 100.701, 'created_at' => now(), 'updated_at' => now()],
    ]);
    $regime = new RegimeTaxaLegal(app(CorrecaoMonetaria::class), app(RepositorioIndices::class));

    $r = $regime->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-11-01'), rendeJuros: true);

    // 0,5% + 0,2% = 0,7% sobre o corrigido 110000 = 770.
    expect($r['juros_cents'])->toBe(770)
        ->and($r['avisos'])->toBe([]);
});

it('Taxa Legal: mês sem taxa publicada nem SELIC/IPCA vira aviso, não juros inventados', function () {
    // IPCA de nov/2024 existe, SELIC de dez/2024 não: dezembro não tem como ser apurado.
    $regime = new RegimeTaxaLegal(app(CorrecaoMonetaria::class), app(RepositorioIndices::class));

    $r = $regime->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-12-20'), rendeJuros: true);

    expect($r['avisos'])->toHaveCount(1)
        ->and($r['avisos'][0])->toContain('12/2024');
});

it('IPCA puro bate com a Calculadora do Cidadão do BCB (inclui o mês da data-base)', function () {
    // Pedido de 2026-09-24: o perito da parte contrária confere pela calculadora pública do BCB,
    // que corrige de 01/2025 a 08/2026 INCLUINDO janeiro — base = número-índice de dez/2024.
    // Números reais do SIDRA (tabela 1737). Antes: base jan/2025 → R$ 53.665,50.
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2024-12-01', 'valor' => 7100.50, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2025-01-01', 'valor' => 7111.86, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2026-08-01', 'valor' => 7633.23, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $r = app(RegimeFactory::class)->criar('ipca_puro')
        ->aplicar(5000000, Carbon::parse('2025-01-15'), Carbon::parse('2026-08-24'), rendeJuros: true);

    expect(5000000 + $r['correcao_cents'])->toBe(5375136)
        ->and($r['trechos'][0]['mes_de'])->toBe('2024-12');
});

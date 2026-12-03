<?php

use App\Models\IndiceEconomicoCache;
use App\Services\Correcao\BcbClient;
use App\Services\Correcao\IpeadataClient;
use App\Services\Correcao\Regime\RegimeFactory;
use App\Services\Correcao\Regime\RegimePersonalizado;
use App\Services\Correcao\Regime\RegimeSelicPura;
use App\Services\Correcao\Regime\RegimeTaxaLegal;
use App\Services\Correcao\Regime\RegimeTema810;
use App\Services\Correcao\SidraClient;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;

// Sem trait de banco, os processos do paralelo dividem o mesmo banco e um apaga as linhas do outro.
uses(DatabaseTransactions::class);

// Sem RefreshDatabase na suíte (ver tests/Pest.php): a unique
// (indice, mes_referencia) colidiria na 2ª rodada, e o array cache do
// RepositorioIndices sobrevive o processo inteiro.
beforeEach(function () {
    Cache::flush();
    IndiceEconomicoCache::truncate();
});

it('cria o regime certo a partir do slug', function () {
    $factory = app(RegimeFactory::class);

    expect($factory->criar('taxa_legal'))->toBeInstanceOf(RegimeTaxaLegal::class)
        ->and($factory->criar('tema810'))->toBeInstanceOf(RegimeTema810::class)
        ->and($factory->criar('selic_pura'))->toBeInstanceOf(RegimeSelicPura::class)
        ->and($factory->criar('personalizado', ['indice' => 'igpm', 'juros_taxa_mensal' => 2.0]))->toBeInstanceOf(RegimePersonalizado::class);
});

it('slug desconhecido cai na Taxa Legal (default legal atual)', function () {
    expect(app(RegimeFactory::class)->criar('qualquer'))->toBeInstanceOf(RegimeTaxaLegal::class);
});

it('personalizado: fase com juros_indice cria juros indexados', function () {
    $this->mock(IpeadataClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(SidraClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(BcbClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    IndiceEconomicoCache::whereIn('indice', ['igpm', 'poupanca'])->delete();
    IndiceEconomicoCache::insert([
        ['indice' => 'igpm', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'igpm', 'mes_referencia' => '2024-10-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2024-08-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2024-10-01', 'valor' => 101, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $regime = app(\App\Services\Correcao\Regime\RegimeFactory::class)->criar('personalizado', [
        'fases' => [
            ['indice' => 'igpm', 'juros_taxa_mensal' => 0, 'juros_indice' => 'poupanca'],
        ],
    ]);

    $r = $regime->aplicar(100000, Carbon::parse('2024-09-01'), Carbon::parse('2024-10-31'), rendeJuros: true);

    expect($r['juros_cents'])->toBe(1000);
});

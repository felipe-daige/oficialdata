<?php

use App\Models\IndiceEconomicoCache;
use App\Services\Correcao\BcbClient;
use App\Services\Correcao\IpeadataClient;
use App\Services\Correcao\MotorAtualizacaoJudicial;
use App\Services\Correcao\PresetSentenca;
use App\Services\Correcao\Regime\RegimeFactory;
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

    // A suíte roda sem RefreshDatabase (ver tests/Pest.php): a unique
    // (indice, mes_referencia) colidiria na 2ª rodada. E o array cache do
    // RepositorioIndices vive o processo inteiro — uma série cacheada por outro
    // arquivo venceria estas linhas e falsearia o golden.
    Cache::flush();
    IndiceEconomicoCache::truncate();
});

function regimeDoPreset(string $preset): \App\Services\Correcao\Regime\RegimeCalculo
{
    return app(RegimeFactory::class)->criar('personalizado', [
        'fases' => PresetSentenca::fases($preset),
    ]);
}

// Débito que ATRAVESSA a Lei 14.905: 1% a.m. até 29/08/2024, IPCA + Taxa Legal depois. O preset
// contra particular não tem mais a EC 113 (regra da Fazenda) — ponto (b) da auditoria de 2026-09-24.
it('golden particular: 1% a.m. até a Lei 14.905, IPCA + Taxa Legal depois', function () {
    IndiceEconomicoCache::insert([
        // IPCA: maio=100 (base de junho), jul=101, out=103,02.
        ['indice' => 'ipca', 'mes_referencia' => '2024-05-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-07-01', 'valor' => 101, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-10-01', 'valor' => 103.02, 'created_at' => now(), 'updated_at' => now()],
        // Taxa Legal 0,5% a.m. em ago, set e out.
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-07-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-08-01', 'valor' => 100.5, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-09-01', 'valor' => 101.0025, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'taxa_legal', 'mes_referencia' => '2024-10-01', 'valor' => 101.5075125, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $r = app(MotorAtualizacaoJudicial::class)->calcular(
        regimeDoPreset('particular'),
        [['tipo' => 'debito', 'descricao' => 'Condenação', 'valor_cents' => 100000,
            'data' => '2024-06-15', 'data_inicio_juros' => '2024-06-15']],
        Carbon::parse('2024-10-31'),
        [],
    );

    // Trecho 1 (15/06 → 30/08, 76 dias): 100000 × 101/100 = 101000; juros 101000 × 1% × 76/30 = 2558,67 → 2559.
    // Trecho 2 (30/08 → 31/10): 101000 × 103,02/101 = 103020; Taxa Legal 2/31×0,5 + 0,5 + 30/31×0,5
    //   = 1,016129% → 103020 × 1,016129% = 1046,82 → 1047.
    $linha = $r['linhas'][0];
    expect($linha['valor_corrigido_cents'])->toBe(103020)
        ->and($linha['juros_cents'])->toBe(2559 + 1047);
});

// Caso Fazenda cruzando os dois marcos: TR até 26/03/2015 (Tema 810),
// IPCA-E até 09/12/2021 (EC 113), SELIC única depois. Juros da poupança
// nas duas primeiras fases; zerados na SELIC.
it('golden fazenda: cruza Tema 810 e EC 113 com juros da poupança', function () {
    IndiceEconomicoCache::insert([
        // Fronteiras em mês: base = dez/13 (mês anterior à data-base); o mês do marco já é da fase
        // nova, então TR vai até fev/15, IPCA-E de fev/15 a nov/21, SELIC de nov/21 a jan/22.
        // TR: +5% entre dez/13 e fev/15.
        ['indice' => 'tr', 'mes_referencia' => '2013-12-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'tr', 'mes_referencia' => '2015-02-01', 'valor' => 105, 'created_at' => now(), 'updated_at' => now()],
        // TR plana na fase IPCA-E: denominador dos juros da poupança sem TR.
        ['indice' => 'tr', 'mes_referencia' => '2021-11-01', 'valor' => 105, 'created_at' => now(), 'updated_at' => now()],
        // IPCA-E: +10% entre fev/15 e nov/21.
        ['indice' => 'ipcae', 'mes_referencia' => '2015-02-01', 'valor' => 200, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipcae', 'mes_referencia' => '2021-11-01', 'valor' => 220, 'created_at' => now(), 'updated_at' => now()],
        // SELIC: +1% entre nov/21 e jan/22.
        ['indice' => 'selic', 'mes_referencia' => '2021-11-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2022-01-01', 'valor' => 101, 'created_at' => now(), 'updated_at' => now()],
        // Poupança: +6% na fase TR; +6% na fase IPCA-E.
        ['indice' => 'poupanca', 'mes_referencia' => '2013-12-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2015-02-01', 'valor' => 106, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'poupanca', 'mes_referencia' => '2021-11-01', 'valor' => 112.36, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $r = app(MotorAtualizacaoJudicial::class)->calcular(
        regimeDoPreset('fazenda'),
        [['tipo' => 'debito', 'descricao' => 'Condenação', 'valor_cents' => 100000, 'data' => '2014-01-01']],
        Carbon::parse('2022-01-31'),
        [],
    );

    // Fase TR:     100000 × 1,05 = 105000; juros poupança SEM TR: 1,06/1,05 − 1 = 0,952381% → 1000.
    // Fase IPCA-E: 105000 × 1,10 = 115500; juros: poupança 1,06 / TR 1,00 (plana) = 6% → 6930.
    // Fase SELIC:  115500 × 1,01 = 116655; juros 0.
    // (Antes: 6300 + 6930 — a TR entrava nos juros da fase em que ela já corrigia.)
    $linha = $r['linhas'][0];
    expect($linha['valor_corrigido_cents'])->toBe(116655)
        ->and($linha['juros_cents'])->toBe(1000 + 6930)
        ->and($linha['subtotal_cents'])->toBe(116655 + 7930);
});

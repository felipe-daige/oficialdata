<?php

use App\Models\IndiceEconomicoCache;
use App\Services\Correcao\BcbClient;
use App\Services\Correcao\IpeadataClient;
use App\Services\Correcao\MotorAtualizacaoJudicial;
use App\Services\Correcao\PresetSentenca;
use App\Services\Correcao\Regime\RegimeFactory;
use App\Services\Correcao\SidraClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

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

// Condenação real da prospecção (dano moral + material contra particular).
// Ambas as verbas têm origem APÓS a EC 113 → o sistema resolve sozinho:
// só a fase SELIC única gera valor, apesar de a sentença citar IGPM + 1%.
it('golden particular: dano moral + material caem inteiros na SELIC única', function () {
    // SELIC sintética: 4% entre out/22 e out/24; 2% entre out/24 e jan/25. A base de cada débito
    // é o mês ANTERIOR à data (a inflação do mês da data-base entra, como no BCB).
    IndiceEconomicoCache::insert([
        ['indice' => 'selic', 'mes_referencia' => '2022-10-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2024-10-01', 'valor' => 104, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2025-01-01', 'valor' => 106.08, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $r = app(MotorAtualizacaoJudicial::class)->calcular(
        regimeDoPreset('particular'),
        [
            // Dano moral: R$ 8.000,00, correção desde 06/11/2024, juros desde a citação 17/10/2023.
            ['tipo' => 'debito', 'descricao' => 'Dano moral', 'valor_cents' => 800000,
                'data' => '2024-11-06', 'data_inicio_juros' => '2023-10-17'],
            // Dano material: R$ 7.155,04, correção desde 23/11/2022, juros desde o evento 24/10/2022.
            ['tipo' => 'debito', 'descricao' => 'Dano material', 'valor_cents' => 715504,
                'data' => '2022-11-23', 'data_inicio_juros' => '2022-10-24'],
        ],
        Carbon::parse('2025-01-31'),
        [],
    );

    // Dano moral: 800000 × (106.08/104) = ×1,02 → 816000; juros 0 (SELIC única).
    expect($r['linhas'][0]['valor_corrigido_cents'])->toBe(816000)
        ->and($r['linhas'][0]['juros_cents'])->toBe(0);

    // Dano material: 715504 × (106.08/100) = ×1,0608 → 759007; juros 0.
    expect($r['linhas'][1]['valor_corrigido_cents'])->toBe(759007)
        ->and($r['linhas'][1]['juros_cents'])->toBe(0);

    expect($r['principal_atualizado_cents'])->toBe(816000 + 759007);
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

    // Fase TR:     100000 × 1,05  = 105000; juros poupança 6% de 105000 = 6300.
    // Fase IPCA-E: 105000 × 1,10  = 115500; juros poupança 6% de 115500 = 6930.
    // Fase SELIC:  115500 × 1,01  = 116655; juros 0.
    $linha = $r['linhas'][0];
    expect($linha['valor_corrigido_cents'])->toBe(116655)
        ->and($linha['juros_cents'])->toBe(6300 + 6930)
        ->and($linha['subtotal_cents'])->toBe(116655 + 13230);
});

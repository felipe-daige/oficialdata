<?php

use App\Models\Account;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\CustoFonte;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

dataset('desconto de consultas por plano investigativo', [
    'Investigação 5' => ['investigacao_50', 30], 'Investigação 15' => ['investigacao_100', 50],
    'Investigação 50' => ['investigacao_ilimitado', 70],
]);

dataset('desconto de relatórios por plano', [
    'Essencial' => ['essencial', 15], 'Profissional' => ['profissional', 30],
    'Escritório' => ['escritorio', 50], 'Comercial' => ['corporativo', 80],
    'Investigação 5' => ['investigacao_50', 15], 'Investigação 15' => ['investigacao_100', 30],
    'Investigação 50' => ['investigacao_ilimitado', 50],
]);

dataset('escada com cota diária', ['essencial', 'profissional', 'escritorio', 'corporativo']);

/*
 * Regra única da cota diária (08/12/2026): fora da cota do dia, consulta que é da cota custa o
 * excedente (R$ 0,50, nunca acima da tabela), e o resto custa a tabela do Gratuito, sem desconto do
 * plano. Nos dois casos valem o piso de custo e o de fonte sensível. Repasse de cartório e fonte grátis
 * ficam fora, como antes.
 */
test('todo item pago da escada: excedente na cota do dia, tabela no resto', function (string $codigo) {
    $u = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);
    $cat = app(CatalogoFontesAvulsas::class);
    $excedente = (float) config('planos.cota_diaria.excedente');
    $margemMin = (float) config('advocacia.margem_minima_pct', 20) / 100;
    $desvios = [];

    foreach ($cat->chavesDisponiveis() as $chave) {
        $tabela = $cat->precoGratuitoDe($chave);
        if ($tabela <= 0.0 || AcordoComercial::ehRepasse($chave)) {
            continue;
        }
        $naCota = \App\Support\Consultas\EixoFranquia::de($chave, true, false, false, true) === \App\Support\Consultas\EixoFranquia::CONSULTAS;
        if ($naCota) {
            $esperado = AcordoComercial::piso($chave, min($excedente, $tabela), $u->id);
        } else {
            $custo = (float) (config("advocacia.custo_maximo.{$chave}") ?? CustoFonte::de($chave) ?? 0.0);
            $esperado = max($tabela, $custo > 0 ? round($custo * (1 + $margemMin), 2) : 0.0, AcordoComercial::piso($chave, 0.0, $u->id));
        }
        $cobrado = round($cat->precoDe($chave, [], $u->id), 2);
        if (abs($cobrado - round($esperado, 2)) > 0.01) {
            $desvios[$chave] = ($naCota ? 'na cota' : 'à parte')." cobrado {$cobrado}, esperado {$esperado} (tabela {$tabela})";
        }
    }

    expect($desvios)->toBe([]);
})->with('escada com cota diária');

/*
 * Regra única de preço (spec 2026-10-14 §2.1): fora da cota, todo item pago custa a tabela (preço
 * do Gratuito) menos o desconto do plano. Exceções, e só estas: (1) repasse de cartório, (2) piso
 * de custo/margem/sensível, (3) topo custo + R$ 0,10 (fora deste dataset), (4) fonte grátis.
 */
test('todo item pago fora da cota custa tabela − desconto do plano', function (string $codigo, int $desconto) {
    $u = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);
    $cat = app(CatalogoFontesAvulsas::class);
    $margemMin = (float) config('advocacia.margem_minima_pct', 20) / 100;
    $desvios = [];

    foreach ($cat->chavesDisponiveis() as $chave) {
        $tabela = $cat->precoGratuitoDe($chave);
        if ($tabela <= 0.0 || AcordoComercial::ehRepasse($chave)) {
            continue; // exceções (4) grátis e (1) repasse
        }
        $esperado = round($tabela * (1 - $desconto / 100), 2);
        $custo = (float) (config("advocacia.custo_maximo.{$chave}") ?? CustoFonte::de($chave) ?? 0.0);
        $piso = max($custo > 0 ? round($custo * (1 + $margemMin), 2) : 0.0, AcordoComercial::piso($chave, 0.0, $u->id));
        $esperado = max($esperado, $piso); // exceção (2) piso
        $cobrado = round($cat->precoDe($chave, [], $u->id), 2);
        if (abs($cobrado - $esperado) > 0.01) {
            $desvios[$chave] = "cobrado {$cobrado}, esperado {$esperado} (tabela {$tabela})";
        }
    }

    expect($desvios)->toBe([]);
})->with('desconto de consultas por plano investigativo');

test('relatórios usam o mesmo desconto do plano', function (string $codigo, int $desconto) {
    $u = usuarioNoPlano($codigo);
    expect((int) app(EntitlementService::class)->capability($u, 'desconto_relatorios_pct'))->toBe($desconto);
})->with('desconto de relatórios por plano');

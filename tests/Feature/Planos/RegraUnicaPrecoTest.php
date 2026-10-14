<?php

use App\Models\Account;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\CustoFonte;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

dataset('planos pagos com desconto único', [
    'Essencial' => ['essencial', 15], 'Profissional' => ['profissional', 30],
    'Escritório' => ['escritorio', 50], 'Comercial' => ['corporativo', 80],
    'Investigação 50' => ['investigacao_50', 15], 'Investigação 100' => ['investigacao_100', 30],
    'Investigação Ilimitado' => ['investigacao_ilimitado', 50],
]);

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
})->with('planos pagos com desconto único');

test('relatórios usam o mesmo desconto do plano', function (string $codigo, int $desconto) {
    $u = usuarioNoPlano($codigo);
    expect((int) app(EntitlementService::class)->capability($u, 'desconto_relatorios_pct'))->toBe($desconto);
})->with('planos pagos com desconto único');

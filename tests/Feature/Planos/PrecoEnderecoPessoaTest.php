<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Consultas\MargemOnrResolver;
use Database\Seeders\ConsultaKitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Felipe, 18/12/2026: achar o endereço de uma pessoa ficou mais caro, na tela e na API.
const CONJUNTO_ENDERECO = ['investigativa_cpf', 'cadastro_quod'];

beforeEach(function () {
    config(['consultas.sollos_ativo' => true, 'consultas.providers.sollos.token' => 'sk_teste', 'telegram.ponte.ativa' => true, 'telegram.skynet.comandos.cpf' => true, 'telegram.skynet.comandos.nome' => true]);
    (new ConsultaKitSeeder)->run();
    $admin = \App\Models\User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin);
});

it('cobra R$ 19,90 pela localização e R$ 9,90 pela Quod e pela busca por nome, na tela e na API', function () {
    $user = usuarioNoPlano('free');
    $catalogo = app(CatalogoFontesAvulsas::class);

    foreach ([[], ['canal' => MargemOnrResolver::CANAL_API]] as $canal) {
        expect($catalogo->precificar(['investigativa_cpf'], $user->id, $canal)['total'])->toBe(19.90)
            ->and($catalogo->precificar(['cadastro_quod'], $user->id, $canal)['total'])->toBe(9.90)
            ->and($catalogo->precificar(['busca_cpf_por_nome'], $user->id, $canal)['total'])->toBe(9.90);
    }
});

it('cobra R$ 24,90 pelas duas juntas, e o card anuncia o mesmo que o débito', function () {
    $user = usuarioNoPlano('free');
    $catalogo = app(CatalogoFontesAvulsas::class);
    $r = $catalogo->precificar(CONJUNTO_ENDERECO, $user->id);
    $card = collect($catalogo->kits($user->id))->firstWhere('slug', 'endereco-atualizado');

    expect($r['kit']['nome'] ?? null)->toBe('Endereço atualizado')
        ->and($r['precos'])->toBe(['investigativa_cpf' => 16.63, 'cadastro_quod' => 8.27])
        ->and($r['total'])->toBe(24.90)
        ->and($card['preco_bruto'])->toBe(29.80)->and($card['preco_total'])->toBe(24.90);
});

it('com plano, as duas juntas nunca saem mais caras que separadas', function (string $codigo, float $juntas, float $separadas) {
    $user = usuarioNoPlano($codigo);
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->precificar(CONJUNTO_ENDERECO, $user->id)['total'])->toBe($juntas)
        ->and(round($catalogo->precoDe('investigativa_cpf', [], $user->id) + $catalogo->precoDe('cadastro_quod', [], $user->id), 2))->toBe($separadas);
})->with([
    ['essencial', 24.90, 29.80], ['profissional', 24.90, 29.80], ['escritorio', 24.90, 29.80], ['enterprise', 1.00, 1.00],
    // O desconto do plano de investigação já é maior que o do conjunto, e os dois não se somam.
    ['investigacao_50', 20.86, 20.86], ['investigacao_100', 14.90, 14.90], ['investigacao_ilimitado', 8.94, 8.94],
]);

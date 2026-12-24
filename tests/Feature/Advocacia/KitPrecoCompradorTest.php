<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FranquiaCota;
use Database\Seeders\ConsultaKitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// O card do kit, o selo do card de fonte e a soma local da tela falam o mesmo preço da revisão
// (18/12/2026): quem tem Investigação 15 via R$ 24,90 no kit "Endereço atualizado", R$ 12,45 no
// rodapé e R$ 0,00 na revisão, porque as duas consultas entram na cota dele.

beforeEach(function () {
    config([
        'consultas.sollos_ativo' => true, 'consultas.providers.sollos.token' => 'token-falso',
        'telegram.ponte.ativa' => true, 'telegram.skynet.comandos.cpf' => true,
        'advocacia.fontes_publicas_liberadas' => array_merge((array) config('advocacia.fontes_publicas_liberadas'), ['cadastro_quod', 'investigativa_cpf']),
        'advocacia.fontes_liberacao_por_conta' => [],
    ]);
    (new ConsultaKitSeeder)->run();
});

function kitEnderecoPara(int $userId): array
{
    // A conta nasce no primeiro acesso (middleware); fora de request, criar aqui.
    app(App\Services\Accounts\AccountService::class)->ensureForOwner(App\Models\User::findOrFail($userId));
    app()->forgetInstance(CatalogoFontesAvulsas::class);

    return collect(app(CatalogoFontesAvulsas::class)->kits($userId))->firstWhere('slug', 'endereco-atualizado');
}

it('no plano com cota, o kit sai na cota e com o preço do plano', function () {
    $kit = kitEnderecoPara(usuarioNoPlano('investigacao_100')->id);

    expect($kit['preco_total'])->toBe(24.90)
        ->and($kit['preco_comprador'])->toBe(12.45)
        ->and($kit['na_cota'])->toBe(2)
        ->and($kit['preco_fora_da_cota'])->toBe(0.0);
});

it('sem plano, o kit mostra o preço de sempre e nada na cota', function () {
    $kit = kitEnderecoPara(App\Models\User::factory()->create()->id);

    expect($kit['na_cota'])->toBe(0)
        ->and($kit['preco_comprador'])->toBe($kit['preco_total']);
});

it('com a localização do dia usada, só o bureau sai na cota', function () {
    $user = usuarioNoPlano('investigacao_100');
    $franquia = Mockery::mock(FranquiaCota::class, [app(App\Services\Entitlements\EntitlementService::class)])->makePartial();
    $franquia->shouldReceive('restante')->andReturnUsing(fn ($u, string $eixo) => $eixo === 'localizacao' ? 0 : 30);
    app()->instance(FranquiaCota::class, $franquia);

    $kit = kitEnderecoPara($user->id);

    expect($kit['na_cota'])->toBe(1)
        ->and($kit['preco_fora_da_cota'])->toBe(8.31);
});

it('na tela, o kit leva o selo da cota e o card de localização leva a cota para o rodapé', function () {
    $user = usuarioNoPlano('investigacao_100');

    $html = $this->actingAs($user)->get('/app/consultas?documento=52998224725')->assertOk()->getContent();

    $inicioKit = strpos($html, 'data-nome="Endereço atualizado"');
    expect($inicioKit)->not->toBeFalse();
    $cardKit = substr($html, $inicioKit, strpos($html, '</button>', $inicioKit) - $inicioKit);
    // Selo de consumo (24/12/2026). As fontes deste kit gastam eixos diferentes (localização e
    // consultas): sem um número só do servidor, o selo vai sem contador, nunca com um inventado.
    expect($cardKit)->toContain('<span class="seloPalavra">Na Cota</span>')
        ->not->toContain('seloApoio')
        ->not->toContain('R$ 12,89');

    $input = strpos($html, 'value="investigativa_cpf"');
    $inicioCard = strrpos(substr($html, 0, $input), 'fonte-opt fonte-opt--selecionavel');
    $cardFonte = substr($html, $inicioCard, $input - $inicioCard + 2000);
    // A cota vai no selo do rodapé do card, com as usadas e o total que o card carrega.
    expect($cardFonte)->toContain('data-cota-usado="0"', 'data-cota-limite="15"')
        ->not->toContain('>À Parte</span>')
        ->toContain('data-cota-eixo="localizacao"')
        ->toContain('data-cota-restante="15"');
});

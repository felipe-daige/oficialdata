<?php

use App\Models\BemEncontrado;
use App\Models\CartorioServentia;
use App\Models\User;
use App\Support\Bem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Pesquisa Prévia já gravada: o `cns` mora no jsonb, o ordinal sai do NOME do cartório. */
function cnsBemEncontrado(?string $cns, string $cartorio, string $uf, string $municipio, string $matricula = '1'): BemEncontrado
{
    $user = User::first() ?? User::factory()->create();

    return BemEncontrado::create([
        'user_id' => $user->id,
        'alvo_tipo' => BemEncontrado::ALVO_CLIENTE,
        'alvo_documento' => '12345678909',
        'tipo' => Bem::TIPO_IMOVEL_MATRICULADO,
        'identificador' => "{$uf}-{$municipio}-{$cartorio}-{$matricula}",
        'confianca' => 'INDICIO',
        'fonte' => 'pesquisa_previa_bens',
        'uf' => $uf,
        'municipio' => $municipio,
        'detalhes' => array_filter(['cartorio' => $cartorio, 'matricula' => $matricula, 'cns' => $cns]),
    ]);
}

function cnsSemearDourados(?string $cns1 = null): void
{
    foreach (['matricula', 'certidao'] as $servico) {
        foreach ([1, 2] as $ordinal) {
            CartorioServentia::create([
                'servico' => $servico, 'uf' => 'MS', 'municipio' => 'DOURADOS', 'municipio_slug' => 'dourados',
                'opcao_cidade' => 'DOURADOS', 'cidade_base_slug' => 'dourados', 'ordinal' => $ordinal,
                'nome' => $ordinal.'º Ofício de Registro de Imóveis de Dourados', 'enderecavel' => true,
                'id_cidade_portal' => 5003702, 'id_portal' => $ordinal, 'atende' => true,
                'cns' => $ordinal === 1 ? $cns1 : null, 'medido_em' => '2026-10-29',
            ]);
        }
    }
}

it('preenche o CNS a partir da pesquisa prévia já gravada', function () {
    cnsSemearDourados();
    cnsBemEncontrado('062661', '1º RI de Dourados', 'MS', 'Dourados');

    $this->artisan('onr:cns-serventias')->assertSuccessful();

    // O CNS é da serventia, não do serviço: as duas linhas do 1º RI recebem; o 2º segue nulo.
    expect(CartorioServentia::where('ordinal', 1)->pluck('cns')->all())->toBe(['062661', '062661'])
        ->and(CartorioServentia::where('ordinal', 2)->whereNotNull('cns')->count())->toBe(0);
});

it('deixa nulo quando duas origens discordam do mesmo CNS e imprime a divergência', function () {
    cnsSemearDourados();
    cnsBemEncontrado('062661', '1º RI de Dourados', 'MS', 'Dourados', '10');
    cnsBemEncontrado('999999', '1º Ofício de Dourados', 'MS', 'Dourados', '20');

    $this->artisan('onr:cns-serventias')
        ->expectsOutputToContain('Conflito MS dourados 1º: registros divergem no CNS (062661 em 1 registro(s), 999999 em 1 registro(s))')
        ->assertSuccessful();

    expect(CartorioServentia::whereNotNull('cns')->count())->toBe(0);
});

it('não sobrescreve CNS já medido', function () {
    cnsSemearDourados('111111');
    cnsBemEncontrado('062661', '1º RI de Dourados', 'MS', 'Dourados');

    $this->artisan('onr:cns-serventias')->assertSuccessful();

    expect(CartorioServentia::where('ordinal', 1)->pluck('cns')->unique()->all())->toBe(['111111']);
});

it('ignora registro sem ordinal ou sem CNS, sem deduzir pelo município', function () {
    cnsSemearDourados();
    cnsBemEncontrado('062661', 'Serviço de Registro de Imóveis de Dourados', 'MS', 'Dourados', '1');
    cnsBemEncontrado(null, '2º RI de Dourados', 'MS', 'Dourados', '2');

    $this->artisan('onr:cns-serventias')->assertSuccessful();

    expect(CartorioServentia::whereNotNull('cns')->count())->toBe(0);
});

it('não grava quando o ordinal casa mais de uma serventia da tabela', function () {
    foreach (['A', 'B'] as $i => $sufixo) {
        CartorioServentia::create([
            'servico' => 'matricula', 'uf' => 'RJ', 'municipio' => 'NITERÓI', 'municipio_slug' => 'niteroi',
            'opcao_cidade' => "NITERÓI - 2º RI {$sufixo}", 'cidade_base_slug' => 'niteroi', 'ordinal' => 2,
            'nome' => '2º RI', 'enderecavel' => true, 'id_cidade_portal' => 3303302, 'id_portal' => $i + 1,
            'atende' => true, 'cns' => null, 'medido_em' => '2026-10-29',
        ]);
    }
    cnsBemEncontrado('123456', '2º RI de Niterói', 'RJ', 'Niterói');

    $this->artisan('onr:cns-serventias')->expectsOutputToContain('123456')->assertSuccessful();

    expect(CartorioServentia::whereNotNull('cns')->count())->toBe(0);
});

it('não grava quando municípios grafados diferente caem na mesma serventia com CNS divergentes', function () {
    CartorioServentia::create([
        'servico' => 'matricula', 'uf' => 'RJ', 'municipio' => 'NITERÓI', 'municipio_slug' => 'niteroi',
        'opcao_cidade' => 'NITERÓI - 7º RI', 'cidade_base_slug' => 'niteroi-base', 'ordinal' => 7,
        'nome' => '7º RI', 'enderecavel' => true, 'id_cidade_portal' => 1, 'id_portal' => 1,
        'atende' => true, 'cns' => null, 'medido_em' => '2026-10-29',
    ]);
    cnsBemEncontrado('111111', '7º RI de Niterói', 'RJ', 'Niterói');
    cnsBemEncontrado('222222', '7º RI de Niterói Base', 'RJ', 'Niterói Base');

    $this->artisan('onr:cns-serventias')
        ->expectsOutputToContain('divergem no CNS')
        ->assertSuccessful();

    expect(CartorioServentia::whereNotNull('cns')->count())->toBe(0);
});

it('não usa o município do imóvel quando o cartório é de outra cidade', function () {
    CartorioServentia::create([
        'servico' => 'matricula', 'uf' => 'SP', 'municipio' => 'FERNANDO PRESTES', 'municipio_slug' => 'fernando-prestes',
        'opcao_cidade' => 'FERNANDO PRESTES', 'cidade_base_slug' => 'fernando-prestes', 'ordinal' => 1,
        'nome' => 'RI de Fernando Prestes', 'enderecavel' => true, 'id_cidade_portal' => 1, 'id_portal' => 1,
        'atende' => true, 'cns' => null, 'medido_em' => '2026-10-29',
    ]);
    cnsBemEncontrado('333333', '1º Ofício de RI de Taquaritinga', 'SP', 'Fernando Prestes');

    $this->artisan('onr:cns-serventias')
        ->expectsOutputToContain('1 com nome que não confere')
        ->assertSuccessful();

    expect(CartorioServentia::whereNotNull('cns')->count())->toBe(0);
});

it('completa a linha nula quando a outra do mesmo grupo já tem o mesmo CNS', function () {
    cnsSemearDourados('062661');
    CartorioServentia::where('ordinal', 1)->where('servico', 'certidao')->update(['cns' => null]);
    cnsBemEncontrado('062661', '1º RI de Dourados', 'MS', 'Dourados');

    $this->artisan('onr:cns-serventias')->assertSuccessful();

    expect(CartorioServentia::where('ordinal', 1)->pluck('cns')->all())->toBe(['062661', '062661']);
});

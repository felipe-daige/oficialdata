<?php

use App\Models\ConsultaLote;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O resumo da tela e o débito têm que dar o MESMO número.
 *
 * Defeito achado em 2026-08-11: `calcular-custo` precificava sem o alvo, então
 * `CatalogoFontesAvulsas::precoDe()` caía no `precoReferencia()` — o piso da vitrine, R$ 31,00,
 * calculado sobre o cartório mais barato do país (Belo Horizonte, R$ 9,79 de emolumento). A tela
 * dizia "Total R$ 31,00" e o `executarFontes`, que precifica COM o alvo, debitava R$ 44,00 do
 * cartório de Taquaritinga/SP.
 *
 * Cobrar acima do exibido é pior que qualquer indisponibilidade: o cliente autoriza um valor e paga
 * outro. E o erro é silencioso dos dois lados — cada metade estava certa isolada.
 *
 * O piso continua existindo (a vitrine precisa de um número antes de haver imóvel), mas agora ele
 * se declara: `preco_estimado: true` e a tela troca "Total" por "A partir de".
 */
beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();

    [, $this->participanteId, $userId] = montarLoteParticipante();
    $this->user = User::findOrFail($userId);

    // Saldo folgado: aqui o objeto do teste é o VALOR debitado, não o gate de saldo.
    app(\App\Services\SaldoService::class)->add($this->user, 500.00, type: 'manual_add');
    $this->user->refresh();

    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
    config()->set('consultas.registradores.login', 'teste@oficialdata.test');
    config()->set('consultas.registradores.senha', 'segredo-de-teste');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');

    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08)
        ->shouldReceive('municipios')->andReturn([]);
});

function imovelCompleto(): array
{
    return [
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ];
}

it('o preview com imóvel devolve o preço real do cartório, não o piso', function () {
    $resposta = $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['registradores_matricula'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PF'],
        'dados_pf' => [array_merge(['tipo' => 'participante', 'id' => $this->participanteId], imovelCompleto())],
    ])->assertOk();

    // (23,08 emolumento + 0,48 API) × 1,25 (margem "demais", sem plano) = 29,45, AO CENTAVO.
    // O arredondamento pra cima saiu em 2026-08-21 junto com a margem fixa em reais.
    expect((float) $resposta->json('custo_total_reais'))->toBe(29.45)
        ->and($resposta->json('preco_estimado'))->toBeFalse();
});

it('o número do resumo é exatamente o que sai do saldo', function () {
    Bus::fake();

    $preview = $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['registradores_matricula'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PF'],
        'dados_pf' => [array_merge(['tipo' => 'participante', 'id' => $this->participanteId], imovelCompleto())],
    ])->assertOk();

    $saldoAntes = app(\App\Services\SaldoService::class)->getBalance($this->user);

    $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$this->participanteId],
        'fontes' => ['registradores_matricula'],
        'tab_id' => 'tab-preco-casado',
        'dados_pf' => [array_merge(['tipo' => 'participante', 'id' => $this->participanteId], imovelCompleto())],
    ])->assertOk();

    $debitado = round($saldoAntes - app(\App\Services\SaldoService::class)->getBalance($this->user->fresh()), 2);

    expect($debitado)->toBe((float) $preview->json('custo_total_reais'));
    expect((float) ConsultaLote::where('tab_id', 'tab-preco-casado')->firstOrFail()->creditos_cobrados)
        ->toBe((float) $preview->json('custo_total_reais'));
});

it('sem imóvel preenchido o número se declara piso', function () {
    $resposta = $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['registradores_matricula'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PF'],
    ])->assertOk();

    // O piso segue sendo mostrado — a vitrine precisa de um número antes de existir imóvel. O que
    // não pode é ele se passar por total.
    expect($resposta->json('preco_estimado'))->toBeTrue();
});

it('imóvel incompleto não vira total — cartório sem número não cota', function () {
    $resposta = $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['registradores_matricula'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PF'],
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $this->participanteId,
            'imovel_matricula' => '21916',
            'imovel_cartorio' => '',
            'imovel_municipio' => 'Taquaritinga',
            'imovel_uf' => 'SP',
        ]],
    ])->assertOk();

    expect($resposta->json('preco_estimado'))->toBeTrue();
});

it('soma por alvo em vez de multiplicar o primeiro — emolumento varia por município', function () {
    // Dois imóveis, dois cartórios. Multiplicar o preço do primeiro por 2 cobraria o município
    // errado; com emolumento igual nos dois o teste ainda pega o caminho da SOMA.
    $resposta = $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['registradores_matricula'],
        'quantidade' => 2,
        'tipos_pessoa' => ['PF'],
        'dados_pf' => [
            array_merge(['tipo' => 'participante', 'id' => $this->participanteId], imovelCompleto()),
            array_merge(['tipo' => 'participante', 'id' => $this->participanteId], imovelCompleto(), [
                'imovel_municipio' => 'Campinas',
            ]),
        ],
    ])->assertOk();

    // Dois imóveis a R$ 29,45 cada (margem "demais", sem plano) — soma por alvo, não multiplica.
    expect((float) $resposta->json('custo_total_reais'))->toBe(58.9)
        ->and($resposta->json('preco_estimado'))->toBeFalse();
});

it('dados_pf truncado não subestima o total', function () {
    // 3 alvos na tela, 1 contexto no corpo: somar só o que veio mostraria 1/3 do preço. Cai no
    // caminho do piso × quantidade, declarado como estimativa.
    $resposta = $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['registradores_matricula'],
        'quantidade' => 3,
        'tipos_pessoa' => ['PF'],
        'dados_pf' => [array_merge(['tipo' => 'participante', 'id' => $this->participanteId], imovelCompleto())],
    ])->assertOk();

    expect($resposta->json('preco_estimado'))->toBeTrue();
    expect($resposta->json('custo_total_reais'))->toBeGreaterThan($resposta->json('preco_por_alvo_reais'));
});

it('a tela declara quais fontes têm preço de repasse', function () {
    // Sem esta marca no HTML, o resumo local (data-preco, que é piso) se anuncia como Total no
    // instante entre marcar a fonte e a resposta do servidor chegar.
    $this->actingAs($this->user)->get('/app/consultas')
        ->assertOk()
        ->assertSee('data-preco-a-partir-de="1"', escape: false);
});

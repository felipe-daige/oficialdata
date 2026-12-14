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

    // Sem plano, AO CENTAVO. Tela do Gratuito desde 25/11/2026: 23,08 + 0,48 de execução + 29,90 de taxa = 53,46.
    expect((float) $resposta->json('custo_total_reais'))->toBe(53.46)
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

    // Dois imóveis a R$ 53,46 cada (sem plano): soma por alvo, não multiplica.
    expect((float) $resposta->json('custo_total_reais'))->toBe(106.92)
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

// Desconto por volume no mês (07/12/2026): o resumo aplica a MESMA posição de cada célula que o débito.
// Sem isto, um lote que atravessa a divisa mostrava todas as células na faixa do 1º ato, o executar
// cobrava menos e o "total_confirmado" recusava a compra com "O valor mudou" a cada nova cotação.
it('volume: o resumo de um lote que atravessa a divisa é o que sai do saldo', function () {
    Bus::fake();
    foreach (range(1, 9) as $i) {
        app(\App\Services\Consultas\VolumeMensal::class)
            ->registrar($this->user, \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', "antes:{$i}", null);
    }
    app(\App\Services\Consultas\VolumeMensal::class)->esquecer();
    // Dois participantes: a execução junta linhas da MESMA pessoa num alvo só (comportamento anterior).
    $outro = \Illuminate\Support\Facades\DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($this->user->id), 'user_id' => $this->user->id, 'documento' => '52998224725',
        'razao_social' => 'OUTRO ALVO', 'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $dados = [
        array_merge(['tipo' => 'participante', 'id' => $this->participanteId], imovelCompleto()),
        array_merge(['tipo' => 'participante', 'id' => $outro], imovelCompleto(), ['imovel_matricula' => '21917']),
    ];

    $preview = $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['registradores_matricula'], 'quantidade' => 2, 'tipos_pessoa' => ['PF'], 'dados_pf' => $dados,
    ])->assertOk();

    // Na TELA a faixa de volume não vale desde a cota diária (08/12/2026, só na API): os dois atos
    // saem na Padrão (29,90), cada um com 23,08 + 0,48. O que importa aqui segue: prévia = débito.
    expect((float) $preview->json('custo_total_reais'))->toBe(round((23.08 + 0.48 + 29.90) * 2, 2));

    $saldoAntes = app(\App\Services\SaldoService::class)->getBalance($this->user);
    $this->actingAs($this->user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$this->participanteId, $outro], 'fontes' => ['registradores_matricula'],
        'tab_id' => 'tab-volume-divisa', 'dados_pf' => $dados,
        'total_confirmado' => (float) $preview->json('custo_total_reais'),
    ])->assertOk();

    expect(round($saldoAntes - app(\App\Services\SaldoService::class)->getBalance($this->user->fresh()), 2))
        ->toBe((float) $preview->json('custo_total_reais'));
});

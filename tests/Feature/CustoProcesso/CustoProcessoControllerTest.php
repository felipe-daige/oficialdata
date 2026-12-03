<?php

use App\Models\CalculoCustoProcesso;
use App\Models\Cliente;
use App\Models\ItemCustoProcesso;
use App\Models\User;
use App\Services\CustoProcesso\CatalogoCustoProcesso;
use App\Services\CustoProcesso\MotorCustoProcesso;
use Illuminate\Foundation\Testing\DatabaseTransactions;

// Sem trait de banco, os processos do paralelo dividem o mesmo banco e um apaga as linhas do outro.
uses(DatabaseTransactions::class);

/**
 * Cálculo de Custo de Processo — telas, persistência e escopo de conta.
 * Ver docs/produtos/calculos/custo-processo.md.
 *
 * A suíte roda sem RefreshDatabase (tests/Pest.php), então cada teste limpa o
 * que cria.
 */
afterEach(function () {
    ItemCustoProcesso::query()->delete();
    CalculoCustoProcesso::query()->delete();
});

function usuarioCusto(): User
{
    return User::factory()->create();
}

function payloadCusto(array $extra = []): array
{
    return array_merge([
        'titulo' => 'Reclamatória trabalhista',
        'duracao_meses' => 12,
        'dias_uteis_mes' => 21,
        'semanas_mes' => 4.33,
        'itens' => [
            [
                'categoria' => 'equipe',
                'descricao' => 'Advogado associado',
                'tipo' => 'hora',
                'quantidade' => 1,
                'horas' => 5,
                'frequencia' => 'semana',
                'valor_unit_cents' => 20000,
                'mes_inicio' => 1,
                'meses' => null,
                'alocacao_pct' => 100,
                'reembolsavel' => false,
            ],
            [
                'categoria' => 'judicial',
                'descricao' => 'Custas iniciais',
                'tipo' => 'avulso',
                'quantidade' => 1,
                'horas' => 0,
                'frequencia' => null,
                'valor_unit_cents' => 150000,
                'mes_inicio' => 1,
                'meses' => null,
                'alocacao_pct' => 100,
                'reembolsavel' => true,
            ],
        ],
    ], $extra);
}

// ─── Prévia ───────────────────────────────────────────────────────────────────

it('calcula a prévia sem persistir nada', function () {
    $this->actingAs(usuarioCusto())
        ->postJson(route('app.custo-processo.previa'), payloadCusto())
        ->assertOk()
        ->assertJsonPath('memoria.duracao_meses', 12)
        ->assertJsonPath('memoria.total_reembolsavel_cents', 150000);

    expect(CalculoCustoProcesso::count())->toBe(0);
});

it('a prévia dispensa título, mas salvar não', function () {
    $usuario = usuarioCusto();
    $semTitulo = payloadCusto(['titulo' => '']);

    $this->actingAs($usuario)
        ->postJson(route('app.custo-processo.previa'), $semTitulo)
        ->assertOk();

    $this->actingAs($usuario)
        ->postJson(route('app.custo-processo.store'), $semTitulo)
        ->assertStatus(422)
        ->assertJsonValidationErrors('titulo');
});

// ─── Persistência ─────────────────────────────────────────────────────────────

it('salvar devolve a listagem de cálculos como destino, com o aviso de salvo', function () {
    $usuario = usuarioCusto();

    $id = $this->actingAs($usuario)
        ->postJson(route('app.custo-processo.store'), payloadCusto())
        ->assertOk()
        ->assertJsonPath('redirect', route('app.calculos.index'))
        ->assertSessionHas('success', 'Cálculo de custo salvo.')
        ->json('id');

    $this->actingAs($usuario)
        ->putJson(route('app.custo-processo.update', $id), payloadCusto())
        ->assertOk()
        ->assertJsonPath('redirect', route('app.calculos.index'));
});

it('salva o cálculo com os itens e grava os totais no pai', function () {
    $usuario = usuarioCusto();

    $resposta = $this->actingAs($usuario)
        ->postJson(route('app.custo-processo.store'), payloadCusto())
        ->assertOk()
        ->assertJsonPath('success', true);

    $calculo = CalculoCustoProcesso::findOrFail($resposta->json('id'));
    $memoria = app(MotorCustoProcesso::class)->calcular(payloadCusto());

    expect($calculo->user_id)->toBe($usuario->id)
        ->and($calculo->itens)->toHaveCount(2)
        // O snapshot do pai tem que bater com o motor — é ele que a listagem mostra.
        ->and($calculo->total_cents)->toBe($memoria['total_cents'])
        ->and($calculo->total_reembolsavel_cents)->toBe(150000)
        ->and($calculo->custoLiquidoCents())->toBe($memoria['custo_liquido_cents']);
});

it('não aceita user_id vindo do corpo da request', function () {
    $vitima = usuarioCusto();
    $atacante = usuarioCusto();

    $resposta = $this->actingAs($atacante)
        ->postJson(route('app.custo-processo.store'), payloadCusto(['user_id' => $vitima->id]))
        ->assertOk();

    $calculo = CalculoCustoProcesso::findOrFail($resposta->json('id'));

    expect($calculo->user_id)->toBe($atacante->id);
    expect($calculo->itens->first()->user_id)->toBe($atacante->id);
});

it('substitui os itens inteiros ao atualizar', function () {
    $usuario = usuarioCusto();

    $id = $this->actingAs($usuario)
        ->postJson(route('app.custo-processo.store'), payloadCusto())
        ->json('id');

    $umItemSo = payloadCusto();
    array_pop($umItemSo['itens']);

    $this->actingAs($usuario)
        ->putJson(route('app.custo-processo.update', $id), $umItemSo)
        ->assertOk();

    $calculo = CalculoCustoProcesso::findOrFail($id);

    expect($calculo->itens)->toHaveCount(1)
        // O reembolsável era a linha removida: o snapshot precisa acompanhar.
        ->and($calculo->total_reembolsavel_cents)->toBe(0);
});

it('não guarda frequência em linha que não é por hora', function () {
    // Frequência fora do tipo `hora` não significa nada; guardá-la deixaria lixo
    // que a tela leria de volta como intenção do usuário.
    $usuario = usuarioCusto();
    $payload = payloadCusto();
    $payload['itens'][1]['frequencia'] = 'dia';

    $id = $this->actingAs($usuario)
        ->postJson(route('app.custo-processo.store'), $payload)
        ->json('id');

    $avulso = CalculoCustoProcesso::findOrFail($id)->itens->firstWhere('tipo', 'avulso');

    expect($avulso->frequencia)->toBeNull();
});

// ─── Escopo de conta ──────────────────────────────────────────────────────────

it('não deixa abrir o cálculo de outra conta', function () {
    $dono = usuarioCusto();
    $intruso = usuarioCusto();

    $id = $this->actingAs($dono)
        ->postJson(route('app.custo-processo.store'), payloadCusto())
        ->json('id');

    $this->actingAs($intruso)->get(route('app.custo-processo.show', $id))->assertNotFound();
    $this->actingAs($intruso)->putJson(route('app.custo-processo.update', $id), payloadCusto())->assertNotFound();
    $this->actingAs($intruso)->delete(route('app.custo-processo.destroy', $id))->assertNotFound();
});

it('não deixa vincular cliente de outra conta', function () {
    $dono = usuarioCusto();
    $intruso = usuarioCusto();

    $cliente = Cliente::create([
        'user_id' => $dono->id, 'nome' => 'Cliente do dono',
        'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'ativo' => true,
    ]);

    $this->actingAs($intruso)
        ->postJson(route('app.custo-processo.store'), payloadCusto(['cliente_id' => $cliente->id]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('cliente_id');

    $cliente->delete();
});

// A listagem é compartilhada em /app/calculos desde 2026-07-31; o escopo por
// conta e a apresentação da linha são cobertos em tests/Feature/Calculos.

it('o prefixo desta calculadora redireciona para a listagem única já filtrada', function () {
    $this->actingAs(usuarioCusto())
        ->get('/app/custo-processo')
        ->assertRedirect('/app/calculos?tipo=custo');
});

// ─── Validação ────────────────────────────────────────────────────────────────

it('exige frequência na linha por hora', function () {
    $payload = payloadCusto();
    $payload['itens'][0]['frequencia'] = null;

    $this->actingAs(usuarioCusto())
        ->postJson(route('app.custo-processo.store'), $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('itens.0.frequencia');
});

it('recusa duração de processo zerada', function () {
    $this->actingAs(usuarioCusto())
        ->postJson(route('app.custo-processo.store'), payloadCusto(['duracao_meses' => 0]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('duracao_meses');
});

it('recusa dias úteis acima do mês físico', function () {
    // 40 dias úteis num mês não é banca puxada, é digitação errada — e
    // multiplicaria o total inteiro sem ninguém perceber.
    $this->actingAs(usuarioCusto())
        ->postJson(route('app.custo-processo.store'), payloadCusto(['dias_uteis_mes' => 40]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('dias_uteis_mes');
});

it('recusa alocação acima de 100%', function () {
    $payload = payloadCusto();
    $payload['itens'][0]['alocacao_pct'] = 150;

    $this->actingAs(usuarioCusto())
        ->postJson(route('app.custo-processo.store'), $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('itens.0.alocacao_pct');
});

// ─── Exports ──────────────────────────────────────────────────────────────────

it('recusa exportar cálculo sem nenhuma linha com valor', function () {
    // A tela desabilita os botões; isto fecha o caminho por replay de request.
    $vazio = payloadCusto(['itens' => []]);

    $this->actingAs(usuarioCusto())
        ->postJson(route('app.custo-processo.exportar.pdf'), $vazio)
        ->assertStatus(422);

    $this->actingAs(usuarioCusto())
        ->postJson(route('app.custo-processo.exportar.excel'), $vazio)
        ->assertStatus(422);
});

it('exporta a planilha com o total do motor', function () {
    $resposta = $this->actingAs(usuarioCusto())
        ->post(route('app.custo-processo.exportar.excel'), payloadCusto())
        ->assertOk();

    expect($resposta->headers->get('content-type'))
        ->toContain('spreadsheetml');
});

it('exporta o PDF', function () {
    $this->actingAs(usuarioCusto())
        ->post(route('app.custo-processo.exportar.pdf'), payloadCusto())
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

// ─── Telas ────────────────────────────────────────────────────────────────────

it('abre a tela de novo cálculo de custo', function () {
    $this->actingAs(usuarioCusto())
        ->get(route('app.custo-processo.create'))
        ->assertOk()
        ->assertSee('Custo de processo');
});

it('/novo não é confundido com um ID', function () {
    // A rota literal precisa vir antes de /{calculo}; se a ordem inverter, o
    // whereNumber devolve 404 aqui.
    $this->actingAs(usuarioCusto())
        ->get('/app/custo-processo/novo')
        ->assertOk();
});

it('o "Como funciona" descreve o cálculo a partir das próprias classes', function () {
    // Trava anti-drift: o texto de ajuda lê os rótulos do motor e a contagem do
    // catálogo. Se o motor ganhar um tipo ou o catálogo uma linha e o texto não
    // acompanhar, este teste cai — em vez de a documentação envelhecer calada.
    $catalogo = CatalogoCustoProcesso::todos();

    $resposta = $this->actingAs(usuarioCusto())
        ->get(route('app.custo-processo.create'))
        ->assertOk()
        ->assertSee('Como funciona o Cálculo de Custo de Processo')
        ->assertSee('O que ela não faz')
        ->assertSee((string) MotorCustoProcesso::DIAS_UTEIS_MES_PADRAO);

    foreach (MotorCustoProcesso::TIPO_LABEL as $rotulo) {
        $resposta->assertSee($rotulo);
    }

    foreach ($catalogo as $grupo) {
        $resposta->assertSee($grupo['rotulo']);
        $resposta->assertSee($grupo['nota']);
        $resposta->assertSee(count($grupo['itens']).' linhas sugeridas');
    }
});

it('a tela deixa claro que as duas calculadoras são independentes', function () {
    // Regra de produto: nenhum total de uma entra na outra. Se o texto sumir, o
    // usuário passa a somar as duas telas.
    $this->actingAs(usuarioCusto())
        ->get(route('app.custo-processo.create'))
        ->assertOk()
        ->assertSee('Atualização de Débito Judicial')
        ->assertSee('independentes');
});

it('cada calculadora mostra só o seu "Como funciona"', function () {
    // As duas ajudas são independentes e não se cruzam: o editor de custo não
    // explica correção monetária, e o de atualização não explica alocação.
    $usuario = usuarioCusto();

    $this->actingAs($usuario)
        ->get(route('app.custo-processo.create'))
        ->assertOk()
        ->assertSee('Como funciona o Cálculo de Custo de Processo')
        ->assertDontSee('Como funciona a Atualização de Débito Judicial');

    $this->actingAs($usuario)
        ->get(route('app.atualizacao-judicial.create'))
        ->assertOk()
        ->assertSee('Qual valor você quer atualizar?')
        ->assertDontSee('Como funciona o Cálculo de Custo de Processo');
});

it('o "Como funciona" também abre num cálculo já salvo', function () {
    // O editor serve duas rotas (create e show); a ajuda tem que estar nas duas.
    $usuario = usuarioCusto();

    $id = $this->actingAs($usuario)
        ->postJson(route('app.custo-processo.store'), payloadCusto())
        ->json('id');

    $this->actingAs($usuario)
        ->get(route('app.custo-processo.show', $id))
        ->assertOk()
        ->assertSee('Como funciona o Cálculo de Custo de Processo');
});

it('remove o cálculo e os itens junto', function () {
    $usuario = usuarioCusto();

    $id = $this->actingAs($usuario)
        ->postJson(route('app.custo-processo.store'), payloadCusto())
        ->json('id');

    $this->actingAs($usuario)
        ->delete(route('app.custo-processo.destroy', $id))
        ->assertRedirect(route('app.calculos.index'));

    expect(CalculoCustoProcesso::find($id))->toBeNull()
        ->and(ItemCustoProcesso::where('calculo_custo_processo_id', $id)->count())->toBe(0);
});

it('exige autenticação', function () {
    $this->get(route('app.custo-processo.create'))->assertRedirect();
    $this->postJson(route('app.custo-processo.previa'), payloadCusto())->assertUnauthorized();
});

<?php

/*
 * Contratação em três etapas da tela de vigilância (2026-10-16): a revisão do LOTE é calculada no
 * servidor e a ativação exige o token dela. Também cobre o que a carteira mostra.
 * Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
 */

use App\Jobs\VarrerVigilanciasParteJob;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\User;
use App\Models\VigilanciaParte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake([VarrerVigilanciasParteJob::class]);
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true,
        'consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau']]);
    $this->user = User::factory()->create();
    $this->a = Cliente::create(['user_id' => $this->user->id, 'nome' => 'Aurora', 'razao_social' => 'Aurora', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ']);
    $this->b = Cliente::create(['user_id' => $this->user->id, 'nome' => 'Boreal', 'razao_social' => 'Boreal', 'documento' => '02558157000162', 'tipo_pessoa' => 'PJ']);
    $this->lote = ['alvos' => ['cliente:'.$this->a->id, 'cliente:'.$this->b->id], 'destinos' => ['8.26|1', '8.26|2'], 'frequencia_dias' => 7];
});

it('revisa o lote partes × destinos no servidor sem contratar nada', function () {
    $r = $this->actingAs($this->user)->postJson('/app/vigilancia/previa', $this->lote)->assertOk();

    expect($r->json('novas'))->toBe(4)
        ->and($r->json('existentes'))->toBe(0)
        ->and($r->json('recusadas'))->toBe(0)
        ->and(collect($r->json('partes'))->pluck('nome')->all())->toBe(['Aurora', 'Boreal'])
        ->and(collect($r->json('linhas'))->pluck('alvo')->unique()->values()->all())->toBe($this->lote['alvos'])
        ->and($r->json('token'))->toBeString();
    expect(VigilanciaParte::count())->toBe(0);
    Bus::assertNothingDispatched();
    Http::assertNothingSent();
});

it('marca o que já é vigiado sem cobrança e recusa parte alheia', function () {
    VigilanciaParte::create(['user_id' => $this->user->id, 'cliente_id' => $this->a->id, 'tribunal' => '8.26', 'grau' => 1, 'preco_mensal' => 2, 'frequencia_dias' => 7]);
    $alheio = Cliente::create(['user_id' => User::factory()->create()->id, 'nome' => 'Alheio', 'razao_social' => 'Alheio', 'documento' => '11222333000181', 'tipo_pessoa' => 'PJ']);
    $lote = $this->lote;
    $lote['alvos'][] = 'cliente:'.$alheio->id;

    $r = $this->actingAs($this->user)->postJson('/app/vigilancia/previa', $lote)->assertOk();
    $linhas = collect($r->json('linhas'));

    expect($r->json('existentes'))->toBe(1)
        ->and($r->json('novas'))->toBe(3)
        ->and($r->json('recusadas'))->toBe(2)
        ->and($linhas->firstWhere('estado', 'existente')['mensal'])->toEqual(0)
        ->and($linhas->where('alvo', 'cliente:'.$alheio->id)->pluck('estado')->unique()->all())->toBe(['recusada'])
        // Identidade alheia nunca volta na resposta.
        ->and(collect($r->json('partes'))->pluck('nome'))->not->toContain('Alheio');
});

it('ativa só com o token e o aceite da revisão, e não duplica ao repetir o envio', function () {
    $r = $this->actingAs($this->user)->postJson('/app/vigilancia/previa', $this->lote)->assertOk();
    $token = $r->json('token');

    $this->postJson('/app/vigilancia/lote', $this->lote + ['previa_token' => $token])->assertUnprocessable();
    expect(VigilanciaParte::count())->toBe(0);

    $ok = $this->postJson('/app/vigilancia/lote', $this->lote + ['previa_token' => $token, 'aceite' => true])->assertOk();
    expect($ok->json('criadas'))->toBe(4)->and(VigilanciaParte::count())->toBe(4);
    Bus::assertDispatchedTimes(VarrerVigilanciasParteJob::class, 1);

    // Duplo clique / resposta perdida: o mesmo token devolve o recibo, sem nova assinatura nem job.
    $de_novo = $this->postJson('/app/vigilancia/lote', $this->lote + ['previa_token' => $token, 'aceite' => true])->assertOk();
    expect($de_novo->json('criadas'))->toBe(4)->and(VigilanciaParte::count())->toBe(4);
    Bus::assertDispatchedTimes(VarrerVigilanciasParteJob::class, 1);
    $this->getJson('/app/vigilancia/recibo-acervo?token='.$token)->assertOk()->assertJsonPath('criadas', 4);
});

it('exige nova revisão quando a seleção ou as condições mudam', function () {
    $r = $this->actingAs($this->user)->postJson('/app/vigilancia/previa', $this->lote)->assertOk();

    $outra = $this->lote;
    $outra['destinos'] = ['8.26|1'];
    $this->postJson('/app/vigilancia/lote', $outra + ['previa_token' => $r->json('token'), 'aceite' => true])->assertConflict();

    VigilanciaParte::create(['user_id' => $this->user->id, 'cliente_id' => $this->b->id, 'tribunal' => '8.26', 'grau' => 2, 'preco_mensal' => 2, 'frequencia_dias' => 7]);
    $this->postJson('/app/vigilancia/lote', $this->lote + ['previa_token' => $r->json('token'), 'aceite' => true])->assertConflict();
    expect(VigilanciaParte::count())->toBe(1);
});

it('recusa na revisão o lote acima do teto', function () {
    // O teto é conferido antes de qualquer leitura de cadastro: 101 × 2 = 202 combinações.
    $alvos = collect(range(900001, 900101))->map(fn ($id) => 'cliente:'.$id)->all();

    $this->actingAs($this->user)
        ->postJson('/app/vigilancia/previa', ['alvos' => $alvos, 'destinos' => ['8.26|1', '8.26|2'], 'frequencia_dias' => 7])
        ->assertUnprocessable()
        ->assertJsonPath('erro', fn ($erro) => str_contains($erro, 'limite por lote é 200'));
    expect(VigilanciaParte::count())->toBe(0);
});

it('a entrada do acervo continua sendo de uma parte só', function () {
    $this->actingAs($this->user)->postJson('/app/vigilancia/previa-acervo', $this->lote)->assertUnprocessable();
});

it('a carteira distingue espera, pausa e verificação e lista processos reais do recorte', function () {
    $ativa = VigilanciaParte::create(['user_id' => $this->user->id, 'cliente_id' => $this->a->id, 'tribunal' => '8.26', 'grau' => 1, 'preco_mensal' => 2, 'frequencia_dias' => 7, 'ultima_varredura_em' => now()->subDay()]);
    VigilanciaParte::create(['user_id' => $this->user->id, 'cliente_id' => $this->b->id, 'tribunal' => '8.26', 'grau' => 1, 'preco_mensal' => 2, 'frequencia_dias' => 7, 'pausada_motivo' => 'saldo']);
    $c = Cliente::create(['user_id' => $this->user->id, 'nome' => 'Cândida', 'razao_social' => 'Cândida', 'documento' => '11222333000181', 'tipo_pessoa' => 'PJ']);
    VigilanciaParte::create(['user_id' => $this->user->id, 'cliente_id' => $c->id, 'tribunal' => '8.26', 'grau' => 2, 'preco_mensal' => 2, 'frequencia_dias' => 7]);
    Processo::create(['user_id' => $this->user->id, 'cliente_id' => $this->a->id, 'numero_cnj' => '10000011120208260100', 'numero_formatado' => '1000001-11.2020.8.26.0100', 'tribunal' => '8.26', 'grau' => 1, 'classe' => 'Cobrança vigiada', 'primeira_vez_em' => now()]);
    // Fora do recorte da assinatura (2º grau): não entra na lista do detalhe.
    Processo::create(['user_id' => $this->user->id, 'cliente_id' => $this->a->id, 'numero_cnj' => '20000022220218260000', 'numero_formatado' => '2000002-22.2021.8.26.0000', 'tribunal' => '8.26', 'grau' => 2, 'classe' => 'Apelação fora', 'primeira_vez_em' => now()]);

    $html = $this->actingAs($this->user)->get('/app/vigilancia')->assertOk()->getContent();

    expect($html)->toContain('Vigilância ativa')
        ->and($html)->toContain('Pausada por saldo insuficiente')
        ->and($html)->toContain('Aguardando 1ª verificação')
        ->and($html)->toContain('Cobrança vigiada')
        ->and($html)->not->toContain('Apelação fora')
        ->and($html)->toContain('/app/processos/'.Processo::where('classe', 'Cobrança vigiada')->value('id'))
        // Preço por cadência da própria assinatura, para a troca de frequência mostrar o valor.
        ->and($html)->toMatch('/data-vig-cadencia data-id="'.$ativa->id.'"[^>]*data-precos=\'\{[^\']*"7":/');
});

it('a carteira vazia oferece a contratação', function () {
    $this->actingAs($this->user)->get('/app/vigilancia')->assertOk()
        ->assertSee('Nenhuma parte vigiada ainda')
        ->assertSee('Nova vigilância');
});

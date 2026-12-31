<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Account;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    Http::preventStrayRequests();
    config(['consulta_alvo.publico' => true, 'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'teste', 'consultas.janelas_portal' => [],
        'consultas.cnd_estadual.ufs_cobertas' => \App\Support\Uf::TODAS,
        'consultas.cnd_estadual.ufs_govbr' => [], 'advocacia.fontes_publicas_liberadas' => []]);
    $this->user = User::factory()->create();
    Account::firstOrCreate(['owner_user_id' => $this->user->id], ['nome' => 'Teste CND']);
    $this->alvo = Cliente::forceCreate(['user_id' => $this->user->id, 'documento' => '11222333000181',
        'nome' => 'Empresa teste', 'razao_social' => 'Empresa teste', 'uf' => 'SC']);
    app(SaldoService::class)->add($this->user, 100, type: 'manual_add');
    $this->actingAs($this->user);
});

function pedidoCndUfs(Cliente $alvo, array $ufs = ['PR', 'SC', 'SP']): array
{
    return ['fontes' => ['cnd_estadual'], 'cliente_ids' => [$alvo->id], 'participante_ids' => [],
        'quantidade' => 1, 'tipos_pessoa' => ['PJ'], 'fluxo' => 'alvos', 'frequencia' => 'uma_vez',
        'tab_id' => 'teste-cnd-multiuf', 'dados_pf' => [['tipo' => 'cliente', 'id' => $alvo->id,
            'documento' => $alvo->documento, 'tipo_pessoa' => 'PJ', 'cnd_estadual_ufs' => $ufs]]];
}

it('cota e executa fora da sede sem sobrescrever a empresa ou misturar resultados', function () {
    $pedido = pedidoCndUfs($this->alvo);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    expect(array_column($quote['cnd_estadual_resumo'], 'uf'))->toBe(['PR', 'SC', 'SP']);
    $antes = app(SaldoService::class)->getBalance($this->user);
    $resposta = $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk()->json();
    expect(ConsultaLote::where('user_id', $this->user->id)->count())->toBe(3)
        ->and((float) app(SaldoService::class)->getBalance($this->user))->toBe(round($antes - $quote['custo_total_reais'], 2))
        ->and($this->alvo->fresh()->uf)->toBe('SC');
    $ufs = [];
    Bus::assertBatched(function ($batch) use (&$ufs) {
        foreach ($batch->jobs as $job) {
            if ($job instanceof ProcessarConsultaJob) {
                $ufs[] = $job->alvo['uf'];
                expect($job->somenteFontes)->toBe(['cnd_estadual']);
                expect($job->consultasIncluidas)->not->toContain('situacao_cadastral');
                expect($job->alvo['_escopo_escolhido'])->toContain('uf');
            }
        }

        return true;
    });
    sort($ufs);
    expect($ufs)->toBe(['PR', 'SC', 'SP']);
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])
        ->assertOk()->assertJsonPath('consulta_lote_id', $resposta['consulta_lote_id']);
    expect(ConsultaLote::where('user_id', $this->user->id)->count())->toBe(3);
});

it('recusa alteração de valor sem lote ou débito', function () {
    $antes = app(SaldoService::class)->getBalance($this->user);
    $this->postJson('/app/consulta/nova/fontes/executar', pedidoCndUfs($this->alvo) + ['total_confirmado' => 99])->assertUnprocessable();
    expect(ConsultaLote::count())->toBe(0)->and(app(SaldoService::class)->getBalance($this->user))->toBe($antes);
    Bus::assertNothingBatched();
});

it('valida UF vazia e inexistente antes de qualquer execução', function (array $ufs) {
    $this->postJson('/app/consulta/nova/fontes/executar', pedidoCndUfs($this->alvo, $ufs))->assertUnprocessable();
    expect(ConsultaLote::count())->toBe(0);
})->with([['ufs' => []], ['ufs' => ['XX']]]);

it('deduplica UFs e mantém outras fontes na UF original', function () {
    $pedido = pedidoCndUfs($this->alvo, ['pr', 'PR']);
    $pedido['fontes'][] = 'cadastro';
    $pedido['dados_pf'][0]['uf'] = 'SC';
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $fontes = [];
    Bus::assertBatched(function ($batch) use (&$fontes) {
        foreach ($batch->jobs as $job) {
            $fontes[$job->alvo['uf']] = $job->somenteFontes;
        }

        return true;
    });
    expect(ConsultaLote::count())->toBe(2)->and($fontes['PR'])->toContain('cnd_estadual')->and($fontes['SC'])->toContain('cadastro');
});

it('mostra estado indisponível e não o cobra', function () {
    config(['consultas.cnd_estadual.ufs_cobertas' => ['PR']]);
    $pedido = pedidoCndUfs($this->alvo, ['PR', 'SC']);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    expect($quote['cnd_estadual_resumo'][1]['executa'])->toBeFalse();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    expect(ConsultaLote::count())->toBe(1);
});

it('recusa alvo de outra conta', function () {
    $alheio = Cliente::forceCreate(['user_id' => User::factory()->create()->id, 'documento' => '00000000000191', 'nome' => 'Segredo', 'uf' => 'SC']);
    $this->postJson('/app/consulta/nova/fontes/executar', pedidoCndUfs($alheio) + ['total_confirmado' => 1])->assertForbidden();
    expect(ConsultaLote::count())->toBe(0);
});

it('aloca a última unidade de cota uma única vez entre as UFs', function () {
    $user = usuarioNoPlano('essencial');
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Cota CND']);
    $user->subscription->plan->update(['capabilities' => ['escada_ordinarias' => true, 'consultas_inclusas_mes' => 1, 'certidoes_inclusas_mes' => 0]]);
    config(['planos.ordinarias' => ['cnd_estadual'], 'advocacia.custo_maximo.cnd_estadual' => 0.01]);
    $this->alvo->update(['user_id' => $user->id]);
    app(SaldoService::class)->add($user, 100, type: 'manual_add');
    $this->actingAs($user);
    $pedido = pedidoCndUfs($this->alvo->fresh(), ['PR', 'SC']);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    expect($quote['franquia_celulas_cobertas'])->toBe(1)
        ->and($quote['franquia_unidades'])->toBe(1)
        ->and($quote['franquia_por_eixo'])->toBe(['consultas' => 1]);
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    expect(FranquiaConsumoRegistro::whereNull('estornado_em')->count())->toBe(1);
});

it('preserva metadados do grupo ao fechar o lote', function () {
    $lote = ConsultaLote::forceCreate(['user_id' => $this->user->id, 'status' => 'processando', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'fontes_selecionadas' => ['cnd_estadual'], 'resultado_resumo' => ['cnd_multiuf' => ['grupo' => 'teste', 'uf' => 'PR']]]);
    app(\App\Services\Consultas\FecharLoteService::class)->fechar($lote->id);
    expect($lote->fresh()->resultado_resumo['cnd_multiuf']['uf'])->toBe('PR');
});

it('recusa saldo insuficiente para o conjunto inteiro sem iniciar a primeira UF', function () {
    $pedido = pedidoCndUfs($this->alvo);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $saldo = app(SaldoService::class);
    $saldo->debitar($this->user, $saldo->getBalance($this->user), 'teste');
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertStatus(402);
    expect(ConsultaLote::count())->toBe(0);
    Bus::assertNothingBatched();
});

it('a parte grátis de um pedido pago conta nas grátis do dia e recusa a 16ª sem iniciar UF', function () {
    ConsultaLote::create(['user_id' => $this->user->id, 'fontes_selecionadas' => ['cadastro'], 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 15, 'creditos_cobrados' => 0, 'tab_id' => 'gratis-do-dia']);
    $pedido = pedidoCndUfs($this->alvo, ['PR', 'SC']);
    $pedido['fontes'][] = 'cadastro';
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    expect($quote['custo_total_reais'])->toBeGreaterThan(0);
    $antes = app(SaldoService::class)->getBalance($this->user);
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])
        ->assertStatus(402)->assertJsonPath('cap_gratuito.usados', 15);
    expect(ConsultaLote::count())->toBe(1)->and(app(SaldoService::class)->getBalance($this->user))->toBe($antes);
    Bus::assertNothingBatched();
});

it('separa as UFs de dois alvos sem duplicar o alvo no mesmo estado', function () {
    $segundo = Cliente::forceCreate(['user_id' => $this->user->id, 'documento' => '00000000000191', 'nome' => 'Outra empresa', 'uf' => 'PR']);
    $pedido = pedidoCndUfs($this->alvo, ['PR', 'SC']);
    $pedido['cliente_ids'][] = $segundo->id;
    $pedido['quantidade'] = 2;
    $pedido['dados_pf'][] = ['tipo' => 'cliente', 'id' => $segundo->id, 'documento' => $segundo->documento, 'tipo_pessoa' => 'PJ', 'cnd_estadual_ufs' => ['SC']];
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    expect(ConsultaLote::count())->toBe(2)->and(ConsultaLote::sum('total_participantes'))->toBe(3);
});

it('navegação dos resultados não inclui lote de outra conta com o mesmo grupo', function () {
    $pedido = pedidoCndUfs($this->alvo, ['PR', 'SC']);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $lote = ConsultaLote::firstOrFail();
    $outro = ConsultaLote::forceCreate(['user_id' => User::factory()->create()->id, 'status' => 'processando', 'total_participantes' => 1,
        'fontes_selecionadas' => ['cnd_estadual'], 'resultado_resumo' => $lote->resultado_resumo]);
    $html = view('autenticado.consulta.partials._cnd-multiuf-resultados', compact('lote'))->render();
    expect($html)->toContain(route('app.consulta.lote.show', $lote->id))
        ->not->toContain('href="'.route('app.consulta.lote.show', $outro->id).'"');
});

it('rollback de falha na segunda UF remove lote, débito, reservas e jobs database da primeira', function () {
    $pedido = pedidoCndUfs($this->alvo, ['PR', 'SC']);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $antes = app(SaldoService::class)->getBalance($this->user);
    // Despacho real para a fila DATABASE isolada, sem worker ou chamada externa.
    config(['queue.default' => 'database']);
    Bus::swap(app(\Illuminate\Bus\Dispatcher::class));
    $executor = app(\App\Services\Consultas\ExecutarLoteAvulsoService::class);
    $mock = Mockery::mock(\App\Services\Consultas\ExecutarLoteAvulsoService::class)->makePartial();
    $mock->shouldReceive('aplicarFranquia')->andReturnUsing(fn (...$args) => $executor->aplicarFranquia(...$args));
    $chamadas = 0;
    $mock->shouldReceive('executar')->andReturnUsing(function (...$args) use ($executor, &$chamadas) {
        if (++$chamadas === 2) {
            throw new RuntimeException('Falha simulada na segunda UF');
        }

        return $executor->executar(...$args);
    });
    app()->instance(\App\Services\Consultas\ExecutarLoteAvulsoService::class, $mock);
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertStatus(500);
    expect($chamadas)->toBe(2)->and(ConsultaLote::count())->toBe(0)
        ->and(\Illuminate\Support\Facades\DB::table('jobs')->count())->toBe(0)
        ->and(app(SaldoService::class)->getBalance($this->user))->toBe($antes);
});

it('conserva o kit da seleção original ao separar a CND das demais fontes', function () {
    \App\Models\ConsultaKit::create(['nome' => 'Kit fiscal multi-UF', 'slug' => 'kit-fiscal-multiuf',
        'fontes' => ['cadastro', 'cnd_estadual'], 'preco_fixo' => 10, 'ativo' => true, 'ordem' => 1]);
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $completo = $catalogo->precificar(['cadastro', 'cnd_estadual'], $this->user->id, ['uf' => 'SC']);
    $adicional = $catalogo->precificar(['cnd_estadual'], $this->user->id, ['uf' => 'PR']);
    $pedido = pedidoCndUfs($this->alvo, ['PR', 'SC']);
    $pedido['fontes'][] = 'cadastro';
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    expect($quote['custo_total_reais'])->toBe(round($completo['total'] + $adicional['total'], 2));
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
});

it('cadastro explicitamente selecionado roda uma vez por CNPJ fora dos lotes estaduais', function () {
    $pedido = pedidoCndUfs($this->alvo, ['PR', 'SC', 'SP']);
    $pedido['fontes'][] = 'cadastro';
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $jobs = Bus::batched(fn ($batch) => true)->flatMap(fn ($batch) => $batch->jobs);
    expect($jobs)->toHaveCount(4)
        ->and($jobs->filter(fn ($job) => in_array('cadastro', $job->somenteFontes, true)))->toHaveCount(1)
        ->and($jobs->filter(fn ($job) => $job->somenteFontes === ['cnd_estadual']))->toHaveCount(3);
});

it('exibe um card por UF e continua atualizando enquanto outra UF ainda processa', function () {
    $pedido = pedidoCndUfs($this->alvo);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $lotes = ConsultaLote::orderBy('id')->get();
    $lotes[0]->update(['status' => 'concluido']);
    $snapshot = app(\App\Services\Consultas\CndEstadualMultiUfPresenter::class)->snapshot($lotes[0]->fresh());
    expect(array_column($snapshot['itens'], 'uf'))->toBe(['PR', 'SC', 'SP'])
        ->and($snapshot['pendente'])->toBeTrue()->and($snapshot['itens'][0]['estado'])->toBe('concluido');
    $r = $this->getJson(route('app.consulta.lote.status', $lotes[0]->id).'?cnd_multiuf=1')->assertOk()->json();
    expect($r['pendente'])->toBeTrue()->and(substr_count($r['html'], '<article'))->toBe(3);
    $lotes[1]->update(['status' => 'erro']);
    $lotes[2]->update(['status' => 'concluido']);
    $this->getJson(route('app.consulta.lote.status', $lotes[0]->id).'?cnd_multiuf=1')
        ->assertOk()->assertJsonPath('pendente', false)->assertSee('Falha na consulta');
});

it('card de UF indisponível permanece sem link e sem consulta nem cobrança', function () {
    config(['consultas.cnd_estadual.ufs_cobertas' => ['PR']]);
    $pedido = pedidoCndUfs($this->alvo, ['PR', 'SC']);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $lote = ConsultaLote::firstOrFail();
    $snapshot = app(\App\Services\Consultas\CndEstadualMultiUfPresenter::class)->snapshot($lote);
    expect($snapshot['itens'][1]['uf'])->toBe('SC')->and($snapshot['itens'][1]['estado'])->toBe('indisponivel')
        ->and($snapshot['itens'][1]['url'])->toBeNull()->and($snapshot['itens'][1]['detalhe'])->toContain('Sem cobrança');
    $this->actingAs(User::factory()->create())->getJson(route('app.consulta.lote.status', $lote->id).'?cnd_multiuf=1')->assertNotFound();
});

it('rede mostra todas as UFs do cliente numeradas antes de qualquer job criar resultado', function () {
    // Lote 994: o cliente não entra no pivot de participantes, então a UF cujo job ainda não
    // começou sumia da rede e surgia depois; e cada lote numerava a sua CND como 01.
    $pedido = pedidoCndUfs($this->alvo);
    $quote = $this->postJson('/app/consulta/nova/fontes/calcular-custo', $pedido)->assertOk()->json();
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido + ['total_confirmado' => $quote['custo_total_reais']])->assertOk();
    $primeiro = ConsultaLote::orderBy('id')->first();
    expect(\App\Models\ConsultaResultado::count())->toBe(0);
    $rede = app(\App\Services\Consultas\RedeOficialPresenter::class)->snapshot($primeiro);
    expect($rede['alvos'])->toHaveCount(1)
        ->and($rede['alvos'][0]['nome'])->toBe('Empresa teste')
        ->and($rede['alvos'][0]['documento'])->toBe('11.222.333/0001-81');
    $fontes = $rede['alvos'][0]['fontes'];
    expect(array_column($fontes, 'chave'))->toBe(['cnd_estadual:PR', 'cnd_estadual:SC', 'cnd_estadual:SP'])
        ->and(array_column($fontes, 'ordem'))->toBe([1, 2, 3])
        ->and(array_unique(array_column($fontes, 'estado')))->toBe(['espera']);
});

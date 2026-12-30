<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Entitlements\EntitlementService;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\PrecoConhecer;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use App\Support\Consultas\ExigeDeposito;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Conhecer Empresa e Conhecer Pessoa: modelo novo dentro do R1 (`tipo = essencial` +
 * `composicao.opcoes.modelo = conhecer`). Pedido, preço, débito único e portão próprio.
 */
const CONHECER_CNPJ = '00000000000191';
const CONHECER_CPF = '52998224725';

function conhecerUser(bool $admin = true, float $saldo = 200): User
{
    $user = User::factory()->create(['is_admin' => $admin, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    app(SaldoService::class)->add($user, $saldo);

    return $user;
}

function conhecerCorpo(array $extra = []): array
{
    return $extra + ['tipo' => 'conhecer', 'relacao' => 'cliente', 'documento' => CONHECER_CNPJ, 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco antes de contrato de fornecimento.', 'preco_confirmado' => ($extra['credito'] ?? false) ? 54 : 39];
}

function conhecerDados(array $extra = []): array
{
    return $extra + ['documento' => CONHECER_CNPJ, 'tipo_pessoa' => 'PJ', 'ufs' => ['SP'], 'uf_base' => 'SP',
        'finalidade' => 'Análise de risco antes de contrato de fornecimento.',
        'conhecer' => ['relacao' => 'cliente', 'credito' => false]];
}

function conhecerSaldo(User $user): float
{
    return round(app(SaldoService::class)->getBalance($user->fresh()), 2);
}

function conhecerComposicao(array $disponiveis): void
{
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class)->makePartial();
    $catalogo->shouldReceive('aceitaTipo')->andReturnTrue();
    $catalogo->shouldReceive('fonteDe')->andReturnNull();
    app()->instance(ComposicaoEssencial::class, (new ComposicaoEssencial($catalogo))->comDisponiveis($disponiveis));
}

/** Recusa no orçamento e no pedido, sem cobrar e sem criar linha. */
function conhecerRecusaCredito(string $documento, string $mensagem): void
{
    $user = conhecerUser();
    $corpo = conhecerCorpo(['documento' => $documento, 'credito' => true]);

    foreach (['/app/relatorios/orcamento', '/app/relatorios'] as $url) {
        test()->actingAs($user)->postJson($url, $corpo)->assertStatus(422)->assertJsonPath('error', $mensagem);
    }
    expect(RelatorioPedido::count())->toBe(0)->and(conhecerSaldo($user))->toBe(200.0);
    Queue::assertNothingPushed();
}

beforeEach(function () {
    Queue::fake();
    config()->set('services.gemini.key', '');
    config()->set('relatorios.conhecer.liberado_para', 'admin');
    // Sem credencial paga o score sai indisponível no teste: aqui ele existe.
    conhecerComposicao(['cadastro', 'cadastro_quod', 'credito_score_pf', 'credito_score_pj', 'renda_presumida']);
    $ficha = Mockery::mock(FichaCadastralPublica::class);
    $ficha->shouldReceive('consultar')->andReturn(['status' => 'sucesso', 'dados' => [
        'razao_social' => 'BANCO DO BRASIL SA', 'situacao_cadastral' => 'ATIVA', 'endereco' => ['uf' => 'SP', 'municipio' => 'SAO PAULO']]]);
    app()->instance(FichaCadastralPublica::class, $ficha);
});

it('portão nasce aberto só a quem abre o Estúdio', function () {
    expect((require base_path('config/relatorios.php'))['conhecer']['liberado_para'])->toBe('estudio');
});

it('orçamento: R$ 39 sem crédito e R$ 54 com crédito, igual para CPF e CNPJ no Gratuito', function (string $documento) {
    $user = conhecerUser();

    $this->actingAs($user)->postJson('/app/relatorios/orcamento', conhecerCorpo(['documento' => $documento]))
        ->assertOk()->assertJsonPath('preco', ['total' => 39])->assertJsonPath('tipo', 'conhecer');
    $this->actingAs($user)->postJson('/app/relatorios/orcamento', conhecerCorpo(['documento' => $documento, 'credito' => true]))
        ->assertOk()->assertJsonPath('preco.total', 54);
})->with([CONHECER_CNPJ, CONHECER_CPF]);

it('UF enviada por página antiga não muda o preço e não entra no pedido', function () {
    $user = conhecerUser();

    $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo(['ufs' => ['SP', 'RJ', 'MG']]))->assertOk();

    expect((float) RelatorioPedido::sole()->preco_cobrado)->toBe(39.0)
        ->and(RelatorioPedido::sole()->ufs)->toBe([]);
});

it('portão ninguem recusa até admin, no orçamento e no pedido', function () {
    config()->set('relatorios.conhecer.liberado_para', 'ninguem');
    $user = conhecerUser();

    $this->actingAs($user)->postJson('/app/relatorios/orcamento', conhecerCorpo())->assertForbidden();
    $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo())->assertForbidden();
    expect(fn () => app(RelatorioPedidoService::class)->abrir($user, $user, conhecerDados()))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(RelatorioPedido::count())->toBe(0)->and(conhecerSaldo($user))->toBe(200.0);
});

it('portão admin recusa quem não é admin; portão todos abre', function () {
    config()->set('relatorios.liberado_para', 'todos');
    $user = conhecerUser(admin: false);

    $this->actingAs($user)->postJson('/app/relatorios/orcamento', conhecerCorpo())->assertForbidden();
    $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo())->assertForbidden();
    expect(RelatorioPedido::count())->toBe(0);

    config()->set('relatorios.conhecer.liberado_para', 'todos');
    $this->actingAs($user)->postJson('/app/relatorios/orcamento', conhecerCorpo())->assertOk();
});

it('relação inválida ou ausente dá 422', function (array $extra) {
    $user = conhecerUser();
    $corpo = array_filter(conhecerCorpo($extra), fn ($v) => $v !== null);

    $this->actingAs($user)->postJson('/app/relatorios/orcamento', $corpo)->assertStatus(422)->assertJsonValidationErrors('relacao');
    $this->actingAs($user)->postJson('/app/relatorios', $corpo)->assertStatus(422)->assertJsonValidationErrors('relacao');
    expect(RelatorioPedido::count())->toBe(0);
})->with([[['relacao' => 'funcionario']], [['relacao' => null]]]);

it('grava tipo essencial com o modelo, a relação e o crédito, e descreve no extrato só com vírgula', function () {
    $user = conhecerUser();

    $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo(['documento' => '11222333000181', 'relacao' => 'fornecedor']))
        ->assertOk()->assertJsonPath('pedido.tipo_rotulo', 'Conhecer Empresa');

    $pedido = RelatorioPedido::sole();
    expect($pedido->tipo)->toBe('essencial')
        ->and($pedido->composicao['opcoes'])->toEqual(['modelo' => 'conhecer', 'relacao' => 'fornecedor', 'credito' => false])
        ->and($pedido->conhecer())->toBeTrue()
        ->and($pedido->relacao())->toBe('fornecedor')
        ->and($pedido->pergunta())->toBe('Posso Contratar Este Fornecedor?')
        ->and(SaldoTransacao::findOrFail($pedido->saldo_transacao_id)->description)->toBe('Conhecer Empresa, 11.222.333/0001-81');
    Queue::assertPushed(GerarRelatorioJob::class, 1);
});

it('com Essencial aberto cria pedido próprio, e repetir o Conhecer não cobra de novo', function () {
    $user = conhecerUser();
    $servico = app(RelatorioPedidoService::class);
    $essencial = $servico->abrir($user, $user, array_diff_key(conhecerDados(), ['conhecer' => true]));

    $a = $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo())->assertOk()->json('pedido.id');
    $b = $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo())->assertOk()->json('pedido.id');

    expect($a)->not->toBe($essencial->id)->and($b)->toBe($a)
        ->and(RelatorioPedido::count())->toBe(2)
        ->and(conhecerSaldo($user))->toBe(122.0);
});

it('com Conhecer aberto, pedir o Essencial cria o Essencial', function () {
    $user = conhecerUser();
    $servico = app(RelatorioPedidoService::class);
    $conhecer = $servico->abrir($user, $user, conhecerDados());

    $essencial = $servico->abrir($user, $user, array_diff_key(conhecerDados(), ['conhecer' => true]));

    expect($essencial->id)->not->toBe($conhecer->id)
        ->and($essencial->conhecer())->toBeFalse()
        ->and($essencial->rotuloTipo())->toBe('Essencial')
        ->and($servico->abrir($user, $user, array_diff_key(conhecerDados(), ['conhecer' => true]))->id)->toBe($essencial->id);
});

it('crédito sem o primeiro depósito recusa no orçamento e no pedido', function (string $documento) {
    // O Pest.php desliga o portão de depósito por padrão.
    config()->set('advocacia.fontes_exigem_deposito', ['credito_score_pf', 'credito_score_pj', 'renda_presumida']);

    conhecerRecusaCredito($documento, ExigeDeposito::MOTIVO);
})->with([CONHECER_CNPJ, CONHECER_CPF]);

it('crédito com o score indisponível recusa no orçamento e no pedido', function (string $documento) {
    conhecerComposicao(['cadastro', 'cadastro_quod', 'renda_presumida']);

    conhecerRecusaCredito($documento, RelatorioPedidoService::CREDITO_INDISPONIVEL);
    $this->postJson('/app/relatorios/orcamento', conhecerCorpo(['documento' => $documento]))->assertOk();
})->with([CONHECER_CNPJ, CONHECER_CPF]);

it('só a renda presumida indisponível não recusa o crédito', function () {
    conhecerComposicao(['cadastro', 'cadastro_quod', 'credito_score_pf', 'credito_score_pj']);
    $user = conhecerUser();

    $this->actingAs($user)->postJson('/app/relatorios/orcamento', conhecerCorpo(['documento' => CONHECER_CPF, 'credito' => true]))
        ->assertOk()->assertJsonPath('preco.total', 54);
});

it('falha interna no débito vira a mensagem genérica e vai para o log', function (Closure $debito) {
    $saldo = Mockery::mock(SaldoService::class)->makePartial();
    $debito($saldo->shouldReceive('debitar'));
    $user = conhecerUser();
    app()->instance(SaldoService::class, $saldo);
    Log::spy();

    $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo())
        ->assertStatus(422)->assertJsonPath('error', 'Não foi possível cobrar o relatório agora. Nada foi debitado; tente de novo.');

    Log::shouldHaveReceived('error')->once();
    expect(RelatorioPedido::count())->toBe(0);
})->with([
    'débito recusado' => [fn () => fn ($chamada) => $chamada->andReturnFalse()],
    'erro inesperado' => [fn () => fn ($chamada) => $chamada->andThrow(new RuntimeException('SQLSTATE[40001] detalhe interno'))],
]);

it('com depósito cobra R$ 54 pelo crédito', function () {
    $user = conhecerUser(saldo: 0.01);
    app(SaldoService::class)->add($user, 100, type: 'purchase');

    $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo(['credito' => true]))->assertOk();

    expect((float) RelatorioPedido::sole()->preco_cobrado)->toBe(54.0)
        ->and(RelatorioPedido::sole()->composicao['opcoes']['credito'])->toBeTrue();
});

it('saldo insuficiente dá 422 e não cria pedido', function () {
    $user = conhecerUser(saldo: 10);

    $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo())
        ->assertStatus(422)->assertJsonPath('recarregar_url', '/app/saldo');

    expect(RelatorioPedido::count())->toBe(0)->and(conhecerSaldo($user))->toBe(10.0);
    Queue::assertNothingPushed();
});

it('plano com desconto aplica o percentual sobre o Conhecer', function () {
    $user = conhecerUser();
    $ent = Mockery::mock(EntitlementService::class)->makePartial();
    $ent->shouldReceive('margemRelatorios')->andReturn(['tipo' => 'desconto', 'valor' => 20.0]);
    app()->instance(EntitlementService::class, $ent);

    $preco = app(PrecoConhecer::class)->precificar($user, 'PJ', 'SP', true);

    expect($preco['total'])->toBe(43.2)->and($preco['bruto'])->toBe(54.0)->and($preco['credito'])->toBe(15.0)->and($preco['desconto_pct'])->toBe(20.0);
});

it('na escada tem desconto com piso e o relatório incluso do plano não cobre', function () {
    $user = conhecerUser();
    $ent = Mockery::mock(EntitlementService::class)->makePartial();
    $ent->shouldReceive('planoContratado')->andReturn(new SubscriptionPlan(['codigo' => 'corporativo', 'capabilities' => [
        'escada_ordinarias' => true, 'desconto_relatorios_pct' => 80, 'relatorios_essencial_inclusos_mes' => 5]]));
    $ent->shouldReceive('margemRelatorios')->andReturnNull();
    app()->instance(EntitlementService::class, $ent);

    // Sem fonte o custo é zero: sobra a tabela com o desconto do plano.
    conhecerComposicao([]);

    $preco = app(RelatorioPedidoService::class)->precificar($user, 'PJ', ['SP'], conhecer: ['relacao' => 'cliente', 'credito' => false]);

    expect($preco['regra'])->toBe('desconto_com_piso')->and($preco['cortesia_plano'])->toBeFalse()
        ->and($preco['desconto_pct'])->toBe(80.0)
        ->and($preco['total'])->toBe(7.8);
});

it('o comando que redesenha PDFs pula o Conhecer', function () {
    $user = conhecerUser();
    $servico = app(RelatorioPedidoService::class);
    $conhecer = $servico->abrir($user, $user, conhecerDados());
    $essencial = $servico->abrir($user, $user, array_diff_key(conhecerDados(), ['conhecer' => true]));
    foreach ([$conhecer, $essencial] as $pedido) {
        $pedido->update(['status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => 'relatorios/'.$pedido->id.'.pdf']);
    }

    $this->artisan('relatorios:rerenderizar', ['--dry-run' => true])
        ->expectsOutputToContain("#{$essencial->id} (essencial)")
        ->doesntExpectOutputToContain("#{$conhecer->id} (essencial)")
        ->assertSuccessful();
});

it('estorno total devolve o Conhecer uma vez só', function () {
    $user = conhecerUser();
    $servico = app(RelatorioPedidoService::class);
    $pedido = $servico->abrir($user, $user, conhecerDados());

    $servico->estornarTotal($pedido, 'teste');
    $servico->estornarTotal($pedido->fresh(), 'teste');

    expect(conhecerSaldo($user))->toBe(200.0);
});

it('rótulo por tipo de pessoa e listagem com o modelo e a relação', function () {
    $user = conhecerUser();
    $servico = app(RelatorioPedidoService::class);
    $empresa = $servico->abrir($user, $user, conhecerDados());
    $pessoa = $servico->abrir($user, $user, conhecerDados(['documento' => CONHECER_CPF, 'tipo_pessoa' => 'PF',
        'conhecer' => ['relacao' => 'devedor', 'credito' => false]]));
    $antigo = $servico->abrir($user, $user, array_diff_key(conhecerDados(['documento' => '11222333000181']), ['conhecer' => true]));

    $lista = RelatorioPedido::query()->paraListagem()->orderBy('id')->get()->keyBy('id');

    expect($lista[$empresa->id]->rotuloTipo())->toBe('Conhecer Empresa')
        ->and($lista[$pessoa->id]->rotuloTipo())->toBe('Conhecer Pessoa')
        ->and($lista[$pessoa->id]->composicao['opcoes']['modelo'])->toBe('conhecer')
        ->and($lista[$pessoa->id]->composicao['opcoes']['relacao'])->toBe('devedor')
        ->and($lista[$antigo->id]->rotuloTipo())->toBe('Essencial')
        ->and($lista[$antigo->id]->conhecer())->toBeFalse();

    $this->actingAs($user)->get('/app/relatorios/historico?estudio=1')->assertOk()
        ->assertSee('Conhecer Empresa')->assertSee('Conhecer Pessoa');
});

/** Receita que devolve o endereço dado, e nada mais. */
function conhecerSede(array $endereco): void
{
    $ficha = Mockery::mock(FichaCadastralPublica::class);
    $ficha->shouldReceive('consultar')->andReturn(['status' => 'sucesso', 'dados' => ['razao_social' => 'ALFA LTDA', 'situacao_cadastral' => 'ATIVA', 'endereco' => $endereco]]);
    app()->instance(FichaCadastralPublica::class, $ficha);
}

it('CPF em MS não pede dado de certidão do TJMS, que o Conhecer não consulta', function () {
    conhecerComposicao(['cadastro', 'certidao_tjms', 'certidao_tjms_criminal']);
    $user = conhecerUser();
    $corpo = conhecerCorpo(['documento' => CONHECER_CPF, 'ufs' => ['MS']]);

    $this->actingAs($user)->postJson('/app/relatorios/orcamento', $corpo)->assertOk()->assertJsonMissingPath('campos_tjms');
    $this->actingAs($user)->postJson('/app/relatorios', $corpo)->assertOk();
    // O Essencial continua pedindo.
    expect($this->actingAs($user)->postJson('/app/relatorios/orcamento', ['tipo' => 'essencial'] + $corpo)->assertOk()->json('campos_tjms'))->toContain('nome', 'nome_mae');
});

it('sem estado conhecido pede do mesmo jeito: a busca é no Brasil todo', function (string $documento, array $endereco) {
    conhecerSede($endereco);
    $user = conhecerUser();
    $corpo = array_diff_key(conhecerCorpo(['documento' => $documento]), ['ufs' => 0]);

    $this->actingAs($user)->postJson('/app/relatorios/orcamento', $corpo)->assertOk()->assertJsonMissingPath('ufs');
    $this->actingAs($user)->postJson('/app/relatorios', $corpo)->assertOk();
    expect(RelatorioPedido::sole()->ufs)->toBe([])->and(conhecerSaldo($user))->toBe(161.0);
})->with(['pessoa' => [CONHECER_CPF, []], 'empresa sem endereço' => [CONHECER_CNPJ, []], 'empresa no exterior' => [CONHECER_CNPJ, ['uf' => 'EX']]]);

it('erro interno no orçamento vira mensagem genérica e vai para o log', function () {
    $user = conhecerUser();
    $preco = Mockery::mock(PrecoConhecer::class);
    $preco->shouldReceive('precificar')->andThrow(new RuntimeException('SQLSTATE[40001] detalhe interno'));
    app()->instance(PrecoConhecer::class, $preco);
    Log::spy();

    $this->actingAs($user)->postJson('/app/relatorios/orcamento', conhecerCorpo())
        ->assertStatus(422)->assertJsonPath('error', 'Não foi possível calcular o preço agora. Tente de novo.');

    Log::shouldHaveReceived('error')->once();
});

it('o orçamento diz quantas fontes consulta e se o crédito está disponível', function () {
    $this->actingAs(conhecerUser())->postJson('/app/relatorios/orcamento', conhecerCorpo())->assertOk()->assertJsonPath('credito', ['disponivel' => true, 'motivo' => null]);
    config()->set('advocacia.fontes_exigem_deposito', ['credito_score_pj']);
    $this->postJson('/app/relatorios/orcamento', conhecerCorpo())->assertOk()
        ->assertJsonPath('fontes', count(app(App\Services\Relatorios\Conhecer\ComposicaoConhecer::class)->todas('PJ', false)))
        ->assertJsonPath('credito.disponivel', false)
        ->assertJsonPath('credito.motivo', ExigeDeposito::MOTIVO);
});

it('o orçamento diz que o crédito está fora do ar', function () {
    conhecerComposicao(['pgfn_devedores']);
    $this->actingAs(conhecerUser())->postJson('/app/relatorios/orcamento', conhecerCorpo())->assertOk()
        ->assertJsonPath('credito.disponivel', false)
        ->assertJsonPath('credito.motivo', RelatorioPedidoService::CREDITO_INDISPONIVEL);
});

it('orçamento dos outros relatórios não ganha as chaves do Conhecer', function () {
    $this->actingAs(conhecerUser())->postJson('/app/relatorios/orcamento', ['documento' => CONHECER_CNPJ, 'ufs' => ['SP']])->assertOk()
        ->assertJsonMissingPath('fontes')->assertJsonMissingPath('credito');
});

it('documento com Conhecer aberto devolve o pedido aberto, sem cobrar, e diz qual é', function () {
    $user = conhecerUser();
    $primeiro = $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo())->assertOk()
        ->assertJsonPath('ja_aberto', null)->json();
    expect($primeiro['resultado_url'])->toBe('/app/relatorios/'.$primeiro['pedido']['id'].'/resultado?estudio=1');

    $this->postJson('/app/relatorios', conhecerCorpo(['relacao' => 'devedor']))->assertOk()
        ->assertJsonPath('resultado_url', $primeiro['resultado_url'])
        ->assertJsonPath('ja_aberto', ['pergunta' => 'Posso Aceitar Este Cliente?', 'credito' => false]);
    // A mesma relação também avisa: o crédito pedido agora não entra no pedido que já existe.
    $this->postJson('/app/relatorios', conhecerCorpo(['credito' => true, 'ufs' => ['MG']]))->assertOk()
        ->assertJsonPath('resultado_url', $primeiro['resultado_url'])
        ->assertJsonPath('ja_aberto', ['pergunta' => 'Posso Aceitar Este Cliente?', 'credito' => false]);
    expect(RelatorioPedido::count())->toBe(1)->and(conhecerSaldo($user))->toBe(161.0);
});

it('os orçamentos da gaveta não gastam o limite de pedidos', function () {
    $this->actingAs(conhecerUser());
    foreach (range(1, 11) as $_) {
        $this->postJson('/app/relatorios/orcamento', conhecerCorpo())->assertOk();
    }
    $this->postJson('/app/relatorios', conhecerCorpo())->assertOk();
});

it('sem o preço confirmado o Conhecer não é pedido', function () {
    $user = conhecerUser();

    $this->actingAs($user)->postJson('/app/relatorios', array_diff_key(conhecerCorpo(), ['preco_confirmado' => 0]))
        ->assertStatus(422)->assertJsonValidationErrors('preco_confirmado');
    expect(RelatorioPedido::count())->toBe(0)->and(conhecerSaldo($user))->toBe(200.0);
    // Os outros relatórios continuam sem ele.
    $this->postJson('/app/relatorios', ['tipo' => 'essencial'] + array_diff_key(conhecerCorpo(), ['preco_confirmado' => 0, 'relacao' => 0]))->assertOk();
});

it('preço diferente do confirmado recusa com o valor novo e não cobra', function (float $saldo) {
    $user = conhecerUser(saldo: $saldo);
    config()->set('relatorios.conhecer.precos.base', 45.00);

    $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo())->assertStatus(422)
        ->assertJsonPath('preco', ['total' => 45])
        ->assertJsonPath('error', 'O preço mudou para R$ 45,00. Confira e consulte de novo.');
    expect(RelatorioPedido::count())->toBe(0)->and(conhecerSaldo($user))->toBe($saldo);
    Queue::assertNothingPushed();
})->with(['com saldo' => [200.0], 'sem saldo para o valor novo' => [40.0]]);

it('na escada confere o preço de dentro da transação, que é o cobrado', function () {
    $user = conhecerUser();
    $ent = Mockery::mock(EntitlementService::class)->makePartial();
    $ent->shouldReceive('planoContratado')->andReturn(new SubscriptionPlan(['codigo' => 'escritorio', 'capabilities' => ['escada_ordinarias' => true]]));
    app()->instance(EntitlementService::class, $ent);
    $precos = Mockery::mock(PrecoConhecer::class);
    $precos->shouldReceive('precificar')->andReturn(['total' => 39.0], ['total' => 41.0]);
    app()->instance(PrecoConhecer::class, $precos);

    $this->actingAs($user)->postJson('/app/relatorios', conhecerCorpo())->assertStatus(422)->assertJsonPath('preco', ['total' => 41]);
    expect(RelatorioPedido::count())->toBe(0)->and(conhecerSaldo($user))->toBe(200.0);
});

it('o orçamento do Conhecer só leva o que a gaveta mostra', function () {
    $r = $this->actingAs(conhecerUser())->postJson('/app/relatorios/orcamento', conhecerCorpo())->assertOk();

    expect(array_keys($r->json()))->toEqualCanonicalizing(['success', 'tipo', 'identificacao', 'preco', 'fontes', 'credito'])
        ->and($r->json('identificacao'))->toBe(['nome' => 'BANCO DO BRASIL SA']);
    // O Essencial fica como estava.
    $this->postJson('/app/relatorios/orcamento', ['documento' => CONHECER_CNPJ, 'ufs' => ['SP']])->assertOk()
        ->assertJsonStructure(['documento', 'cobertura', 'preco' => ['custo_estimado', 'regra']]);
});

it('recusa crédito completo para quem pode emitir o Conhecer mas não pode comprar Serasa', function () {
    config(['relatorios.liberado_para' => 'todos', 'relatorios.conhecer.liberado_para' => 'todos']);
    $usuario = conhecerUser(admin: false);

    foreach (['/app/relatorios/orcamento', '/app/relatorios'] as $rota) {
        $this->actingAs($usuario)->postJson($rota, conhecerCorpo(['credito_completo' => true]))->assertForbidden();
    }
    expect(RelatorioPedido::count())->toBe(0);
});

it('mantém o pedido sem opção e estorna só o preço avulso gravado para a base adicional que falhou', function () {
    $usuario = conhecerUser();
    $servico = app(RelatorioPedidoService::class);
    $comum = conhecerDados(['conhecer' => ['relacao' => 'cliente', 'credito' => true]]);
    $base = $servico->precificar($usuario, 'PJ', [], conhecer: $comum['conhecer']);

    expect($servico->precificar($usuario, 'PJ', [], conhecer: $comum['conhecer'], creditoCompleto: false))->toBe($base);
    $semOpcao = $servico->abrir($usuario, $usuario, $comum);
    expect($semOpcao->composicao['preco'])->not->toHaveKey('credito_por_alvo')
        ->and($semOpcao->lotesDa(RelatorioPedido::ETAPA_PRINCIPAL))->toBe([]);

    $registro = Mockery::mock(\App\Services\Consultas\FonteRegistry::class)->makePartial();
    $fonte = Mockery::mock(\App\Services\Consultas\Contracts\Fonte::class);
    $fonte->shouldReceive('pronta')->andReturnTrue();
    $registro->shouldReceive('get')->withAnyArgs()->andReturn($fonte);
    $registro->shouldReceive('aceitaTipo')->andReturnTrue();
    $registro->shouldReceive('indisponivel')->andReturnFalse();
    app()->instance(\App\Services\Consultas\FonteRegistry::class, $registro);

    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('desativadaNoAdmin')->andReturnFalse();
    $catalogo->shouldReceive('precoDe')->with('serasa', ['tipo_pessoa' => 'PJ'], $usuario->id)->andReturn(9.90);
    $catalogo->shouldReceive('precoDe')->with('quod_restritivo_acoes', ['tipo_pessoa' => 'PJ'], $usuario->id)->andReturn(2.99);
    app()->instance(CatalogoFontesAvulsas::class, $catalogo);
    config(['advocacia.fontes_em_manutencao' => []]);

    $servico = app(\App\Services\Relatorios\CreditoRelatorio::class);
    $rateio = $servico::cotar($usuario, 'PJ', ['credito_score_pj', 'protestos']);
    $preco = $servico::acrescentarPreco($base, [$rateio]);
    expect($rateio)->toBe(['serasa' => 9.90, 'quod_restritivo_acoes' => 2.99])
        ->and($preco['total'])->toBe(round($base['total'] + 12.89, 2))
        ->and($servico::acrescentarFontes(['SP' => ['credito_score_pj', 'protestos']], $rateio, 'SP'))
        ->toBe(['SP' => ['credito_score_pj', 'protestos', 'serasa', 'quod_restritivo_acoes']]);

    $lote = \App\Models\ConsultaLote::create(['user_id' => $usuario->id, 'status' => \App\Models\ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'origem' => \App\Models\ConsultaLote::ORIGEM_RELATORIO]);
    \App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['serasa' => ['status' => 'Negativa', 'total_registros' => 0], 'quod_restritivo_acoes' => ['status' => 'INDETERMINADO']]]);
    $comp = $semOpcao->composicao;
    $comp['preco'] = $preco;
    $semOpcao->update(['composicao' => $comp, 'preco_cobrado' => $preco['total'], 'lotes' => [RelatorioPedido::ETAPA_PRINCIPAL => [$lote->id]]]);

    $saldo = conhecerSaldo($usuario);
    $servico->estornar($semOpcao);
    $servico->estornar($semOpcao->fresh());

    expect($semOpcao->fresh()->devolvido())->toBe(2.99)
        ->and(conhecerSaldo($usuario))->toBe(round($saldo + 2.99, 2));
});

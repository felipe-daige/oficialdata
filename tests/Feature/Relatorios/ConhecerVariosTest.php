<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Notifications\RelatorioProntoNotification;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\MontarRelatorio;
use App\Services\SaldoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/** O Conhecer pedido para várias fichas de uma vez: uma cobrança, um relatório por ficha e um e-mail. */
const VARIOS_PJ = '00000000000191';
const VARIOS_PJ2 = '11444777000161';
const VARIOS_PF = '52998224725';

function variosUser(float $saldo = 200, bool $admin = true): User
{
    $user = User::factory()->create(['is_admin' => $admin, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    app(SaldoService::class)->add($user, $saldo);

    return $user;
}

function variosSaldo(User $user): float
{
    return round(app(SaldoService::class)->getBalance($user->fresh()), 2);
}

function variosCorpo(array $documentos, float $total, array $extra = []): array
{
    return $extra + ['relacao' => 'cliente', 'credito' => false, 'finalidade' => 'Análise de risco antes de contrato.', 'grupo' => (string) Str::uuid(),
        'total_confirmado' => $total, 'alvos' => array_map(fn ($d) => ['documento' => $d], $documentos)];
}

/** Pedido de um grupo, sem passar pela cobrança. */
function variosPedido(User $user, ?string $grupo, string $status, array $extra = []): RelatorioPedido
{
    return RelatorioPedido::create($extra + ['user_id' => $user->id, 'documento' => VARIOS_PJ, 'tipo_pessoa' => 'PJ', 'tipo' => 'essencial', 'ufs' => [],
        'finalidade' => 'Análise de risco.', 'status' => $status, 'etapa' => RelatorioPedido::ETAPA_PRINCIPAL, 'preco_cobrado' => 0,
        'dados_identificacao' => ['nome' => 'ALFA COMERCIO LTDA', 'uf' => 'SP'],
        'composicao' => array_filter(['grupo' => $grupo, 'opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => false]])]);
}

/** O catálogo do Conhecer com as fontes de crédito dadas. */
function variosComposicao(array $credito): void
{
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class)->makePartial();
    $catalogo->shouldReceive('aceitaTipo')->andReturnTrue();
    $catalogo->shouldReceive('fonteDe')->andReturnNull();
    app()->instance(ComposicaoEssencial::class, (new ComposicaoEssencial($catalogo))->comDisponiveis(['cadastro', 'cadastro_quod', ...$credito]));
}

beforeEach(function () {
    Queue::fake();
    config()->set('services.gemini.key', '');
    config()->set('relatorios.conhecer.liberado_para', 'admin');
    variosComposicao(['credito_score_pf', 'credito_score_pj', 'renda_presumida']);
    $ficha = Mockery::mock(FichaCadastralPublica::class);
    $ficha->shouldReceive('respostasDeMuitas')->andReturnUsing(fn (array $cnpjs) => collect($cnpjs)->mapWithKeys(fn ($c) => [$c => $c === '07526557000100'
        ? ['status' => 'nao_encontrado'] : ['status' => 'sucesso', 'dados' => ['razao_social' => 'EMPRESA '.$c, 'endereco' => ['uf' => 'SP', 'municipio' => 'SAO PAULO']]]])->all());
    app()->instance(FichaCadastralPublica::class, $ficha);
});

it('pede empresa e pessoa juntas e cobra a soma', function () {
    $user = variosUser();

    $this->actingAs($user)->postJson('/app/relatorios/varios/orcamento', ['relacao' => 'cliente', 'credito' => false, 'documentos' => [VARIOS_PJ, VARIOS_PJ2, VARIOS_PF]])
        ->assertOk()->assertJsonPath('quantidade', 3)->assertJsonPath('total', 117)->assertJsonPath('precos', ['PJ' => 39, 'PF' => 39])
        ->assertJsonPath('itens.0.nome', 'EMPRESA '.VARIOS_PJ)->assertJsonPath('itens.2.tipo', 'PF')->assertJsonPath('credito.disponivel', true);
    expect(variosSaldo($user))->toBe(200.0)->and(RelatorioPedido::count())->toBe(0);

    $corpo = variosCorpo([VARIOS_PJ, VARIOS_PJ2, VARIOS_PF], 117);
    $this->postJson('/app/relatorios/varios', $corpo)->assertOk()->assertJsonCount(3, 'pedidos')->assertJsonPath('total', 117)->assertJsonPath('ja_abertos', []);

    $pedidos = RelatorioPedido::orderBy('id')->get();
    expect($pedidos->pluck('documento')->all())->toBe([VARIOS_PJ, VARIOS_PJ2, VARIOS_PF])
        ->and($pedidos->pluck('composicao.grupo')->unique()->all())->toBe([$corpo['grupo']])
        ->and($pedidos->every(fn ($p) => $p->conhecer() !== null && (float) $p->preco_cobrado === 39.0))->toBeTrue()
        ->and(variosSaldo($user))->toBe(83.0);
    Queue::assertPushed(GerarRelatorioJob::class, 3);
});

it('com crédito, cada relatório leva o acréscimo dele', function () {
    $user = variosUser();
    $this->actingAs($user)->postJson('/app/relatorios/varios/orcamento', ['relacao' => 'cliente', 'credito' => true, 'documentos' => [VARIOS_PJ, VARIOS_PF]])
        ->assertOk()->assertJsonPath('total', 108);
});

it('repetir o mesmo grupo devolve os mesmos pedidos sem cobrar', function () {
    $user = variosUser();
    $corpo = variosCorpo([VARIOS_PJ, VARIOS_PF], 78);

    $primeiro = $this->actingAs($user)->postJson('/app/relatorios/varios', $corpo)->assertOk()->json('pedidos');
    $this->postJson('/app/relatorios/varios', $corpo)->assertOk()->assertJsonPath('pedidos', $primeiro);

    expect(RelatorioPedido::count())->toBe(2)->and(variosSaldo($user))->toBe(122.0);
    Queue::assertPushed(GerarRelatorioJob::class, 2);
});

it('quem já tem pedido aberto fica fora da conta', function () {
    $user = variosUser();
    $aberto = variosPedido($user, null, RelatorioPedido::STATUS_PROCESSANDO);

    $this->actingAs($user)->postJson('/app/relatorios/varios/orcamento', ['relacao' => 'cliente', 'credito' => false, 'documentos' => [VARIOS_PJ, VARIOS_PF]])
        ->assertOk()->assertJsonPath('quantidade', 1)->assertJsonPath('total', 39)
        ->assertJsonPath('itens.0.aberto.resultado_url', fn ($url) => str_contains($url, "/app/relatorios/{$aberto->id}/resultado"))
        ->assertJsonPath('itens.1.aberto', null);
    $this->postJson('/app/relatorios/varios', variosCorpo([VARIOS_PJ, VARIOS_PF], 39))->assertOk()
        ->assertJsonCount(1, 'pedidos')->assertJsonPath('ja_abertos.0.id', $aberto->id);

    expect(variosSaldo($user))->toBe(161.0);
});

it('saldo que não cobre todos não cria nenhum', function () {
    $user = variosUser(50);
    $this->actingAs($user)->postJson('/app/relatorios/varios', variosCorpo([VARIOS_PJ, VARIOS_PF], 78))
        ->assertStatus(422)->assertJsonPath('recarregar_url', '/app/saldo')->assertJsonPath('error', fn ($e) => str_starts_with($e, 'Saldo insuficiente'));
    expect(RelatorioPedido::count())->toBe(0)->and(variosSaldo($user))->toBe(50.0);
    Queue::assertNothingPushed();
});

it('falha no meio desfaz tudo', function () {
    $user = variosUser();
    $vezes = 0;
    RelatorioPedido::created(function () use (&$vezes) {
        throw_if(++$vezes === 2, RuntimeException::class, 'quebrou');
    });

    $this->actingAs($user)->postJson('/app/relatorios/varios', variosCorpo([VARIOS_PJ, VARIOS_PF], 78))
        ->assertStatus(422)->assertJsonPath('error', 'Não foi possível cobrar os relatórios agora. Nada foi debitado; tente de novo.');

    expect($vezes)->toBe(2)->and(RelatorioPedido::count())->toBe(0)->and(variosSaldo($user))->toBe(200.0);
    // A fila de mentira anota na hora; a de verdade só recebe depois de a transação valer.
    Queue::assertPushed(GerarRelatorioJob::class, fn ($job) => $job->afterCommit === true);
});

it('total diferente do confirmado recusa com o valor novo', function () {
    $user = variosUser();
    $this->actingAs($user)->postJson('/app/relatorios/varios', variosCorpo([VARIOS_PJ, VARIOS_PF], 70))
        ->assertStatus(422)->assertJsonPath('preco.total', 78);
    expect(RelatorioPedido::count())->toBe(0)->and(variosSaldo($user))->toBe(200.0);
});

it('documento repetido e pontuado conta uma vez', function () {
    $user = variosUser();
    $documentos = ['00.000.000/0001-91', VARIOS_PJ, '529.982.247-25', VARIOS_PF];
    $this->actingAs($user)->postJson('/app/relatorios/varios/orcamento', ['relacao' => 'cliente', 'credito' => false, 'documentos' => $documentos])
        ->assertOk()->assertJsonCount(2, 'itens')->assertJsonPath('total', 78);
    $this->postJson('/app/relatorios/varios', variosCorpo($documentos, 78))->assertOk()->assertJsonCount(2, 'pedidos');
});

it('recusa 51 documentos e lista vazia', function () {
    $this->actingAs(variosUser());
    foreach ([[], array_fill(0, 51, VARIOS_PJ)] as $documentos) {
        $this->postJson('/app/relatorios/varios/orcamento', ['relacao' => 'cliente', 'credito' => false, 'documentos' => $documentos])->assertJsonValidationErrors('documentos');
        $this->postJson('/app/relatorios/varios', variosCorpo($documentos, 39))->assertJsonValidationErrors('alvos');
    }
    expect(RelatorioPedido::count())->toBe(0);
});

it('CNPJ desconhecido aparece com erro e fora do total', function () {
    $user = variosUser();
    $documentos = ['07526557000100', '11222333000180', VARIOS_PF];
    $this->actingAs($user)->postJson('/app/relatorios/varios/orcamento', ['relacao' => 'cliente', 'credito' => false, 'documentos' => $documentos])
        ->assertOk()->assertJsonPath('itens.0.erro', 'A Receita Federal não conhece este CNPJ.')->assertJsonPath('itens.1.erro', fn ($e) => filled($e))
        ->assertJsonPath('quantidade', 1)->assertJsonPath('total', 39);
    $this->postJson('/app/relatorios/varios', variosCorpo($documentos, 39))->assertStatus(422);
    expect(RelatorioPedido::count())->toBe(0);
});

it('portão fechado recusa orçamento e pedido', function (string $portao, bool $admin) {
    config()->set('relatorios.conhecer.liberado_para', $portao);
    $user = variosUser(admin: $admin);
    foreach (['/orcamento' => ['relacao' => 'cliente', 'credito' => false, 'documentos' => [VARIOS_PJ]], '' => variosCorpo([VARIOS_PJ], 39)] as $fim => $corpo) {
        expect($this->actingAs($user)->postJson('/app/relatorios/varios'.$fim, $corpo)->status())->toBeIn([403, 404, 422]);
    }
    expect(RelatorioPedido::count())->toBe(0)->and(variosSaldo($user))->toBe(200.0);
})->with([['ninguem', true], ['admin', false]]);

it('crédito indisponível para um tipo recusa o grupo com crédito', function () {
    variosComposicao(['credito_score_pj']);
    $user = variosUser();
    $pedido = ['relacao' => 'cliente', 'documentos' => [VARIOS_PJ, VARIOS_PF]];
    $this->actingAs($user)->postJson('/app/relatorios/varios/orcamento', $pedido + ['credito' => false])->assertOk()->assertJsonPath('credito.disponivel', false);
    $this->postJson('/app/relatorios/varios/orcamento', $pedido + ['credito' => true])->assertStatus(422);
    $this->postJson('/app/relatorios/varios', variosCorpo([VARIOS_PJ, VARIOS_PF], 108, ['credito' => true]))->assertStatus(422);
    expect(RelatorioPedido::count())->toBe(0)->and(variosSaldo($user))->toBe(200.0);
});

// ── Fila do grupo e e-mail ──────────────────────────────────────────────────────────────────────

it('só quatro do grupo começam, na ordem de chegada, e o avulso não espera', function () {
    $user = variosUser();
    $grupo = (string) Str::uuid();
    // Um lote em curso segura cada relatório na etapa: o que se vê é só quem saiu da fila.
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => ConsultaLote::STATUS_PROCESSANDO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_RELATORIO, 'fontes_selecionadas' => []]);
    $extra = ['lotes' => ['principal' => [$lote->id]]];
    $pedidos = collect(range(1, 6))->map(fn () => variosPedido($user, $grupo, RelatorioPedido::STATUS_FILA, $extra));
    $avulso = variosPedido($user, null, RelatorioPedido::STATUS_FILA, $extra);

    foreach ([...$pedidos->reverse(), $avulso] as $pedido) {
        app()->call([new GerarRelatorioJob($pedido->id), 'handle']);
    }

    expect($pedidos->map(fn ($p) => $p->fresh()->status)->all())->toBe([...array_fill(0, 4, RelatorioPedido::STATUS_PROCESSANDO), ...array_fill(0, 2, RelatorioPedido::STATUS_FILA)])
        ->and($avulso->fresh()->status)->toBe(RelatorioPedido::STATUS_PROCESSANDO);

    // Quem espera volta sozinho, e entra quando um termina.
    $pedidos[0]->update(['status' => RelatorioPedido::STATUS_PRONTO]);
    app()->call([new GerarRelatorioJob($pedidos[4]->id), 'handle']);
    expect($pedidos[4]->fresh()->status)->toBe(RelatorioPedido::STATUS_PROCESSANDO);
    Queue::assertPushed(GerarRelatorioJob::class, fn ($job) => $job->pedidoId === $pedidos[5]->id && $job->delay !== null);
});

it('um e-mail quando o último termina', function () {
    Notification::fake();
    $user = variosUser();
    $grupo = (string) Str::uuid();
    [$a, $b] = [variosPedido($user, $grupo, RelatorioPedido::STATUS_PRONTO), variosPedido($user, $grupo, RelatorioPedido::STATUS_PROCESSANDO)];

    app(MontarRelatorio::class)->avisarQuemPediu($a);
    Notification::assertNothingSent();
    $b->update(['status' => RelatorioPedido::STATUS_PRONTO]);
    app(MontarRelatorio::class)->avisarQuemPediu($b);
    app(MontarRelatorio::class)->avisarQuemPediu($b);

    Notification::assertSentTimes(RelatorioProntoNotification::class, 1);
    Notification::assertSentTo($user, RelatorioProntoNotification::class, fn ($n) => $n->toMail($user)->subject === '2 relatórios prontos');
});

it('o último falhar também avisa e diz quantos voltaram ao saldo', function () {
    Notification::fake();
    $user = variosUser();
    $grupo = (string) Str::uuid();
    variosPedido($user, $grupo, RelatorioPedido::STATUS_PRONTO);
    $ultimo = variosPedido($user, $grupo, RelatorioPedido::STATUS_PROCESSANDO);

    (new GerarRelatorioJob($ultimo->id))->failed(new RuntimeException('quebrou'));

    Notification::assertSentTo($user, RelatorioProntoNotification::class, function ($n) use ($user) {
        $email = $n->toMail($user);

        return $email->subject === '1 relatório pronto' && str_contains((string) $email->render(), '1 não pôde ser feito e o valor voltou ao seu saldo.');
    });
});

it('pedido avulso continua com o e-mail dele', function () {
    Notification::fake();
    $user = variosUser();
    app(MontarRelatorio::class)->avisarQuemPediu(variosPedido($user, null, RelatorioPedido::STATUS_PRONTO));
    Notification::assertSentTo($user, RelatorioProntoNotification::class, fn ($n) => str_starts_with($n->toMail($user)->subject, 'Relatório pronto: '));
});

it('a lista diz o último relatório, só da própria conta', function () {
    $user = variosUser();
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($user);
    foreach ([[VARIOS_PJ, 'ALFA LTDA'], [VARIOS_PF, 'FULANO DE TAL']] as [$documento, $nome]) {
        DB::table('pessoas')->insert(['user_id' => $user->id, 'documento' => $documento, 'nome' => $nome]);
    }
    variosPedido($user, null, RelatorioPedido::STATUS_PRONTO);
    $ultimo = variosPedido($user, null, RelatorioPedido::STATUS_PROCESSANDO);
    variosPedido(variosUser(), null, RelatorioPedido::STATUS_PRONTO, ['documento' => VARIOS_PF, 'tipo_pessoa' => 'PF']);

    $pessoas = collect($this->actingAs($user)->getJson('/app/investigacao/estudio/consultas/fichas?relatorios=1')->assertOk()->json('pessoas'))->keyBy('documento');
    expect($pessoas[VARIOS_PJ]['relatorio'])->toMatchArray(['aberto' => true, 'url' => "/app/relatorios/{$ultimo->id}/resultado?estudio=1"])
        ->and($pessoas[VARIOS_PF]['relatorio'])->toBeNull();
    expect($this->getJson('/app/investigacao/estudio/consultas/fichas')->json('pessoas.0'))->not->toHaveKey('relatorio');
});

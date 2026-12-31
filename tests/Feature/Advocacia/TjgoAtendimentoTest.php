<?php

use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Tjgo\CertidoesAssistidas;
use App\Services\Consultas\Tjgo\OrcamentoCertidao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
    Storage::fake('local');
});

function alvoTjgoAtendimento(User $u, string $doc = '00000000000191'): Cliente
{
    return Cliente::firstOrCreate(['user_id' => $u->id, 'documento' => $doc], [
        'razao_social' => 'ALVO SINTÉTICO', 'tipo_pessoa' => strlen($doc) === 11 ? 'PF' : 'PJ', 'ativo' => true]);
}

function pedidoTjgoAtendimento(User $u): CertidaoPedido
{
    $alvo = alvoTjgoAtendimento($u);

    return app(OrcamentoCertidao::class)->solicitar($u, 'certidao_tjgo_civel_1g_pj', 'cliente', $alvo->id,
        $alvo->documento, ['nome' => $alvo->razao_social, 'comarca' => 'Goiânia', 'finalidade' => 'Teste sintético']);
}

function cotarTjgoAtendimento(CertidaoPedido $p): array
{
    app(OrcamentoCertidao::class)->cotar($p, User::factory()->create(['is_admin' => true]), [
        'custas' => '77.53', 'servico' => '12.47', 'escopo' => 'Cível PJ 1º grau, comarca indicada.',
        'distribuidor' => 'Distribuidor sintético', 'referencia_custas' => 'Cálculo sintético para teste, sem guia real',
        'prazo_dias' => 10, 'validade_dias' => 7,
    ]);

    return $p->fresh()->correlacao['orcamento'];
}

it('mostra as 13 modalidades sob consulta sem colocá-las no checkout automático', function () {
    $u = User::factory()->create(['credits' => 100]);
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $itens = collect($catalogo->grupos())->pluck('fontes')->flatten(1)->keyBy('chave');
    foreach (CertidoesAssistidas::MODALIDADES as $key => $m) {
        expect($itens[$key]['estado'])->toBe('orcamento')
            ->and($itens[$key]['orcamento_disponivel'])->toBeTrue()
            ->and($itens[$key]['selecionavel'])->toBeFalse()
            ->and($itens[$key]['nome'])->toBe($m['nome'])
            ->and($itens[$key]['orgao_logo'])->toBe('images/orgaos/tjgo.svg')
            ->and($catalogo->chavesDisponiveis())->not->toContain($key);
    }
    $this->actingAs($u)->get(route('app.consulta.tjgo-assistidas'))->assertOk()
        ->assertSee('Solicitar orçamento sem cobrança')->assertSee('Certidão de Interdição');
    Http::assertNothingSent();
});

it('recebe solicitação idempotente sem cobrar, sem emitir e fora do sweep', function () {
    $u = User::factory()->create(['credits' => 100]);
    $a = alvoTjgoAtendimento($u);
    $dados = ['fonte' => 'certidao_tjgo_civel_1g_pj', 'alvo' => 'cliente:'.$a->id,
        'comarca' => 'Goiânia', 'finalidade' => 'Teste'];
    $this->actingAs($u)->post(route('app.consulta.tjgo-assistidas.solicitar'), $dados)->assertRedirect();
    $this->post(route('app.consulta.tjgo-assistidas.solicitar'), $dados)->assertRedirect();
    expect(CertidaoPedido::count())->toBe(1)->and(CertidaoPedido::vencidos()->count())->toBe(0)
        ->and(ConsultaLote::count())->toBe(0)->and(SaldoTransacao::count())->toBe(0)
        ->and((float) $u->fresh()->credits)->toBe(100.0);
    Http::assertNothingSent();
});

it('aprova a versão cotada uma vez, congela preço e entrega pelo atendimento existente', function () {
    $u = User::factory()->create(['credits' => 100]);
    $p = pedidoTjgoAtendimento($u);
    $o = cotarTjgoAtendimento($p);
    $this->actingAs($u)->post(route('app.consulta.tjgo-assistidas.aprovar', $p), ['versao' => $o['versao'], 'aceite' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('app.consulta.tjgo-assistidas.aprovar', $p), ['versao' => $o['versao'], 'aceite' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect((float) $u->fresh()->credits)->toBe(10.0)->and(SaldoTransacao::where('amount', '<', 0)->count())->toBe(1)
        ->and(ConsultaLote::count())->toBe(1)->and($p->fresh()->alvo_contexto['preco']['total'])->toEqual(90);
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get(route('app.admin.index', ['fila' => 'assistido', 'detalhes' => 1]))->assertOk()->assertSee('Escopo aprovado');
    $pdf = file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/criminal_2g_pj.pdf'));
    $this->post(route('app.admin.atendimento-assistido.entregar', $p), [
        'status' => 'Emitida', 'certidao_codigo' => 'SINTETICO', 'conferencia_tjgo' => 1,
        'arquivo' => UploadedFile::fake()->createWithContent('sintetico.pdf', $pdf),
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($p->fresh()->estado)->toBe(CertidaoPedido::BAIXADA)
        ->and(Certidao::where('tipo', $p->tipo)->first()->valida_ate)->toBeNull()
        ->and(Certidao::where('tipo', $p->tipo)->first()->status)->toBe('Emitida');
    Storage::disk('local')->assertExists($p->fresh()->arquivo_path);
    $resultado = \App\Models\ConsultaResultado::where('consulta_lote_id', $p->fresh()->consulta_lote_id)->firstOrFail();
    $blocos = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($resultado);
    expect(array_column($blocos, 'chave'))->toContain($p->tipo);
    Http::assertNothingSent();
});

it('recusa aceite ausente, versão antiga, orçamento expirado e saldo insuficiente sem debitar', function () {
    $u = User::factory()->create(['credits' => 1]);
    $p = pedidoTjgoAtendimento($u);
    $o = cotarTjgoAtendimento($p);
    $url = route('app.consulta.tjgo-assistidas.aprovar', $p);
    $this->actingAs($u)->post($url, ['versao' => $o['versao']])->assertSessionHasErrors('aceite');
    $novo = cotarTjgoAtendimento($p);
    $this->post($url, ['versao' => $o['versao'], 'aceite' => 1])->assertSessionHasErrors('pedido');
    $this->post($url, ['versao' => $novo['versao'], 'aceite' => 1])->assertSessionHasErrors('pedido');
    $this->travel(8)->days();
    $this->post($url, ['versao' => $novo['versao'], 'aceite' => 1])->assertSessionHasErrors('pedido');
    expect(SaldoTransacao::count())->toBe(0)->and(ConsultaLote::count())->toBe(0);
});

it('isola conta, bloqueia cotação não admin e exige identidade PF e entrada da modalidade', function () {
    $u = User::factory()->create();
    $p = pedidoTjgoAtendimento($u);
    $outro = User::factory()->create();
    $this->actingAs($outro)->post(route('app.consulta.tjgo-assistidas.cancelar', $p))->assertNotFound();
    $this->post(route('app.admin.atendimento-assistido.cotar-tjgo', $p), [])->assertForbidden();
    $pf = alvoTjgoAtendimento($u, '52998224725');
    $this->actingAs($u)->post(route('app.consulta.tjgo-assistidas.solicitar'), [
        'fonte' => 'certidao_tjgo_manual_1g_pf', 'alvo' => 'cliente:'.$pf->id,
        'comarca' => 'Goiânia', 'finalidade' => 'Teste',
    ])->assertSessionHasErrors(['nome_mae', 'nascimento', 'area']);
    $this->post(route('app.consulta.tjgo-assistidas.solicitar'), [
        'fonte' => 'certidao_tjgo_civel_1g_pj', 'alvo' => 'cliente:'.$pf->id,
        'comarca' => 'Goiânia', 'finalidade' => 'Teste',
    ])->assertSessionHasErrors('alvo');
    expect(CertidaoPedido::count())->toBe(1);
});

it('mostra cotação na fila, não permite protocolar antes de aprovar e respeita pausa comercial', function () {
    $u = User::factory()->create();
    $p = pedidoTjgoAtendimento($u);
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get(route('app.admin.index', ['fila' => 'assistido', 'detalhes' => 1]))->assertOk()->assertSee('Precisa de Orçamento');
    $this->post(route('app.admin.atendimento-assistido.protocolar', $p), ['protocolo' => 'TESTE'])->assertStatus(422);
    config()->set('advocacia.fontes_em_manutencao', [$p->tipo]);
    $a = alvoTjgoAtendimento($u, '63112970000107');
    $this->actingAs($u)->post(route('app.consulta.tjgo-assistidas.solicitar'), [
        'fonte' => $p->tipo, 'alvo' => 'cliente:'.$a->id, 'comarca' => 'Goiânia', 'finalidade' => 'Teste',
    ])->assertStatus(422);
});

it('cancela sem cobrança antes da aprovação e estorna só o total aprovado quando expira', function () {
    $u = User::factory()->create(['credits' => 100]);
    $p = pedidoTjgoAtendimento($u);
    $this->actingAs($u)->post(route('app.consulta.tjgo-assistidas.cancelar', $p))->assertRedirect();
    expect($p->fresh()->estado)->toBe('cancelado')->and(SaldoTransacao::count())->toBe(0);
    $p = pedidoTjgoAtendimento($u);
    $o = cotarTjgoAtendimento($p);
    app(OrcamentoCertidao::class)->aprovar($p, $u, $o['versao']);
    $this->post(route('app.consulta.tjgo-assistidas.cancelar', $p))->assertSessionHasErrors('pedido');
    $this->travel(11)->days();
    app(CertidaoPedidoService::class)->verificar($p->fresh());
    app(CertidaoPedidoService::class)->verificar($p->fresh());
    expect((float) $u->fresh()->credits)->toBe(100.0)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->count())->toBe(1);
});

it('renderiza orçamento pendente e aprovado, catálogo e fila com os controles corretos', function () {
    $u = User::factory()->create(['credits' => 100]);
    $p = pedidoTjgoAtendimento($u);
    $o = cotarTjgoAtendimento($p);
    $url = route('app.consulta.tjgo-assistidas');
    $cliente = $this->actingAs($u)->get($url)->assertOk()->assertSee('Aprovar e debitar')->assertSee('90,00');
    $grupos = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos(null, $u->id);
    foreach ($grupos as &$grupo) {
        $grupo['fontes'] = array_values(array_filter($grupo['fontes'], fn ($f) => str_starts_with($f['chave'], 'certidao_tjgo_')));
    }
    unset($grupo);
    $catalogo = view('autenticado.consulta.partials._catalogo-fontes', [
        'gruposFontes' => array_filter($grupos, fn ($g) => $g['fontes'] !== []),
        'kits' => [], 'meusPlanos' => [], 'mostrarRoadmap' => false, 'totalRoadmap' => 0,
    ])->render();
    expect($catalogo)->toContain('Solicitar orçamento')->toContain('Sob consulta');
    $admin = User::factory()->create(['is_admin' => true]);
    $fila = $this->actingAs($admin)->get(route('app.admin.index', ['fila' => 'assistido', 'detalhes' => 1]))
        ->assertOk()->assertSee('Enviar Orçamento para Aprovação');
    $this->actingAs($u)->post(route('app.consulta.tjgo-assistidas.aprovar', $p), [
        'versao' => $o['versao'], 'aceite' => 1,
    ])->assertSessionHasNoErrors();
    $aprovado = $this->get($url)->assertOk()->assertDontSee('Aprovar e debitar')->assertSee('Ver acompanhamento e documento');
    if ($saida = getenv('TJGO_VISUAL_OUTPUT')) {
        file_put_contents($saida, json_encode([
            'cliente' => $cliente->getContent(), 'aprovado' => $aprovado->getContent(),
            'fila' => $fila->getContent(), 'catalogo' => $catalogo,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
});

it('registra somente pagamento já realizado nas custas aprovadas e mantém comprovante e ledger únicos', function () {
    $u = User::factory()->create(['credits' => 100]);
    $p = pedidoTjgoAtendimento($u);
    $o = cotarTjgoAtendimento($p);
    $this->actingAs($u)->post(route('app.consulta.tjgo-assistidas.aprovar', $p), [
        'versao' => $o['versao'], 'aceite' => 1,
    ])->assertSessionHasNoErrors();
    $admin = User::factory()->create(['is_admin' => true]);
    $url = route('app.admin.atendimento-assistido.protocolar', $p);
    $dados = ['protocolo' => 'PROTOCOLO SINTETICO', 'guia' => 'GUIA SINTETICA SEM PAGAMENTO REAL',
        'valor_pago' => '77.53', 'pago_em' => now()->toDateString()];
    $this->actingAs($admin)->post($url, $dados)->assertSessionHasErrors('pedido');
    $pdf = file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/criminal_2g_pj.pdf'));
    $dados['comprovante_pagamento'] = UploadedFile::fake()->createWithContent('pagamento-sintetico.pdf', $pdf);
    $dados['valor_pago'] = '80.00';
    $this->post($url, $dados)->assertSessionHasErrors('pedido');
    $dados['valor_pago'] = '77.53';
    $this->post($url, $dados)->assertRedirect()->assertSessionHasNoErrors();
    unset($dados['comprovante_pagamento']);
    $this->post($url, $dados)->assertRedirect()->assertSessionHasNoErrors();
    expect(\App\Models\ProvedorCusto::where('provedor', 'tjgo_custas')->count())->toBe(1)
        ->and((float) \App\Models\ProvedorCusto::where('provedor', 'tjgo_custas')->first()->custo_reais)->toBe(77.53)
        ->and(\App\Models\ProvedorCusto::where('provedor', 'tjgo_custas')->first()->account_id)
        ->toBe(\App\Models\Account::where('owner_user_id', $u->id)->value('id'));
    $this->get(route('app.admin.atendimento-assistido.comprovante-tjgo', $p))->assertOk();
    $this->actingAs($u)->get(route('app.admin.atendimento-assistido.comprovante-tjgo', $p))->assertForbidden();
    Http::assertNothingSent();
});

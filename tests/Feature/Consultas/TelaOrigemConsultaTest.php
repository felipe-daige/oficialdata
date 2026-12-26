<?php

use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\SaldoService;
use App\Support\TelaOrigemConsulta;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * A trilha (do usuário e do admin) diz de QUAL tela saiu o pedido. O mesmo endpoint de execução
 * serve Consultas, Investigação, Processos e as fichas — sem isto tudo era "Manual".
 */
function telaOrigemLote(User $user, array $atributos): ConsultaLote
{
    return ConsultaLote::create(array_merge([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => ['cndt'],
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-tela-'.uniqid(),
        'processado_em' => now(),
    ], $atributos));
}

it('traduz o caminho da página na tela de origem', function (string $caminho, ?string $codigo) {
    expect(TelaOrigemConsulta::deCaminho($caminho))->toBe($codigo);
})->with([
    ['/app/investigacao/12', 'investigacao'],
    ['/app/consulta/fontes', 'consultas'],
    ['/app/consultas', 'consultas'],
    ['/app/processos/busca', 'processos'],
    ['/app/bens', 'patrimonio'],
    ['/app/participante/9', 'cadastros'],
    ['/app/monitoramento', 'monitoramento_cnpj'],
    ['/app/alertas', 'outra'],
    ['/privacidade', null],
    ['', null],
]);

it('lê a tela do Referer da própria origem e ignora Referer de outro site', function () {
    $mesmo = Request::create('https://oficialdata.test/app/consulta/nova/fontes/executar', 'POST', server: [
        'HTTP_REFERER' => 'https://oficialdata.test/app/investigacao/7?aba=rede',
    ]);
    $alheio = Request::create('https://oficialdata.test/app/consulta/nova/fontes/executar', 'POST', server: [
        'HTTP_REFERER' => 'https://outro.test/app/investigacao/7',
    ]);
    $sem = Request::create('https://oficialdata.test/app/consulta/nova/fontes/executar', 'POST');

    expect(TelaOrigemConsulta::daRequisicao($mesmo))->toBe('investigacao')
        ->and(TelaOrigemConsulta::daRequisicao($alheio))->toBeNull()
        ->and(TelaOrigemConsulta::daRequisicao($sem))->toBeNull();
});

it('o lote à la carte grava a tela, e a API continua sendo api (é o que liga o webhook)', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    Bus::fake();

    $user = User::factory()->create();
    app(SaldoService::class)->add($user, 50, 'manual_add', 'teste');
    $participante = Participante::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'documento' => '19131243000197',
        'razao_social' => 'ALVO DA TELA',
    ]);
    $alvo = [
        'tipo' => 'participante', 'id' => $participante->id, 'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197', 'cnpj' => '19131243000197',
    ];
    $executar = fn (array $opcoes) => app(ExecutarLoteAvulsoService::class)->executar(
        $user,
        app(AplicabilidadeMatriz::class)->montar(['cndt'], [$alvo], Modo::EXECUCAO),
        $opcoes + ['tab_id' => 'tab-'.uniqid()],
    )['lote'];

    expect($executar(['origem' => 'investigacao'])->origem)->toBe('investigacao')
        ->and($executar(['origem' => 'investigacao', 'modo' => 'api'])->origem)->toBe(ConsultaLote::ORIGEM_API);
});

it('o histórico do usuário diz a tela; lote antigo sem registro continua Manual', function () {
    $user = User::factory()->create();
    $novo = telaOrigemLote($user, ['origem' => 'investigacao']);
    $antigo = telaOrigemLote($user, ['origem' => null]);
    $presenter = app(\App\Services\Consultas\HistoricoConsultaPresenter::class);

    expect($presenter->paraLote($novo)['produto']['origem'])->toBe('Investigação')
        ->and($presenter->paraLote($antigo)['produto']['origem'])->toBe('Manual');

    // A célula Produto da tabela é quem mostra: a palavra solta existe na sidebar.
    $html = $this->actingAs($user)->get('/app/consulta/historico')->assertOk()->getContent();
    expect(preg_match('/<span aria-hidden="true">·<\/span>\s*Investigação\s*<\/p>/u', $html))->toBe(1);
});

it('a trilha do admin diz a tela do pedido, e não chuta a de lote sem registro', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create();
    $novo = telaOrigemLote($user, ['origem' => 'processos', 'status' => ConsultaLote::STATUS_PROCESSANDO]);
    $antigo = telaOrigemLote($user, ['origem' => null, 'status' => ConsultaLote::STATUS_PROCESSANDO]);
    // Desde o redesenho de 21/10/2026 a faixa "em andamento" não diz a tela; quem diz é a linha do
    // lote na lista, que só nasce quando o primeiro alvo termina.
    foreach ([$novo, $antigo] as $lote) {
        \App\Models\ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
            'consultado_em' => now(), 'resultado_dados' => ['cndt' => ['status' => 'Negativa'], 'consultas_realizadas' => ['cndt']],
        ]);
    }

    $html = $this->actingAs($admin)->get(route('app.admin.consultas', ['gaveta' => 'trilha', 'user' => $user->id]))->assertOk()->getContent();

    expect($html)->toContain('via Processos')->toContain('via tela não registrada');

    $voo = app(\App\Services\Admin\TrilhaConsultasService::class)->emAndamento(['user' => $user->id])->keyBy('id');
    expect($voo[$novo->id]->tela)->toBe('Processos')
        ->and($voo[$antigo->id]->tela)->toBe('tela não registrada');
});

it('identifica pedido feito pelo suporte nos históricos do cliente e do admin', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create();
    $lote = telaOrigemLote($user, ['origem' => TelaOrigemConsulta::SUPORTE]);
    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'alvo_tipo' => 'PJ',
        'alvo_documento' => '19131243000197',
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => ['_fontes_meta' => ['cndt' => ['codigo' => 200, 'status' => 'sucesso']]],
    ]);

    $html = $this->actingAs($user)->get('/app/consulta/historico')->assertOk()->getContent();
    expect(preg_match('/<span aria-hidden="true">·<\/span>\s*Suporte\s*<\/p>/u', $html))->toBe(1);

    $this->actingAs($admin)->get('/app/admin/consultas?lote='.$lote->id)
        ->assertOk()->assertSee('via Suporte')->assertDontSee('via tela não registrada');
});

it('sem Referer, cliente HTTP declarado é script; navegador e user-agent desconhecido seguem sem origem', function (string $ua, ?string $codigo) {
    $r = Request::create('https://oficialdata.test/app/consulta/nova/fontes/executar', 'POST', server: ['HTTP_USER_AGENT' => $ua]);

    expect(TelaOrigemConsulta::daRequisicao($r))->toBe($codigo);
})->with([
    ['node', 'script'],
    ['python-requests/2.32.0', 'script'],
    ['curl/8.5.0', 'script'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/145.0.0.0', null],
    ['NodeBrowser/1.0', null],
    ['', null],
]);

it('script é rótulo da trilha, e Referer da própria origem vence o user-agent', function () {
    $r = Request::create('https://oficialdata.test/app/consulta/nova/fontes/executar', 'POST', server: [
        'HTTP_USER_AGENT' => 'node', 'HTTP_REFERER' => 'https://oficialdata.test/app/consultas',
    ]);

    expect(TelaOrigemConsulta::daRequisicao($r))->toBe('consultas')
        ->and(TelaOrigemConsulta::rotulo('script'))->toBe('Fora da tela (script)');
});

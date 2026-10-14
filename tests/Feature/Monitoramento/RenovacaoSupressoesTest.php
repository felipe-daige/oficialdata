<?php

use App\Actions\Monitoramento\AvaliarMudancaSituacao;
use App\Actions\Monitoramento\FinalizarCicloMonitoramento;
use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\ParticipanteScore;
use App\Models\User;
use App\Notifications\CertidaoProntaNotification;
use App\Notifications\ConsultaConcluidaNotification;
use App\Services\AlertaCentralService;
use App\Services\Consultas\AvisoConsultaConcluidaService;
use App\Services\Consultas\CertidaoPedidoService;
use App\Support\Monitoramento\RenovacaoCertidao;
use App\Support\TelaOrigemConsulta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
});

function rsAlvo(User $user): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '97551165000193', 'uf' => 'SP', 'razao_social' => 'ACME LTDA',
    ]);
}

function rsLote(User $user, string $origem): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1,
        'creditos_cobrados' => 1, 'tab_id' => (string) Str::uuid(), 'origem' => $origem,
    ]);
}

it('ciclo de renovação não chama a avaliação de mudança; ciclo normal chama', function (string $modo, int $vezes) {
    $user = User::factory()->create();
    $p = rsAlvo($user);
    $a = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'fontes' => ['certidao_stj'],
        'modo' => $modo, 'status' => 'ativo', 'frequencia_dias' => 30,
    ]);
    $lote = rsLote($user, $modo === 'vencimento' ? TelaOrigemConsulta::RENOVACAO_CERTIDAO : TelaOrigemConsulta::MONITORAMENTO_AUTO);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['certidao_stj' => ['status' => 'Negativa']],
    ]);
    $consulta = MonitoramentoConsulta::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'assinatura_id' => $a->id,
        'tipo' => 'assinatura', 'status' => 'pendente', 'consulta_lote_id' => $lote->id, 'creditos_cobrados' => 1,
    ]);
    $this->mock(AvaliarMudancaSituacao::class)->shouldReceive('execute')->times($vezes);

    app(FinalizarCicloMonitoramento::class)->execute($consulta->id);

    expect($consulta->fresh()->status)->toBe('sucesso');
})->with([
    'renovação' => ['vencimento', 0],
    'frequência' => ['frequencia', 1],
]);

it('certidão de duas etapas pronta num lote de renovação não manda o aviso imediato', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $p = rsAlvo($user);
    $lote = rsLote($user, TelaOrigemConsulta::RENOVACAO_CERTIDAO);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'status' => 'sucesso',
        'resultado_dados' => ['certidao_trf' => ['status' => 'Em andamento']],
    ]);
    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'certidao_trf',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['tribunal' => 'trf'], 'consulta_lote_id' => $lote->id, 'solicitado_em' => now(),
    ]);

    Notification::fake();
    app(CertidaoPedidoService::class)->finalizarPorEmail(
        // Com validade: só conta como "renovada" a certidão que empurra a data-alvo para a frente.
        $pedido, ['status' => 'Negativa', 'certidao_codigo' => 'CJF-1', 'nada_consta' => true, 'data_validade' => now()->addDays(30)->format('d/m/Y')], '%PDF-1.7 certidao',
    );

    Notification::assertNotSentTo($user, CertidaoProntaNotification::class);
    expect(Alerta::where('tipo', 'certidao_renovada')->count())->toBe(1);
});

it('kit de consulta concluída não sai para lote de renovação', function () {
    $user = User::factory()->create(['email_consulta_concluida' => true]);
    $p = rsAlvo($user);
    $lote = rsLote($user, TelaOrigemConsulta::RENOVACAO_CERTIDAO);
    $path = "comprovantes/{$user->id}/2026/10/certidao_stj__X.pdf";
    Storage::fake('local');
    Storage::disk('local')->put($path, '%PDF-1.7');
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'status' => 'sucesso',
        'resultado_dados' => ['consultas_realizadas' => ['certidao_stj'], 'certidao_stj' => ['status' => 'Negativa', 'comprovante_arquivo' => $path]],
    ]);

    Notification::fake();
    app(AvisoConsultaConcluidaService::class)->avisar($lote->fresh());

    Notification::assertNotSentTo($user, ConsultaConcluidaNotification::class);
});

it('detector 3d não alerta vencimento de certidão com renovação ativa; volta quando cancela', function () {
    Notification::fake();
    $user = User::factory()->create();
    $p = rsAlvo($user);
    $c = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'certidao_stj', 'status' => 'Negativa',
        'emitida_em' => now()->subDays(170), 'valida_ate' => now()->addDays(7)->startOfDay(),
    ]);
    $a = app(RenovacaoCertidao::class)->ligar($c);

    app(AlertaCentralService::class)->recalcular($user->id);
    expect(Alerta::where('tipo', 'certidao_vencendo')->where('status', 'ativo')->count())->toBe(0);

    app(RenovacaoCertidao::class)->desligar($a);
    app(AlertaCentralService::class)->recalcular($user->id);
    expect(Alerta::where('tipo', 'certidao_vencendo')->where('status', 'ativo')->count())->toBe(1);
});

it('detector 3c (fiscal) pula a CND com renovação ativa', function () {
    Notification::fake();
    $user = User::factory()->create();
    $p = rsAlvo($user);
    $validade = now()->addDays(5)->format('d/m/Y');
    ParticipanteScore::create([
        'user_id' => $user->id, 'participante_id' => $p->id,
        'score_cadastral' => 0, 'score_cnd_federal' => 0, 'score_cnd_estadual' => 0,
        'score_fgts' => 0, 'score_trabalhista' => 0, 'score_total' => 0, 'classificacao' => 'baixo',
        'dados_consultados' => ['cnd_federal' => ['status' => 'Negativa', 'data_validade' => $validade]],
    ]);
    $c = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'cnd_federal', 'status' => 'Negativa',
        'emitida_em' => now()->subDays(175), 'valida_ate' => now()->addDays(5)->startOfDay(),
    ]);
    app(RenovacaoCertidao::class)->ligar($c);

    app(AlertaCentralService::class)->recalcular($user->id);

    expect(Alerta::where('tipo', 'certidao_vencendo')->where('status', 'ativo')->count())->toBe(0);
});

it('detector 3d reconhece a renovação mesmo com a certidão gravada pela chave do caminho direto', function () {
    Notification::fake();
    $user = User::factory()->create();
    $p = rsAlvo($user);
    $c = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'certidao_stj_direta', 'status' => 'Negativa',
        'emitida_em' => now()->subDays(170), 'valida_ate' => now()->addDays(7)->startOfDay(),
    ]);
    app(RenovacaoCertidao::class)->ligar($c);

    app(AlertaCentralService::class)->recalcular($user->id);

    expect(Alerta::where('tipo', 'certidao_vencendo')->where('status', 'ativo')->count())->toBe(0);
});


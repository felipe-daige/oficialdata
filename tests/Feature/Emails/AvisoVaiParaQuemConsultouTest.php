<?php

use App\Models\AccountActivityLog;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\CertidaoProntaNotification;
use App\Notifications\ConsultaConcluidaNotification;
use App\Notifications\ConsultaPendenteResolvida;
use App\Notifications\ConsultaReexecutadaNotification;
use App\Notifications\EmissaoRepresadaNotification;
use App\Notifications\PesquisaPreviaProntaNotification;
use App\Services\Consultas\AvisoConsultaConcluidaService;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Credito\FilaCreditoService;
use App\Support\AccountContext;
use App\Support\Mail\DestinatarioConsulta;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * O aviso de uma consulta vai para QUEM CONSULTOU, não para o dono da conta.
 *
 * 🔴 O lote é gravado com o `user_id` do dono (o caixa é um só — `docs/plataforma/multiusuario.md`),
 * e todo e-mail de consulta fazia `$lote->user->notify()`. Resultado: o escritório da Mariana (conta
 * 35, 8 assentos) recebia na caixa dela a certidão que o João pediu. O João, que esperava o
 * documento, não recebia nada.
 *
 * O dono continua sendo a RESERVA: lote sem autoria registrada (API, histórico anterior à trilha) e
 * assento que já saiu da conta caem nele — documento da empresa não vai para ex-funcionário.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    Storage::fake('local');
});

/** Cria o lote como se o assento tivesse clicado em Consultar — com o contexto de conta ligado. */
function loteDoAssento(User $ator, User $dono, App\Models\AccountMember $membro): ConsultaLote
{
    app()->instance(AccountContext::class, new AccountContext($ator, $dono, $membro->account()->first(), $membro));

    try {
        return ConsultaLote::create([
            'user_id' => $dono->id, 'status' => 'processando', 'fontes_selecionadas' => ['certidao_trf'],
            'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 'tab-assento',
        ]);
    } finally {
        app()->forgetInstance(AccountContext::class);
    }
}

function loteSemAutoria(User $dono): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $dono->id, 'status' => 'processando', 'fontes_selecionadas' => ['certidao_trf'],
        'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 'tab-dono',
    ]);
}

function participanteDaConta(int $userId): int
{
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $userId, 'documento' => '00000000000191', 'razao_social' => 'EMP',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return DB::table('participantes')->insertGetId([
        'user_id' => $userId, 'cliente_id' => $clienteId, 'documento' => '97551165000193',
        'razao_social' => 'HIDRATOP', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

// ── A regra ─────────────────────────────────────────────────────────────────────────────────

it('lote criado por um assento tem o assento como destinatário', function () {
    [$dono, $assento, $membro] = contaComColaborador();
    $lote = loteDoAssento($assento, $dono, $membro);

    expect(DestinatarioConsulta::doLote($lote->id)?->id)->toBe($assento->id);
});

it('lote sem autoria registrada cai no dono', function () {
    [$dono] = contaComColaborador();

    expect(DestinatarioConsulta::doLote(loteSemAutoria($dono)->id)?->id)->toBe($dono->id)
        // Sem lote nenhum, quem responde é a reserva que o chamador já tinha.
        ->and(DestinatarioConsulta::doLote(null, $dono)?->id)->toBe($dono->id);
});

it('lê a autoria do ledger quando o lote é anterior ao log de criação', function () {
    // Lote 570 de produção: João executou em 04/09, antes do `consulta_criada` existir; o débito
    // dele no ledger é a única prova de autoria.
    [$dono, $assento] = contaComColaborador();
    $lote = loteSemAutoria($dono);
    SaldoTransacao::create([
        'user_id' => $dono->id, 'actor_user_id' => $assento->id, 'amount' => -0.44, 'balance_after' => 10,
        'type' => 'consulta_lote', 'source_type' => ConsultaLote::class, 'source_id' => $lote->id,
    ]);

    expect(DestinatarioConsulta::doLote($lote->id)?->id)->toBe($assento->id);
});

it('quem CRIOU o lote vence quem só gastou nele depois', function () {
    // Expandir páginas de um lote alheio debita com outro ator; o dono do pedido não muda.
    [$dono, $assento, $membro] = contaComColaborador();
    $lote = loteDoAssento($assento, $dono, $membro);
    SaldoTransacao::create([
        'user_id' => $dono->id, 'actor_user_id' => $dono->id, 'amount' => -0.50, 'balance_after' => 10,
        'type' => 'consulta_lote', 'source_type' => ConsultaLote::class, 'source_id' => $lote->id,
    ]);

    expect(DestinatarioConsulta::doLote($lote->id)?->id)->toBe($assento->id);
});

it('assento que saiu da conta não recebe mais o documento da empresa', function () {
    [$dono, $assento, $membro] = contaComColaborador();
    $lote = loteDoAssento($assento, $dono, $membro);
    $membro->delete();

    expect(DestinatarioConsulta::doLote($lote->id)?->id)->toBe($dono->id);
});

it('assento bloqueado ou anonimizado devolve o aviso ao dono', function (string $coluna) {
    [$dono, $assento, $membro] = contaComColaborador();
    $lote = loteDoAssento($assento, $dono, $membro);
    $assento->forceFill([$coluna => now()])->save();

    expect(DestinatarioConsulta::doLote($lote->id)?->id)->toBe($dono->id);
})->with(['bloqueado_em', 'anonimizado_em']);

it('autoria de um estranho à conta é ignorada', function () {
    // Log forjado/herdado de outra conta: sem vínculo com o dono do lote, não é destinatário.
    [$dono] = contaComColaborador();
    $estranho = User::factory()->create();
    $lote = loteSemAutoria($dono);
    AccountActivityLog::create([
        'account_id' => app(App\Services\Accounts\AccountService::class)->ensureForOwner($dono)->account_id,
        'actor_user_id' => $estranho->id, 'acao' => 'consulta_criada',
        'subject_type' => ConsultaLote::class, 'subject_id' => $lote->id, 'created_at' => now(),
    ]);

    expect(DestinatarioConsulta::doLote($lote->id)?->id)->toBe($dono->id);
});

// ── Os disparos ─────────────────────────────────────────────────────────────────────────────

it('consulta concluída: o kit vai para o assento, pela preferência DELE', function () {
    [$dono, $assento, $membro] = contaComColaborador();
    $lote = loteDoAssento($assento, $dono, $membro);
    $participanteId = participanteDaConta($dono->id);
    $path = "comprovantes/{$dono->id}/2026/09/cnd_federal__X.pdf";
    Storage::disk('local')->put($path, '%PDF-1.7');
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participanteId, 'status' => 'sucesso',
        'resultado_dados' => ['consultas_realizadas' => ['cnd_federal'], 'cnd_federal' => ['status' => 'Negativa', 'comprovante_arquivo' => $path]],
    ]);

    // O dono ligou o kit e o assento não: o lote é do assento, então ninguém recebe.
    $dono->update(['email_consulta_concluida' => true]);
    Notification::fake();
    app(AvisoConsultaConcluidaService::class)->avisar($lote->fresh());
    Notification::assertNothingSent();

    $assento->update(['email_consulta_concluida' => true]);
    app(AvisoConsultaConcluidaService::class)->avisar($lote->fresh());
    Notification::assertSentTo($assento, ConsultaConcluidaNotification::class);
    Notification::assertNotSentTo($dono, ConsultaConcluidaNotification::class);
});

it('certidão de duas etapas pronta vai para o assento que pediu', function () {
    [$dono, $assento, $membro] = contaComColaborador();
    $lote = loteDoAssento($assento, $dono, $membro);
    $participanteId = participanteDaConta($dono->id);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participanteId, 'status' => 'sucesso',
        'resultado_dados' => ['certidao_trf' => ['status' => 'Em andamento']],
    ]);
    $pedido = CertidaoPedido::create([
        'user_id' => $dono->id, 'participante_id' => $participanteId, 'alvo_tipo' => 'participante',
        'alvo_documento' => '97551165000193', 'tipo' => 'certidao_trf',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['tribunal' => 'trf'], 'consulta_lote_id' => $lote->id, 'solicitado_em' => now(),
    ]);

    Notification::fake();
    app(CertidaoPedidoService::class)->finalizarPorEmail(
        $pedido, ['status' => 'Negativa', 'certidao_codigo' => 'CJF-1', 'nada_consta' => true], '%PDF-1.7 certidao',
    );

    Notification::assertSentTo($assento, CertidaoProntaNotification::class);
    Notification::assertNotSentTo($dono, CertidaoProntaNotification::class);
});

it('emissão represada avisa o assento que pediu', function () {
    [$dono, $assento, $membro] = contaComColaborador();
    $lote = loteDoAssento($assento, $dono, $membro);

    Notification::fake();
    app(FilaCreditoService::class)->represar(
        provedor: 'teste', operacao: 'registradores/matric/pedido', user: $dono, payload: ['matricula' => '1'],
        descricao: 'Matrícula 1', custoEstimado: 10.0, referenciaTipo: 'consulta_lote', referenciaId: $lote->id,
    );

    Notification::assertSentTo($assento, EmissaoRepresadaNotification::class);
    Notification::assertNotSentTo($dono, EmissaoRepresadaNotification::class);
});

it('pendência resolvida avisa o assento que consultou', function () {
    [$dono, $assento, $membro] = contaComColaborador();
    $lote = loteDoAssento($assento, $dono, $membro);
    $pendencia = new ConsultaPendencia([
        'user_id' => $dono->id, 'referencia_id' => $lote->id, 'fonte' => 'cnd_federal',
        'alvo_tipo' => 'participante', 'alvo_id' => 1, 'alvo_documento' => '97551165000193',
    ]);

    Notification::fake();
    $metodo = new ReflectionMethod(App\Console\Commands\ReprocessarPendenciasCommand::class, 'notificar');
    $metodo->invoke(app(App\Console\Commands\ReprocessarPendenciasCommand::class), collect([$pendencia]));

    Notification::assertSentTo($assento, ConsultaPendenteResolvida::class);
    Notification::assertNotSentTo($dono, ConsultaPendenteResolvida::class);
});

it('pesquisa prévia respondida avisa o assento que consultou', function () {
    [$dono, $assento, $membro] = contaComColaborador();
    $lote = loteDoAssento($assento, $dono, $membro);
    $pedido = new PesquisaPreviaPedido(['user_id' => $dono->id, 'protocolo' => 'P-1', 'documento' => '97551165000193', 'uf' => 'SP']);
    $linha = new ConsultaResultado(['consulta_lote_id' => $lote->id]);

    Notification::fake();
    $metodo = new ReflectionMethod(App\Console\Commands\RpaPesquisaPreviaEntregarCommand::class, 'avisar');
    $metodo->invoke(app(App\Console\Commands\RpaPesquisaPreviaEntregarCommand::class), $pedido, $linha, true, []);

    Notification::assertSentTo($assento, PesquisaPreviaProntaNotification::class);
    Notification::assertNotSentTo($dono, PesquisaPreviaProntaNotification::class);
});

it('fonte re-executada pela operação avisa o assento que consultou', function () {
    [$dono, $assento, $membro] = contaComColaborador();
    $lote = loteDoAssento($assento, $dono, $membro);
    $comando = app(App\Console\Commands\BackfillFonteCommand::class);
    $comando->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput));

    Notification::fake();
    $metodo = new ReflectionMethod(App\Console\Commands\BackfillFonteCommand::class, 'avisarClientes');
    $metodo->invoke($comando, [$lote->id => [['fonte' => 'cndt', 'documento' => null, 'status' => 'Negativa', 'arquivo' => null]]]);

    Notification::assertSentTo($assento, ConsultaReexecutadaNotification::class);
    Notification::assertNotSentTo($dono, ConsultaReexecutadaNotification::class);
});

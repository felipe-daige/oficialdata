<?php

use App\Actions\Monitoramento\DispararConsultaMonitoramento;
use App\Actions\Monitoramento\ExecutarRenovacao;
use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\CertidaoRegistro;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\Saude\PendenciaService;
use App\Support\Monitoramento\RenovacaoCertidao;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/*
 * Avisos da renovação de certidões (spec renovacao-avisos.md):
 *   - DEPOIS: todo lote de renovação que fecha sem aviso ganha um (ainda não emitida, mesma
 *     certidão, falhou), um por lote;
 *   - ANTES: 3 dias antes, no resumo, e um alerta por usuário quando o saldo não cobre.
 */

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('certidoes.renovacao.habilitada', true);
    Bus::fake();
    Notification::fake();
});

function ravAlvo(User $user): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11222333000181', 'uf' => 'SP', 'razao_social' => 'ACME LTDA',
    ]);
}

/** Certidão do STJ que vence em 23/11/2026 (renovação em 17/11) e a assinatura ligada em 14/10. */
function ravCenario(float $credits = 100, string $status = 'Negativa'): array
{
    test()->travelTo(CarbonImmutable::parse('2026-10-14 13:00:00', 'UTC'));
    $user = User::factory()->create(['credits' => $credits]);
    $p = ravAlvo($user);
    $c = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'certidao_stj', 'status' => $status,
        'emitida_em' => '2026-05-27', 'valida_ate' => '2026-11-23',
    ]);
    $a = app(RenovacaoCertidao::class)->ligar($c);

    return [$user, $p, $c, $a->fresh()];
}

/** Roda o executor (o batch fica no Bus fake) e devolve o lote de renovação que ele abriu. */
function ravExecutar(MonitoramentoAssinatura $a): ConsultaLote
{
    expect(app(ExecutarRenovacao::class)->execute($a->fresh()))->toBe(ExecutarRenovacao::DISPARADA);

    return ConsultaLote::findOrFail(MonitoramentoConsulta::where('assinatura_id', $a->id)->latest('id')->value('consulta_lote_id'));
}

function ravResultado(ConsultaLote $lote, Participante $p, array $dados, string $status = 'sucesso'): ConsultaResultado
{
    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'status' => $status,
        'consultado_em' => now(), 'resultado_dados' => $dados,
    ]);
}

function ravRegistrar(User $user, Participante $p, int $loteId, string $emissao, string $validade): void
{
    app(CertidaoRegistro::class)->registrar(
        'certidao_stj', ['status' => 'Negativa', 'emissao_data' => $emissao, 'data_validade' => $validade],
        $user->id, 'participante', $p->id, $p->documento, $loteId,
    );
}

function ravAvisos(User $user): \Illuminate\Support\Collection
{
    return Alerta::where('user_id', $user->id)->where('tipo', 'certidao_renovada')->get();
}

// ── Depois: toda execução avisa ─────────────────────────────────────────────────────────────

it('tentativa de emitir que volta sem emissão avisa "ainda não emitida", uma vez por lote', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-14 13:00:00', 'UTC'));
    $user = User::factory()->create(['credits' => 100]);
    $p = ravAlvo($user);
    $origem = ravResultado(
        ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 1, 'origem' => 'consultas']),
        $p, ['cnd_federal' => ['status' => 'INDETERMINADO']],
    );
    $a = app(RenovacaoCertidao::class)->ligarEmissao($origem, 'cnd_federal');
    $this->travelTo(CarbonImmutable::parse('2026-11-13 13:05:00', 'UTC')); // sexta 10:05 SP

    $lote = ravExecutar($a);
    ravResultado($lote, $p, [
        'cnd_federal' => ['status' => 'INDETERMINADO'],
        '_fontes_meta' => ['cnd_federal' => ['status' => 'indeterminado', 'codigo' => 611]],
    ]);
    app(FecharLoteService::class)->fechar($lote->id);
    app(FecharLoteService::class)->fechar($lote->id);

    $aviso = ravAvisos($user)->sole();
    // 13/11 + 30 = domingo 13/12 → segunda 14/12.
    expect($aviso->detalhes['evento'])->toBe('nao_emitida_ainda')
        ->and($aviso->descricao)->toContain('ainda não emitiu')
        ->and($aviso->descricao)->toContain('14/12')
        ->and($aviso->severidade)->toBe('baixa')
        ->and($aviso->notificado_em)->toBeNull();
});

it('origem devolve a mesma certidão: aviso "mesma certidão" com a validade e a próxima tentativa', function () {
    [$user, $p, , $a] = ravCenario();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 13:05:00', 'UTC')); // terça 10:05 SP

    $lote = ravExecutar($a);
    ravRegistrar($user, $p, $lote->id, '27/05/2026', '23/11/2026');
    ravResultado($lote, $p, [
        'certidao_stj' => ['status' => 'Negativa', 'emissao_data' => '27/05/2026', 'data_validade' => '23/11/2026'],
        '_fontes_meta' => ['certidao_stj' => ['status' => 'sucesso', 'codigo' => 200]],
    ]);
    app(FecharLoteService::class)->fechar($lote->id);

    $aviso = ravAvisos($user)->sole();
    expect($aviso->detalhes['evento'])->toBe('mesma_certidao')
        ->and($aviso->descricao)->toContain('mesma')
        ->and($aviso->descricao)->toContain('23/11')
        ->and($aviso->descricao)->toContain('18/11')
        ->and($aviso->severidade)->toBe('baixa');
});

it('execução adiantada que recebe a MESMA certidão nunca vira "renovada" (alerta 1388)', function () {
    [$user, $p, , $a] = ravCenario();
    $proxima = $a->proxima_execucao_em->toIso8601String();

    // Adiantada como no e2e de 16/10: o disparo direto pula a guarda "já renovada".
    $consulta = app(DispararConsultaMonitoramento::class)->execute($a);
    ravRegistrar($user, $p, (int) $consulta->consulta_lote_id, '27/05/2026', '23/11/2026');

    expect(ravAvisos($user))->toHaveCount(0)
        ->and($a->fresh()->proxima_execucao_em->toIso8601String())->toBe($proxima);

    ravResultado(ConsultaLote::find($consulta->consulta_lote_id), $p, [
        'certidao_stj' => ['status' => 'Negativa', 'emissao_data' => '27/05/2026', 'data_validade' => '23/11/2026'],
    ]);
    app(FecharLoteService::class)->fechar((int) $consulta->consulta_lote_id);

    expect(ravAvisos($user)->pluck('detalhes.evento')->all())->toBe(['mesma_certidao']);
});

it('falha da fonte com estorno avisa "não consultada" e diz que o valor voltou', function () {
    [$user, $p, , $a] = ravCenario();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 13:05:00', 'UTC'));

    $lote = ravExecutar($a);
    ravResultado($lote, $p, [
        'certidao_stj' => ['status' => 'INDISPONIVEL'],
        '_fontes_meta' => ['certidao_stj' => ['status' => 'fatal', 'codigo' => 600]],
    ], 'erro');
    Cache::put("consulta_estorno:{$lote->id}:participante:{$p->id}", $a->custoCiclo(), 600);
    app(FecharLoteService::class)->fechar($lote->id);

    $aviso = ravAvisos($user)->sole();
    expect($aviso->detalhes['evento'])->toBe('falhou')
        ->and($aviso->descricao)->toContain('Não conseguimos consultar')
        ->and($aviso->descricao)->toContain('voltou ao saldo')
        ->and($aviso->descricao)->toContain('18/11');
});

it('renovação que emitiu fica só com o aviso de hoje, sem duplicar no fechamento', function () {
    [$user, $p, , $a] = ravCenario();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 13:05:00', 'UTC'));

    $lote = ravExecutar($a);
    ravRegistrar($user, $p, $lote->id, '17/11/2026', '16/05/2027');
    ravResultado($lote, $p, [
        'certidao_stj' => ['status' => 'Negativa', 'emissao_data' => '17/11/2026', 'data_validade' => '16/05/2027'],
    ]);
    app(FecharLoteService::class)->fechar($lote->id);

    expect(ravAvisos($user)->pluck('detalhes.evento')->all())->toBe(['renovada']);
});

it('a 3ª tentativa sem certidão nova não promete tentar de novo', function () {
    [$user, $p, , $a] = ravCenario();

    foreach (['2026-11-17', '2026-11-18', '2026-11-19'] as $dia) {
        $this->travelTo(CarbonImmutable::parse($dia.' 13:05:00', 'UTC'));
        $lote = ravExecutar($a);
        ravRegistrar($user, $p, $lote->id, '27/05/2026', '23/11/2026');
        ravResultado($lote, $p, ['certidao_stj' => ['status' => 'Negativa', 'data_validade' => '23/11/2026']]);
        app(FecharLoteService::class)->fechar($lote->id);
    }

    $ultimo = ravAvisos($user)->sortBy('id')->last();
    expect(ravAvisos($user))->toHaveCount(3)
        ->and($ultimo->descricao)->not->toContain('Tentamos de novo')
        ->and($ultimo->descricao)->toContain('3ª tentativa');
});

it('pedido de duas etapas aberto espera; quando o tribunal recusa, avisa com o estorno', function () {
    [$user, $p, , $a] = ravCenario();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 13:05:00', 'UTC'));

    $lote = ravExecutar($a);
    ravResultado($lote, $p, ['certidao_stj' => ['status' => 'Em andamento', 'status_consulta' => 'EM_EMISSAO']]);
    $pedido = CertidaoPedido::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'certidao_stj',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL, 'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['tribunal' => 'stj'], 'consulta_lote_id' => $lote->id, 'solicitado_em' => now(),
    ]);
    app(FecharLoteService::class)->fechar($lote->id);

    expect(ravAvisos($user))->toHaveCount(0);

    app(CertidaoPedidoService::class)->naoEmitidaPelaOrigem($pedido, 'O tribunal não emitiu a certidão.');

    $aviso = ravAvisos($user)->sole();
    expect($aviso->detalhes['evento'])->toBe('falhou')
        ->and($aviso->descricao)->toContain('voltou ao saldo');
});

it('pendência retida espera; estornada, avisa', function () {
    [$user, $p, , $a] = ravCenario();
    $this->travelTo(CarbonImmutable::parse('2026-11-17 13:05:00', 'UTC'));

    $lote = ravExecutar($a);
    ravResultado($lote, $p, [
        'certidao_stj' => ['status' => 'INDISPONIVEL'],
        '_fontes_meta' => ['certidao_stj' => ['status' => 'retry', 'codigo' => 615]],
    ], 'erro');
    app(PendenciaService::class)->pendurar(
        userId: $user->id, loteId: $lote->id, fonte: 'certidao_stj', alvoTipo: 'participante',
        alvoId: $p->id, alvoDocumento: $p->documento, valorRetido: 0.98, codigo: 615, mensagem: 'Origem fora do ar',
    );
    app(FecharLoteService::class)->fechar($lote->id);

    expect(ravAvisos($user))->toHaveCount(0);

    app(PendenciaService::class)->estornar(ConsultaPendencia::sole(), 'Origem seguiu fora do ar.');

    expect(ravAvisos($user)->sole()->detalhes['evento'])->toBe('falhou');
});

it('lote que não é de renovação não ganha aviso de desfecho', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 13:05:00', 'UTC'));
    $user = User::factory()->create();
    $p = ravAlvo($user);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1, 'creditos_cobrados' => 1, 'origem' => 'consultas']);
    ravResultado($lote, $p, ['certidao_stj' => ['status' => 'INDISPONIVEL']], 'erro');

    app(FecharLoteService::class)->fechar($lote->id);

    expect(ravAvisos($user))->toHaveCount(0);
});

// ── Antes: 3 dias, no resumo ────────────────────────────────────────────────────────────────

function ravPrevistas(): void
{
    test()->artisan('monitoramento:renovacoes-previstas')->assertSuccessful();
}

function ravPrevistasDe(User $user): \Illuminate\Support\Collection
{
    return Alerta::where('user_id', $user->id)->where('tipo', 'certidao_renovacao_prevista')
        ->where('detalhes->evento', 'prevista')->get();
}

it('3 dias antes: um aviso por assinatura, que não repete nos dias seguintes', function () {
    [$user, , , $a] = ravCenario();

    // Renovação em 17/11 10:00 SP. 13/11 às 17:50 SP ainda está a 4 dias.
    $this->travelTo(CarbonImmutable::parse('2026-11-13 20:50:00', 'UTC'));
    ravPrevistas();
    expect(ravPrevistasDe($user))->toHaveCount(0);

    $this->travelTo(CarbonImmutable::parse('2026-11-14 20:50:00', 'UTC'));
    ravPrevistas();
    $aviso = ravPrevistasDe($user)->sole();
    expect($aviso->titulo)->toBe('Vamos renovar a '.\App\Support\NomeFonte::de('certidao_stj').' de ACME LTDA em 17/11, por '.\App\Support\Dinheiro::brl($a->custoCiclo()).'.')
        ->and($aviso->severidade)->toBe('baixa')
        ->and($aviso->notificado_em)->toBeNull();

    Alerta::whereKey($aviso->id)->update(['notificado_em' => now()]);
    $this->travelTo(CarbonImmutable::parse('2026-11-15 20:50:00', 'UTC'));
    ravPrevistas();

    expect(ravPrevistasDe($user))->toHaveCount(1)
        ->and(ravPrevistasDe($user)->sole()->notificado_em)->not->toBeNull();
});

it('reagendada avisa de novo pela data nova', function () {
    [$user, , , $a] = ravCenario();
    $this->travelTo(CarbonImmutable::parse('2026-11-14 20:50:00', 'UTC'));
    ravPrevistas();

    $a->update(['proxima_execucao_em' => CarbonImmutable::parse('2026-11-16 13:00:00', 'UTC')]);
    ravPrevistas();

    expect(ravPrevistasDe($user))->toHaveCount(2)
        ->and(ravPrevistasDe($user)->pluck('titulo')->implode(' '))->toContain('em 16/11');
});

it('pausada ou cancelada não avisa', function (string $acao) {
    [$user, , , $a] = ravCenario();
    $acao === 'pausar' ? $a->pausar('manual') : $a->cancelar();
    $this->travelTo(CarbonImmutable::parse('2026-11-14 20:50:00', 'UTC'));

    ravPrevistas();

    expect(ravPrevistasDe($user))->toHaveCount(0);
})->with(['pausar', 'cancelar']);

it('o texto diz o que vamos fazer: consultar de novo a com apontamento, tentar emitir a sem emissão', function () {
    [$user, $p, , $a] = ravCenario(status: 'Positiva');
    $origem = ravResultado(
        ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 1, 'origem' => 'consultas']),
        $p, ['cnd_federal' => ['status' => 'INDETERMINADO']],
    );
    $emissao = app(RenovacaoCertidao::class)->ligarEmissao($origem, 'cnd_federal');
    $a->update(['proxima_execucao_em' => CarbonImmutable::parse('2026-10-16 13:00:00', 'UTC')]);
    $emissao->update(['proxima_execucao_em' => CarbonImmutable::parse('2026-10-16 13:00:00', 'UTC')]);

    ravPrevistas();

    $titulos = ravPrevistasDe($user)->pluck('titulo')->implode(' | ');
    expect($titulos)->toContain('Vamos consultar de novo a '.\App\Support\NomeFonte::de('certidao_stj').' de ACME LTDA em 16/10')
        ->and($titulos)->toContain('Vamos tentar emitir de novo a '.\App\Support\NomeFonte::de('cnd_federal').' de ACME LTDA em 16/10');
});

it('saldo que não cobre a soma das previstas: um alerta alta por usuário com o que falta', function () {
    [$user, $p, , $a] = ravCenario(credits: 0.10);
    $custo = $a->custoCiclo();
    // Sem custo a guarda não é exercitada: o plano de teste deu cortesia.
    expect($custo)->toBeGreaterThan(0.10);
    $outra = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'cnd_federal', 'status' => 'Negativa',
        'emitida_em' => '2026-05-27', 'valida_ate' => '2026-11-23',
    ]);
    $b = app(RenovacaoCertidao::class)->ligar($outra);
    $soma = round($custo + $b->custoCiclo(), 2);
    $this->travelTo(CarbonImmutable::parse('2026-11-14 20:50:00', 'UTC'));

    ravPrevistas();
    ravPrevistas();

    $falta = Alerta::where('user_id', $user->id)->where('tipo', 'certidao_renovacao_prevista')
        ->where('detalhes->evento', 'falta_saldo')->sole();
    expect($falta->severidade)->toBe('alta')
        ->and($falta->descricao)->toContain('Faltam '.\App\Support\Dinheiro::brl($soma - 0.10))
        ->and($falta->descricao)->toContain('17/11')
        ->and($falta->descricao)->toContain('a renovação pausa');
});

it('saldo suficiente: nenhum alerta de falta', function () {
    [$user] = ravCenario(credits: 100);
    $this->travelTo(CarbonImmutable::parse('2026-11-14 20:50:00', 'UTC'));

    ravPrevistas();

    expect(Alerta::where('user_id', $user->id)->where('detalhes->evento', 'falta_saldo')->count())->toBe(0);
});

it('a prevista nunca sai em e-mail imediato', function () {
    [$user] = ravCenario(credits: 0);
    $user->update(['alertas_monitoramento' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-11-14 20:50:00', 'UTC'));

    ravPrevistas();

    expect(Alerta::where('user_id', $user->id)->where('tipo', 'certidao_renovacao_prevista')->whereNotNull('notificado_em')->count())->toBe(0);
    Notification::assertNothingSent();
});

it('o comando está no agendador antes do resumo das 18h', function () {
    $evento = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'monitoramento:renovacoes-previstas'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('50 17 * * *')
        ->and($evento->timezone)->toBe('America/Sao_Paulo');
});

it('teto de consumo que não cobre as previstas também avisa, num alerta só', function () {
    [$user] = ravCenario(credits: 100);
    $this->partialMock(\App\Services\Entitlements\EntitlementService::class, function ($m) {
        $m->shouldReceive('monitoramentoCapEstourado')->andReturn(true);
    });
    $this->travelTo(CarbonImmutable::parse('2026-11-14 20:50:00', 'UTC'));

    ravPrevistas();

    $aviso = Alerta::where('user_id', $user->id)->where('tipo', 'certidao_renovacao_prevista')
        ->where('severidade', 'alta')->sole();
    expect($aviso->detalhes['evento'])->toBe('teto')
        ->and($aviso->descricao)->toContain('teto de consumo');
});

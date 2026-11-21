<?php

use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Notifications\MonitoramentoDigestNotification;
use App\Services\Consultas\CertidaoRegistro;
use App\Support\Monitoramento\AvisosRenovacao;
use App\Support\Monitoramento\RenovacaoCertidao;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'teste');
    $this->travelTo(CarbonImmutable::parse('2026-11-17 13:05:00', 'UTC'));
});

function auditCertidaoCenario(): array
{
    $u = User::factory()->create(['credits' => 100]);
    $p = Participante::create([
        'cliente_id' => donoTeste($u->id), 'user_id' => $u->id,
        'documento' => '11222333000181', 'uf' => 'SP', 'razao_social' => 'ACME LTDA',
    ]);
    $c = Certidao::create([
        'user_id' => $u->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'certidao_stj', 'status' => 'Negativa',
        'emitida_em' => '2026-05-27', 'valida_ate' => '2026-11-23',
    ]);
    $a = app(RenovacaoCertidao::class)->ligar($c);

    return [$u, $p, $c, $a];
}

it('auditoria: comunica apontamento novo mesmo quando a validade permanece igual', function () {
    [$u, $p, $c, $a] = auditCertidaoCenario();
    $l = ConsultaLote::create([
        'user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'origem' => 'renovacao_certidao',
    ]);
    MonitoramentoConsulta::create([
        'user_id' => $u->id, 'participante_id' => $p->id, 'assinatura_id' => $a->id,
        'consulta_lote_id' => $l->id, 'tipo' => 'assinatura', 'status' => 'sucesso', 'creditos_cobrados' => 0,
    ]);
    $b = ['status' => 'Positiva', 'emissao_data' => '17/11/2026', 'data_validade' => '23/11/2026', 'certidao_codigo' => 'NOVO'];
    ConsultaResultado::create([
        'consulta_lote_id' => $l->id, 'participante_id' => $p->id, 'status' => 'sucesso',
        'resultado_dados' => ['certidao_stj' => $b, '_fontes_meta' => ['certidao_stj' => ['status' => 'sucesso']]],
    ]);
    app(CertidaoRegistro::class)->registrar('certidao_stj', $b, $u->id, 'participante', $p->id, $p->documento, $l->id);
    app(AvisosRenovacao::class)->avisarDesfecho($l->id);
    expect($c->fresh()->status)->toBe('Positiva');
    expect(Alerta::where('tipo', 'certidao_renovada')->sole()->detalhes['evento'])->toBe('apontamento_novo');
});

it('auditoria: motivo da pausa aparece no email e whatsapp', function () {
    [$u, , $c, $a] = auditCertidaoCenario();
    app(RenovacaoCertidao::class)->avisarPausa($a, $c, 'Faltou saldo para a renovação.');
    $n = new MonitoramentoDigestNotification([Alerta::where('tipo', 'certidao_renovacao_pausada')->sole()]);
    expect([
        'email_explica_motivo' => str_contains((string) $n->toMail($u)->render(), 'Faltou saldo'),
        'whatsapp_explica_motivo' => str_contains($n->toWhatsapp($u)->texto, 'Faltou saldo'),
    ])->toBe(['email_explica_motivo' => true, 'whatsapp_explica_motivo' => true]);
});

it('auditoria: prevista cancelada antes do resumo deixa de ser enviada', function () {
    [$u, , , $a] = auditCertidaoCenario();
    $a->update(['proxima_execucao_em' => now()->addDays(2)]);
    app(AvisosRenovacao::class)->avisarPrevistas($u->id);
    app(RenovacaoCertidao::class)->desligar($a);
    $this->artisan('monitoramento:digest', ['--user' => $u->id])->assertSuccessful();
    Notification::assertNotSentTo($u, MonitoramentoDigestNotification::class);
});

it('auditoria: terceira tentativa que anuncia pausa deixa a assinatura pausada', function () {
    [$u, $p, , $a] = auditCertidaoCenario();
    $l = ConsultaLote::create([
        'user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'origem' => 'renovacao_certidao',
    ]);
    foreach (range(1, 3) as $i) {
        MonitoramentoConsulta::create([
            'user_id' => $u->id, 'participante_id' => $p->id, 'assinatura_id' => $a->id,
            'consulta_lote_id' => $i === 3 ? $l->id : null,
            'tipo' => 'assinatura', 'status' => 'erro', 'creditos_cobrados' => 0,
        ]);
    }
    app(AvisosRenovacao::class)->avisarDesfecho($l->id);
    expect(Alerta::where('tipo', 'certidao_renovada')->sole()->descricao)->toContain('fica pausada');
    expect($a->fresh()->status)->toBe('pausado');
});

it('recarga antes do resumo remove o aviso antigo de falta de saldo', function () {
    [$u, , , $a] = auditCertidaoCenario();
    $u->update(['credits' => 0]);
    $a->update(['proxima_execucao_em' => now()->addDays(2)]);
    app(AvisosRenovacao::class)->avisarPrevistas($u->id);
    $aviso = Alerta::where('detalhes->evento', 'falta_saldo')->sole();
    $u->update(['credits' => 100]);
    app(AvisosRenovacao::class)->resolverPrevistasObsoletas($u->id);
    expect($aviso->fresh()->status)->toBe('resolvido');
});

it('falha ao enfileirar não consome os avisos do resumo', function () {
    [$u, , $c, $a] = auditCertidaoCenario();
    app(RenovacaoCertidao::class)->avisarPausa($a, $c, 'Faltou saldo.');
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Fila indisponível'));
    $this->artisan('monitoramento:digest', ['--user' => $u->id])->assertSuccessful();
    expect(Alerta::where('tipo', 'certidao_renovacao_pausada')->sole()->notificado_em)->toBeNull();
});

it('falha definitiva devolve alertas ativos à fila do resumo', function () {
    [$u, , $c, $a] = auditCertidaoCenario();
    app(RenovacaoCertidao::class)->avisarPausa($a, $c, 'Faltou saldo.');
    $aviso = Alerta::where('tipo', 'certidao_renovacao_pausada')->sole();
    $aviso->update(['notificado_em' => now()]);
    (new MonitoramentoDigestNotification([$aviso]))->failed(new RuntimeException('SMTP indisponível'));
    expect($aviso->fresh()->notificado_em)->toBeNull();
});

it('resumo escapa nomes e organiza identidade, situação e próxima ação', function () {
    [$u, , $c, $a] = auditCertidaoCenario();
    app(RenovacaoCertidao::class)->avisarPausa($a, $c, 'Faltou saldo.');
    $aviso = Alerta::where('tipo', 'certidao_renovacao_pausada')->sole();
    $aviso->update(['detalhes' => array_merge($aviso->detalhes, ['alvo_nome' => '<script>alert(1)</script>'])]);
    $n = new MonitoramentoDigestNotification([$aviso]);
    $html = (string) $n->toMail($u)->render();
    expect($html)->toContain('Acompanhamento pausado', 'Faltou saldo.', '&lt;script&gt;')
        ->not->toContain('<script>');
    expect($n->toWhatsapp($u)->texto)->toContain("*Situação:* Acompanhamento pausado\nFaltou saldo");
});

it('executor preserva a próxima renovação quando o worker termina antes do retorno', function () {
    [$u, $p, , $a] = auditCertidaoCenario();
    $l = ConsultaLote::create([
        'user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'origem' => 'renovacao_certidao',
    ]);
    $this->mock(\App\Actions\Monitoramento\DispararConsultaMonitoramento::class)
        ->shouldReceive('execute')->once()->andReturnUsing(function () use ($u, $p, $l) {
            app(CertidaoRegistro::class)->registrar('certidao_stj', [
                'status' => 'Negativa', 'emissao_data' => '17/11/2026', 'data_validade' => '16/05/2027',
            ], $u->id, 'participante', $p->id, $p->documento, $l->id);

            return new MonitoramentoConsulta;
        });
    app(\App\Actions\Monitoramento\ExecutarRenovacao::class)->execute($a);
    expect($a->fresh()->proxima_execucao_em->greaterThan(now()->addMonths(5)))->toBeTrue();
});

it('regularizada e novo apontamento não são contados como renovação', function () {
    $user = User::factory()->create();
    $alertas = [];
    foreach (['regularizada', 'apontamento_novo'] as $i => $evento) {
        $alertas[] = (new Alerta)->forceFill([
            'id' => $i + 1, 'tipo' => 'certidao_renovada', 'titulo' => 'Certidão de ACME',
            'severidade' => 'alta', 'detalhes' => ['evento' => $evento, 'certidao_status' => $evento === 'regularizada' ? 'Negativa' : 'Positiva'],
        ]);
    }
    $n = new MonitoramentoDigestNotification($alertas);
    expect($n->toMail($user)->subject)->toBe('1 certidão com novo apontamento e 1 regularizada hoje');
    expect($n->toWhatsapp($user)->texto)->toContain('1 certidão com novo apontamento e 1 regularizada hoje')
        ->not->toContain('renovada');
});

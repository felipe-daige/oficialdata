<?php

use App\Models\AccountSubscription;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Trocar a cadência de um monitoramento JÁ contratado, na própria ficha de `/app/monitoramento`.
 *
 * Existe porque o único caminho até a frequência era a contratação: quem escolhesse diário e se
 * arrependesse teria de cancelar e contratar de novo — o que cobra um ciclo inteiro na hora (o
 * ciclo 1 É o lote que roda no ato) e apaga a linha de base do diff, fazendo o cliente voltar a
 * receber alerta de mudança que ele já conhecia.
 *
 * O que este arquivo protege:
 *  · o reagendamento parte da ÚLTIMA execução real, nunca de agora;
 *  · pausada não é reagendada aqui (quem reagenda a pausada é a reativação);
 *  · os dois tetos de cadência valem também neste endereço — ele é chamável direto;
 *  · `uma_vez` não é uma frequência de contrato vivo;
 *  · assinatura de outro usuário não existe para quem pergunta.
 */
function freqParticipante(User $user, string $doc = '19131243000197'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => $doc, 'razao_social' => 'ACME '.$doc,
    ]);
}

function freqAssinatura(User $user, array $overrides = []): MonitoramentoAssinatura
{
    return MonitoramentoAssinatura::create(array_merge([
        'user_id' => $user->id,
        'participante_id' => freqParticipante($user)->id,
        'plano_id' => MonitoramentoPlano::porCodigo('licitacao')->id,
        'status' => 'ativo',
        'frequencia_dias' => 30,
        'proxima_execucao_em' => now()->addDays(30),
    ], $overrides));
}

it('troca a cadência e reagenda a partir da última execução real', function () {
    $user = User::factory()->trialAtivo()->create();
    $assinatura = freqAssinatura($user, [
        'ultima_execucao_em' => now()->subDays(3),
        'proxima_execucao_em' => now()->addDays(27),
    ]);

    actingAs($user)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'semanal'],
    )->assertOk()->assertJson([
        'success' => true,
        'frequencia' => 'semanal',
        'frequencia_label' => 'Semanal',
        'frequencia_dias' => 7,
    ]);

    $assinatura->refresh();

    expect($assinatura->frequencia_dias)->toBe(7)
        // 3 dias atrás + 7 = daqui a 4 dias. NÃO é "agora + 7": afrouxar ou apertar a cadência
        // não pode devolver ao cliente uma verificação que ele já teve.
        ->and($assinatura->proxima_execucao_em->toDateString())
        ->toBe(now()->addDays(4)->toDateString());
});

it('não deixa a próxima execução cair no passado quando a cadência aperta', function () {
    $user = User::factory()->trialAtivo()->create();
    // Última execução há 40 dias: 40 - 1 = ontem, e o sweep pegaria a linha no ato — a troca de
    // cadência viraria uma varredura extra cobrada por engano.
    $assinatura = freqAssinatura($user, ['ultima_execucao_em' => now()->subDays(40)]);

    actingAs($user)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'diario'],
    )->assertOk();

    expect($assinatura->refresh()->proxima_execucao_em->toDateString())->toBe(now()->toDateString());
});

it('grava a cadência da assinatura pausada sem reagendar — quem reagenda é a reativação', function () {
    $user = User::factory()->trialAtivo()->create();
    $proxima = now()->addDays(9)->setTime(8, 0, 0);
    $assinatura = freqAssinatura($user, [
        'status' => 'pausado',
        'pausada_motivo' => 'manual',
        'proxima_execucao_em' => $proxima,
    ]);

    actingAs($user)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'quinzenal'],
    )->assertOk();

    $assinatura->refresh();

    expect($assinatura->frequencia_dias)->toBe(15)
        ->and($assinatura->proxima_execucao_em->toDateTimeString())->toBe($proxima->toDateTimeString());
});

it('recusa `uma_vez` — é a resposta de quem não assina, e aqui a assinatura já existe', function () {
    $user = User::factory()->trialAtivo()->create();
    $assinatura = freqAssinatura($user);

    actingAs($user)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'uma_vez'],
    )->assertStatus(400)->assertJson(['success' => false]);

    expect($assinatura->refresh()->frequencia_dias)->toBe(30);
});

it('trava o cadastral gratuito em mensal também neste endereço', function () {
    $user = User::factory()->trialAtivo()->create();
    $assinatura = freqAssinatura($user, [
        'plano_id' => MonitoramentoPlano::porCodigo('gratuito')->id,
    ]);

    actingAs($user)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'semanal'],
    )->assertStatus(403);

    expect($assinatura->refresh()->frequencia_dias)->toBe(30);
});

it('plano pago escolhe a cadência, e o MECANISMO do teto segue de pé', function () {
    // 🔴 Este teste afirmava 403 para `diario` no Essencial, pela regra de "mínimo semanal" de
    // 2026-08-20. Aquela regra foi RETIRADA em 2026-10-31 — e nunca tinha sido semeada:
    // `frequencia_minima_dias` vale 1 em todos os planos pagos, no seeder e na produção. O teste
    // cobrava um comportamento que o produto nunca teve, e estava vermelho por isso.
    //
    // No lugar, duas provas: plano pago escolhe o ritmo, e o teto continua funcionando para quem
    // o declarar — senão apagar a regra morta levaria junto a guarda que ainda serve ao Gratuito.
    $this->seed(SubscriptionPlanSeeder::class);
    $user = User::factory()->create();
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'essencial')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);
    $assinatura = freqAssinatura($user);

    actingAs($user)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'diario'],
    )->assertOk();

    actingAs($user)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'semanal'],
    )->assertOk();

    // O MECANISMO: plano com teto escrito recusa o que está abaixo dele.
    $plano = SubscriptionPlan::where('codigo', 'essencial')->firstOrFail();
    $plano->update(['capabilities' => array_replace(
        (array) $plano->capabilities, ['frequencia_minima_dias' => 7],
    )]);

    actingAs($user)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'diario'],
    )->assertStatus(403);

    expect($assinatura->refresh()->frequencia_dias)->toBe(7);
});

it('não enxerga assinatura de outro usuário', function () {
    $dono = User::factory()->trialAtivo()->create();
    $assinatura = freqAssinatura($dono);
    $intruso = User::factory()->trialAtivo()->create();

    actingAs($intruso)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'diario'],
    )->assertStatus(404);

    expect($assinatura->refresh()->frequencia_dias)->toBe(30);
});

it('devolve o custo por mês recalculado — é o número que a estimativa da carteira soma', function () {
    $user = User::factory()->trialAtivo()->create();
    $assinatura = freqAssinatura($user);
    $custoCiclo = $assinatura->custoCiclo();

    $resposta = actingAs($user)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'quinzenal'],
    )->assertOk()->json();

    expect($resposta['custo_mes'])->toEqual(round($custoCiclo * 30 / 15, 2))
        ->and($resposta['proxima_label'])->not->toBeNull();
});

it('oferece na ficha só as cadências que o gate aceitaria', function () {
    $user = User::factory()->trialAtivo()->create();
    freqAssinatura($user, ['plano_id' => MonitoramentoPlano::porCodigo('gratuito')->id]);

    $html = actingAs($user)->get(route('app.monitoramento.painel'))->assertOk()->getContent();

    // Cadastral gratuito: uma opção só não vira <select> que promete escolha inexistente.
    expect($html)->toContain('É o intervalo mais curto que este monitoramento permite.')
        // `data-freq-select` sozinho também aparece no <script> que dirige a ficha; a asserção
        // olha a MARCAÇÃO do controle, não a menção ao seletor.
        ->and($html)->not->toContain('<select data-freq-select');
});

it('põe a mesma ação no menu ⋮, ao lado de pausar e cancelar', function () {
    $user = User::factory()->trialAtivo()->create();
    freqAssinatura($user);

    $html = actingAs($user)->get(route('app.monitoramento.painel'))->assertOk()->getContent();

    // Dois CAMINHOS até o mesmo editor (o `data-freq-editar` é o mesmo), não dois controles com
    // estado: quem procura a ação junto de Pausar/Cancelar encontra, quem lê a ficha muda ali.
    expect($html)->toContain('data-acoes-item role="menuitem" data-freq-editar')
        ->toContain('Alterar frequência')
        ->toContain('Pausar acompanhamento');
});

it('não oferece a ação no menu ⋮ quando o gate deixa uma cadência só', function () {
    $user = User::factory()->trialAtivo()->create();
    freqAssinatura($user, ['plano_id' => MonitoramentoPlano::porCodigo('gratuito')->id]);

    $html = actingAs($user)->get(route('app.monitoramento.painel'))->assertOk()->getContent();

    expect($html)->not->toContain('Alterar frequência');
});

it('mostra o seletor de cadência na ficha de um monitoramento pago', function () {
    $user = User::factory()->trialAtivo()->create();
    $assinatura = freqAssinatura($user);

    $html = actingAs($user)->get(route('app.monitoramento.painel'))->assertOk()->getContent();

    expect($html)->toContain('<select data-freq-select')
        ->toContain('<button type="button" data-freq-editar')
        ->toContain(route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]));
});

it('não perde a última leitura ao trocar a cadência — a base do diff continua de pé', function () {
    $user = User::factory()->trialAtivo()->create();
    $assinatura = freqAssinatura($user, ['ultima_execucao_em' => now()->subDays(2)]);
    MonitoramentoConsulta::create([
        'assinatura_id' => $assinatura->id,
        'user_id' => $user->id,
        'participante_id' => $assinatura->participante_id,
        'tipo' => 'assinatura',
        'status' => 'sucesso',
        'situacao_geral' => 'regular',
        'executado_em' => now()->subDays(2),
    ]);

    actingAs($user)->patchJson(
        route('app.monitoramento.assinatura.frequencia', ['id' => $assinatura->id]),
        ['frequencia' => 'semanal'],
    )->assertOk();

    expect(MonitoramentoConsulta::where('assinatura_id', $assinatura->id)->count())->toBe(1)
        ->and($assinatura->refresh()->status)->toBe('ativo');
});

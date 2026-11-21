<?php

use App\Jobs\EnviarResumoProcessualJob;
use App\Models\Alerta;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoAvisoEntrega;
use App\Models\ProcessoAvisoEvento;
use App\Models\ProcessoAvisoPreferencia;
use App\Models\ProcessoAvisoRegra;
use App\Models\ProcessoMovimentacao;
use App\Models\ProcessoPasta;
use App\Models\User;
use App\Notifications\ResumoAvisosProcessuaisNotification;
use App\Services\Monitoramento\CategoriaAvisoProcessual;
use App\Services\Monitoramento\ConfiancaProcessual;
use App\Services\Monitoramento\ContextoAvisoProcessual;
use App\Services\Monitoramento\NotificadorMovimentacoes;
use App\Services\Monitoramento\ResolverRegraAvisoProcessual;
use App\Services\Monitoramento\ValidarEntregaProcessual;
use App\Services\Whatsapp\AvisoWhatsappService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function processoAvisoTeste(User $usuario): Processo
{
    return Processo::create([
        'user_id' => $usuario->id,
        'numero_cnj' => '00419136220068260224',
        'primeira_vez_em' => now()->subMonth(),
    ]);
}

function regraAvisoTeste(User $usuario, string $escopo, int $id, string $frequencia, string $categoria = 'demais_novidades'): ProcessoAvisoRegra
{
    return ProcessoAvisoRegra::create([
        'user_id' => $usuario->id, 'escopo' => $escopo, 'escopo_id' => $id,
        'categoria' => $categoria, 'canal' => 'email', 'frequencia' => $frequencia,
    ]);
}

test('categoria de prazo usa apenas data expressa e desconhecido continua em demais novidades', function () {
    $classificador = app(CategoriaAvisoProcessual::class);
    $prazo = new ProcessoMovimentacao(['rotulo' => 'Certidão de Publicação Expedida', 'prazo_inicio_em' => '2026-11-12']);
    $desconhecido = new ProcessoMovimentacao(['rotulo' => 'Ato processual novo não catalogado']);

    expect($classificador->daMovimentacao($prazo))->toBe('intimacoes_prazos')
        ->and($classificador->daMovimentacao($desconhecido))->toBe('demais_novidades')
        ->and($desconhecido->prazo_inicio_em)->toBeNull();
});

test('processo vence cliente e pasta sem afetar regra de outro usuário', function () {
    $usuario = User::factory()->create();
    $outro = User::factory()->create();
    $processo = processoAvisoTeste($usuario);
    $pasta = ProcessoPasta::create(['user_id' => $usuario->id, 'nome' => 'Urgentes']);
    $processo->pastas()->attach($pasta->id);
    regraAvisoTeste($usuario, 'padrao', 0, 'diario');
    regraAvisoTeste($usuario, 'pasta', $pasta->id, 'semanal');
    regraAvisoTeste($usuario, 'processo', $processo->id, 'imediato');
    regraAvisoTeste($outro, 'processo', $processo->id, 'desligado');

    $resultado = app(ResolverRegraAvisoProcessual::class)->resolver($usuario, $processo, 'demais_novidades', 'email');

    expect($resultado['frequencia'])->toBe('imediato')
        ->and($resultado['origem'])->toBe('processo');
});

test('pastas discordantes recaem no padrao para a mesma categoria e canal', function () {
    $usuario = User::factory()->create();
    $processo = processoAvisoTeste($usuario);
    $a = ProcessoPasta::create(['user_id' => $usuario->id, 'nome' => 'A']);
    $b = ProcessoPasta::create(['user_id' => $usuario->id, 'nome' => 'B']);
    $processo->pastas()->attach([$a->id, $b->id]);
    regraAvisoTeste($usuario, 'padrao', 0, 'diario');
    regraAvisoTeste($usuario, 'pasta', $a->id, 'imediato');
    regraAvisoTeste($usuario, 'pasta', $b->id, 'desligado');

    $resultado = app(ResolverRegraAvisoProcessual::class)->resolver($usuario, $processo, 'demais_novidades', 'email');

    expect($resultado['frequencia'])->toBe('diario')
        ->and($resultado['conflito_pastas'])->toBeTrue();
});

test('cliente vence pasta e colecao injetada nao aplica regra alheia', function () {
    $usuario = User::factory()->create();
    $outro = User::factory()->create();
    $processo = processoAvisoTeste($usuario);
    $cliente = Cliente::create(['user_id' => $usuario->id, 'tipo_pessoa' => 'PJ',
        'documento' => '12345678000195', 'razao_social' => 'Cliente aviso']);
    $processo->update(['cliente_id' => $cliente->id]);
    $pasta = ProcessoPasta::create(['user_id' => $usuario->id, 'nome' => 'Pasta cliente']);
    $processo->pastas()->attach($pasta->id);
    regraAvisoTeste($usuario, 'pasta', $pasta->id, 'desligado');
    regraAvisoTeste($usuario, 'cliente', $cliente->id, 'diario');
    regraAvisoTeste($outro, 'processo', $processo->id, 'imediato');
    $todas = ProcessoAvisoRegra::all();
    $resolvida = app(ResolverRegraAvisoProcessual::class)->resolver($usuario, $processo,
        'demais_novidades', 'email', $todas);

    expect($resolvida['frequencia'])->toBe('diario')->and($resolvida['origem'])->toBe('cliente');
});

test('opt-in grava entregas por canal sem repetir email do legado', function () {
    Notification::fake();
    $usuario = User::factory()->create(['alertas_monitoramento' => true]);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($usuario);
    ProcessoAvisoPreferencia::create(['user_id' => $usuario->id, 'ativo' => true,
        'whatsapp_optin' => false, 'diario_hora' => '18:00']);
    $processo = processoAvisoTeste($usuario);
    $mov = ProcessoMovimentacao::create(['processo_id' => $processo->id,
        'data' => '2026-11-08', 'texto' => 'Decisão publicada',
        'hash' => ProcessoMovimentacao::hashDe('2026-11-08', 'Decisão publicada'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO, 'detectada_em' => now()]);

    app(NotificadorMovimentacoes::class)->notificarProcesso($processo);

    expect(Alerta::where('user_id', $usuario->id)->firstOrFail()->notificado_em)->not->toBeNull()
        ->and(ProcessoAvisoEntrega::where('user_id', $usuario->id)->count())->toBe(3)
        ->and(ProcessoAvisoEntrega::where('canal', 'whatsapp')->value('estado'))->toBe('suprimido');
    Notification::assertNothingSent();
    app(NotificadorMovimentacoes::class)->notificarProcesso($processo);
    expect(ProcessoAvisoEntrega::count())->toBe(3);
});

test('tela de avisos mostra prévia local e bloqueia regra para processo de outra conta', function () {
    $usuario = User::factory()->create();
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($usuario);
    $outro = User::factory()->create();
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($outro);
    $processo = processoAvisoTeste($usuario);
    $alheio = processoAvisoTeste($outro);
    ProcessoMovimentacao::create(['processo_id' => $processo->id, 'data' => '2026-11-08',
        'texto' => 'Intimação publicada', 'hash' => ProcessoMovimentacao::hashDe('2026-11-08', 'Intimação publicada'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO, 'detectada_em' => now()]);

    $this->actingAs($usuario)->get(route('app.processos.avisos', ['escopo' => 'processo', 'escopo_id' => $processo->id]))
        ->assertOk()->assertSee('Intimação publicada')->assertSee('Confiança da leitura');
    $this->actingAs($usuario)->post(route('app.processos.avisos.regra'), [
        'escopo' => 'processo', 'escopo_id' => $alheio->id,
        'regras' => ['demais_novidades' => ['email' => 'desligado']],
    ])->assertNotFound();
    expect(ProcessoAvisoRegra::count())->toBe(0);
});

test('dois atos da mesma janela viram um resumo e cada entrega conserva idempotencia', function () {
    Notification::fake();
    Queue::fake();
    $usuario = User::factory()->create(['alertas_monitoramento' => true]);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($usuario);
    ProcessoAvisoPreferencia::create(['user_id' => $usuario->id, 'ativo' => true,
        'whatsapp_optin' => false, 'diario_hora' => '18:00']);
    $processo = processoAvisoTeste($usuario);
    foreach (['Petição juntada', 'Conclusos para decisão'] as $texto) {
        ProcessoMovimentacao::create(['processo_id' => $processo->id, 'data' => '2026-11-08',
            'texto' => $texto, 'hash' => ProcessoMovimentacao::hashDe('2026-11-08', $texto),
            'tier' => ProcessoMovimentacao::TIER_RELEVANTE, 'detectada_em' => now()]);
    }
    app(NotificadorMovimentacoes::class)->notificarProcesso($processo);
    ProcessoAvisoEntrega::where('canal', 'email')->update(['disponivel_em' => now()->subMinute()]);

    $this->artisan('processos:despachar-avisos', ['--dry-run' => true])->assertSuccessful();
    Queue::assertNothingPushed();
    $this->artisan('processos:despachar-avisos')->assertSuccessful();
    Queue::assertPushed(EnviarResumoProcessualJob::class, 1);
    expect(ProcessoAvisoEntrega::where('canal', 'email')->where('estado', 'enfileirado')->count())->toBe(2)
        ->and(ProcessoAvisoEntrega::where('canal', 'email')->distinct()->count('grupo_chave'))->toBe(1);
    $this->artisan('processos:despachar-avisos')->assertSuccessful();
    Queue::assertPushed(EnviarResumoProcessualJob::class, 1);
});

test('job do resumo revalida opt-in e registra aceite sem envio real', function () {
    Notification::fake();
    $usuario = User::factory()->create(['alertas_monitoramento' => true]);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($usuario);
    $preferencia = ProcessoAvisoPreferencia::create(['user_id' => $usuario->id, 'ativo' => true,
        'whatsapp_optin' => false, 'diario_hora' => '18:00']);
    $processo = processoAvisoTeste($usuario);
    foreach (['Petição juntada', 'Documento juntado'] as $texto) {
        ProcessoMovimentacao::create(['processo_id' => $processo->id, 'data' => '2026-11-08',
            'texto' => $texto, 'hash' => ProcessoMovimentacao::hashDe('2026-11-08', $texto),
            'tier' => ProcessoMovimentacao::TIER_RELEVANTE, 'detectada_em' => now()]);
    }
    app(NotificadorMovimentacoes::class)->notificarProcesso($processo);
    $ids = ProcessoAvisoEntrega::where('canal', 'email')->pluck('id')->all();
    ProcessoAvisoEntrega::whereIn('id', $ids)->update(['estado' => 'enfileirado']);
    (new EnviarResumoProcessualJob($ids))->handle(app(AvisoWhatsappService::class), app(ValidarEntregaProcessual::class), app(ContextoAvisoProcessual::class));
    Notification::assertSentTo($usuario, ResumoAvisosProcessuaisNotification::class, 1);
    expect(ProcessoAvisoEntrega::whereIn('id', $ids)->where('estado', 'aceito')->count())->toBe(2);

    $preferencia->update(['ativo' => false]);
    ProcessoAvisoEntrega::whereIn('id', $ids)->update(['estado' => 'enfileirado']);
    (new EnviarResumoProcessualJob($ids))->handle(app(AvisoWhatsappService::class), app(ValidarEntregaProcessual::class), app(ContextoAvisoProcessual::class));
    Notification::assertSentTo($usuario, ResumoAvisosProcessuaisNotification::class, 1);
    expect(ProcessoAvisoEntrega::whereIn('id', $ids)->where('estado', 'suprimido')->count())->toBe(2);
});

test('ultima consulta util permanece quando tentativa posterior falha ou nao localiza', function () {
    $usuario = User::factory()->create();
    $processo = processoAvisoTeste($usuario);
    foreach ([['sem_novidade', now()->subDays(3)], ['sem_resposta', now()->subDay()], ['nao_localizado', now()]] as [$desfecho, $quando]) {
        DB::table('monitoramento_execucoes')->insert(['user_id' => $usuario->id,
            'tipo' => 'processo', 'alvo_id' => $processo->id, 'desfecho' => $desfecho,
            'created_at' => $quando]);
    }
    $dados = app(ConfiancaProcessual::class)->de($processo);
    expect($dados['ultimo_desfecho'])->toBe('nao_localizado')
        ->and(\Carbon\Carbon::parse($dados['ultimo_sucesso'])->toDateString())->toBe(now()->subDays(3)->toDateString());
});

test('membro perde entrega pendente quando perde acesso a processos', function () {
    Notification::fake();
    $dono = User::factory()->create();
    $contaDono = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($dono);
    $membro = User::factory()->create();
    $vinculo = \App\Models\AccountMember::create([
        'account_id' => $contaDono->account_id, 'user_id' => $membro->id,
        'papel' => \App\Models\AccountMember::PAPEL_OPERADOR,
        'permissoes' => array_merge(array_fill_keys(\App\Models\AccountMember::MODULOS, false), ['processos' => true]),
        'entrou_em' => now(),
    ]);
    ProcessoAvisoPreferencia::create(['user_id' => $membro->id, 'ativo' => true,
        'whatsapp_optin' => false, 'diario_hora' => '18:00']);
    $processo = processoAvisoTeste($dono);
    ProcessoMovimentacao::create(['processo_id' => $processo->id, 'data' => '2026-11-08',
        'texto' => 'Intimação', 'hash' => ProcessoMovimentacao::hashDe('2026-11-08', 'Intimação'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO, 'detectada_em' => now()]);
    app(NotificadorMovimentacoes::class)->notificarProcesso($processo);
    $entrega = ProcessoAvisoEntrega::where('user_id', $membro->id)->where('canal', 'email')->firstOrFail();
    $entrega->update(['estado' => 'enfileirado']);
    $vinculo->update(['permissoes' => array_fill_keys(\App\Models\AccountMember::MODULOS, false)]);

    (new \App\Jobs\EnviarAvisoProcessualJob($entrega->id))->handle(
        app(AvisoWhatsappService::class), app(ValidarEntregaProcessual::class), app(ContextoAvisoProcessual::class));
    expect($entrega->fresh()->estado)->toBe('suprimido');
    Notification::assertNotSentTo($membro, \App\Notifications\AvisoProcessualNotification::class);
});

test('resumo recusa mistura de destinatarios antes de chamar transporte', function () {
    Notification::fake();
    $ids = [];
    foreach (['00419136220068260224', '00519136220068260224'] as $cnj) {
        $usuario = User::factory()->create();
        $processo = Processo::create(['user_id' => $usuario->id, 'numero_cnj' => $cnj,
            'primeira_vez_em' => now()->subMonth()]);
        $evento = ProcessoAvisoEvento::create(['processo_id' => $processo->id,
            'origem_tipo' => 'movimentacao', 'origem_id' => $processo->id,
            'categoria' => 'demais_novidades', 'tier' => 'RELEVANTE', 'detectado_em' => now()]);
        $ids[] = ProcessoAvisoEntrega::create(['evento_id' => $evento->id,
            'user_id' => $usuario->id, 'canal' => 'email', 'frequencia' => 'diario',
            'estado' => 'enfileirado', 'grupo_chave' => 'grupo-forjado'])->id;
    }
    (new EnviarResumoProcessualJob($ids))->handle(app(AvisoWhatsappService::class),
        app(ValidarEntregaProcessual::class), app(ContextoAvisoProcessual::class));
    Notification::assertNothingSent();
    expect(ProcessoAvisoEntrega::whereIn('id', $ids)->where('estado', 'indisponivel')->count())->toBe(2);
});

test('sem regra escrita, o urgente sai na hora e o resto fica no resumo', function () {
    $usuario = User::factory()->create(['alertas_monitoramento' => true, 'alertas_monitoramento_cadencia' => 'imediato']);
    $resolver = app(ResolverRegraAvisoProcessual::class);

    foreach (ResolverRegraAvisoProcessual::CATEGORIAS_URGENTES as $categoria) {
        expect($resolver->automatico($usuario, $categoria, 'email'))->toBe('imediato')
            ->and($resolver->automatico($usuario, $categoria, 'whatsapp'))->toBe('imediato');
    }
    foreach (['encerramentos', 'demais_novidades'] as $categoria) {
        expect($resolver->automatico($usuario, $categoria, 'email'))->toBe('diario')
            ->and($resolver->automatico($usuario, $categoria, 'whatsapp'))->toBe('desligado');
    }
    // Ato crítico fora das categorias urgentes ainda fura o resumo no e-mail, como antes.
    expect($resolver->automatico($usuario, 'demais_novidades', 'email', 'CRITICO'))->toBe('imediato');

    // A escolha geral "tudo uma vez por semana" vence o automático por categoria.
    $usuario->update(['alertas_monitoramento_cadencia' => 'semanal']);
    expect($resolver->automatico($usuario->fresh(), 'intimacoes_prazos', 'email'))->toBe('semanal');
    $usuario->update(['alertas_monitoramento' => false]);
    expect($resolver->automatico($usuario->fresh(), 'intimacoes_prazos', 'email'))->toBe('desligado');
});

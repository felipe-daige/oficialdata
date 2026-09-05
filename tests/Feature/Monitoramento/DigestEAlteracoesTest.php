<?php

use App\Models\Alerta;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoAlteracao;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Notifications\AlertaDigestNotification;
use App\Notifications\AlertaImediatoNotification;
use App\Notifications\MonitoramentoDigestNotification;
use App\Notifications\ResumoSemanalMonitoramentoNotification;
use App\Services\AlertaCentralService;
use App\Services\Monitoramento\NotificadorAlteracoes;
use App\Services\Monitoramento\NotificadorMovimentacoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * Digest de alertas + notificação de alteração cadastral.
 *
 * Spec: docs/verticais/advocacia/feats/digest-e-alertas.md
 */
beforeEach(function () {
    Notification::fake();

    $this->user = User::factory()->create(['alertas_monitoramento' => true]);
    $this->notificador = app(NotificadorMovimentacoes::class);
    $this->notificadorAlteracoes = app(NotificadorAlteracoes::class);
});

function processoDoDigest(int $userId, string $numero = '00419136220068260224', array $extra = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $userId,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => '8.26',
        'primeira_vez_em' => now()->subMonth(),
    ], $extra));
}

function alteracao(Processo $p, string $campo, ?string $de, ?string $para): ProcessoAlteracao
{
    return ProcessoAlteracao::create([
        'processo_id' => $p->id,
        'campo' => $campo,
        'de' => $de,
        'para' => $para,
        'detectada_em' => now(),
    ]);
}

function movDoDigest(Processo $p, string $texto, string $tier): ProcessoMovimentacao
{
    return ProcessoMovimentacao::create([
        'processo_id' => $p->id,
        'data' => now()->subDay()->toDateString(),
        'texto' => $texto,
        'hash' => ProcessoMovimentacao::hashDe(now()->subDay()->toDateString(), $texto.$p->id),
        'tier' => $tier,
        'detectada_em' => now(),
    ]);
}

// ── Alteração cadastral notifica ────────────────────────────────────────────────

test('mudanca de vara gera alerta ALTO — competencia nao espera digest', function () {
    $processo = processoDoDigest($this->user->id);
    alteracao($processo, 'vara', '1ª Vara Cível', '3ª Vara Cível');

    expect($this->notificadorAlteracoes->notificarProcesso($processo))->toBe(1);

    $alerta = Alerta::firstOrFail();

    expect($alerta->severidade)->toBe('alta')
        ->and($alerta->tipo)->toBe('processo_competencia_alterada')
        ->and($alerta->titulo)->toContain('Mudança de vara')
        ->and($alerta->descricao)->toContain('1ª Vara Cível → 3ª Vara Cível')
        // A data é a da DETECÇÃO. Fingir que é a do ato seria pior que a imprecisão declarada.
        ->and($alerta->descricao)->toContain('O tribunal não informa a data da mudança');
});

test('mudanca de valor entra como BAIXA — vai pro digest, nao acorda ninguem', function () {
    $processo = processoDoDigest($this->user->id);
    alteracao($processo, 'valor_acao', '10000.00', '25000.00');

    $this->notificadorAlteracoes->notificarProcesso($processo);

    $alerta = Alerta::firstOrFail();

    expect($alerta->severidade)->toBe('baixa')
        ->and($alerta->tipo)->toBe('processo_dados_alterados')
        // Dinheiro sai formatado, não como decimal cru do banco.
        ->and($alerta->descricao)->toContain('R$ 10.000,00 → R$ 25.000,00');

    Notification::assertNothingSent();
});

test('alteracao notificada sai da fila e nao repete', function () {
    $processo = processoDoDigest($this->user->id);
    alteracao($processo, 'juiz', 'Fulano', 'Ciclano');

    expect($this->notificadorAlteracoes->notificarProcesso($processo))->toBe(1)
        ->and(ProcessoAlteracao::whereNull('notificada_em')->count())->toBe(0);

    // Segunda passada sem alteração nova: nada acontece.
    expect($this->notificadorAlteracoes->notificarProcesso($processo->fresh(['alteracoes'])))->toBe(0)
        ->and(Alerta::count())->toBe(1);
});

test('SEGUNDA alteracao do mesmo processo gera aviso proprio — nao e engolida pelo dedup', function () {
    $processo = processoDoDigest($this->user->id);
    alteracao($processo, 'vara', '1ª Vara', '2ª Vara');
    $this->notificadorAlteracoes->notificarProcesso($processo);

    // Semanas depois, o processo é redistribuído de novo. Sem o ID na chave de dedup, o hash
    // casaria com o alerta anterior, o upsert veria `notificado_em` preenchido e engoliria o
    // aviso — perda silenciosa, que é o modo de falha que o monitoramento existe para evitar.
    alteracao($processo, 'vara', '2ª Vara', '5ª Vara');
    $this->notificadorAlteracoes->notificarProcesso($processo->fresh(['alteracoes']));

    expect(Alerta::count())->toBe(2);
});

test('alteracao de processo distinto nao colide com a de outro', function () {
    $a = processoDoDigest($this->user->id, '00419136220068260224');
    $b = processoDoDigest($this->user->id, '10018942920198260357');

    alteracao($a, 'vara', '1ª', '2ª');
    alteracao($b, 'vara', '3ª', '4ª');

    $this->notificadorAlteracoes->notificarProcesso($a);
    $this->notificadorAlteracoes->notificarProcesso($b);

    expect(Alerta::count())->toBe(2);
});

// ── Agrupamento de envio na varredura ───────────────────────────────────────────

test('40 processos criticos numa passada viram UM e-mail, nao 40', function () {
    $alertas = app(AlertaCentralService::class);

    $alertas->agruparEnvios($this->user->id, function () {
        foreach (range(1, 40) as $i) {
            $numero = str_pad((string) $i, 7, '0', STR_PAD_LEFT).'6220068260224';
            $processo = processoDoDigest($this->user->id, $numero);
            movDoDigest($processo, 'Certidão de Publicação Expedida', ProcessoMovimentacao::TIER_CRITICO);

            $this->notificador->notificarProcesso($processo);
        }
    });

    // Um alerta por processo na Central (é o que faz o card ser acionável)…
    expect(Alerta::count())->toBe(40);

    // …e UMA mensagem na caixa de entrada. Caixa inutilizável é canal silenciado, que é o mesmo
    // que prazo perdido.
    Notification::assertSentToTimes($this->user, AlertaDigestNotification::class, 1);
    Notification::assertNotSentTo($this->user, AlertaImediatoNotification::class);
});

test('um unico critico continua saindo como e-mail rico, nao como digest', function () {
    $alertas = app(AlertaCentralService::class);
    $processo = processoDoDigest($this->user->id);
    movDoDigest($processo, 'Certidão de Publicação Expedida', ProcessoMovimentacao::TIER_CRITICO);

    $alertas->agruparEnvios($this->user->id, fn () => $this->notificador->notificarProcesso($processo));

    Notification::assertSentToTimes($this->user, AlertaImediatoNotification::class, 1);
    Notification::assertNotSentTo($this->user, AlertaDigestNotification::class);
});

test('a janela de agrupamento nao aninha — nao descarrega a coleta de quem ja coletava', function () {
    $alertas = app(AlertaCentralService::class);
    $processoA = processoDoDigest($this->user->id, '00419136220068260224');
    $processoB = processoDoDigest($this->user->id, '10018942920198260357');
    movDoDigest($processoA, 'Certidão de Publicação Expedida', ProcessoMovimentacao::TIER_CRITICO);
    movDoDigest($processoB, 'Sentença Publicada', ProcessoMovimentacao::TIER_CRITICO);

    $alertas->agruparEnvios($this->user->id, function () use ($alertas, $processoA, $processoB) {
        $this->notificador->notificarProcesso($processoA);

        // Janela interna: se abrisse coleta própria, mandaria o A sozinho e o B sozinho.
        $alertas->agruparEnvios($this->user->id, fn () => $this->notificador->notificarProcesso($processoB));
    });

    Notification::assertSentToTimes($this->user, AlertaDigestNotification::class, 1);
});

// ── Digest diário ───────────────────────────────────────────────────────────────

test('o digest entrega a severidade BAIXA que hoje ficava muda', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'nome' => 'Acme', 'ativo' => true,
    ]);
    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['cliente_id' => $cliente->id]);
    movDoDigest($processo, 'Juntada de Petição de Manifestação', ProcessoMovimentacao::TIER_RELEVANTE);

    $this->notificador->notificarProcesso($processo);

    // Antes do digest: existe na Central, nunca saiu.
    expect(Alerta::where('severidade', 'baixa')->whereNull('notificado_em')->count())->toBe(1);
    Notification::assertNothingSent();

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentToTimes($this->user, MonitoramentoDigestNotification::class, 1);
    expect(Alerta::whereNull('notificado_em')->count())->toBe(0);
});

test('usuario sem novidade NAO recebe digest', function () {
    processoDoDigest($this->user->id);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertNothingSent();
});

test('o que ja saiu como e-mail imediato nao repete no digest do mesmo dia', function () {
    $processo = processoDoDigest($this->user->id);
    movDoDigest($processo, 'Certidão de Publicação Expedida', ProcessoMovimentacao::TIER_CRITICO);

    $this->notificador->notificarProcesso($processo);

    // Saiu na hora e ficou marcado.
    Notification::assertSentToTimes($this->user, AlertaImediatoNotification::class, 1);
    expect(Alerta::whereNotNull('notificado_em')->count())->toBe(1);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    // Repetição é o que ensina o usuário a ignorar.
    Notification::assertNotSentTo($this->user, MonitoramentoDigestNotification::class);
});

test('o digest respeita o toggle do usuario e nao vaza entre contas', function () {
    $mudo = User::factory()->create(['alertas_monitoramento' => false]);
    $processoMudo = processoDoDigest($mudo->id, '00080400820248260041');
    movDoDigest($processoMudo, 'Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processoMudo);

    $processo = processoDoDigest($this->user->id);
    movDoDigest($processo, 'Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processo);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentToTimes($this->user, MonitoramentoDigestNotification::class, 1);
    Notification::assertNotSentTo($mudo, MonitoramentoDigestNotification::class);
});

test('dry-run nao envia nem marca nada', function () {
    $processo = processoDoDigest($this->user->id);
    movDoDigest($processo, 'Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processo);

    $this->artisan('monitoramento:digest --dry-run')->assertSuccessful();

    Notification::assertNothingSent();
    expect(Alerta::whereNull('notificado_em')->count())->toBe(1);
});

test('RUIDO continua sem notificar — nao entra no digest por tabela', function () {
    $processo = processoDoDigest($this->user->id);
    movDoDigest($processo, 'Suspensão do Prazo — tabela de feriados', ProcessoMovimentacao::TIER_RUIDO);

    $this->notificador->notificarProcesso($processo);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    expect(Alerta::count())->toBe(0);
    Notification::assertNothingSent();
});

test('o digest agrupa por cliente e nomeia quem nao tem parte no cadastro', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'nome' => 'Acme', 'ativo' => true,
    ]);

    $comCliente = processoDoDigest($this->user->id, '00419136220068260224', ['cliente_id' => $cliente->id]);
    $avulso = processoDoDigest($this->user->id, '10018942920198260357');

    movDoDigest($comCliente, 'Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);
    movDoDigest($avulso, 'Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);

    $this->notificador->notificarProcesso($comCliente);
    $this->notificador->notificarProcesso($avulso);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentTo($this->user, MonitoramentoDigestNotification::class,
        function (MonitoramentoDigestNotification $n) {
            $corpo = collect($n->toMail($this->user)->introLines)->implode(' ');

            // Processo monitorado por número avulso não tem parte no cadastro — e continua
            // precisando aparecer. Balde nomeado é melhor que sumir do e-mail.
            return str_contains($corpo, 'Acme') && str_contains($corpo, 'Sem cliente vinculado');
        });
});

// ── Véspera de prazo (agenda-de-prazos.md F5) ───────────────────────────────────

/** Movimentação cujo prazo começa a correr em `$dias` dias. */
function movVespera(Processo $p, int $dias = 1): ProcessoMovimentacao
{
    // Com o `Data da Publicação:` que a certidão real sempre carrega: é dele que sai o
    // `prazo_inicio_em`, e é por ele que a agenda sabe dizer por qual via a parte foi intimada.
    $texto = 'Certidão de Publicação Expedida Relação: 0246/2026 '.$p->id.'-'.$dias
        .' Data da Publicação: '.now()->addDays($dias)->format('d/m/Y');

    return ProcessoMovimentacao::create([
        'processo_id' => $p->id,
        'data' => now()->subDays(3)->toDateString(),
        'texto' => $texto,
        'hash' => ProcessoMovimentacao::hashDe(now()->subDays(3)->toDateString(), $texto),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'rotulo' => 'Certidão de Publicação Expedida',
        'prazo_inicio_em' => now()->addDays($dias)->toDateString(),
        'detectada_em' => now(),
        // Já avisada como movimentação: a véspera é um SEGUNDO aviso sobre a mesma linha, dias
        // depois. É por isso que a guarda dela é coluna própria.
        'notificada_em' => now(),
    ]);
}

test('prazo que comeca amanha vira digest mesmo sem novidade nenhuma', function () {
    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movVespera($processo, 1);

    // Nenhum alerta pendente: o dia foi mudo. É exatamente o dia em que o silêncio custa caro.
    expect(Alerta::whereNull('notificado_em')->count())->toBe(0);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentTo($this->user, MonitoramentoDigestNotification::class,
        function (MonitoramentoDigestNotification $n) {
            $mail = $n->toMail($this->user);
            // `implode` direto devolveria vazio: as linhas são `HtmlString`, que é `Htmlable` e
            // não `Stringable`, e a Collection trata o argumento como CHAVE de pluck.
            $corpo = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode(' ');

            return str_contains($mail->subject, 'prazo começa a correr amanhã')
                && str_contains($corpo, '0041913-62.2006.8.26.0224')
                // A VIA da intimação, não o rótulo cru: é ela que explica de onde vem a data.
                && str_contains($corpo, 'Publicação no DJE')
                // "começa a correr", nunca "vence": o prazo final depende do ato e do rito.
                && str_contains($corpo, 'INÍCIO da contagem');
        });

    expect(ProcessoMovimentacao::whereNotNull('vespera_avisada_em')->count())->toBe(1);
});

test('a vespera nao repete se o digest rodar de novo', function () {
    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movVespera($processo, 1);

    $this->artisan('monitoramento:digest')->assertSuccessful();
    $this->artisan('monitoramento:digest')->assertSuccessful();

    // Repetição é o que ensina o usuário a ignorar — a guarda é `vespera_avisada_em`.
    Notification::assertSentToTimes($this->user, MonitoramentoDigestNotification::class, 1);
});

test('prazo que comeca depois de amanha ainda nao e vespera', function () {
    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movVespera($processo, 3);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    // Avisar com três dias produziria aviso sobre prazo que ainda pode mudar — e ele volta amanhã.
    Notification::assertNothingSent();
    expect(ProcessoMovimentacao::whereNotNull('vespera_avisada_em')->count())->toBe(0);
});

test('processo fora do monitoramento nao gera vespera', function () {
    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => false]);
    movVespera($processo, 1);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    // Deixou de pagar por aquele feito; continuar avisando é entregar de graça o que se cobra.
    Notification::assertNothingSent();
});

test('a vespera respeita o toggle e nao marca no dry-run', function () {
    $mudo = User::factory()->create(['alertas_monitoramento' => false]);
    movVespera(processoDoDigest($mudo->id, '00080400820248260041', ['monitorado' => true]), 1);

    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movVespera($processo, 1);

    $this->artisan('monitoramento:digest --dry-run')->assertSuccessful();

    Notification::assertNothingSent();
    expect(ProcessoMovimentacao::whereNotNull('vespera_avisada_em')->count())->toBe(0);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentToTimes($this->user, MonitoramentoDigestNotification::class, 1);
    Notification::assertNotSentTo($mudo, MonitoramentoDigestNotification::class);
    // Quem desligou o aviso também sai da fila — senão ela voltaria em toda execução diária.
    expect(ProcessoMovimentacao::whereNotNull('vespera_avisada_em')->count())->toBe(2);
});

test('vespera e novidade viajam no MESMO e-mail', function () {
    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movVespera($processo, 1);
    movDoDigest($processo, 'Juntada de Petição de Manifestação', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processo);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    // Um e-mail por dia continua sendo a promessa da feature 9 — a véspera não abre um segundo.
    Notification::assertSentToTimes($this->user, MonitoramentoDigestNotification::class, 1);
    Notification::assertSentTo($this->user, MonitoramentoDigestNotification::class,
        function (MonitoramentoDigestNotification $n) {
            $corpo = collect($n->toMail($this->user)->introLines)
                ->map(fn ($l) => (string) $l)->implode(' ');

            return str_contains($corpo, 'INÍCIO da contagem')
                && str_contains($corpo, 'Registramos');
        });
});

// ── Cadência por usuário (F4) e resumo semanal por cliente (F5) ─────────────────

test('cadencia diaria segura o critico — nada sai na hora, tudo cai no digest', function () {
    $this->user->update(['alertas_monitoramento_cadencia' => 'diario']);

    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movDoDigest($processo, 'Certidão de Publicação Expedida', ProcessoMovimentacao::TIER_CRITICO);

    $this->notificador->notificarProcesso($processo);

    // Nada na hora — e, principalmente, SEM marcar `notificado_em`: a marca é o que tiraria o
    // alerta da fila do digest, e o usuário ficaria sem os dois canais.
    Notification::assertNothingSent();
    expect(Alerta::whereNull('notificado_em')->count())->toBe(1);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentTo($this->user, MonitoramentoDigestNotification::class,
        function (MonitoramentoDigestNotification $n) {
            $mail = $n->toMail($this->user);
            $corpo = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode(' ')
                .collect($mail->outroLines)->map(fn ($l) => (string) $l)->implode(' ');

            // Severidade real na lista: pintar um prazo de "risco baixo" apagaria a urgência.
            return str_contains($corpo, 'Risco alto')
                // E o rodapé não pode prometer aviso na hora a quem desligou o imediato.
                && str_contains($corpo, 'uma vez por dia');
        });
});

test('cadencia imediata segue mandando o critico na hora', function () {
    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movDoDigest($processo, 'Certidão de Publicação Expedida', ProcessoMovimentacao::TIER_CRITICO);

    $this->notificador->notificarProcesso($processo);

    Notification::assertSentToTimes($this->user, AlertaImediatoNotification::class, 1);
});

test('cadencia semanal nao recebe o digest diario, nem da severidade baixa', function () {
    $this->user->update(['alertas_monitoramento_cadencia' => 'semanal']);

    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movDoDigest($processo, 'Juntada de Petição de Manifestação', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processo);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertNotSentTo($this->user, MonitoramentoDigestNotification::class);
    // A fila continua intacta: o canal dele é segunda-feira.
    expect(Alerta::whereNull('notificado_em')->count())->toBe(1);
});

test('cadencia invalida degrada para imediato em vez de silenciar', function () {
    $this->user->forceFill(['alertas_monitoramento_cadencia' => 'lixo'])->saveQuietly();

    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movDoDigest($processo, 'Certidão de Publicação Expedida', ProcessoMovimentacao::TIER_CRITICO);

    $this->notificador->notificarProcesso($processo);

    Notification::assertSentToTimes($this->user, AlertaImediatoNotification::class, 1);
});

test('o resumo semanal agrupa por cliente e leva o dossie em PDF da parte', function () {
    $this->user->update(['alertas_monitoramento_cadencia' => 'semanal']);

    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'nome' => 'Acme', 'ativo' => true,
    ]);

    $comCliente = processoDoDigest($this->user->id, '00419136220068260224', [
        'monitorado' => true, 'cliente_id' => $cliente->id,
    ]);
    $avulso = processoDoDigest($this->user->id, '10018942920198260357', ['monitorado' => true]);

    movDoDigest($comCliente, 'Certidão de Publicação Expedida', ProcessoMovimentacao::TIER_CRITICO);
    movDoDigest($avulso, 'Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($comCliente);
    $this->notificador->notificarProcesso($avulso);

    $this->artisan('monitoramento:resumo-semanal')->assertSuccessful();

    Notification::assertSentTo($this->user, ResumoSemanalMonitoramentoNotification::class,
        function (ResumoSemanalMonitoramentoNotification $n) use ($cliente) {
            $corpo = collect($n->toMail($this->user)->introLines)
                ->map(fn ($l) => (string) $l)->implode(' ');

            return str_contains($corpo, 'Acme')
                && str_contains($corpo, 'Sem cliente vinculado')
                // O dossiê usa a chave canônica do acervo, a mesma do relatório em lote.
                && str_contains($corpo, 'relatorio-lote.pdf?alvo=cliente:'.$cliente->id)
                // Parte sem cadastro não endereça relatório: link que dá 404 é pior que nenhum.
                && ! str_contains($corpo, 'alvo=participante:');
        });

    expect(Alerta::whereNull('notificado_em')->count())->toBe(0)
        ->and($this->user->fresh()->ultimo_resumo_monitoramento_em)->not->toBeNull();
});

test('o resumo semanal nao reenvia na mesma semana', function () {
    $this->user->update(['alertas_monitoramento_cadencia' => 'semanal']);

    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movDoDigest($processo, 'Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processo);

    $this->artisan('monitoramento:resumo-semanal')->assertSuccessful();

    // Nova novidade no mesmo dia: a âncora segura o segundo envio.
    movDoDigest($processo, 'Outra Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processo->fresh(['movimentacoes']));

    $this->artisan('monitoramento:resumo-semanal')->assertSuccessful();

    Notification::assertSentToTimes($this->user, ResumoSemanalMonitoramentoNotification::class, 1);
});

test('o resumo semanal ignora quem esta em outra cadencia', function () {
    // Usuário na cadência padrão: o canal dele é o digest diário, não este.
    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movDoDigest($processo, 'Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processo);

    $this->artisan('monitoramento:resumo-semanal')->assertSuccessful();

    Notification::assertNotSentTo($this->user, ResumoSemanalMonitoramentoNotification::class);
});

test('dry-run do resumo semanal nao envia nem marca', function () {
    $this->user->update(['alertas_monitoramento_cadencia' => 'semanal']);

    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movDoDigest($processo, 'Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processo);

    $this->artisan('monitoramento:resumo-semanal --dry-run')->assertSuccessful();

    Notification::assertNothingSent();
    expect(Alerta::whereNull('notificado_em')->count())->toBe(1)
        ->and($this->user->fresh()->ultimo_resumo_monitoramento_em)->toBeNull();
});

test('a tela de notificacoes oferece e grava a cadencia', function () {
    $this->actingAs($this->user)->get('/app/perfil/configuracoes')
        ->assertOk()
        ->assertSee('Quando receber as movimentações dos processos')
        ->assertSee('Tudo uma vez por semana, na segunda');

    $this->actingAs($this->user)
        ->patchJson('/app/configuracoes/notificacoes', [
            'campo' => 'alertas_monitoramento_cadencia',
            'valor' => 'semanal',
        ])
        ->assertOk();

    expect($this->user->fresh()->cadenciaMonitoramento())->toBe('semanal');

    // Valor fora do vocabulário é 422, não grava lixo na coluna.
    $this->actingAs($this->user)
        ->patchJson('/app/configuracoes/notificacoes', [
            'campo' => 'alertas_monitoramento_cadencia',
            'valor' => 'quinzenal',
        ])
        ->assertStatus(422);
});

test('quem esta na cadencia semanal ainda recebe a vespera, declarada como excecao', function () {
    $this->user->update(['alertas_monitoramento_cadencia' => 'semanal']);

    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movVespera($processo, 1);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    // Prazo que começa amanhã não espera segunda-feira: a data já está marcada e não volta.
    Notification::assertSentTo($this->user, MonitoramentoDigestNotification::class,
        function (MonitoramentoDigestNotification $n) {
            $mail = $n->toMail($this->user);
            $corpo = collect($mail->outroLines)->map(fn ($l) => (string) $l)->implode(' ');

            return str_contains($corpo, 'Este aviso é exceção');
        });
});

test('falha no envio do digest NAO desfaz o que ja foi capturado e pago', function () {
    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movDoDigest($processo, 'Juntada de Petição de Manifestação', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processo);

    $movimentacoes = ProcessoMovimentacao::count();
    $alertas = Alerta::count();

    // Mailer/fila fora do ar no meio da execução.
    Notification::shouldReceive('send')->andThrow(new RuntimeException('mailer fora do ar'));

    // O comando NÃO propaga a exceção: a captura já foi paga e persistida, e deixar o comando
    // morrer no meio derrubaria o digest dos usuários seguintes do loop por causa do e-mail de um.
    $this->artisan('monitoramento:digest')->assertSuccessful();

    expect(ProcessoMovimentacao::count())->toBe($movimentacoes)
        ->and(Alerta::count())->toBe($alertas)
        // O alerta fica MARCADO mesmo com o envio falhando: a marca é anterior ao envio de
        // propósito. Pior caso é um digest a menos, nunca o mesmo resumo dois dias seguidos.
        ->and(Alerta::whereNull('notificado_em')->count())->toBe(0);
});

test('falha no envio do resumo semanal nao derruba o comando nem a fila', function () {
    $this->user->update(['alertas_monitoramento_cadencia' => 'semanal']);

    $processo = processoDoDigest($this->user->id, '00419136220068260224', ['monitorado' => true]);
    movDoDigest($processo, 'Juntada de Petição', ProcessoMovimentacao::TIER_RELEVANTE);
    $this->notificador->notificarProcesso($processo);

    Notification::shouldReceive('send')->andThrow(new RuntimeException('mailer fora do ar'));

    $this->artisan('monitoramento:resumo-semanal')->assertSuccessful();

    // A âncora NÃO avança quando o envio falha — senão a semana seguinte partiria de uma janela
    // que o usuário nunca recebeu.
    expect($this->user->fresh()->ultimo_resumo_monitoramento_em)->toBeNull();
});

// ── O e-mail aterrissa no PROCESSO ──────────────────────────────────────────────

test('o alerta guarda o processo — sem isso o e-mail so sabe apontar para a listagem', function () {
    $processo = processoDoDigest($this->user->id);
    alteracao($processo, 'valor_acao', '1000.00', '2000.00');

    $this->notificadorAlteracoes->notificarProcesso($processo);

    expect(Alerta::firstOrFail()->detalhes['processo_id'])->toBe($processo->id);
});

test('digest de UM processo abre esse processo, e cada item leva ao seu', function () {
    $processo = processoDoDigest($this->user->id);
    alteracao($processo, 'valor_acao', '1000.00', '2000.00');
    $this->notificadorAlteracoes->notificarProcesso($processo);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentTo($this->user, MonitoramentoDigestNotification::class,
        function (MonitoramentoDigestNotification $n) use ($processo) {
            $mail = $n->toMail($this->user);
            $corpo = collect($mail->introLines)->merge($mail->outroLines)->implode(' ');

            // O botão: a tela do processo, não o acervo — a listagem obrigava o advogado a
            // reencontrar ali o número que o próprio e-mail acabou de nomear.
            expect($mail->actionText)->toBe('Ver o processo')
                ->and($mail->actionUrl)->toBe(url('/app/processos/'.$processo->id))
                // E o item da lista também é link, que é o que resolve o digest com vários
                // processos — ali o botão não tem como escolher um.
                ->and($corpo)->toContain('href="'.url('/app/processos/'.$processo->id).'"');

            return true;
        });
});

test('digest de VARIOS processos mantem o botao no acervo — nao ha um processo a escolher', function () {
    foreach (['00419136220068260224', '10036434720248260344'] as $numero) {
        $p = processoDoDigest($this->user->id, $numero);
        alteracao($p, 'valor_acao', '1000.00', '2000.00');
        $this->notificadorAlteracoes->notificarProcesso($p);
    }

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentTo($this->user, MonitoramentoDigestNotification::class,
        function (MonitoramentoDigestNotification $n) {
            expect($n->toMail($this->user)->actionUrl)->toBe(url('/app/processos/acervo'));

            return true;
        });
});

test('o aviso imediato de competencia abre o processo, nao a ficha do alerta', function () {
    $processo = processoDoDigest($this->user->id);
    alteracao($processo, 'vara', '1ª Vara Cível', '3ª Vara Cível');

    $this->notificadorAlteracoes->notificarProcesso($processo);

    Notification::assertSentTo($this->user, AlertaImediatoNotification::class,
        function (AlertaImediatoNotification $n) use ($processo) {
            $mail = $n->toMail($this->user);

            expect($mail->actionText)->toBe('Ver o processo')
                ->and($mail->actionUrl)->toBe(url('/app/processos/'.$processo->id));

            return true;
        });
});

// ── Alerta de CONSULTA no mesmo digest ──────────────────────────────────────────
//
// O catálogo à la carte (2026-08) passou a mandar protesto, CADIN e dívida ativa para este
// e-mail, que era só do monitoramento processual e chamava tudo de "processo" — com botão para
// o acervo judicial. O cliente clicava e aterrissava longe do que acabara de ler.

function alertaDeConsulta(int $userId, int $clienteId, string $titulo = 'CENPROT-SP: voltou para regular'): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $userId,
        'tipo' => 'monitoramento_fonte_melhorou',
        // Baixa de propósito: é a severidade que NÃO sai na hora e por isso cai no digest.
        'severidade' => 'baixa',
        'titulo' => $titulo,
        'descricao' => 'A consulta mudou de estado no último ciclo do monitoramento contínuo.',
        'cliente_id' => $clienteId,
        'monitoramento_consulta_id' => 4242,
    ]);
}

test('alerta de consulta nao vira processo no digest — palavra, botao e ressalva mudam', function () {
    $cliente = Cliente::create(['user_id' => $this->user->id, 'razao_social' => 'ACME LTDA', 'documento' => '63112970000107']);
    $alerta = alertaDeConsulta($this->user->id, $cliente->id);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentTo($this->user, MonitoramentoDigestNotification::class,
        function (MonitoramentoDigestNotification $n) use ($alerta) {
            $mail = $n->toMail($this->user);
            $corpo = collect($mail->introLines)->merge($mail->outroLines)->implode(' ');

            expect($mail->subject)->toBe('1 novidade no seu monitoramento')
                // A contagem do grupo conta CONSULTA, não processo.
                ->and($corpo)->toContain('1 consulta')
                ->and($corpo)->not->toContain('1 processo')
                // O botão vai para a Central, que é onde este alerta existe. O acervo judicial
                // não tem nada a ver com um protesto em cartório.
                ->and($mail->actionText)->toBe('Ver os alertas')
                ->and($mail->actionUrl)->toBe(url('/app/alertas'))
                ->and($corpo)->toContain('href="'.url('/app/alertas/'.$alerta->id).'"')
                // Ressalva de processo num e-mail sem processo é ressalva de coisa nenhuma.
                ->and($corpo)->not->toContain('Diário de Justiça')
                ->and($corpo)->toContain('vale para a data em que foi feita');

            return true;
        });
});

test('digest MISTO nao chama tudo de processo nem escolhe um dos dois produtos', function () {
    $cliente = Cliente::create(['user_id' => $this->user->id, 'razao_social' => 'ACME LTDA', 'documento' => '63112970000107']);
    alertaDeConsulta($this->user->id, $cliente->id);

    $processo = processoDoDigest($this->user->id);
    alteracao($processo, 'valor_acao', '1000.00', '2000.00');
    $this->notificadorAlteracoes->notificarProcesso($processo);

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentTo($this->user, MonitoramentoDigestNotification::class,
        function (MonitoramentoDigestNotification $n) {
            $mail = $n->toMail($this->user);
            $corpo = collect($mail->introLines)->merge($mail->outroLines)->implode(' ');

            // Há UM processo citado, mas há consulta junto: abrir a tela dele esconderia metade
            // do e-mail. A Central é a única que mostra os dois.
            expect($mail->subject)->toBe('2 novidades na sua carteira')
                ->and($mail->actionText)->toBe('Ver os alertas')
                ->and($mail->actionUrl)->toBe(url('/app/alertas'))
                // As duas ressalvas aparecem: cada produto tem a sua.
                ->and($corpo)->toContain('Diário de Justiça')
                ->and($corpo)->toContain('vale para a data em que foi feita');

            return true;
        });
});

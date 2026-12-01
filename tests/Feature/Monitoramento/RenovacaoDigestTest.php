<?php

use App\Models\Alerta;
use App\Models\User;
use App\Notifications\Channels\WhatsappChannel;
use App\Notifications\MonitoramentoDigestNotification;
use App\Services\AlertaCentralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function rdRenovada(User $user, int $i, string $status = 'Negativa'): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovada',
        'severidade' => $status === 'Positiva' ? 'alta' : 'baixa',
        'titulo' => "Certidão {$i} de ACME renovada", 'descricao' => 'x',
        'dedup_extra' => "t{$i}",
        'detalhes_extra' => ['certidao_status' => $status, 'valida_ate' => '12/04/2027', 'arquivo_url' => "https://x/{$i}.pdf"],
    ]);
}

it('cinco renovações no dia = um e-mail e um WhatsApp', function () {
    Notification::fake();
    $user = User::factory()->create(['alertas_monitoramento' => true, 'alertas_monitoramento_cadencia' => 'semanal']);
    foreach (range(1, 4) as $i) {
        rdRenovada($user, $i);
    }
    rdRenovada($user, 5, 'Positiva');

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentToTimes($user, MonitoramentoDigestNotification::class, 1);
    Notification::assertSentTo($user, MonitoramentoDigestNotification::class,
        fn ($n, array $canais) => in_array(WhatsappChannel::class, $canais, true));
    expect(Alerta::whereNull('notificado_em')->count())->toBe(0);
});

it('o e-mail abre com as renovações, positiva primeiro, e o assunto fala delas', function () {
    $user = User::factory()->create();
    $alertas = [rdRenovada($user, 1), rdRenovada($user, 2, 'Positiva')];

    $mail = (new MonitoramentoDigestNotification($alertas))->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('2 certidões renovadas hoje')
        ->and($html)->toContain('Certidões renovadas')
        ->and(strpos($html, 'Certidão 2 de ACME'))->toBeLessThan(strpos($html, 'Certidão 1 de ACME'))
        ->and($html)->toContain('https://x/1.pdf')
        ->and($html)->not->toContain('Risco baixo');
});

it('o WhatsApp é uma mensagem curta, sem emoji, com a contagem e o apontamento', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([rdRenovada($user, 1), rdRenovada($user, 2, 'Positiva')]);

    $aviso = $n->toWhatsapp($user);

    expect($aviso->texto)->toContain('Olá, Maria.')
        ->and($aviso->texto)->toContain('2 certidões renovadas hoje, 1 com apontamento')
        ->and($aviso->texto)->toContain('/app/consultas/vencimentos')
        ->and(preg_match('/[\x{1F300}-\x{1FAFF}]/u', $aviso->texto))->toBe(0);
});

it('resumo sem renovação não vai para o WhatsApp', function () {
    $user = User::factory()->create();
    $outro = app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'monitoramento_fonte_melhorou', 'severidade' => 'baixa',
        'titulo' => 'Protesto voltou ao normal', 'descricao' => 'x',
    ]);

    expect((new MonitoramentoDigestNotification([$outro]))->via($user))->toBe(['mail']);
});

function rdPausa(User $user): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovacao_pausada', 'severidade' => 'alta',
        'titulo' => 'Não renovamos CND Federal de ACME', 'descricao' => 'Faltou saldo.',
        'dedup_extra' => 'p1', 'detalhes_extra' => ['valida_ate' => '23/11/2026'],
    ]);
}

it('dia só com pausa não diz "renovada" no assunto nem no WhatsApp', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([rdPausa($user)]);

    expect($n->toMail($user)->subject)->toBe('1 renovação de certidão não foi feita')
        ->and($n->toWhatsapp($user)->texto)->toContain('1 renovação de certidão não foi feita hoje')
        ->and($n->toWhatsapp($user)->texto)->not->toContain('renovada');
});

it('renovação e pausa no mesmo dia aparecem separadas', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([rdRenovada($user, 1), rdPausa($user)]);

    expect($n->toMail($user)->subject)->toBe('1 certidão renovada e 1 renovação não feita hoje')
        ->and($n->toWhatsapp($user)->texto)->toContain("1 certidão renovada hoje\n1 renovação de certidão não foi feita");
});

it('CRF "Irregular" conta como apontamento no WhatsApp', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([rdRenovada($user, 1, 'Irregular')]);

    expect($n->toWhatsapp($user)->texto)->toContain('1 certidão renovada hoje, 1 com apontamento');
});

function rdEvento(User $user, int $i, string $evento, string $status, string $titulo): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovada',
        'severidade' => $status === 'Positiva' ? 'alta' : 'baixa',
        'titulo' => $titulo, 'descricao' => 'x', 'dedup_extra' => "e{$i}",
        'detalhes_extra' => ['certidao_status' => $status, 'evento' => $evento, 'valida_ate' => '12/04/2027'],
    ]);
}

function rdPausaEmissao(User $user): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovacao_pausada', 'severidade' => 'alta',
        'titulo' => 'Paramos de tentar emitir a CND Federal de ACME', 'descricao' => 'x',
        'dedup_extra' => 'pe1', 'detalhes_extra' => ['certidao_id' => null, 'evento' => 'nao_emitida'],
    ]);
}

it('acompanhamento não é contado como renovação no assunto, no selo nem no WhatsApp', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([
        rdEvento($user, 1, 'renovada', 'Negativa', 'TJMS de ACME renovada'),
        rdEvento($user, 2, 'apontamento', 'Positiva', 'CNDT de ACME segue com apontamento'),
        rdEvento($user, 3, 'apontamento', 'Positiva', 'CND Estadual de ACME segue com apontamento'),
        rdPausaEmissao($user),
    ]);
    $mail = $n->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('1 certidão renovada, 2 seguem com apontamento e 1 não emitida hoje')
        ->and($html)->toContain('Segue com apontamento')
        ->and($html)->toContain('Não emitida')
        ->and($html)->not->toContain('Renovada · com apontamento')
        ->and($html)->not->toContain('Não renovada')
        ->and($n->toWhatsapp($user)->texto)->toContain('1 certidão renovada, 2 seguem com apontamento e 1 não emitida hoje');
});

it('selo de cada evento', function (string $evento, string $status, string $selo) {
    $user = User::factory()->create();
    $html = (string) (new MonitoramentoDigestNotification([rdEvento($user, 1, $evento, $status, 'Certidão de ACME')]))->toMail($user)->render();

    expect($html)->toContain($selo);
})->with([
    'emitida' => ['emitida', 'Negativa', 'Emitida · Negativa'],
    'regularizada' => ['regularizada', 'Negativa', 'Regularizada · Negativa'],
    'passou a ter' => ['apontamento_novo', 'Positiva', 'Novo apontamento'],
]);

it('dia só com emissão encerrada: o assunto diz o que parou', function () {
    $user = User::factory()->create();

    expect((new MonitoramentoDigestNotification([rdPausaEmissao($user)]))->toMail($user)->subject)
        ->toBe('Paramos de tentar emitir 1 certidão');
});

// ── Avisos antes e depois (renovacao-avisos.md) ─────────────────────────────────────────────

function rdDesfecho(User $user, int $i, string $evento, string $descricao): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovada', 'severidade' => 'baixa',
        'titulo' => "Certidão {$i} de ACME", 'descricao' => $descricao, 'dedup_extra' => "d{$i}",
        'detalhes_extra' => ['evento' => $evento, 'valida_ate' => '03/11/2026'],
    ]);
}

function rdPrevista(User $user, int $i, string $titulo): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovacao_prevista', 'severidade' => 'baixa',
        'titulo' => $titulo, 'descricao' => $titulo, 'dedup_extra' => "pv{$i}",
        'detalhes_extra' => ['evento' => 'prevista', 'prevista_em' => '2026-10-28'],
    ]);
}

function rdFaltaSaldo(User $user): Alerta
{
    return app(AlertaCentralService::class)->registrarAlertaMonitoramento([
        'user_id' => $user->id, 'tipo' => 'certidao_renovacao_prevista', 'severidade' => 'alta',
        'titulo' => 'Falta saldo para as próximas renovações de certidão',
        'descricao' => 'Faltam R$ 1,86 no saldo para as 2 renovações previstas até 28/10. Sem saldo, a renovação pausa.',
        'dedup_extra' => 'falta', 'detalhes_extra' => ['evento' => 'falta_saldo'],
    ]);
}

it('rótulo de cada desfecho sem certidão nova, com a frase do que aconteceu', function (string $evento, string $rotulo) {
    $user = User::factory()->create();
    $html = (string) (new MonitoramentoDigestNotification([rdDesfecho($user, 1, $evento, 'Tentamos de novo em 29/10.')]))->toMail($user)->render();

    expect($html)->toContain($rotulo)
        ->and($html)->toContain('Tentamos de novo em 29/10.')
        ->and($html)->not->toContain('Renovada');
})->with([
    'ainda não emitida' => ['nao_emitida_ainda', 'Ainda não emitida'],
    'mesma certidão' => ['mesma_certidao', 'Mesma certidão'],
    'falhou' => ['falhou', 'Não consultada'],
]);

it('desfecho sem certidão nova não conta como renovada: assunto e WhatsApp dizem cada um', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([
        rdRenovada($user, 1),
        rdDesfecho($user, 2, 'nao_emitida_ainda', 'x'),
        rdDesfecho($user, 3, 'mesma_certidao', 'x'),
        rdDesfecho($user, 4, 'falhou', 'x'),
    ]);

    $resumo = '1 certidão renovada, 1 ainda não emitida, 1 igual à atual e 1 não consultada hoje';
    expect($n->toMail($user)->subject)->toBe($resumo)
        ->and($n->toWhatsapp($user)->texto)->toContain($resumo);
});

it('dia só com desfecho sem certidão nova não diz "renovada"', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([rdDesfecho($user, 1, 'mesma_certidao', 'x')]);

    expect($n->toMail($user)->subject)->toBe('1 certidão igual à atual hoje')
        ->and($n->toWhatsapp($user)->texto)->toContain('1 certidão igual à atual hoje')
        ->and($n->toWhatsapp($user)->texto)->not->toContain('renovada');
});

it('dia só com previstas: assunto, bloco "Próximas renovações" e WhatsApp, sem "renovada"', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([
        rdPrevista($user, 1, 'Vamos renovar a CRF FGTS de AGIL LTDA em 28/10, por R$ 0,98.'),
        rdPrevista($user, 2, 'Vamos consultar de novo a CNDT de AGIL LTDA em 29/10, por R$ 0,98.'),
    ]);
    $mail = $n->toMail($user);
    $html = (string) $mail->render();
    $whats = $n->toWhatsapp($user)->texto;

    expect($mail->subject)->toBe('2 renovações de certidão previstas')
        ->and($html)->toContain('Próximas renovações')
        ->and($html)->toContain('Vamos renovar a CRF FGTS de AGIL LTDA em 28/10.')
        ->and($html)->not->toContain('R$')
        ->and($html)->not->toContain('Certidões renovadas')
        ->and($html)->not->toContain('renovada')
        ->and($n->via($user))->toContain(WhatsappChannel::class)
        ->and($whats)->toContain('2 renovações de certidão previstas para os próximos dias')
        ->and($whats)->not->toContain('renovada')
        ->and($whats)->not->toContain('. .');
});

it('falta de saldo vem no topo das próximas, dá o assunto e o botão leva ao saldo', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([
        rdPrevista($user, 1, 'Vamos renovar a CRF FGTS de AGIL LTDA em 28/10, por R$ 0,98.'),
        rdFaltaSaldo($user),
    ]);
    $mail = $n->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Falta saldo para as próximas renovações de certidão')
        ->and(strpos($html, 'Falta saldo para as 2 renovações'))->toBeLessThan(strpos($html, 'Vamos renovar a CRF'))
        ->and($html)->not->toContain('R$')
        ->and($mail->actionUrl)->toBe(url('/app/saldo'))
        ->and($n->toWhatsapp($user)->texto)->toContain('Falta saldo para as 2 renovações')
        ->and($n->toWhatsapp($user)->texto)->not->toContain('R$');
});

it('resultado e prevista no mesmo dia: blocos separados, resultados primeiro', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $n = new MonitoramentoDigestNotification([
        rdRenovada($user, 1),
        rdPrevista($user, 2, 'Vamos renovar a CRF FGTS de AGIL LTDA em 28/10, por R$ 0,98.'),
    ]);
    $mail = $n->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('1 certidão renovada hoje')
        ->and(strpos($html, 'Certidões renovadas'))->toBeLessThan(strpos($html, 'Próximas renovações'))
        ->and($n->toWhatsapp($user)->texto)->toContain("1 certidão renovada hoje\n1 renovação de certidão prevista para os próximos dias");
});

it('o resumo das 18h sai num dia só com previstas', function () {
    // A prevista é de 28/10: depois dessa data o próprio digest a resolve como obsoleta
    // (`resolverPrevistasObsoletas`) e não haveria o que enviar. O relógio fica na véspera, às 18h.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-27 18:00', 'America/Sao_Paulo'));
    Notification::fake();
    $user = User::factory()->create(['alertas_monitoramento' => true]);
    rdPrevista($user, 1, 'Vamos renovar a CRF FGTS de AGIL LTDA em 28/10, por R$ 0,98.');

    $this->artisan('monitoramento:digest')->assertSuccessful();

    Notification::assertSentToTimes($user, MonitoramentoDigestNotification::class, 1);
});

it('o WhatsApp lista cada certidão em tópicos: hoje e próximos dias', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $texto = (new MonitoramentoDigestNotification([
        rdDesfecho($user, 1, 'nao_emitida_ainda', 'A Receita ainda não emitiu a CND Federal de AGIL LTDA. Tentamos de novo em 16/11.'),
        rdPrevista($user, 2, 'Vamos renovar a CRF FGTS de AGIL LTDA em 28/10, por R$ 0,98.'),
        rdFaltaSaldo($user),
    ]))->toWhatsapp($user)->texto;

    // Um bloco por certidão (18/11/2026): o de hoje vem antes dos próximos dias.
    expect($texto)->toContain("\n*A Receita ainda não emitiu a CND Federal de AGIL LTDA. Tentamos de novo em 16/11.*\n*Situação:* Ainda não emitida")
        ->and($texto)->toContain("\n*Falta saldo para as 2 renovações")
        ->and($texto)->toContain('*Vamos renovar a CRF FGTS de AGIL LTDA em 28/10.*')
        ->and($texto)->not->toContain('R$')->and($texto)->not->toContain('•')
        ->and(strpos($texto, '*A Receita'))->toBeLessThan(strpos($texto, '*Falta saldo'))
        ->and(preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $texto))->toBe(0);
});

it('dia sem previstas não abre a seção de próximos dias', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $texto = (new MonitoramentoDigestNotification([rdRenovada($user, 1)]))->toWhatsapp($user)->texto;

    expect($texto)->toContain("\n*Certidão 1 de ACME renovada*\n*Válida até:* 12/04/2027\n*Situação:* Renovada")
        ->and($texto)->not->toContain('Prevista');
});

it('muitos tópicos: mostra 3 por seção e manda o resto para o e-mail', function () {
    $user = User::factory()->create(['name' => 'Maria Souza']);
    $texto = (new MonitoramentoDigestNotification(array_map(fn ($i) => rdRenovada($user, $i), range(1, 12))))->toWhatsapp($user)->texto;

    expect(substr_count($texto, "\n*Certidão "))->toBe(3)
        ->and($texto)->toContain('+ 9 no e-mail');
});

it('mantém datas e dados da previsão sem preço ou menção à tabela nos dois canais', function (string $mensagem) {
    $user = User::factory()->create();
    $alerta = rdPrevista($user, 1, 'Previsão de CNDT');
    $alerta->detalhes = array_merge($alerta->detalhes, [
        'certidao_nome' => 'CNDT', 'alvo_nome' => 'AGIL LTDA', 'mensagem' => $mensagem,
    ]);
    $n = new MonitoramentoDigestNotification([$alerta]);

    // No WhatsApp a data vira linha rotulada (18/11/2026); o e-mail conserva a frase.
    foreach ([[(string) $n->toMail($user)->render(), 'Renovar em 28/10.'], [$n->toWhatsapp($user)->texto, '*Renovação prevista:* 28/10']] as [$texto, $data]) {
        expect($texto)->toContain('CNDT', 'AGIL LTDA', $data)
            ->not->toContain('R$', 'Sem custo', 'tabela do dia', 'tabela de hoje');
    }
})->with([
    'consulta paga' => ['Renovar em 28/10. R$ 0,98 por consulta.'],
    'renovação paga' => ['Renovar em 28/10. R$ 1.234,56 por renovação.'],
    'consulta gratuita' => ['Renovar em 28/10. Sem custo pela sua tabela de hoje.'],
]);

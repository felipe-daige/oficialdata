<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('grava o tick atual atomicamente e substitui o anterior sem consultar origem', function () {
    Storage::fake('local');
    $arquivo = Storage::disk('local')->path('scheduler.timestamp');
    config(['consultas.saude.batimento_scheduler_arquivo' => $arquivo]);
    file_put_contents($arquivo, '1792100000');
    $this->travelTo(now()->startOfMinute());

    $this->artisan('saude:batimento-scheduler')->assertSuccessful();

    expect(trim(file_get_contents($arquivo)))->toBe((string) now()->timestamp)
        ->and(glob($arquivo.'.*.tmp'))->toBe([]);
});

it('agenda o batimento todo minuto com trava curta', function () {
    $eventos = array_values(array_filter(app(Schedule::class)->events(),
        fn ($evento) => str_contains($evento->command ?? '', 'saude:batimento-scheduler')));

    expect($eventos)->toHaveCount(1)
        ->and($eventos[0]->expression)->toBe('* * * * *')
        ->and($eventos[0]->withoutOverlapping)->toBeTrue()
        ->and($eventos[0]->expiresAt)->toBe(2);
});

/** Evento agendado pelo trecho do comando. */
function eventoAgendado(string $comando): \Illuminate\Console\Scheduling\Event
{
    $eventos = array_values(array_filter(app(Schedule::class)->events(),
        fn ($evento) => str_contains($evento->command ?? '', $comando)));
    expect($eventos)->toHaveCount(1);

    return $eventos[0];
}

it('não sobe processo do despachar-avisos sem entrega a fazer', function () {
    $evento = eventoAgendado('processos:despachar-avisos');
    expect($evento->filtersPass(app()))->toBeFalse();

    $usuario = \App\Models\User::factory()->create();
    $processo = \App\Models\Processo::create(['user_id' => $usuario->id, 'numero_cnj' => '00419136220068260224',
        'primeira_vez_em' => now()->subMonth()]);
    $aviso = \App\Models\ProcessoAvisoEvento::create(['processo_id' => $processo->id, 'origem_tipo' => 'movimentacao',
        'origem_id' => $processo->id, 'categoria' => 'demais_novidades', 'tier' => 'RELEVANTE', 'detectado_em' => now()]);
    $entrega = \App\Models\ProcessoAvisoEntrega::create(['evento_id' => $aviso->id, 'user_id' => $usuario->id,
        'canal' => 'email', 'frequencia' => 'diario', 'estado' => 'aceito']);
    expect($evento->filtersPass(app()))->toBeFalse();

    $entrega->update(['estado' => 'pendente', 'disponivel_em' => now()->addHour()]);
    expect($evento->filtersPass(app()))->toBeFalse();

    $entrega->update(['disponivel_em' => now()->subMinute()]);
    expect($evento->filtersPass(app()))->toBeTrue();

    $entrega->update(['estado' => 'processando']);
    expect($evento->filtersPass(app()))->toBeTrue();
});

it('só vigia o chat do Skynet com a trava do captcha', function () {
    \Illuminate\Support\Facades\Cache::forget('skynet:verificacao-pendente');
    $evento = eventoAgendado('skynet:verificacao vigiar');
    expect($evento->filtersPass(app()))->toBeFalse();

    \Illuminate\Support\Facades\Cache::put('skynet:verificacao-pendente', ['em' => now()->toIso8601String(),
        'evidencia' => 'teste', 'ultimo_id' => 1, 'captchas' => []], now()->addMinute());
    expect($evento->filtersPass(app()))->toBeTrue();
});

it('com o banco fora, o filtro deixa o despachar-avisos rodar e o tick segue', function () {
    $evento = eventoAgendado('processos:despachar-avisos');
    \Illuminate\Support\Facades\Schema::drop('processo_aviso_entregas');

    expect($evento->filtersPass(app()))->toBeTrue();
});

it('nenhum minuto do dia liga mais de 15 comandos: cadência curta não empilha no :00', function () {
    // 23/12/2026: tudo que roda de 5, 10, 15 ou 30 min e de hora em hora caía no :00 (41 processos PHP
    // num minuto, 11 no seguinte). Comando novo de cadência curta escolhe o minuto menos cheio.
    $eventos = app(Schedule::class)->events();
    $porMinuto = [];
    $inicio = \Illuminate\Support\Carbon::parse('2026-12-22 00:00', 'America/Sao_Paulo')->utc(); // terça-feira
    for ($i = 0; $i < 1440; $i++) {
        $this->travelTo($inicio->copy()->addMinutes($i));
        $porMinuto[now()->setTimezone('America/Sao_Paulo')->format('H:i')] = count(array_filter($eventos, fn ($e) => $e->isDue(app())));
    }
    arsort($porMinuto);
    $cheios = array_filter($porMinuto, fn ($n) => $n > 15);

    expect($cheios)->toBe([], 'Minutos com mais de 15 comandos: '.json_encode(array_slice($porMinuto, 0, 8, true)));
});

it('vigia da caixa do ONR roda em segundo plano e não prende a rodada do minuto', function () {
    // Medido 23/12/2026: uma passada levou 3 min e as 11 tarefas de 5 em 5 min da rodada esperaram.
    $evento = eventoAgendado('onr:vigiar-caixa');

    expect($evento->runInBackground)->toBeTrue()
        ->and($evento->expiresAt)->toBe(15);
});

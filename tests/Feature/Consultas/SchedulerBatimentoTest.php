<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;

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

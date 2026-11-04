<?php

use App\Console\Commands\RpaAuditarFrotaCommand;
use App\Models\User;
use App\Notifications\FrotaForaDoPadraoAdmin;
use App\Services\Rpa\InventarioChromes;
use App\Services\Rpa\InventarioFrota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * O aviso da frota é da MUDANÇA, não do estado — e é isso que o separa de ruído diário.
 *
 * A frota real carrega 19 violações estruturais que só saem com janela do Felipe. Um aviso que as
 * repete toda noite treina o leitor a apagar o e-mail, e aí a 20ª passa batida.
 */
function frotaFalsa(array $chromes): void
{
    app()->instance(InventarioChromes::class, new class($chromes) extends InventarioChromes
    {
        public function __construct(private array $chromes) {}

        public function ler(): array
        {
            return ['gerado_em' => now()->toIso8601String(), 'atrasado' => false, 'chromes' => $this->chromes, 'vnc' => [], 'xvfb' => []];
        }
    });

    app()->instance(InventarioFrota::class, new class extends InventarioFrota
    {
        public function ler(): array
        {
            return [];
        }
    });
}

beforeEach(function () {
    Cache::forget(RpaAuditarFrotaCommand::CACHE_ASSINATURA);
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
});

it('avisa o admin no primeiro achado e NÃO repete na leitura seguinte', function () {
    frotaFalsa([['perfil' => '/tmp/perdido/perfil', 'display' => ':92', 'pid' => 1, 'desde' => now()->subDay()->toIso8601String()]]);

    $this->artisan('rpa:auditar-frota --avisar')->assertExitCode(1);
    Notification::assertSentTimes(FrotaForaDoPadraoAdmin::class, 1);

    $this->artisan('rpa:auditar-frota --avisar')->assertExitCode(1);
    Notification::assertSentTimes(FrotaForaDoPadraoAdmin::class, 1);
});

it('volta a avisar quando aparece um achado que não havia', function () {
    frotaFalsa([['perfil' => '/tmp/perdido/perfil', 'display' => ':92', 'pid' => 1, 'desde' => now()->subDay()->toIso8601String()]]);
    $this->artisan('rpa:auditar-frota --avisar');

    frotaFalsa([
        ['perfil' => '/tmp/perdido/perfil', 'display' => ':92', 'pid' => 1, 'desde' => now()->subDay()->toIso8601String()],
        ['perfil' => '/tmp/outro/perfil', 'display' => ':93', 'pid' => 2, 'desde' => now()->subDay()->toIso8601String()],
    ]);
    $this->artisan('rpa:auditar-frota --avisar');

    Notification::assertSentTimes(FrotaForaDoPadraoAdmin::class, 2);
});

it('inventário vazio não é frota limpa: os Chromes catalogados passam a faltar', function () {
    frotaFalsa([]);

    $this->artisan('rpa:auditar-frota --avisar')->assertExitCode(1);

    Notification::assertSentTimes(FrotaForaDoPadraoAdmin::class, 1);
});

it('não avisa quando a leitura anterior já cobria tudo o que existe hoje', function () {
    frotaFalsa([['perfil' => '/tmp/perdido/perfil', 'display' => ':92', 'pid' => 1, 'desde' => now()->subDay()->toIso8601String()]]);

    // Primeira leitura grava a assinatura e avisa; a segunda, idêntica, cala.
    $this->artisan('rpa:auditar-frota --avisar');
    Notification::fake();
    $this->artisan('rpa:auditar-frota --avisar')->assertExitCode(1);

    Notification::assertNothingSent();
});

it('sem --avisar não manda nada, mesmo com achado', function () {
    frotaFalsa([['perfil' => '/tmp/perdido/perfil', 'display' => ':92', 'pid' => 1, 'desde' => now()->subDay()->toIso8601String()]]);

    $this->artisan('rpa:auditar-frota')->assertExitCode(1);

    Notification::assertNothingSent();
});

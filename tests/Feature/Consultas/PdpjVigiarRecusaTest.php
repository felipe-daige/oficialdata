<?php

use App\Models\FonteChamada;
use App\Models\User;
use App\Notifications\PdpjRecusaAltaAdmin;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O PDPJ (CNJ) recusou 82% dos pedidos em 22/11/2026 e ninguém foi avisado: 75% das falhas da campanha
 * da busca nacional são dele. O aviso sai quando metade ou mais da última hora falhou.
 */
function chamadasPdpj(int $falhas, int $ok, int $minutosAtras = 10, string $provedor = 'pdpj'): void
{
    foreach ([['retry', $falhas], ['nao_encontrado', $ok]] as [$status, $n]) {
        for ($i = 0; $i < $n; $i++) {
            FonteChamada::create([
                'provedor' => $provedor, 'slug' => 'pdpj/processos/tjes', 'fonte_chave' => 'pdpj_processos_tjes',
                'status' => $status, 'code' => 200, 'duracao_ms' => 60, 'created_at' => now()->subMinutes($minutosAtras),
            ]);
        }
    }
}

beforeEach(function () {
    Cache::forget('pdpj:vigia:recusa');
    Notification::fake();
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('metade ou mais das chamadas da última hora falhou: avisa os admins uma vez por janela', function () {
    chamadasPdpj(10, 10);

    $this->artisan('pdpj:vigiar-recusa')->expectsOutputToContain('50% (10 de 20)')->assertExitCode(1);
    $this->artisan('pdpj:vigiar-recusa')->expectsOutputToContain('Aviso suprimido')->assertExitCode(1);

    Notification::assertSentToTimes($this->admin, PdpjRecusaAltaAdmin::class, 1);
});

it('não avisa sem motivo', function (int $falhas, int $ok, int $minutos, string $provedor) {
    chamadasPdpj($falhas, $ok, $minutos, $provedor);

    $this->artisan('pdpj:vigiar-recusa')->assertExitCode(0);

    Notification::assertNothingSent();
})->with([
    'abaixo da metade (23/11: 35%)' => [17, 32, 10, 'pdpj'],
    'poucas chamadas para concluir' => [9, 0, 10, 'pdpj'],
    'falhas de mais de uma hora atrás' => [20, 0, 75, 'pdpj'],
    'falhas de outro provedor' => [20, 0, 10, 'tjba_pje'],
    'nenhuma chamada' => [0, 0, 10, 'pdpj'],
]);

it('o aviso diz a taxa e os tribunais, sem travessão', function () {
    $aviso = new PdpjRecusaAltaAdmin(['total' => 20, 'falhas' => 10, 'minutos' => 60, 'tribunais' => ['TJES', 'TJPI']]);
    $email = implode(' ', array_map('strval', $aviso->toMail($this->admin)->introLines));
    $telegram = (string) $aviso->toTelegram($this->admin);

    foreach ([$email, $telegram] as $texto) {
        expect($texto)->toContain('50% (10 de 20)')->toContain('TJES, TJPI')->not->toContain('—');
    }
});

it('toda fonte do PDPJ tem três repetições automáticas: em 23/11, 30 de 48 repetições deram certo', function () {
    $mapa = (array) config('consultas.retry.auto.por_fonte');

    foreach (PdpjProcessosFonte::instancias() as $fonte) {
        expect($mapa[$fonte->chave()] ?? null)->toBe(3, $fonte->chave());
    }
});

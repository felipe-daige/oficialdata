<?php

use App\Jobs\EnviarAvisosFonteJob;
use App\Models\User;
use App\Notifications\FonteIndisponivelAdmin;
use App\Notifications\FontesAgrupadasAdmin;
use App\Services\Consultas\Saude\AvisosFonteAgrupados;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * 2026-09-28: o proxy residencial zerou e ~45 fontes caíram juntas — ~40 e-mails na queda e ~40 na
 * volta. O aviso agora passa por uma caixa e sai UM por incidente.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Cache::flush();
    Queue::fake();
    Notification::fake();
});

function itemQueda(string $chave, string $motivo = 'origem fora do ar'): array
{
    return ['chave' => $chave, 'nome' => strtoupper($chave), 'motivo' => $motivo, 'permanente' => false, 'pendencias' => 0, 'valor_retido' => 0.0];
}

it('🔴 quedas simultâneas agendam UM job e saem num e-mail só, com a lista', function () {
    Queue::fake();
    Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    $caixa = app(AvisosFonteAgrupados::class);

    $caixa->enfileirar(AvisosFonteAgrupados::SAIDA, itemQueda('cndt'));
    $caixa->enfileirar(AvisosFonteAgrupados::SAIDA, itemQueda('trt4_pje_certidoes'));
    $caixa->enfileirar(AvisosFonteAgrupados::SAIDA, itemQueda('ceat_trt_direta', 'outra causa'));

    Queue::assertPushed(EnviarAvisosFonteJob::class, 1);

    (new EnviarAvisosFonteJob(AvisosFonteAgrupados::SAIDA))->handle($caixa);

    Notification::assertSentToTimes($admin, FontesAgrupadasAdmin::class, 1);
    Notification::assertNotSentTo($admin, FonteIndisponivelAdmin::class);
    Notification::assertSentTo($admin, FontesAgrupadasAdmin::class, function (FontesAgrupadasAdmin $n) use ($admin) {
        $mail = $n->toMail($admin);

        return count($n->itens) === 3
            && $mail->subject === '[OficialData] 3 fontes saíram da venda'
            && str_contains(implode("\n", $mail->introLines), '2 × origem fora do ar');
    });
    expect($caixa->descarregar(AvisosFonteAgrupados::SAIDA))->toBe([]);
});

it('uma fonte só continua saindo no e-mail de sempre', function () {
    Queue::fake();
    Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    $caixa = app(AvisosFonteAgrupados::class);

    $caixa->enfileirar(AvisosFonteAgrupados::SAIDA, itemQueda('cndt'));
    (new EnviarAvisosFonteJob(AvisosFonteAgrupados::SAIDA))->handle($caixa);

    Notification::assertSentTo($admin, FonteIndisponivelAdmin::class);
    Notification::assertNotSentTo($admin, FontesAgrupadasAdmin::class);
});

it('depois de descarregar, a próxima queda agenda um job novo', function () {
    Queue::fake();
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
    $caixa = app(AvisosFonteAgrupados::class);

    $caixa->enfileirar(AvisosFonteAgrupados::RETORNO, ['chave' => 'a', 'nome' => 'A', 'fora_desde' => now()->toIso8601String()]);
    (new EnviarAvisosFonteJob(AvisosFonteAgrupados::RETORNO))->handle($caixa);
    $caixa->enfileirar(AvisosFonteAgrupados::RETORNO, ['chave' => 'b', 'nome' => 'B', 'fora_desde' => now()->toIso8601String()]);

    Queue::assertPushed(EnviarAvisosFonteJob::class, 2);
});

it('falha de enfileiramento das notificações preserva o lote para retry', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $caixa = app(AvisosFonteAgrupados::class);
    $caixa->enfileirar(AvisosFonteAgrupados::SAIDA, itemQueda('cndt'));
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('fila indisponível'));
    $job = new EnviarAvisosFonteJob(AvisosFonteAgrupados::SAIDA);

    expect(fn () => $job->handle($caixa))->toThrow(RuntimeException::class, 'fila indisponível');

    Notification::fake();
    $job->handle($caixa);
    $job->handle($caixa);
    Notification::assertSentToTimes($admin, FonteIndisponivelAdmin::class, 1);
});

it('ausência de admins não descarta aviso e nova configuração permite recuperação', function () {
    $caixa = app(AvisosFonteAgrupados::class);
    $caixa->enfileirar(AvisosFonteAgrupados::SAIDA, itemQueda('cndt'));
    $job = new EnviarAvisosFonteJob(AvisosFonteAgrupados::SAIDA);
    expect(fn () => $job->handle($caixa))->toThrow(RuntimeException::class);
    $job->failed(new RuntimeException('tentativas esgotadas'));
    $admin = User::factory()->create(['is_admin' => true]);
    $caixa->reagendarPendentes();
    Queue::assertPushed(EnviarAvisosFonteJob::class, 2);
    $job->handle($caixa);
    Notification::assertSentToTimes($admin, FonteIndisponivelAdmin::class, 1);
});

it('falha de dispatch não consome deduplicação e aviso pendente não expira em um dia', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $dispatcher = Mockery::mock(\Illuminate\Contracts\Bus\Dispatcher::class);
    $dispatcher->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('banco da fila fora'));
    $real = app(\Illuminate\Contracts\Bus\Dispatcher::class);
    app()->instance(\Illuminate\Contracts\Bus\Dispatcher::class, $dispatcher);
    $caixa = app(AvisosFonteAgrupados::class);
    expect(fn () => $caixa->enfileirar(AvisosFonteAgrupados::SAIDA, itemQueda('cndt')))->toThrow(RuntimeException::class);
    app()->instance(\Illuminate\Contracts\Bus\Dispatcher::class, $real);
    $this->travel(8)->days();
    $caixa->reagendarPendentes();
    Queue::assertPushed(EnviarAvisosFonteJob::class, 1);
    (new EnviarAvisosFonteJob(AvisosFonteAgrupados::SAIDA))->handle($caixa);
    Notification::assertSentToTimes($admin, FonteIndisponivelAdmin::class, 1);
});

it('repetir a mesma fonte atualiza o lote sem duplicar fonte ou job', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $caixa = app(AvisosFonteAgrupados::class);
    $caixa->enfileirar(AvisosFonteAgrupados::SAIDA, itemQueda('cndt', 'primeiro sinal'));
    $caixa->enfileirar(AvisosFonteAgrupados::SAIDA, itemQueda('cndt', 'sinal confirmado'));
    Queue::assertPushed(EnviarAvisosFonteJob::class, 1);
    (new EnviarAvisosFonteJob(AvisosFonteAgrupados::SAIDA))->handle($caixa);
    Notification::assertSentToTimes($admin, FonteIndisponivelAdmin::class, 1);
    Notification::assertSentTo($admin, FonteIndisponivelAdmin::class, fn ($n) => $n->motivo === 'sinal confirmado');
});

it('lembrete e retorno usam caixas independentes e retry não mistura tipos', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $caixa = app(AvisosFonteAgrupados::class);
    $caixa->enfileirar(AvisosFonteAgrupados::SAIDA, itemQueda('a'));
    $caixa->enfileirar(AvisosFonteAgrupados::RETORNO, ['chave' => 'b', 'nome' => 'B', 'fora_desde' => now()->toIso8601String()]);
    (new EnviarAvisosFonteJob(AvisosFonteAgrupados::SAIDA))->handle($caixa);
    Notification::assertNotSentTo($admin, \App\Notifications\FonteVoltouAdmin::class);
    (new EnviarAvisosFonteJob(AvisosFonteAgrupados::RETORNO))->handle($caixa);
    Notification::assertSentToTimes($admin, \App\Notifications\FonteVoltouAdmin::class, 1);
});

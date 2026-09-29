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

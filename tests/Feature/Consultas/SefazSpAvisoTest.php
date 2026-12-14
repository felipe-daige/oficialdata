<?php

use App\Jobs\AvisarFalhaSefazSpAdminJob;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSpFonte;
use App\Services\Consultas\Providers\SefazSpCertidaoProvider;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    foreach (AvisarFalhaSefazSpAdminJob::MOTIVOS as $m) {
        Cache::forget('aviso:sefaz-sp:'.$m);
    }
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_sp.base_url', 'http://rpa-sp.test');
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaSpFonte::GATE]);
});

it('relogin recusado avisa o admin uma vez por hora com o motivo', function () {
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response(['estado' => 'FALHA', 'codigo' => 'RELOGIN_FALHOU', 'motivo' => 'FREIO_LIMITE_DIARIO'])]);
    $provider = app(SefazSpCertidaoProvider::class);
    $provider->consultar('', ['documento' => '63112970000107']);
    $provider->consultar('', ['documento' => '63112970000107']);
    Queue::assertPushed(AvisarFalhaSefazSpAdminJob::class, 1);
    Queue::assertPushed(AvisarFalhaSefazSpAdminJob::class, fn ($j) => $j->motivo === 'RELOGIN_FALHOU' && $j->detalhe === 'FREIO_LIMITE_DIARIO');
});

it('trava de ato e robô fora do ar também avisam; negativa e fora do horário não', function () {
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::sequence()
        ->push(['estado' => 'FALHA', 'codigo' => 'RESULTADO_INDETERMINADO_SEM_REPETICAO'])
        ->push(['estado' => 'FALHA', 'codigo' => 'FORA_DO_HORARIO_ORIGEM'])
        ->push(['estado' => 'FALHA', 'codigo' => 'CONFERIR_ATO_ANTERIOR'])]);
    $provider = app(SefazSpCertidaoProvider::class);
    foreach (range(1, 3) as $_) {
        $provider->consultar('', ['documento' => '63112970000107']);
    }
    Queue::assertPushed(AvisarFalhaSefazSpAdminJob::class, 1);
    Queue::assertPushed(AvisarFalhaSefazSpAdminJob::class, fn ($j) => $j->motivo === 'TRAVA');
});

it('vigia: estado normal não avisa; fora do ar e trava avisam; gate fechado não chama nada', function () {
    Http::fake(['rpa-sp.test/sefaz-sp/estado' => Http::sequence()
        ->push(['estado' => 'AGUARDANDO_HUMANO'])
        ->push(['estado' => 'FALHA'], 500)
        ->push(['estado' => 'CONFERIR_ATO_ANTERIOR'])]);
    $this->artisan('sefaz-sp:vigiar')->assertSuccessful();
    $this->artisan('sefaz-sp:vigiar')->assertFailed();
    $this->artisan('sefaz-sp:vigiar')->assertFailed();
    Queue::assertPushed(AvisarFalhaSefazSpAdminJob::class, 2);
    Queue::assertPushed(AvisarFalhaSefazSpAdminJob::class, fn ($j) => $j->motivo === 'INALCANCAVEL');
    Queue::assertPushed(AvisarFalhaSefazSpAdminJob::class, fn ($j) => $j->motivo === 'TRAVA');
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer teste'));

    config()->set('advocacia.fontes_publicas_liberadas', []);
    Http::fake(fn () => throw new RuntimeException('não chamar'));
    $this->artisan('sefaz-sp:vigiar')->assertSuccessful();
});

it('o job manda o texto ao WhatsApp administrativo, sem travessão', function () {
    config()->set('trial.aviso_admin_whatsapp', '5567999844366');
    $whatsapp = Mockery::mock(EvolutionWhatsappService::class);
    $whatsapp->shouldReceive('enviarTexto')->once()->withArgs(fn ($n, $t) => $n === '5567999844366'
        && str_contains($t, 'login automático') && str_contains($t, 'FREIO_LIMITE_DIARIO')
        && str_contains($t, 'sem cobrança') && ! str_contains($t, '—'));
    (new AvisarFalhaSefazSpAdminJob('RELOGIN_FALHOU', 'FREIO_LIMITE_DIARIO'))->handle($whatsapp);
    foreach (['INALCANCAVEL', 'TRAVA'] as $m) {
        expect(AvisarFalhaSefazSpAdminJob::texto($m))->not->toContain('—');
    }
    expect(AvisarFalhaSefazSpAdminJob::avisar('OUTRO'))->toBeFalse();
});

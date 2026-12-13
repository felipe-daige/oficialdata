<?php

use App\Jobs\AvisarPortaAdminJob;
use App\Jobs\ProcessarPesquisaPreviaRpaJob;
use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Rpa\PesquisaPreviaService;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaDisponibilidade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/*
 * 10 a 13/12/2026: a sessão do ONR caiu, o robô não lia o saldo e a pesquisa prévia chamou isso de falta
 * de crédito; o WhatsApp do Felipe recebia "recarregue o ONR" e nada sobre a sessão.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    config()->set('rpa.token', 'tok');
    config()->set('rpa.ativo', true);
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.onr.base_url', 'http://rpa-onr:3000');
    config()->set('rpa.onr.espera_caixa_horas', 24);
    app(RpaDisponibilidade::class)->fechar();
    app(\App\Services\Rpa\SaldoOnr::class)->esquecer();
});

function osaRpa(array $sessao, array $manter = []): void
{
    $rpa = Mockery::mock(RpaClient::class)->makePartial();
    $rpa->shouldReceive('configurado')->andReturn(true);
    $rpa->shouldReceive('sessao')->andReturn(['estado' => 'SUCESSO', 'sessao' => $sessao]);
    $rpa->shouldReceive('manterSessao')->andReturn($manter);
    app()->instance(RpaClient::class, $rpa);
}

it('saldo que não dá para ler espera como saldo ilegível, sem aviso de recarga', function () {
    config()->set('rpa.onr.permitir_protocolo', true);
    config()->set('rpa.onr.cobertura_por_uf.ES.valor', 8.10);
    Http::fake(['*/onr/pnb/saldo' => Http::response(['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA'], 200)]);
    $pedido = PesquisaPreviaPedido::create(['user_id' => User::factory()->create()->id, 'conta' => 'principal',
        'idempotency_key' => (string) Str::uuid(), 'documento' => '44227304873', 'uf' => 'ES', 'finalidade' => 2,
        'valor_orcado' => 8.10, 'estado' => PesquisaPreviaPedido::ENFILEIRADO]);

    (new ProcessarPesquisaPreviaRpaJob($pedido->id))->handle(app(PesquisaPreviaService::class));

    expect($pedido->refresh()->erro['codigo'])->toBe('SALDO_ILEGIVEL')->and($pedido->estado)->toBe(PesquisaPreviaPedido::ENFILEIRADO)
        ->and(\App\Services\Consultas\Providers\RpaOnrProvider::esperandoCaixa($pedido))->toBeTrue();
    Queue::assertPushed(ProcessarPesquisaPreviaRpaJob::class, fn ($j) => $j->pedidoId === $pedido->id);
    Queue::assertNotPushed(AvisarPortaAdminJob::class);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/onr/pnb/criar'));
});

it('sessão do ONR caída vai para o WhatsApp do admin com o passo, uma vez a cada 3 h, e avisa quando volta', function () {
    osaRpa(['existe' => false]);

    $this->artisan('rpa:sessao-manter')->assertSuccessful();
    $this->artisan('rpa:sessao-manter')->assertSuccessful();
    Queue::assertPushed(AvisarPortaAdminJob::class, 1);
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($j) => str_contains($j->texto, 'sessão do ONR caiu')
        && str_contains($j->texto, 'rpa:sessao-importar') && ! str_contains($j->texto, '—'));

    $this->travelTo(now()->addHours(3)->addMinute());
    $this->artisan('rpa:sessao-manter')->assertSuccessful();
    Queue::assertPushed(AvisarPortaAdminJob::class, 2);

    osaRpa(['existe' => true], ['estado' => 'SUCESSO', 'sessao' => ['viva' => true, 'expiraEm' => now()->addHours(4)->toIso8601String()]]);
    $this->artisan('rpa:sessao-manter')->assertSuccessful();
    Queue::assertPushed(AvisarPortaAdminJob::class, fn ($j) => str_contains($j->texto, 'sessão do ONR voltou'));
});

it('sem nó do ONR configurado não há sessão a cobrar', function () {
    config()->set('rpa.onr.base_url', '');
    osaRpa(['existe' => false]);

    $this->artisan('rpa:sessao-manter')->assertSuccessful();
    Queue::assertNotPushed(AvisarPortaAdminJob::class);
});

<?php

use App\Models\ProvedorSaldo;
use App\Services\Provedores\SaldoProvedorService;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\SaldoOnr;
use Illuminate\Support\Facades\Cache;

/**
 * O saldo lido no portal do ONR é **por conta**, e este arquivo existe para que continue sendo.
 *
 * 🔴 O acidente que ele impede: são duas contas no RI Digital desde 2026-09-12 — a pessoal (com
 * saldo) e a PJ da OficialData (autenticada por e-CNPJ, com R$ 0). Enquanto a chave de cache foi
 * `rpa:onr:saldo` seca, virar a conta deixava até 60 s do saldo da conta VELHA respondendo por uma
 * sessão da conta NOVA. Sessenta segundos bastam: `SaldoOnr::comporta()` lê esse número e libera um
 * pedido pago contra saldo que não existe naquela conta — e emolumento protocolado não tem estorno.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config()->set('rpa.onr.conta', 'principal');
});

/** Um `RpaClient` que conta quantas vezes a origem foi realmente perguntada. */
function rpaComSaldo(float $saldo): object
{
    $duplo = new class($saldo) extends RpaClient
    {
        public int $leituras = 0;

        public function __construct(public float $saldo)
        {
            // De propósito sem chamar o pai: nada aqui abre socket.
        }

        public function saldo(?int $timeout = null): array
        {
            $this->leituras++;

            return ['estado' => 'SUCESSO', 'saldo' => $this->saldo];
        }
    };

    app()->instance(RpaClient::class, $duplo);

    return $duplo;
}

it('a chave do cache carrega a conta — duas contas, dois números', function () {
    rpaComSaldo(97.74);
    $saldo = app(SaldoOnr::class);

    expect($saldo->chaveCache())->toBe('rpa:onr:saldo:principal');

    config()->set('rpa.onr.conta', 'pj-a1');

    expect($saldo->chaveCache())->toBe('rpa:onr:saldo:pj-a1');
});

it('o saldo lido na conta velha NÃO responde pela conta nova', function () {
    $rpa = rpaComSaldo(97.74);
    $saldo = app(SaldoOnr::class);

    expect($saldo->noPortal())->toBe(97.74);
    expect($rpa->leituras)->toBe(1);

    // Segunda leitura na mesma conta: vem do cache, sem tocar na origem (cada leitura é browser).
    expect($saldo->noPortal())->toBe(97.74);
    expect($rpa->leituras)->toBe(1);

    // A virada. A conta PJ tem R$ 0 — se o cache da outra vazasse, o gate liberaria pedido pago.
    config()->set('rpa.onr.conta', 'pj-a1');
    $rpa->saldo = 0.0;

    expect($saldo->noPortal())->toBe(0.0);
    expect($rpa->leituras)->toBe(2);
});

it('`comporta()` recusa na conta zerada mesmo com a conta velha cheia no cache', function () {
    $rpa = rpaComSaldo(97.74);
    $saldo = app(SaldoOnr::class);

    expect($saldo->comporta(25.00))->toBeTrue();

    config()->set('rpa.onr.conta', 'pj-a1');
    $rpa->saldo = 0.0;

    expect($saldo->comporta(25.00))->toBeFalse();
});

it('esquecer() limpa a conta corrente, e só ela', function () {
    $rpa = rpaComSaldo(97.74);
    $saldo = app(SaldoOnr::class);

    $saldo->noPortal();
    expect(Cache::get('rpa:onr:saldo:principal'))->toBe(97.74);

    config()->set('rpa.onr.conta', 'pj-a1');
    $rpa->saldo = 0.0;
    $saldo->noPortal();

    $saldo->esquecer();

    expect(Cache::get('rpa:onr:saldo:pj-a1'))->toBeNull()
        ->and(Cache::get('rpa:onr:saldo:principal'))->toBe(97.74);
});

it('o painel de provedores lê o cache da conta CORRENTE, não uma string fixa', function () {
    $rpa = rpaComSaldo(97.74);
    app(SaldoOnr::class)->noPortal();

    ProvedorSaldo::create([
        'provedor' => SaldoProvedorService::RIDIGITAL,
        'saldo_reais' => 81.30,
        'tipo' => ProvedorSaldo::TIPO_CONFERENCIA,
        'referencia_em' => now()->subDay(),
    ]);

    $situacao = app(SaldoProvedorService::class)->situacao(SaldoProvedorService::RIDIGITAL);

    expect($situacao['saldo'])->toBe(97.74)
        ->and($situacao['origem'])->toBe(SaldoProvedorService::ORIGEM_LIDO);

    // Virou a conta: o número da outra some da tela em vez de ser apresentado como leitura desta.
    config()->set('rpa.onr.conta', 'pj-a1');

    $situacao = app(SaldoProvedorService::class)->situacao(SaldoProvedorService::RIDIGITAL);

    expect($situacao['origem'])->toBe(SaldoProvedorService::ORIGEM_DERIVADO)
        ->and($situacao['saldo'])->toBe(81.30);
});

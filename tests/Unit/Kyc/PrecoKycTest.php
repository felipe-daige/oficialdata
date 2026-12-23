<?php

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Support\Kyc\ComposicaoKycEmpresa;
use App\Support\Kyc\PrecoKyc;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-23 15:00:00');
    // Custos de produção (PGFN em base própria, CNDT pelo robô), independentes do `.env` do runner.
    config()->set('advocacia.custo_proprio.pgfn_devedores', 0.0);
    config()->set('advocacia.custo_proprio.cndt', 0.06);

    $this->dono = User::factory()->create();
    $this->conta = Account::firstOrCreate(['owner_user_id' => $this->dono->id], ['nome' => 'Lojista']);
});

afterEach(fn () => Carbon::setTestNow());

function lotesKyc(User $dono, int $quantidade, ?array $partes = null, ?string $criadoEm = null, int $cnpjs = 1): void
{
    $resumo = json_encode(['kyc' => ['partes' => $partes ?? ['processos', 'cobrancas', 'trabalhista', 'dividas']]]);
    $criadoEm ??= now()->toDateTimeString();

    DB::table((new ConsultaLote)->getTable())->insert(array_fill(0, $quantidade, [
        'user_id' => $dono->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => $cnpjs,
        'resultado_resumo' => $resumo,
        'created_at' => $criadoEm,
        'updated_at' => $criadoEm,
    ]));
}

it('cobra o pacote pela faixa marginal do mês', function (int $feitos, float $preco) {
    if ($feitos > 0) {
        lotesKyc($this->dono, $feitos);
    }

    expect(app(PrecoKyc::class)->cotar($this->conta))->toBe($preco);
})->with([[0, 2.90], [99, 2.90], [100, 2.40], [499, 2.40], [500, 1.90]]);

it('trata as quatro partes pagas pedidas uma a uma como pacote', function () {
    expect(app(PrecoKyc::class)->cotar($this->conta, ['dividas', 'trabalhista', 'cobrancas', 'processos']))->toBe(2.90);
});

it('só conta pacote KYC completo da própria conta', function () {
    lotesKyc($this->dono, 100, ['processos']);
    lotesKyc(User::factory()->create(), 100);
    DB::table((new ConsultaLote)->getTable())->insert([
        'user_id' => $this->dono->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(app(PrecoKyc::class)->cotar($this->conta))->toBe(2.90);
});

it('zera a faixa na virada do mês em São Paulo', function () {
    lotesKyc($this->dono, 100, criadoEm: '2026-12-31 12:00:00');

    Carbon::setTestNow('2027-01-01 02:59:00');
    expect(app(PrecoKyc::class)->cotar($this->conta))->toBe(2.40);

    Carbon::setTestNow('2027-01-01 03:00:00');
    expect(app(PrecoKyc::class)->cotar($this->conta))->toBe(2.90);
});

it('soma as partes na seleção parcial, sem faixa', function () {
    lotesKyc($this->dono, 500);

    expect(app(PrecoKyc::class)->cotar($this->conta, ['processos']))->toBe(1.90)
        ->and(app(PrecoKyc::class)->cotar($this->conta, ['trabalhista', 'dividas']))->toBe(0.80);
});

it('não cobra da seleção parcial mais que o pacote da faixa', function (int $feitos, float $preco) {
    if ($feitos > 0) {
        lotesKyc($this->dono, $feitos);
    }
    $partes = ['processos', 'cobrancas', 'trabalhista'];
    $precos = app(PrecoKyc::class)->precosPorFonte($this->conta, $partes);

    expect(app(PrecoKyc::class)->cotar($this->conta, $partes))->toBe($preco)
        ->and(round(array_sum($precos), 4))->toBe($preco)
        ->and(app(PrecoKyc::class)->cotarQuantidade($this->conta, $partes, 3))->toBe([$preco, $preco, $preco]);
})->with([[0, 2.90], [100, 2.40]]);

it('avança a faixa dentro do próprio lote', function () {
    lotesKyc($this->dono, 95);

    expect(app(PrecoKyc::class)->cotarQuantidade($this->conta, [], 10))
        ->toBe([...array_fill(0, 5, 2.90), ...array_fill(0, 5, 2.40)]);
});

it('passa pelas três faixas num lote grande', function () {
    expect(app(PrecoKyc::class)->cotarQuantidade($this->conta, [], 600))
        ->toBe([...array_fill(0, 100, 2.90), ...array_fill(0, 400, 2.40), ...array_fill(0, 100, 1.90)]);
});

it('conta os CNPJs do lote, não o lote', function () {
    lotesKyc($this->dono, 1, cnpjs: 500);

    expect(app(PrecoKyc::class)->cotar($this->conta))->toBe(1.90);
});

it('devolve o preço por fonte: cada parte fecha no próprio preço', function () {
    $partes = ['processos', 'trabalhista'];
    $precos = app(PrecoKyc::class)->precosPorFonte($this->conta, $partes);
    $pdpj = array_filter($precos, fn (string $c) => ComposicaoKycEmpresa::blocoDe($c) === 'processos', ARRAY_FILTER_USE_KEY);

    expect(array_keys($precos))->toBe(ComposicaoKycEmpresa::fontes($partes))
        ->and($precos['cndt'])->toBe(0.50)
        ->and($precos['cadastro'])->toBe(0.0)
        ->and(round(array_sum($pdpj), 4))->toBe(1.90);
});

it('rateia o pacote por fonte pelos pesos', function () {
    expect(app(PrecoKyc::class)->precosPorFonte($this->conta))
        ->toBe(ComposicaoKycEmpresa::ratear(2.90, ComposicaoKycEmpresa::fontes()));
});

it('sobe a parte ao piso quando o custo passa do preço', function () {
    config()->set('advocacia.custo_proprio.pgfn_devedores', 1.00);

    // (1,00 + 0,10) / 0,85, arredondado para cima.
    expect(app(PrecoKyc::class)->cotar($this->conta, ['dividas']))->toBe(1.30);
});

it('recusa parte desconhecida', function () {
    expect(fn () => app(PrecoKyc::class)->cotar($this->conta, ['protestos']))->toThrow(InvalidArgumentException::class);
});

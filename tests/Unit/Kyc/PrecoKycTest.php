<?php

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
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

/** Lotes de KYC já feitos no mês, com `kyc.pacotes` como o executor grava. */
function lotesKyc(User $dono, int $quantidade, ?array $partes = null, ?string $criadoEm = null, int $cnpjs = 1, ?int $pacotes = null, string $status = ConsultaLote::STATUS_CONCLUIDO): void
{
    $partes ??= ['processos', 'cobrancas', 'trabalhista', 'dividas'];
    $completo = array_diff(ComposicaoKycEmpresa::PARTES_PAGAS, $partes) === [];
    $resumo = json_encode(['kyc' => ['partes' => $partes, 'pacotes' => $pacotes ?? ($completo ? $cnpjs : 0)]]);
    $criadoEm ??= now()->toDateTimeString();

    DB::table((new ConsultaLote)->getTable())->insert(array_fill(0, $quantidade, [
        'user_id' => $dono->id,
        'status' => $status,
        'total_participantes' => $cnpjs,
        'creditos_cobrados' => round(2.90 * $cnpjs, 2),
        'resultado_resumo' => $resumo,
        'created_at' => $criadoEm,
        'updated_at' => $criadoEm,
    ]));
}

/** A linha de um CNPJ na matriz: as fontes das partes, menos as que estão fora do ar. */
function linhaKyc(array $partes = [], array $fora = []): array
{
    return array_values(array_diff(ComposicaoKycEmpresa::fontes($partes), $fora));
}

/** @return array<string, float> parte => soma das fontes dela */
function porParteKyc(array $precos): array
{
    $partes = [];
    foreach ($precos as $chave => $valor) {
        $bloco = ComposicaoKycEmpresa::blocoDe($chave);
        $partes[$bloco] = round(($partes[$bloco] ?? 0) + $valor, 4);
    }

    return $partes;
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

it('conta os pacotes da equipe inteira, não só os do dono', function () {
    $membro = User::factory()->create();
    AccountMember::create([
        'account_id' => $this->conta->id, 'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_OPERADOR, 'entrou_em' => now(),
    ]);
    lotesKyc($this->dono, 1, cnpjs: 60);
    lotesKyc($membro, 1, cnpjs: 40);

    expect(app(PrecoKyc::class)->cotar($this->conta))->toBe(2.40);
});

it('lote em erro, lote estornado por inteiro e CNPJ sem o pacote inteiro não contam', function () {
    lotesKyc($this->dono, 1, cnpjs: 98);
    lotesKyc($this->dono, 1, cnpjs: 5, status: ConsultaLote::STATUS_ERRO);
    // Uma parte fora do ar no aceite: 5 CNPJs, nenhum com o pacote inteiro.
    lotesKyc($this->dono, 1, cnpjs: 5, pacotes: 0);
    lotesKyc($this->dono, 2, cnpjs: 1);
    [$parcial, $estornado] = ConsultaLote::where('total_participantes', 1)->orderBy('id')->pluck('id')->all();
    foreach ([$parcial => 1.00, $estornado => 2.90] as $loteId => $valor) {
        SaldoTransacao::create([
            'user_id' => $this->dono->id, 'amount' => $valor, 'balance_after' => $valor, 'type' => 'consulta_refund',
            'source_type' => ConsultaLote::class, 'source_id' => $loteId,
        ]);
    }

    // 98 + o estornado em parte: 99 pacotes, ainda na primeira faixa.
    expect(app(PrecoKyc::class)->cotar($this->conta))->toBe(2.90);

    SaldoTransacao::where('source_id', $estornado)->update(['amount' => 1.00]);
    expect(app(PrecoKyc::class)->cotar($this->conta))->toBe(2.40);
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
    $precos = app(PrecoKyc::class)->precificar($this->conta, $partes, array_fill(0, 3, linhaKyc($partes)));

    expect(app(PrecoKyc::class)->cotar($this->conta, $partes))->toBe($preco)
        ->and(round(array_sum($precos[0]['precos']), 4))->toBe($preco)
        ->and(array_column($precos, 'total'))->toBe([$preco, $preco, $preco])
        ->and(array_column($precos, 'pacote'))->toBe([false, false, false]);
})->with([[0, 2.90], [100, 2.40]]);

it('avança a faixa dentro do próprio lote', function () {
    lotesKyc($this->dono, 95);

    expect(array_column(app(PrecoKyc::class)->precificar($this->conta, [], array_fill(0, 10, linhaKyc())), 'total'))
        ->toBe([...array_fill(0, 5, 2.90), ...array_fill(0, 5, 2.40)]);
});

it('passa pelas três faixas num lote grande', function () {
    expect(array_column(app(PrecoKyc::class)->precificar($this->conta, [], array_fill(0, 600, linhaKyc())), 'total'))
        ->toBe([...array_fill(0, 100, 2.90), ...array_fill(0, 400, 2.40), ...array_fill(0, 100, 1.90)]);
});

it('pacote com uma parte fora do ar não avança a faixa nem conta como pacote', function () {
    lotesKyc($this->dono, 99);
    $semCobrancas = linhaKyc(fora: ['quod_restritivo_acoes']);

    $precos = app(PrecoKyc::class)->precificar($this->conta, [], [$semCobrancas, $semCobrancas, linhaKyc(), linhaKyc()]);

    expect(array_column($precos, 'pacote'))->toBe([false, false, true, true])
        ->and(array_column($precos, 'total'))->toBe([1.73, 1.73, 2.90, 2.40]);
});

it('conta os CNPJs do lote, não o lote', function () {
    lotesKyc($this->dono, 1, cnpjs: 500);

    expect(app(PrecoKyc::class)->cotar($this->conta))->toBe(1.90);
});

it('devolve o preço por fonte: cada parte fecha no próprio preço', function () {
    $partes = ['processos', 'trabalhista'];
    $precos = app(PrecoKyc::class)->precificar($this->conta, $partes, [linhaKyc($partes)])[0]['precos'];

    expect(array_keys($precos))->toBe(ComposicaoKycEmpresa::fontes($partes))
        ->and($precos['cndt'])->toBe(0.50)
        ->and($precos['cadastro'])->toBe(0.0)
        ->and(porParteKyc($precos)['processos'])->toBe(1.90);
});

it('rateia o pacote pelos pesos, com cobranças no piso do bureau', function () {
    $precos = app(PrecoKyc::class)->precificar($this->conta, [], [linhaKyc()])[0];

    // 40% de 2,90 = 1,16, abaixo do piso da Quod: (0,89 + 0,10) / 0,85 = 1,17. O centavo sai dos processos.
    expect(porParteKyc($precos['precos']))->toBe(['cadastro' => 0.0, 'dividas' => 0.29, 'cobrancas' => 1.17, 'trabalhista' => 0.435, 'processos' => 1.005])
        ->and($precos['total'])->toBe(2.90);
});

it('na faixa de 1,90 nenhuma parte fica abaixo do piso, e a diferença sai dos processos', function () {
    lotesKyc($this->dono, 1, cnpjs: 500);
    $preco = app(PrecoKyc::class);

    $pacote = $preco->precificar($this->conta, [], [linhaKyc()])[0];
    // Sem processos nem CNDT no ar, cobranças e dívida ativa seguem acima do custo com impostos.
    $semProcessosNemCndt = $preco->precificar($this->conta, [], [linhaKyc(fora: ['cndt', ...PdpjProcessosFonte::chaves()])])[0];

    expect(porParteKyc($pacote['precos']))->toBe(['cadastro' => 0.0, 'dividas' => 0.19, 'cobrancas' => 1.17, 'trabalhista' => 0.285, 'processos' => 0.255])
        ->and($pacote['total'])->toBe(1.90)
        ->and(porParteKyc($semProcessosNemCndt['precos']))->toBe(['cadastro' => 0.0, 'dividas' => 0.19, 'cobrancas' => 1.17])
        ->and($semProcessosNemCndt['total'])->toBe(1.36);
});

it('pisos acima da faixa: o preço é a soma dos pisos', function () {
    config()->set('api.kyc_empresa.preco', 1.00);

    $precos = app(PrecoKyc::class)->precificar($this->conta, [], [linhaKyc()])[0];

    expect(porParteKyc($precos['precos']))->toBe(['cadastro' => 0.0, 'dividas' => 0.12, 'cobrancas' => 1.17, 'trabalhista' => 0.19, 'processos' => 0.12])
        ->and($precos['total'])->toBe(1.60);
});

it('tribunal fora do ar: as fontes que ficam somam o total do CNPJ ao centavo', function () {
    $tribunal = PdpjProcessosFonte::chaves()[1];

    $precos = app(PrecoKyc::class)->precificar($this->conta, [], [linhaKyc(fora: [$tribunal])])[0];

    expect($precos['precos'])->not->toHaveKey($tribunal)
        ->and($precos['total'])->toBe(2.87)
        ->and((int) round(array_sum($precos['precos']) * 10000))->toBe(28700);
});

it('sobe a parte ao piso quando o custo passa do preço', function () {
    config()->set('advocacia.custo_proprio.pgfn_devedores', 1.00);

    // (1,00 + 0,10) / 0,85, arredondado para cima.
    expect(app(PrecoKyc::class)->cotar($this->conta, ['dividas']))->toBe(1.30);
});

it('recusa parte desconhecida', function () {
    expect(fn () => app(PrecoKyc::class)->cotar($this->conta, ['protestos']))->toThrow(InvalidArgumentException::class);
});

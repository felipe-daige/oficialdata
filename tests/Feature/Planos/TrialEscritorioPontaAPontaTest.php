<?php

/**
 * O trial manual de ponta a ponta, pelo caminho que cobra de verdade (`ExecutarLoteAvulsoService`):
 * pedido, aprovação, cota do dia, excedente, virada do dia, fontes fora da cota, trava do primeiro
 * depósito e fim do trial. A conta é a de um advogado de Alagoas no Gratuito, com saldo zero.
 */

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Comercial\BonusQualificacaoService;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\Exceptions\SaldoInsuficiente;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\Consultas\FranquiaCota;
use App\Services\SaldoService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

const TJAL_OS_DOIS_GRAUS = ['tjal_esaj_primeiro_grau', 'tjal_esaj_segundo_grau'];

beforeEach(function () {
    Bus::fake();
    Queue::fake();
    Http::preventStrayRequests();
    // Estado de produção que a suíte desliga por padrão: robôs, revendas, preço único da busca e a
    // trava do primeiro depósito (lida do arquivo, não de uma lista à mão).
    ligarRpaTeste();
    ligarRevendasTeste();
    config()->set('advocacia.busca_processual.preco_unico', true);
    config()->set('advocacia.fontes_publicas_liberadas', [...(array) config('advocacia.fontes_publicas_liberadas', []), 'protestos']);
    // CNDT sai por robô nosso (custo R$ 0); pela revenda passaria do teto de custo da cota.
    config()->set('consultas.cndt_provider', 'rpa_cndt');
    // Em produção o CPF destas fontes é liberado por `ADVOCACIA_FONTES_PF_LIBERADAS`.
    config()->set('advocacia.fontes_pf_liberadas', array_values(array_unique([
        ...(array) config('advocacia.fontes_pf_liberadas', []), 'cndt', 'ceat_trt',
    ])));
    config()->set('advocacia.fontes_exigem_deposito', (require config_path('advocacia.php'))['fontes_exigem_deposito']);
    // 10h de São Paulo: longe da virada, para o dia da cota não depender da hora da suíte.
    $this->travelTo(Carbon::parse('2026-12-16 10:00', 'America/Sao_Paulo'));
});

function contaTrialPonta(): User
{
    (new \Database\Seeders\SubscriptionPlanSeeder)->run();
    $user = User::factory()->create(['email_verified_at' => now(), 'trial_used' => false]);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Advogado AL']);

    return $user->fresh();
}

function aprovarTrialPonta(User $user): User
{
    $servico = app(BonusQualificacaoService::class);
    $servico->concluir($servico->enviar($user, []), User::factory()->create(['is_admin' => true]));

    return $user->fresh();
}

/** @param list<string> $fontes */
function consultarTrialPonta(User $user, array $fontes, int $alvos = 1): array
{
    static $seq = 0;
    $lista = [];
    for ($i = 0; $i < $alvos; $i++) {
        $cpf = cpfTrialPonta(++$seq);
        $p = Participante::create([
            'user_id' => $user->id, 'cliente_id' => donoTeste($user->id), 'documento' => $cpf,
            'tipo_documento' => 'PF', 'razao_social' => 'PESSOA DE TESTE '.$seq,
        ]);
        $lista[] = ['tipo' => 'participante', 'id' => $p->id, 'tipo_pessoa' => 'PF', 'documento' => $cpf,
            'cpf' => $cpf, 'nome' => 'PESSOA DE TESTE '.$seq, 'uf' => 'AL'];
    }
    $matriz = app(AplicabilidadeMatriz::class)->montar($fontes, $lista, Modo::EXECUCAO);

    return app(ExecutarLoteAvulsoService::class)->executar($user->fresh(), $matriz, ['tab_id' => 'ponta-'.$seq]);
}

function cpfTrialPonta(int $n): string
{
    $base = str_pad((string) (100000000 + $n), 9, '0', STR_PAD_LEFT);
    foreach ([10, 11] as $peso) {
        $soma = 0;
        for ($i = 0; $i < strlen($base); $i++) {
            $soma += (int) $base[$i] * ($peso - $i);
        }
        $base .= (string) (($soma * 10) % 11 % 10);
    }

    return $base;
}

function restanteTrialPonta(User $user, string $eixo = 'consultas'): int
{
    return app(FranquiaCota::class)->restante($user->fresh(), $eixo);
}

function saldoTrialPonta(User $user): float
{
    return (float) app(SaldoService::class)->getBalance($user->fresh());
}

test('antes do trial, sem saldo, a busca no TJAL é recusada; aprovado, sai a R$ 0 e gasta 1 das 75', function () {
    $user = contaTrialPonta();
    expect(fn () => consultarTrialPonta($user, TJAL_OS_DOIS_GRAUS))->toThrow(SaldoInsuficiente::class);

    $user = aprovarTrialPonta($user);
    expect(restanteTrialPonta($user))->toBe(75);

    $r = consultarTrialPonta($user, TJAL_OS_DOIS_GRAUS);

    // Os dois graus do mesmo CPF são UMA busca.
    expect($r['custo_total'])->toBe(0.0)
        ->and(restanteTrialPonta($user))->toBe(74)
        ->and(saldoTrialPonta($user))->toBe(0.0);
});

test('certidões e CEAT gastam 1 cada; a 76ª do dia é recusada sem saldo e custa R$ 0,50 com saldo', function () {
    $user = aprovarTrialPonta(contaTrialPonta());
    $r = consultarTrialPonta($user, ['cndt', 'ceat_trt'], alvos: 5);
    expect($r['custo_total'])->toBe(0.0)->and(restanteTrialPonta($user))->toBe(65);

    consultarTrialPonta($user, ['cndt'], alvos: 65);
    expect(restanteTrialPonta($user))->toBe(0)
        ->and(saldoTrialPonta($user))->toBe(0.0)
        ->and(fn () => consultarTrialPonta($user, ['cndt']))->toThrow(SaldoInsuficiente::class);

    app(SaldoService::class)->add($user->fresh(), 10, 'purchase', 'Depósito de teste');
    expect(consultarTrialPonta($user, ['cndt'])['custo_total'])->toBe(0.5)
        ->and(consultarTrialPonta($user, TJAL_OS_DOIS_GRAUS)['custo_total'])->toBe(0.5)
        ->and(saldoTrialPonta($user))->toBe(9.0);
});

test('a cota volta a 75 à meia-noite de São Paulo e o que sobrou não acumula', function () {
    $user = aprovarTrialPonta(contaTrialPonta());
    consultarTrialPonta($user, ['cndt'], alvos: 10);
    $this->travelTo(Carbon::parse('2026-12-16 23:59:30', 'America/Sao_Paulo'));
    expect(restanteTrialPonta($user))->toBe(65);
    $this->travelTo(Carbon::parse('2026-12-17 00:00:30', 'America/Sao_Paulo'));
    expect(restanteTrialPonta($user))->toBe(75);
});

test('protesto no trial sai da cota especial: R$ 0, 1 das 75 do Escritório, sem gastar a do dia', function () {
    $user = aprovarTrialPonta(contaTrialPonta());
    app(SaldoService::class)->add($user->fresh(), 50, 'purchase', 'Depósito de teste');

    $r = consultarTrialPonta($user, ['protestos']);

    expect($r['custo_total'])->toBe(0.0)
        ->and(restanteTrialPonta($user))->toBe(75)
        ->and(restanteTrialPonta($user, 'especiais'))->toBe(74);
});

test('sem nenhum depósito, o trial recusa protestos e cartório; o primeiro depósito abre', function (string $fonte) {
    $user = aprovarTrialPonta(contaTrialPonta());
    expect(\App\Support\Consultas\ExigeDeposito::bloqueada($fonte, $user->id))->toBeTrue();

    app(SaldoService::class)->add($user->fresh(), 20, 'purchase', 'Depósito de teste');
    expect(SaldoTransacao::where('user_id', $user->id)->where('type', 'purchase')->exists())->toBeTrue()
        ->and(\App\Support\Consultas\ExigeDeposito::bloqueada($fonte, $user->id))->toBeFalse();
})->with(['protestos', 'credito_score_pf', 'pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao']);

test('cartório: 3 atos por dia só pelo emolumento, o 4º leva a taxa do Escritório', function () {
    $user = aprovarTrialPonta(contaTrialPonta());
    app(SaldoService::class)->add($user->fresh(), 500, 'purchase', 'Depósito de teste');
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(23.08);
    $alvo = ['user_id' => $user->id, 'imovel_matricula' => '21916', 'imovel_cartorio' => '1', 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP'];
    $cota = app(FranquiaCota::class);

    $celulas = array_map(fn ($i) => ['alvo' => "participante:$i", 'fonte' => 'registradores_matricula'], range(1, 4));
    expect(array_values($cota->alocar($user->fresh(), $celulas)))->toBe([true, true, true, false])
        ->and(\App\Support\Consultas\PrecoOnr::taxaNaCota('registradores_matricula', $user->fresh()))->toBe(0.0);

    $cota->reservar($user->fresh(), 0, array_slice($celulas, 0, 3));
    $catalogo = app(CatalogoFontesAvulsas::class);
    $fora = $catalogo->precoDe('registradores_matricula', $alvo, $user->id);
    $dentro = $catalogo->precoDe('registradores_matricula', $alvo + ['_cota_onr' => ['registradores_matricula'], '_cota_onr_taxa' => ['registradores_matricula' => 0.0]], $user->id);

    expect(restanteTrialPonta($user, 'cartorio'))->toBe(0)
        // O cartório tem cota própria: as 75 consultas seguem inteiras.
        ->and(restanteTrialPonta($user))->toBe(75)
        ->and($dentro)->toBe(23.08)
        ->and(round($fora - $dentro, 2))->toBe(3.9);
});

test('no oitavo dia a conta volta ao Gratuito: sem cota, sem cobrança recorrente', function () {
    $user = aprovarTrialPonta(contaTrialPonta());
    consultarTrialPonta($user, ['cndt']);
    $this->travelTo($user->trial_expires_at->copy()->addSecond());

    expect(restanteTrialPonta($user))->toBe(0)
        ->and(fn () => consultarTrialPonta($user, ['cndt']))->toThrow(SaldoInsuficiente::class)
        ->and($user->fresh()->subscription)->toBeNull()
        ->and(SaldoTransacao::where('user_id', $user->id)->count())->toBe(0)
        ->and(FranquiaConsumoRegistro::count())->toBe(1);
});

test('TJAL nos dois graus e TRF5 no mesmo pedido: 1 unidade e nada cobrado', function () {
    $user = aprovarTrialPonta(contaTrialPonta());
    app(SaldoService::class)->add($user->fresh(), 50, 'purchase', 'Depósito de teste');

    $r = consultarTrialPonta($user, [...TJAL_OS_DOIS_GRAUS, 'trf5_pje_segundo_grau']);

    expect($r['custo_total'])->toBe(0.0)->and(restanteTrialPonta($user))->toBe(74);
});

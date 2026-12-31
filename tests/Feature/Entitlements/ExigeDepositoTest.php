<?php

use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\Fontes\Advocacia\ProtestosFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Support\Consultas\ExigeDeposito;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

// Cenprot Nacional e a cadeia do RI Digital (pesquisa prévia, matrícula, inteiro teor) só abrem
// depois do primeiro depósito ou com assinatura paga — decisão de 2026-09-28. Trial, bônus e
// crédito manual não liberam: emolumento e Cenprot saem da nossa conta PJ.

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake();
    $this->seed(SubscriptionPlanSeeder::class);
    config([
        'consultas.directdata_ativo' => true,
        'consultas.providers.directdata.token' => 'teste',
        'consultas.sollos_ativo' => true,
        'consultas.providers.sollos.token' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['protestos'],
        'advocacia.fontes_em_manutencao' => [],
        'advocacia.fontes_exigem_deposito' => ['protestos', 'pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'],
        'advocacia.fontes_dispensa_deposito_por_conta' => [],
    ]);
    $this->user = User::factory()->create([
        'trial_used' => true,
        'trial_started_at' => now(),
        'trial_expires_at' => now()->addDays(30),
        'trial_credits_remaining' => 20,
        'credits' => 20,
    ]);
});

function depositar(User $user, string $tipo = 'purchase'): void
{
    SaldoTransacao::create(['user_id' => $user->id, 'type' => $tipo, 'amount' => 100, 'balance_after' => 120]);
}

dataset('fontes_com_deposito', [
    'protestos' => ['protestos', ProtestosFonte::class],
    'pesquisa_previa_bens' => ['pesquisa_previa_bens', PesquisaPreviaBensFonte::class],
    'registradores_matricula' => ['registradores_matricula', RegistradoresMatriculaFonte::class],
    'registradores_certidao' => ['registradores_certidao', RegistradoresCertidaoFonte::class],
]);

it('bloqueia sem depósito e libera no primeiro depósito', function (string $chave, string $classe) {
    $fonte = app($classe);
    expect(ExigeDeposito::bloqueada($chave, $this->user->id))->toBeTrue()
        ->and($fonte->aplicavelPara(['user_id' => $this->user->id]))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['user_id' => $this->user->id]))->toBe(ExigeDeposito::MOTIVO);

    depositar($this->user);

    expect(ExigeDeposito::bloqueada($chave, $this->user->id))->toBeFalse();
})->with('fontes_com_deposito');

it('recusa orçamento sem depósito, inclusive pela API, sem débito nem chamada externa', function (string $chave, string $classe, string $canal) {
    try {
        app(CatalogoFontesAvulsas::class)->precificar([$chave], $this->user->id, ['canal' => $canal]);
        $this->fail('Deveria rejeitar a fonte');
    } catch (ValidationException $e) {
        expect($e->errors()['fontes'])->toContain(ExigeDeposito::MOTIVO);
    }
    expect($this->user->fresh()->credits)->toBe(20.0);
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
})->with('fontes_com_deposito')->with(['web', 'api']);

it('mostra Cenprot Nacional indisponível na vitrine até o depósito', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $fonte = collect($catalogo->grupos(null, $this->user->id))->pluck('fontes')->flatten(1)->firstWhere('chave', 'protestos');
    expect($fonte['selecionavel'])->toBeFalse()
        ->and($fonte['estado'])->toBe('indisponivel')
        ->and($fonte['motivo_manutencao'])->toBe(ExigeDeposito::MOTIVO)
        ->and($catalogo->chavesDisponiveis(userId: $this->user->id))->not->toContain('protestos');

    depositar($this->user);

    expect(app(CatalogoFontesAvulsas::class)->chavesDisponiveis(userId: $this->user->id))->toContain('protestos');
});

it('não libera com bônus de trial nem crédito manual — e fim do trial não libera', function () {
    depositar($this->user, 'trial_bonus');
    depositar($this->user, 'manual_add');
    expect(ExigeDeposito::bloqueada('registradores_matricula', $this->user->id))->toBeTrue();

    $this->travelTo($this->user->trial_expires_at);
    // Gratuito com saldo de bônus segue travado; sem saldo nenhum abre (Pix da primeira consulta).
    $gratuito = User::factory()->create(['credits' => 10]);
    expect(ExigeDeposito::bloqueada('protestos', $this->user->id))->toBeTrue()
        ->and(ExigeDeposito::bloqueada('protestos', $gratuito->id))->toBeTrue();
});

it('conta sem saldo e sem deposito fica liberada: so consulta pagando o Pix da primeira consulta', function () {
    $semSaldo = User::factory()->create(['credits' => 0]);
    $comBonus = User::factory()->create(['credits' => 15]);

    expect(ExigeDeposito::bloqueada('registradores_matricula', $semSaldo->id))->toBeFalse()
        ->and(ExigeDeposito::bloqueada('protestos', $semSaldo->id))->toBeFalse()
        ->and(ExigeDeposito::bloqueada('registradores_matricula', $comBonus->id))->toBeTrue();
});

it('trial ativo com saldo zero segue travado: a cota do trial pagaria a fonte sem deposito', function () {
    $trial = User::factory()->create(['credits' => 0, 'trial_used' => true, 'trial_expires_at' => now()->addDays(7)]);

    expect(ExigeDeposito::bloqueada('protestos', $trial->id))->toBeTrue()
        ->and(ExigeDeposito::bloqueada('registradores_matricula', $trial->id))->toBeTrue();

    $this->travelTo(now()->addDays(8));
    expect(ExigeDeposito::bloqueada('protestos', $trial->fresh()->id))->toBeFalse();
});

it('assinatura paga libera sem depósito', function () {
    assinarPlanoTeste($this->user, 'escritorio');
    expect(ExigeDeposito::bloqueada('registradores_certidao', $this->user->id))->toBeFalse()
        ->and(ExigeDeposito::bloqueada('protestos', $this->user->id))->toBeFalse();
});

it('o depósito do dono libera o membro da conta', function () {
    $conta = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($this->user)->account;
    $membro = User::factory()->create();
    \App\Models\AccountMember::create([
        'account_id' => $conta->id, 'user_id' => $membro->id, 'papel' => 'operador',
    ]);
    expect(ExigeDeposito::bloqueada('protestos', $membro->id))->toBeTrue();

    depositar($this->user);

    expect(ExigeDeposito::bloqueada('protestos', $membro->id))->toBeFalse();
});

it('não toca fonte fora da lista', function () {
    expect(ExigeDeposito::bloqueada('cadastro', $this->user->id))->toBeFalse();
});

it('dispensa somente as fontes da conta autorizada, sem depósito ou mudança comercial', function () {
    $outra = User::factory()->create(['credits' => 20]);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($outra);
    $conta = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($this->user)->account;
    config(['advocacia.fontes_dispensa_deposito_por_conta' => [
        $conta->id => ['pesquisa_previa_bens', 'registradores_matricula'],
    ]]);

    foreach (['pesquisa_previa_bens', 'registradores_matricula'] as $chave) {
        expect(ExigeDeposito::bloqueada($chave, $this->user->id))->toBeFalse()
            ->and(ExigeDeposito::bloqueada($chave, $outra->id))->toBeTrue();
    }
    expect(ExigeDeposito::bloqueada('registradores_certidao', $this->user->id))->toBeTrue()
        ->and(ExigeDeposito::bloqueada('protestos', $this->user->id))->toBeTrue()
        ->and($this->user->fresh()->credits)->toBe(20.0)
        ->and($this->user->subscription)->toBeNull()
        ->and(SaldoTransacao::where('user_id', $this->user->id)->exists())->toBeFalse();

    config(['advocacia.fontes_dispensa_deposito_por_conta' => []]);
    expect(ExigeDeposito::bloqueada('pesquisa_previa_bens', $this->user->id))->toBeTrue();
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
});

it('membros herdam a dispensa da conta do dono', function () {
    $conta = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($this->user)->account;
    $membro = User::factory()->create();
    \App\Models\AccountMember::create([
        'account_id' => $conta->id, 'user_id' => $membro->id, 'papel' => 'operador',
    ]);
    config(['advocacia.fontes_dispensa_deposito_por_conta' => [$conta->id => ['pesquisa_previa_bens']]]);
    expect(ExigeDeposito::bloqueada('pesquisa_previa_bens', $membro->id))->toBeFalse()
        ->and(ExigeDeposito::bloqueada('registradores_matricula', $membro->id))->toBeTrue();
});

it('a dispensa operacional é restrita às contas e fontes autorizadas (conta 194)', function () {
    $config = require config_path('advocacia.php');
    expect($config['fontes_dispensa_deposito_por_conta'] ?? null)
        ->toBe([
            194 => [
                'pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao',
                'protestos', 'credito_score_pf', 'credito_score_pj', 'cadastro_quod', 'renda_presumida',
            ],
        ]);
});

it('a lista de produção mora no nível raiz de config/advocacia.php', function () {
    // O baseline da suíte zera a lista (tests/Pest.php): sem este teste, a chave aninhada por
    // engano em outro array passava verde e o gate ficava desligado em produção.
    $config = require config_path('advocacia.php');

    expect($config['fontes_exigem_deposito'] ?? null)
        ->toBe(['protestos', 'credito_score_pf', 'credito_score_pj', 'cadastro_quod', 'quod_restritivo_acoes', 'serasa', 'renda_presumida', 'pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao', 'registradores_cadeia_dominial', 'registradores_pesquisa_qualificada',
            'registradores_certidao_onus', 'registradores_certidao_vintenaria', 'registradores_certidao_transcricao', 'registradores_documento_arquivado',
            'registradores_certidao_propriedade', 'registradores_certidao_pacto', 'registradores_certidao_condominio', 'registradores_certidao_livro3_garantias',
            'registradores_certidao_livro3_auxiliar', 'registradores_certidao_situacao_juridica', 'registradores_certidao_agronegocio']);
});

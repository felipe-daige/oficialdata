<?php

use App\Models\Account;
use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\FonteSensivel;

beforeEach(function () {
    // Skynet e robôs prontos como em produção: o phpunit trava os dois desligados (05/12/2026).
    ligarSkynetTeste();
    ligarRpaTeste();
});

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Liberação de fonte SENSÍVEL por conta.
 *
 * `advocacia.fontes_liberacao_por_conta` diz QUAIS fontes têm este gate; o mapa
 * `accounts.fontes_sensiveis_liberadas` diz QUEM foi liberado. O primeiro é decisão de produto,
 * o segundo é ato de operador, um cliente por vez, com motivo na trilha.
 *
 * ⚠️ Não confundir com `advocacia.fontes_sensiveis`, que é outro controle (finalidade declarada
 * por consulta) e continua valendo para fontes que NÃO têm este gate — ver EixoLiberacaoPorContaTest.
 */
function contaDe(User $dono): Account
{
    return Account::create(['owner_user_id' => $dono->id, 'nome' => 'Conta '.$dono->id]);
}

function comFonteSensivel(string $chave = 'investigativa_cpf'): void
{
    config()->set('advocacia.fontes_liberacao_por_conta', [$chave]);
}

// ───────────────────────────────────────────────────────── o gate

it('recusa fonte sensível para a conta que não foi liberada', function () {
    comFonteSensivel();
    $dono = User::factory()->create(['is_admin' => false]);
    contaDe($dono);

    expect(FonteSensivel::liberadaPara($dono, 'investigativa_cpf'))->toBeFalse();
});

it('aceita fonte sensível na conta liberada', function () {
    comFonteSensivel();
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = contaDe($dono);
    $conta->forceFill(['fontes_sensiveis_liberadas' => ['investigativa_cpf' => ['em' => now()->toIso8601String(), 'por' => 1]]])->save();

    expect(FonteSensivel::liberadaPara($dono->fresh(), 'investigativa_cpf'))->toBeTrue();
});

it('libera só a fonte escrita, nunca as irmãs do mesmo provedor', function () {
    config()->set('advocacia.fontes_liberacao_por_conta', ['investigativa_cpf', 'titular_telefone']);
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = contaDe($dono);
    $conta->forceFill(['fontes_sensiveis_liberadas' => ['investigativa_cpf' => ['em' => now()->toIso8601String(), 'por' => 1]]])->save();

    expect(FonteSensivel::liberadaPara($dono->fresh(), 'investigativa_cpf'))->toBeTrue()
        ->and(FonteSensivel::liberadaPara($dono->fresh(), 'titular_telefone'))->toBeFalse();
});

it('não restringe fonte que não é sensível', function () {
    comFonteSensivel();
    $dono = User::factory()->create(['is_admin' => false]);
    contaDe($dono);

    expect(FonteSensivel::liberadaPara($dono, 'cadastro'))->toBeTrue();
});

it('deixa o admin passar sem liberação escrita', function () {
    comFonteSensivel();
    $admin = User::factory()->create(['is_admin' => true]);
    contaDe($admin);

    expect(FonteSensivel::liberadaPara($admin, 'investigativa_cpf'))->toBeTrue();
});

it('não barra fora de requisição, para não derrubar job de lote já cobrado', function () {
    comFonteSensivel();

    expect(FonteSensivel::liberadaPara(null, 'investigativa_cpf'))->toBeTrue();
});

// ───────────────────────────────────────────────────────── herança pela conta

it('faz o membro herdar a liberação do dono da conta', function () {
    comFonteSensivel();
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = contaDe($dono);
    $conta->forceFill(['fontes_sensiveis_liberadas' => ['investigativa_cpf' => ['em' => now()->toIso8601String(), 'por' => 1]]])->save();

    $membro = User::factory()->create(['is_admin' => false]);
    $conta->members()->create(['user_id' => $membro->id, 'papel' => 'membro']);

    expect(FonteSensivel::liberadaPara($membro->fresh(), 'investigativa_cpf'))->toBeTrue();
});

// ───────────────────────────────────────────────────────── o catálogo (chokepoint)

it('tira a fonte sensível não liberada de chavesDisponiveis', function () {
    comFonteSensivel();
    $dono = User::factory()->create(['is_admin' => false]);
    contaDe($dono);

    $this->actingAs($dono);

    expect(app(CatalogoFontesAvulsas::class)->chavesDisponiveis(userId: $dono->id))
        ->not->toContain('investigativa_cpf');
});

it('devolve a fonte sensível a chavesDisponiveis depois da liberação', function () {
    comFonteSensivel();
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = contaDe($dono);
    $conta->forceFill(['fontes_sensiveis_liberadas' => ['investigativa_cpf' => ['em' => now()->toIso8601String(), 'por' => 1]]])->save();

    $this->actingAs($dono->fresh());

    expect(app(CatalogoFontesAvulsas::class)->chavesDisponiveis(userId: $dono->id))
        ->toContain('investigativa_cpf');
});

// ───────────────────────────────────────────────────────── a escrita do admin

it('grava a liberação com motivo na trilha administrativa', function () {
    comFonteSensivel();
    $admin = User::factory()->create(['is_admin' => true]);
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = contaDe($dono);

    app(AdminAcaoService::class)->definirFontesSensiveis(
        $admin,
        $dono,
        ['investigativa_cpf'],
        'Escritório assinou o termo de responsabilidade em 12/09.',
    );

    expect(array_keys($conta->fresh()->fontes_sensiveis_liberadas ?? []))->toBe(['investigativa_cpf']);

    $log = AdminActionLog::where('target_user_id', $dono->id)->latest('id')->first();
    expect($log->acao)->toBe('fontes_sensiveis_definir')
        ->and($log->motivo)->toContain('termo de responsabilidade');
});

it('registra quem liberou e quando', function () {
    comFonteSensivel();
    $admin = User::factory()->create(['is_admin' => true]);
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = contaDe($dono);

    app(AdminAcaoService::class)->definirFontesSensiveis($admin, $dono, ['investigativa_cpf'], 'Termo assinado.');

    $registro = $conta->fresh()->fontes_sensiveis_liberadas['investigativa_cpf'];
    expect($registro['por'])->toBe($admin->id)
        ->and($registro['em'])->not->toBeEmpty();
});

it('preserva a data original quando a liberação é reescrita junto com outra fonte', function () {
    config()->set('advocacia.fontes_liberacao_por_conta', ['investigativa_cpf', 'titular_telefone']);
    $admin = User::factory()->create(['is_admin' => true]);
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = contaDe($dono);

    app(AdminAcaoService::class)->definirFontesSensiveis($admin, $dono, ['investigativa_cpf'], 'Primeira.');
    $primeira = $conta->fresh()->fontes_sensiveis_liberadas['investigativa_cpf']['em'];

    app(AdminAcaoService::class)->definirFontesSensiveis($admin, $dono, ['investigativa_cpf', 'titular_telefone'], 'Segunda.');

    expect($conta->fresh()->fontes_sensiveis_liberadas['investigativa_cpf']['em'])->toBe($primeira);
});

it('revoga a fonte que sai da lista', function () {
    comFonteSensivel();
    $admin = User::factory()->create(['is_admin' => true]);
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = contaDe($dono);

    app(AdminAcaoService::class)->definirFontesSensiveis($admin, $dono, ['investigativa_cpf'], 'Liberando.');
    app(AdminAcaoService::class)->definirFontesSensiveis($admin, $dono, [], 'Contrato encerrado.');

    expect($conta->fresh()->fontes_sensiveis_liberadas ?? [])->toBe([])
        ->and(FonteSensivel::liberadaPara($dono->fresh(), 'investigativa_cpf'))->toBeFalse();
});

it('recusa chave que não é fonte sensível', function () {
    comFonteSensivel();
    $admin = User::factory()->create(['is_admin' => true]);
    $dono = User::factory()->create(['is_admin' => false]);
    contaDe($dono);

    app(AdminAcaoService::class)->definirFontesSensiveis($admin, $dono, ['cadastro'], 'Tentativa.');
})->throws(InvalidArgumentException::class);

it('recusa liberar em usuário que não é dono de conta', function () {
    comFonteSensivel();
    $admin = User::factory()->create(['is_admin' => true]);
    $semConta = User::factory()->create(['is_admin' => false]);

    app(AdminAcaoService::class)->definirFontesSensiveis($admin, $semConta, ['investigativa_cpf'], 'Tentativa.');
})->throws(InvalidArgumentException::class);

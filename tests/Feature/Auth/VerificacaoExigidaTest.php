<?php

use App\Models\User;
use App\Services\Admin\ComercialParametroService;
use App\Support\Auth\VerificacaoExigida;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('nada exigido por padrão', function () {
    $user = User::factory()->celularNaoConfirmado()->create();

    expect(VerificacaoExigida::pendente($user))->toBeFalse();
});

test('exige_celular_em preenchido exige celular até confirmar', function () {
    $user = User::factory()->celularNaoConfirmado()->create();
    $user->forceFill(['exige_celular_em' => now()])->save();

    expect(VerificacaoExigida::celular($user))->toBeTrue()
        ->and(VerificacaoExigida::email($user))->toBeFalse();

    $user->forceFill(['telefone_verificado_em' => now()])->save();

    expect(VerificacaoExigida::pendente($user->fresh()))->toBeFalse();
});

test('suspeita exige celular e email', function () {
    $user = User::factory()->unverified()->celularNaoConfirmado()->create();
    $user->forceFill(['suspeita_em' => now(), 'suspeita_motivo' => 'teste'])->save();

    expect(VerificacaoExigida::celular($user))->toBeTrue()
        ->and(VerificacaoExigida::email($user))->toBeTrue();

    $user->forceFill(['email_verified_at' => now()])->save();

    expect(VerificacaoExigida::email($user->fresh()))->toBeFalse()
        ->and(VerificacaoExigida::celular($user->fresh()))->toBeTrue();
});

test('chave global liga para todos', function () {
    $user = User::factory()->celularNaoConfirmado()->create();

    app(ComercialParametroService::class)->definir('celular_obrigatorio', 1, null);

    expect(VerificacaoExigida::celular($user))->toBeTrue();
});

test('sem celular valido exige preencher numero', function () {
    foreach (['', '(67) 3333-4444', '123'] as $telefone) {
        $user = User::factory()->create(['telefone' => $telefone]);
        expect(VerificacaoExigida::numero($user))->toBeTrue()
            ->and(VerificacaoExigida::pendente($user))->toBeTrue();
    }

    $ok = User::factory()->celularNaoConfirmado()->create(['telefone' => '(67) 99999-8888']);
    expect(VerificacaoExigida::numero($ok))->toBeFalse()
        ->and(VerificacaoExigida::pendente($ok))->toBeFalse();
});

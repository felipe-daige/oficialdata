<?php

use App\Models\AccountMember;
use App\Models\ConsentLog;
use App\Models\User;
use App\Services\Ficha\CompradorFicha;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function dadosComprador(array $s = []): array
{
    return array_replace(['nome' => 'Ana Souza', 'email' => ' Ana@Exemplo.com ', 'documento' => '529.982.247-25', 'telefone' => '67999990000'], $s);
}

it('cria a conta da Ficha com aceite registrado e sem logar ninguém', function () {
    $u = app(CompradorFicha::class)->garantir(dadosComprador(), '10.0.0.1', 'teste');

    expect($u->email)->toBe('ana@exemplo.com')->and($u->origem_cadastro)->toBe('ficha')->and($u->cpf)->toBe('52998224725')
        ->and($u->persona)->toBe('imobiliaria')->and($u->email_verified_at)->toBeNull()->and(auth()->check())->toBeFalse()
        ->and(AccountMember::where('user_id', $u->id)->value('papel'))->toBe(AccountMember::PAPEL_OWNER)
        ->and(ConsentLog::where('user_id', $u->id)->where('ip', '10.0.0.1')->count())->toBeGreaterThan(0)
        ->and($u->terms_version)->toBe(config('legal.terms_version'));
});

it('reaproveita a conta da própria Ficha, sem trocar os dados dela', function () {
    $a = app(CompradorFicha::class)->garantir(dadosComprador(), '10.0.0.1', 'teste');
    $b = app(CompradorFicha::class)->garantir(dadosComprador(['nome' => 'Outro Nome', 'documento' => '11144477735']), '10.0.0.2', 'teste');

    expect($b->id)->toBe($a->id)->and($b->fresh()->name)->toBe($a->name)->and($b->fresh()->cpf)->toBe('52998224725');
});

it('recusa e-mail de conta da OficialData, bloqueada ou admin, sem mexer nela', function (array $atributos) {
    $u = User::factory()->create(['email' => 'ana@exemplo.com'] + $atributos);

    expect(fn () => app(CompradorFicha::class)->garantir(dadosComprador(), '10.0.0.1', 'teste'))
        ->toThrow(RuntimeException::class)
        ->and(User::count())->toBe(1)->and($u->fresh()->updated_at->eq($u->updated_at))->toBeTrue();
})->with([
    'OficialData' => [['origem_cadastro' => null]],
    'bloqueada' => [['origem_cadastro' => 'ficha', 'bloqueado_em' => '2026-11-01']],
    'admin' => [['origem_cadastro' => 'ficha', 'is_admin' => true]],
]);

it('recusa CPF ou CNPJ inválido sem criar conta', function () {
    expect(fn () => app(CompradorFicha::class)->garantir(dadosComprador(['documento' => '11111111111']), '10.0.0.1', 'teste'))->toThrow(RuntimeException::class)
        ->and(User::count())->toBe(0);
});

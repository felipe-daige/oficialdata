<?php

use App\Models\User;

// Gate da Busca Processual Nacional: só admin ou o user 1 (piloto). make() basta — getKey() lê o id.
uses(Tests\TestCase::class);

it('libera para admin', function () {
    expect(User::factory()->make(['id' => 5, 'is_admin' => true])->podeBuscaNacional())->toBeTrue();
});

it('libera para o user 1', function () {
    expect(User::factory()->make(['id' => 1, 'is_admin' => false])->podeBuscaNacional())->toBeTrue();
});

it('nega para usuário comum', function () {
    expect(User::factory()->make(['id' => 5, 'is_admin' => false])->podeBuscaNacional())->toBeFalse();
});

<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// O store `database` só apaga a linha vencida quando alguém LÊ aquela chave. Chave que ninguém
// relê (a consulta pública de um CNPJ que o robô visitou uma vez) fica para sempre no banco que
// vai para o backup: eram 5.250 de 11.960 linhas em 2026-09-28.
it('apaga so as linhas de cache vencidas', function () {
    DB::table('cache')->insert([
        ['key' => 'vencida', 'value' => 'x', 'expiration' => time() - 60],
        ['key' => 'viva', 'value' => 'x', 'expiration' => time() + 3600],
    ]);

    $this->artisan('cache:limpar-vencidas')->assertSuccessful();

    expect(DB::table('cache')->pluck('key')->all())->toBe(['viva']);
});

<?php

use App\Models\User;
use App\Models\XmlNota;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('normaliza tipo_documento para MAIÚSCULA na escrita (nfe → NFE)', function () {
    $user = User::factory()->create();

    $nota = XmlNota::create([
        'user_id' => $user->id, 'tipo_documento' => 'nfe', 'origem' => 'importacao',
        'chave_acesso' => str_repeat('1', 44), 'numero_documento' => '1',
        'data_emissao' => '2026-05-01', 'valor_total' => 100, 'tipo_nota' => 1,
        'emit_documento' => '11444777000161', 'dest_documento' => '11444777000242',
    ]);

    // Um filtro por modelo compara contra 'NFE'; sem a normalização a nota sumia da listagem.
    expect($nota->fresh()->tipo_documento)->toBe('NFE');
    expect(XmlNota::where('tipo_documento', 'NFE')->count())->toBe(1);
});
